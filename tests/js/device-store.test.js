/**
 * @vitest-environment jsdom
 */
import { describe, it, expect, beforeEach } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { STORE_PREFIX, STORE_VALUE_MAX, STORE_KEY_MAX, prune, create } = require( '../../assets/js/device.js' );

/** A local storage held in a Map, with a switch that makes writes fail. */
function memory( entries = {} ) {
	const map = new Map( Object.entries( entries ) );
	return {
		map,
		full: false,
		get length() {
			return map.size;
		},
		key( i ) {
			return Array.from( map.keys() )[ i ] ?? null;
		},
		getItem( key ) {
			return map.has( key ) ? map.get( key ) : null;
		},
		setItem( key, value ) {
			if ( this.full ) {
				throw new Error( 'QuotaExceededError' );
			}
			map.set( key, String( value ) );
		},
		removeItem( key ) {
			map.delete( key );
		},
	};
}

const device = ( storage, owner = 'fake-owner-a' ) => create( { navigator: {}, document, storage, owner } );

beforeEach( () => {
	document.body.innerHTML = '';
} );

describe( 'SitePwa.store', () => {
	it( 'keeps JSON values per namespace, under the owner', () => {
		const storage = memory();
		const store = device( storage ).store( 'ffc' );
		expect( store.set( 'draft', { name: 'Ana', items: [ 1, 2 ] } ) ).toBe( true );
		expect( store.get( 'draft' ) ).toEqual( { name: 'Ana', items: [ 1, 2 ] } );
		expect( storage.map.has( STORE_PREFIX + 'fake-owner-a:ffc:draft' ) ).toBe( true );
		expect( store.keys() ).toEqual( [ 'draft' ] );
		expect( store.get( 'missing' ) ).toBeNull();
		expect( store.get( 'missing', 'none' ) ).toBe( 'none' );
		expect( store.remove( 'draft' ) ).toBe( true );
		expect( store.get( 'draft', 0 ) ).toBe( 0 );
	} );

	it( 'keeps namespaces apart, and clears only its own', () => {
		const storage = memory();
		const d = device( storage );
		const ffc = d.store( 'ffc' );
		const other = d.store( 'other-plugin' );
		ffc.set( 'tab', 'agenda' );
		ffc.set( 'seen', 3 );
		other.set( 'tab', 'news' );
		expect( other.get( 'tab' ) ).toBe( 'news' );
		expect( ffc.clear() ).toBe( 2 );
		expect( ffc.keys() ).toEqual( [] );
		expect( other.get( 'tab' ) ).toBe( 'news' );
	} );

	it( 'answers null for a bad namespace, no account or no storage', () => {
		const d = device( memory() );
		[ '', 'FFC', 'a b', 'a'.repeat( 41 ), '-ffc', null, 7 ].forEach( ( ns ) => {
			expect( d.store( ns ) ).toBeNull();
		} );
		expect( device( memory(), '' ).store( 'ffc' ) ).toBeNull();
		expect( device( null ).store( 'ffc' ) ).toBeNull();
		expect( device( memory(), '' ).supports( 'store' ) ).toBe( false );
		expect( d.supports( 'store' ) ).toBe( true );
	} );

	it( 'is unsupported where the storage refuses a write', () => {
		const storage = memory();
		storage.full = true;
		const d = device( storage );
		expect( d.supports( 'store' ) ).toBe( false );
		expect( d.store( 'ffc' ) ).toBeNull();
	} );

	it( 'refuses a bad key, a value that is not JSON, an oversized one and a full storage, without throwing', () => {
		const storage = memory();
		const store = device( storage ).store( 'ffc' );
		expect( store.set( '', 1 ) ).toBe( false );
		expect( store.set( 'k'.repeat( STORE_KEY_MAX + 1 ), 1 ) ).toBe( false );
		expect( store.get( '' , 'x' ) ).toBe( 'x' );
		expect( store.remove( '' ) ).toBe( false );
		expect( store.set( 'fn', () => 1 ) ).toBe( false );
		expect( store.set( 'undefined', undefined ) ).toBe( false );
		const loop = {};
		loop.self = loop;
		expect( store.set( 'loop', loop ) ).toBe( false );
		expect( store.set( 'big', 'x'.repeat( STORE_VALUE_MAX ) ) ).toBe( false );
		expect( store.set( 'fits', 'x'.repeat( STORE_VALUE_MAX - 2 ) ) ).toBe( true );
		storage.full = true;
		expect( store.set( 'more', 1 ) ).toBe( false );
	} );

	it( 'answers the fallback for a value that is not JSON', () => {
		const storage = memory( { [ STORE_PREFIX + 'fake-owner-a:ffc:broken' ]: '{' } );
		expect( device( storage ).store( 'ffc' ).get( 'broken', 'none' ) ).toBe( 'none' );
	} );
} );

describe( 'the wipes', () => {
	it( 'removes another owner\'s keys on load, and leaves the rest of the storage', () => {
		const storage = memory( {
			[ STORE_PREFIX + 'fake-owner-b:ffc:draft' ]: '"theirs"',
			[ STORE_PREFIX + 'fake-owner-a:ffc:draft' ]: '"mine"',
			'site-pwa-vibrate': '0',
		} );
		const store = device( storage ).store( 'ffc' );
		expect( store.get( 'draft' ) ).toBe( 'mine' );
		expect( storage.map.has( STORE_PREFIX + 'fake-owner-b:ffc:draft' ) ).toBe( false );
		expect( storage.getItem( 'site-pwa-vibrate' ) ).toBe( '0' );
	} );

	it( 'removes every key on a signed-out load', () => {
		const storage = memory( { [ STORE_PREFIX + 'fake-owner-a:ffc:draft' ]: '1', other: 'kept' } );
		device( storage, '' );
		expect( Array.from( storage.map.keys() ) ).toEqual( [ 'other' ] );
	} );

	it( 'removes every key on a tap that signs out', () => {
		const storage = memory();
		device( storage ).store( 'ffc' ).set( 'draft', 1 );
		document.body.innerHTML = '<a href="#" data-site-pwa-signout><span>Sign out</span></a><a href="#" class="other">Other</a>';
		document.querySelector( '.other' ).click();
		expect( storage.map.size ).toBe( 1 );
		document.querySelector( '[data-site-pwa-signout] span' ).click();
		expect( storage.map.size ).toBe( 0 );
	} );

	it( 'counts what it removes, and survives a storage that refuses', () => {
		const storage = memory( { [ STORE_PREFIX + 'x:ffc:a' ]: '1', [ STORE_PREFIX + 'y:ffc:b' ]: '1' } );
		expect( prune( storage, 'x' ) ).toBe( 1 );
		expect( prune( null, '' ) ).toBe( 0 );
		const refusing = {
			get length() {
				throw new Error( 'SecurityError' );
			},
		};
		expect( prune( refusing, '' ) ).toBe( 0 );
		const stuck = memory( { [ STORE_PREFIX + 'x:ffc:a' ]: '1' } );
		stuck.removeItem = () => {
			throw new Error( 'SecurityError' );
		};
		expect( prune( stuck, '' ) ).toBe( 0 );
	} );
} );

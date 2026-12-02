import { describe, it, expect, beforeEach, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { init, read, size, applySize, initSize, initReadAloud } = require( '../../assets/js/more.js' );

function memory( initial = {} ) {
	const data = new Map( Object.entries( initial ) );
	return {
		data,
		getItem: ( k ) => ( data.has( k ) ? data.get( k ) : null ),
		setItem: ( k, v ) => data.set( k, String( v ) ),
		removeItem: ( k ) => data.delete( k ),
	};
}

function checked( group ) {
	const radio = group.querySelector( 'input:checked' );
	return radio ? radio.value : null;
}

function choose( group, value ) {
	const radio = group.querySelector( `input[value="${ value }"]` );
	radio.checked = true;
	radio.dispatchEvent( new Event( 'change' ) );
}

describe( 'more.js', () => {
	let group;

	beforeEach( () => {
		document.body.innerHTML = '<fieldset data-site-pwa-theme data-site-pwa-theme-default="light">'
			+ '<input type="radio" name="t" value="auto"><input type="radio" name="t" value="dark"><input type="radio" name="t" value="light">'
			+ '</fieldset>';
		group = document.querySelector( 'fieldset' );
	} );

	it( 'shows the site\'s scheme until this device chooses one', () => {
		init( group, memory(), vi.fn() );
		expect( checked( group ) ).toBe( 'light' );

		init( group, memory( { 'site-pwa-scheme': 'auto' } ), vi.fn() );
		expect( checked( group ) ).toBe( 'auto' );
	} );

	it( 'reads the old dark switch as Dark', () => {
		expect( read( memory( { 'site-pwa-dark': '1' } ) ) ).toBe( 'dark' );
		expect( read( memory( { 'site-pwa-scheme': 'light', 'site-pwa-dark': '1' } ) ) ).toBe( 'light' );
		expect( read( memory( { 'site-pwa-scheme': 'sepia' } ) ) ).toBeNull();
		expect( read( null ) ).toBeNull();
	} );

	it( 'a choice is kept on this device, the old key forgotten, and the page reloads to apply it', () => {
		const storage = memory( { 'site-pwa-dark': '1' } );
		const reload = vi.fn();
		init( group, storage, reload );
		expect( checked( group ) ).toBe( 'dark' );

		choose( group, 'auto' );

		expect( storage.data.get( 'site-pwa-scheme' ) ).toBe( 'auto' );
		expect( storage.data.has( 'site-pwa-dark' ) ).toBe( false );
		expect( reload ).toHaveBeenCalledOnce();
	} );

	it( 'does not reload when storage refuses, since nothing would survive it', () => {
		const refusing = { getItem() { throw new Error( 'denied' ); }, setItem() { throw new Error( 'denied' ); }, removeItem() {} };
		const reload = vi.fn();
		init( group, refusing, reload );
		expect( checked( group ) ).toBe( 'light' );
		choose( group, 'dark' );
		expect( reload ).not.toHaveBeenCalled();

		init( group, null, reload );
		choose( group, 'auto' );
		expect( reload ).not.toHaveBeenCalled();
	} );

	it( 'ignores a value that is not one of the three', () => {
		group.insertAdjacentHTML( 'beforeend', '<input type="radio" name="t" value="sepia">' );
		const storage = memory();
		const reload = vi.fn();
		init( group, storage, reload );
		choose( group, 'sepia' );
		expect( storage.data.size ).toBe( 0 );
		expect( reload ).not.toHaveBeenCalled();
	} );
} );

describe( 'Reading (#159)', () => {
	const STEPS = '<fieldset data-site-pwa-text-size>' + [ '100', '115', '130', '150' ].map( ( v ) => `<label><input type="radio" name="s" value="${ v }"></label>` ).join( '' ) + '</fieldset>';

	beforeEach( () => {
		document.documentElement.className = '';
		document.body.innerHTML = STEPS + '<input type="checkbox" role="switch" data-site-pwa-read-aloud-switch>';
	} );

	it( 'reads a kept size, 100 for none or anything else', () => {
		expect( size( memory( { 'site-pwa-text-size': '130' } ) ) ).toBe( '130' );
		expect( size( memory( { 'site-pwa-text-size': '999' } ) ) ).toBe( '100' );
		expect( size( memory() ) ).toBe( '100' );
		expect( size( null ) ).toBe( '100' );
		expect( size( { getItem: () => {
			throw new Error( 'blocked' );
		} } ) ).toBe( '100' );
	} );

	it( 'puts one size class on the root, none for 100', () => {
		const root = document.documentElement;
		applySize( root, '130' );
		expect( root.className ).toBe( 'site-pwa-text-130' );
		applySize( root, '150' );
		expect( root.className ).toBe( 'site-pwa-text-150' );
		applySize( root, '100' );
		expect( root.className ).toBe( '' );
		applySize( root, 'x' );
		expect( root.className ).toBe( '' );
	} );

	it( 'shows the kept size and applies a new one at once, keeping it', () => {
		const storage = memory( { 'site-pwa-text-size': '115' } );
		const group = document.querySelector( '[data-site-pwa-text-size]' );
		initSize( group, storage, document.documentElement );
		expect( checked( group ) ).toBe( '115' );
		choose( group, '150' );
		expect( document.documentElement.classList.contains( 'site-pwa-text-150' ) ).toBe( true );
		expect( storage.getItem( 'site-pwa-text-size' ) ).toBe( '150' );
		choose( group, '100' );
		expect( document.documentElement.className ).toBe( '' );
		expect( storage.getItem( 'site-pwa-text-size' ) ).toBe( null );
	} );

	it( 'still applies a size when storage refuses it', () => {
		const group = document.querySelector( '[data-site-pwa-text-size]' );
		initSize( group, null, document.documentElement );
		expect( checked( group ) ).toBe( '100' );
		choose( group, '130' );
		expect( document.documentElement.className ).toBe( 'site-pwa-text-130' );
	} );

	it( 'keeps the Read aloud switch off by default, and on once turned on', () => {
		const storage = memory();
		const input = document.querySelector( '[data-site-pwa-read-aloud-switch]' );
		initReadAloud( input, storage );
		expect( input.checked ).toBe( false );
		input.checked = true;
		input.dispatchEvent( new Event( 'change' ) );
		expect( storage.getItem( 'site-pwa-read-aloud' ) ).toBe( '1' );
		input.checked = false;
		input.dispatchEvent( new Event( 'change' ) );
		expect( storage.getItem( 'site-pwa-read-aloud' ) ).toBe( null );

		const again = document.querySelector( '[data-site-pwa-read-aloud-switch]' );
		const kept = memory( { 'site-pwa-read-aloud': '1' } );
		initReadAloud( again, kept );
		expect( again.checked ).toBe( true );
	} );

	it( 'turns the switch back off when storage refuses it', () => {
		const input = document.querySelector( '[data-site-pwa-read-aloud-switch]' );
		initReadAloud( input, null );
		input.checked = true;
		input.dispatchEvent( new Event( 'change' ) );
		expect( input.checked ).toBe( false );
	} );
} );

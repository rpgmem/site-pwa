import { describe, it, expect, vi, afterEach } from 'vitest';
import { readFileSync } from 'node:fs';
import { runInThisContext } from 'node:vm';
import { resolve } from 'node:path';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { API, ERRORS, ok, fail, code, create } = require( '../../assets/js/device.js' );
const file = resolve( process.cwd(), 'assets/js/device.js' );

/** An error as a browser API throws it. */
const named = ( name ) => Object.assign( new Error( name ), { name } );

describe( 'the device contract (#221)', () => {
	afterEach( () => {
		vi.restoreAllMocks();
	} );

	it( 'names its version and a closed set of error codes', () => {
		expect( API ).toBe( 1 );
		expect( Object.values( ERRORS ).sort() ).toEqual( [ 'cancelled', 'denied', 'failed', 'unsupported' ] );
		expect( Object.isFrozen( ERRORS ) ).toBe( true );
	} );

	it( 'answers success and failure in one shape, and never an unknown code', () => {
		expect( ok( 3 ) ).toEqual( { ok: true, value: 3 } );
		expect( ok() ).toEqual( { ok: true, value: null } );
		expect( fail( 'denied' ) ).toEqual( { ok: false, error: 'denied' } );
		expect( fail( 'exploded' ) ).toEqual( { ok: false, error: 'failed' } );
	} );

	it( 'maps what a browser API throws to a code', () => {
		expect( code( named( 'NotAllowedError' ) ) ).toBe( 'denied' );
		expect( code( named( 'SecurityError' ) ) ).toBe( 'denied' );
		expect( code( named( 'AbortError' ) ) ).toBe( 'cancelled' );
		expect( code( named( 'NotSupportedError' ) ) ).toBe( 'unsupported' );
		expect( code( named( 'NetworkError' ) ) ).toBe( 'failed' );
		expect( code( undefined ) ).toBe( 'failed' );
	} );

	it( 'supports only a helper the app offers and the browser can do', () => {
		const withLock = create( { navigator: { wakeLock: { request: () => {} } } } );
		const without = create( { navigator: {} } );

		expect( withLock.supports( 'keepAwake' ) ).toBe( true );
		expect( without.supports( 'keepAwake' ) ).toBe( false );
		expect( withLock.supports( 'teleport' ) ).toBe( false );
		expect( withLock.supports( 'hasOwnProperty' ) ).toBe( false );
		expect( withLock.supports( 42 ) ).toBe( false );
	} );

	it( 'answers false when a detector throws', () => {
		const nav = {};
		Object.defineProperty( nav, 'wakeLock', { get() { throw new Error( 'blocked' ); } } );
		expect( create( { navigator: nav } ).supports( 'keepAwake' ) ).toBe( false );
	} );

	it( 'runs a helper under the contract: unsupported without asking, a result, a code', async () => {
		const device = create( { navigator: { wakeLock: { request: () => {} } } } );
		const absent = create( { navigator: {} } );
		const task = vi.fn( () => 'done' );

		expect( await absent.run( 'keepAwake', task ) ).toEqual( { ok: false, error: 'unsupported' } );
		expect( task ).not.toHaveBeenCalled();

		expect( await device.run( 'keepAwake', task ) ).toEqual( { ok: true, value: 'done' } );
		expect( await device.run( 'keepAwake', () => Promise.resolve( 7 ) ) ).toEqual( { ok: true, value: 7 } );
		expect( await device.run( 'keepAwake', () => Promise.reject( named( 'NotAllowedError' ) ) ) ).toEqual( { ok: false, error: 'denied' } );
		expect( await device.run( 'keepAwake', () => {
			throw named( 'AbortError' );
		} ) ).toEqual( { ok: false, error: 'cancelled' } );
	} );

	it( 'is published on window.SitePwa without replacing what is already there', () => {
		window.SitePwa = { other: 'kept' };
		runInThisContext( readFileSync( file, 'utf8' ), { filename: file } );

		expect( window.SitePwa.other ).toBe( 'kept' );
		expect( typeof window.SitePwa.busy ).toBe( 'function' );
		expect( typeof window.SitePwa.keepAwake ).toBe( 'function' );
		expect( typeof window.SitePwa.copy ).toBe( 'function' );
		expect( typeof window.SitePwa.share ).toBe( 'function' );
		expect( typeof window.SitePwa.installed() ).toBe( 'boolean' );
		expect( typeof window.SitePwa.vibrate ).toBe( 'function' );
		expect( window.SitePwa.api ).toBe( 1 );
		expect( window.SitePwa.errors.DENIED ).toBe( 'denied' );
		expect( typeof window.SitePwa.supports( 'keepAwake' ) ).toBe( 'boolean' );
		expect( window.SitePwa.run ).toBeUndefined();
		delete window.SitePwa;
	} );
} );

describe( 'installed (#227)', () => {
	const { installed: check } = require( '../../assets/js/device.js' );

	it( 'knows the installed app on iOS and elsewhere, and a browser tab', () => {
		expect( check( { navigator: { standalone: true } } ) ).toBe( true );
		expect( check( { navigator: {}, matchMedia: ( q ) => ( { matches: '(display-mode: standalone)' === q } ) } ) ).toBe( true );
		expect( check( { navigator: {}, matchMedia: () => ( { matches: false } ) } ) ).toBe( false );
		expect( check( { navigator: {} } ) ).toBe( false );
		expect( check( {} ) ).toBe( false );
	} );

	it( 'answers false when the browser throws, and through the contract', () => {
		expect( check( { matchMedia: () => {
			throw new Error( 'blocked' );
		} } ) ).toBe( false );
		expect( create( { navigator: { standalone: true } } ).installed() ).toBe( true );
		expect( create( { navigator: {}, matchMedia: () => ( { matches: false } ) } ).installed() ).toBe( false );
	} );
} );

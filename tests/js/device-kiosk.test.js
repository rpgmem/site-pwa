/**
 * @vitest-environment jsdom
 */
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { KIOSK, create } = require( '../../assets/js/device.js' );

const root = document.documentElement;

/** Make the document go fullscreen when asked, or refuse with `refuse`. */
function fullscreenable( refuse ) {
	root.requestFullscreen = vi.fn( () => {
		if ( refuse ) {
			return Promise.reject( Object.assign( new Error( 'no' ), { name: refuse } ) );
		}
		Object.defineProperty( document, 'fullscreenElement', { value: root, configurable: true } );
		return Promise.resolve();
	} );
	document.exitFullscreen = vi.fn( () => {
		leaveFullscreen();
		return Promise.resolve();
	} );
}

/** The person leaves fullscreen (Back, a swipe). */
function leaveFullscreen() {
	Object.defineProperty( document, 'fullscreenElement', { value: null, configurable: true } );
	document.dispatchEvent( new Event( 'fullscreenchange' ) );
}

/** A screen whose orientation locks, or refuses. */
function screenWith( refuse ) {
	return {
		orientation: {
			lock: vi.fn( () => ( refuse ? Promise.reject( new Error( 'NotSupportedError' ) ) : Promise.resolve() ) ),
			unlock: vi.fn(),
		},
	};
}

/** A device with a wake lock and an optional installed app. */
function device( { screen, standalone = false } = {} ) {
	const release = vi.fn( () => Promise.resolve() );
	const nav = {
		standalone,
		wakeLock: { request: vi.fn( () => Promise.resolve( { release, addEventListener() {} } ) ) },
	};
	const d = create( { navigator: nav, document, window: { screen } } );
	d.nav = nav;
	d.release = release;
	return d;
}

beforeEach( () => {
	Object.defineProperty( document, 'visibilityState', { value: 'visible', configurable: true } );
} );

afterEach( () => {
	delete root.requestFullscreen;
	delete document.exitFullscreen;
	Object.defineProperty( document, 'fullscreenElement', { value: null, configurable: true } );
	root.classList.remove( KIOSK );
} );

describe( 'kiosk (#243)', () => {
	it( 'is unsupported in a browser tab without fullscreen', async () => {
		const d = device();
		expect( d.supports( 'kiosk' ) ).toBe( false );
		expect( await d.kiosk() ).toEqual( { ok: false, error: 'unsupported' } );
	} );

	it( 'goes fullscreen, locks the orientation, keeps the screen lit and moves the frame aside', async () => {
		fullscreenable();
		const screen = screenWith();
		const d = device( { screen } );
		expect( d.supports( 'kiosk' ) ).toBe( true );
		const result = await d.kiosk( { orientation: 'landscape' } );
		expect( result.ok ).toBe( true );
		expect( result.value.fullscreen ).toBe( true );
		expect( result.value.orientation ).toBe( true );
		expect( screen.orientation.lock ).toHaveBeenCalledWith( 'landscape' );
		expect( root.classList.contains( KIOSK ) ).toBe( true );
		expect( d.isAwake() ).toBe( true );
		await Promise.resolve();
		expect( d.nav.wakeLock.request ).toHaveBeenCalledWith( 'screen' );
		result.value.exit();
	} );

	it( 'reports a refused or unasked orientation without failing', async () => {
		fullscreenable();
		const refused = await device( { screen: screenWith( true ) } ).kiosk( { orientation: 'portrait' } );
		expect( refused.ok ).toBe( true );
		expect( refused.value.orientation ).toBe( false );
		refused.value.exit();

		const screen = screenWith();
		const unasked = await device( { screen } ).kiosk( { orientation: 'sideways' } );
		expect( unasked.value.orientation ).toBe( false );
		expect( screen.orientation.lock ).not.toHaveBeenCalled();
		unasked.value.exit();
	} );

	it( 'gives everything back once on exit()', async () => {
		fullscreenable();
		const screen = screenWith();
		const onExit = vi.fn();
		const d = device( { screen } );
		const { value } = await d.kiosk( { orientation: 'landscape', onExit } );
		value.exit();
		value.exit();
		expect( onExit ).toHaveBeenCalledTimes( 1 );
		expect( document.exitFullscreen ).toHaveBeenCalledTimes( 1 );
		expect( screen.orientation.unlock ).toHaveBeenCalledTimes( 1 );
		expect( root.classList.contains( KIOSK ) ).toBe( false );
		expect( d.isAwake() ).toBe( false );
		expect( ( await d.kiosk() ).ok ).toBe( true );
	} );

	it( 'ends when the person leaves fullscreen', async () => {
		fullscreenable();
		const onExit = vi.fn( () => {
			throw new Error( 'the caller\'s own' );
		} );
		const d = device();
		await d.kiosk( { onExit } );
		leaveFullscreen();
		expect( onExit ).toHaveBeenCalledTimes( 1 );
		expect( root.classList.contains( KIOSK ) ).toBe( false );
		expect( document.exitFullscreen ).not.toHaveBeenCalled();
	} );

	it( 'answers failed to a second kiosk', async () => {
		fullscreenable();
		const d = device();
		const first = await d.kiosk();
		expect( await d.kiosk() ).toEqual( { ok: false, error: 'failed' } );
		first.value.exit();
	} );

	it( 'falls back to the installed app\'s own window', async () => {
		fullscreenable( 'TypeError' );
		const d = device( { standalone: true } );
		const result = await d.kiosk();
		expect( result.ok ).toBe( true );
		expect( result.value.fullscreen ).toBe( false );
		expect( root.classList.contains( KIOSK ) ).toBe( true );
		result.value.exit();
		expect( document.exitFullscreen ).not.toHaveBeenCalled();

		delete root.requestFullscreen;
		const bare = device( { standalone: true } );
		expect( bare.supports( 'kiosk' ) ).toBe( true );
		const out = await bare.kiosk();
		expect( out.value.fullscreen ).toBe( false );
		out.value.exit();
	} );

	it( 'answers denied when the browser refuses fullscreen in a tab, and can be asked again', async () => {
		fullscreenable( 'NotAllowedError' );
		const d = device();
		expect( await d.kiosk() ).toEqual( { ok: false, error: 'denied' } );
		expect( root.classList.contains( KIOSK ) ).toBe( false );
		fullscreenable();
		const again = await d.kiosk();
		expect( again.ok ).toBe( true );
		again.value.exit();
	} );

	it( 'takes the vendor-prefixed fullscreen', async () => {
		root.webkitRequestFullscreen = vi.fn( () => {
			Object.defineProperty( document, 'webkitFullscreenElement', { value: root, configurable: true } );
		} );
		const d = device();
		const result = await d.kiosk();
		expect( result.value.fullscreen ).toBe( true );
		Object.defineProperty( document, 'webkitFullscreenElement', { value: null, configurable: true } );
		document.dispatchEvent( new Event( 'webkitfullscreenchange' ) );
		expect( root.classList.contains( KIOSK ) ).toBe( false );
		delete root.webkitRequestFullscreen;
	} );
} );

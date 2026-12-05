import { describe, it, expect, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { MOTION_KEY, MOTION_EVERY, create } = require( '../../assets/js/device.js' );

/** A window that keeps its listeners, so a test can fire sensor events. */
function view() {
	const listeners = {};
	return {
		listeners,
		addEventListener: vi.fn( ( type, fn ) => {
			( listeners[ type ] = listeners[ type ] || [] ).push( fn );
		} ),
		removeEventListener: vi.fn( ( type, fn ) => {
			listeners[ type ] = ( listeners[ type ] || [] ).filter( ( f ) => f !== fn );
		} ),
		fire( type, event ) {
			( listeners[ type ] || [] ).slice().forEach( ( fn ) => fn( event ) );
		},
	};
}

/** A sensor event class, with iOS's request when `answer` is given. */
function sensor( answer ) {
	function Kind() {}
	if ( undefined !== answer ) {
		Kind.requestPermission = vi.fn( () => ( answer instanceof Error ? Promise.reject( answer ) : Promise.resolve( answer ) ) );
	}
	return Kind;
}

/** A clock a test moves by hand. */
function clock() {
	let t = 1000;
	const now = () => t;
	now.add = ( ms ) => {
		t += ms;
	};
	return now;
}

const storage = ( value ) => ( { getItem: ( k ) => ( MOTION_KEY === k ? value : null ) } );

describe( 'motion (#235)', () => {
	it( 'is supported only where the browser has motion events', () => {
		expect( create( { navigator: {}, window: view(), DeviceMotionEvent: sensor() } ).supports( 'motion' ) ).toBe( true );
		expect( create( { navigator: {}, window: view() } ).supports( 'motion' ) ).toBe( false );
	} );

	it( 'hands throttled, shaped readings to the listener until stopped', async () => {
		const win = view();
		const now = clock();
		const got = [];
		const device = create( { navigator: {}, window: win, DeviceMotionEvent: sensor(), now } );
		const result = await device.motion( ( r ) => got.push( r ) );
		expect( result.ok ).toBe( true );

		win.fire( 'devicemotion', { accelerationIncludingGravity: { x: 0.5, y: -9.8, z: null } } );
		now.add( MOTION_EVERY - 1 );
		win.fire( 'devicemotion', { accelerationIncludingGravity: { x: 9, y: 9, z: 9 } } );
		now.add( 1 );
		win.fire( 'devicemotion', {} );
		expect( got ).toEqual( [
			{ x: 0.5, y: -9.8, z: null, at: 1000 },
			{ x: null, y: null, z: null, at: 1100 },
		] );

		result.value.stop();
		result.value.stop();
		now.add( 500 );
		win.fire( 'devicemotion', { accelerationIncludingGravity: { x: 1, y: 1, z: 1 } } );
		expect( got ).toHaveLength( 2 );
		expect( win.listeners.pagehide ).toEqual( [] );
	} );

	it( 'reads the tilt with orientation, at the pace asked, and stops on pagehide', async () => {
		const win = view();
		const now = clock();
		const got = [];
		const device = create( { navigator: {}, window: win, DeviceMotionEvent: sensor(), DeviceOrientationEvent: sensor(), now } );
		await device.motion( ( r ) => got.push( r ), { orientation: true, every: 1 } );
		win.fire( 'deviceorientation', { alpha: 10, beta: 20, gamma: -5, absolute: true } );
		now.add( 15 );
		win.fire( 'deviceorientation', { alpha: 11, beta: 21, gamma: -6 } );
		now.add( 1 );
		win.fire( 'deviceorientation', { alpha: 12, beta: 22, gamma: -7 } );
		expect( got ).toEqual( [
			{ alpha: 10, beta: 20, gamma: -5, absolute: true, at: 1000 },
			{ alpha: 12, beta: 22, gamma: -7, absolute: false, at: 1016 },
		] );
		win.fire( 'pagehide', {} );
		expect( win.listeners.deviceorientation ).toEqual( [] );
	} );

	it( 'asks iOS once for every caller, and keeps a grant for the page', async () => {
		const Kind = sensor( 'granted' );
		const device = create( { navigator: {}, window: view(), DeviceMotionEvent: Kind } );
		const [ a, b ] = await Promise.all( [ device.motion( () => {} ), device.motion( () => {} ) ] );
		expect( a.ok && b.ok ).toBe( true );
		await device.motion( () => {} );
		expect( Kind.requestPermission ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'answers denied on a refusal or outside a tap, and asks again next time', async () => {
		const Kind = sensor( 'denied' );
		const device = create( { navigator: {}, window: view(), DeviceMotionEvent: Kind } );
		expect( await device.motion( () => {} ) ).toEqual( { ok: false, error: 'denied' } );
		Kind.requestPermission.mockImplementation( () => Promise.reject( Object.assign( new Error( 'gesture' ), { name: 'NotAllowedError' } ) ) );
		expect( await device.motion( () => {} ) ).toEqual( { ok: false, error: 'denied' } );
		Kind.requestPermission.mockImplementation( () => {
			throw new Error( 'sync' );
		} );
		expect( await device.motion( () => {} ) ).toEqual( { ok: false, error: 'denied' } );
		expect( Kind.requestPermission ).toHaveBeenCalledTimes( 3 );
	} );

	it( 'answers denied without asking when Motion sensors is off on this device', async () => {
		const Kind = sensor( 'granted' );
		const win = view();
		const device = create( { navigator: {}, window: win, DeviceMotionEvent: Kind, storage: storage( '0' ) } );
		expect( await device.motion( () => {} ) ).toEqual( { ok: false, error: 'denied' } );
		expect( Kind.requestPermission ).not.toHaveBeenCalled();
		expect( win.addEventListener ).not.toHaveBeenCalled();
	} );

	it( 'fails without a listener, is unsupported without orientation events, and survives a listener that throws', async () => {
		const win = view();
		const device = create( { navigator: {}, window: win, DeviceMotionEvent: sensor() } );
		expect( await device.motion() ).toEqual( { ok: false, error: 'failed' } );
		expect( await device.motion( () => {}, { orientation: true } ) ).toEqual( { ok: false, error: 'unsupported' } );
		await device.motion( () => {
			throw new Error( 'screen bug' );
		} );
		expect( () => win.fire( 'devicemotion', { accelerationIncludingGravity: { x: 1, y: 2, z: 3 } } ) ).not.toThrow();
	} );
} );

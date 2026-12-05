import { describe, it, expect, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { VIBRATE_KEY, pattern, create } = require( '../../assets/js/device.js' );

/** Storage holding `value` under the switch's key, or nothing. */
const storage = ( value ) => ( { getItem: ( k ) => ( VIBRATE_KEY === k ? value : null ) } );

/** A document whose visibility a test sets, with its listeners. */
function page() {
	const listeners = [];
	return {
		visibilityState: 'visible',
		addEventListener: ( type, fn ) => listeners.push( fn ),
		hide() {
			this.visibilityState = 'hidden';
			listeners.forEach( ( fn ) => fn() );
		},
	};
}

describe( 'vibrate (#229)', () => {
	it( 'is supported only where the browser can vibrate', () => {
		expect( create( { navigator: { vibrate() {} } } ).supports( 'vibrate' ) ).toBe( true );
		expect( create( { navigator: {} } ).supports( 'vibrate' ) ).toBe( false );
	} );

	it( 'holds a pattern to its limits and refuses what is not one', () => {
		expect( pattern( 200 ) ).toEqual( [ 200 ] );
		expect( pattern( [ 100.4, 50, 9000 ] ) ).toEqual( [ 100, 50, 5000 ] );
		expect( pattern( [] ) ).toBeNull();
		expect( pattern( new Array( 11 ).fill( 10 ) ) ).toBeNull();
		expect( pattern( [ 10, -1 ] ) ).toBeNull();
		expect( pattern( [ 10, NaN ] ) ).toBeNull();
		expect( pattern( [ '10' ] ) ).toBeNull();
		expect( pattern( 'buzz' ) ).toBeNull();
	} );

	it( 'vibrates with the clean pattern', async () => {
		const vibrate = vi.fn( () => true );
		const device = create( { navigator: { vibrate }, storage: storage( null ) } );
		expect( await device.vibrate( [ 100, 50, 100 ] ) ).toEqual( { ok: true, value: null } );
		expect( vibrate ).toHaveBeenCalledWith( [ 100, 50, 100 ] );
	} );

	it( 'answers denied when the person turned it off, or the browser refuses', async () => {
		const vibrate = vi.fn( () => true );
		const off = create( { navigator: { vibrate }, storage: storage( '0' ) } );
		expect( await off.vibrate( 200 ) ).toEqual( { ok: false, error: 'denied' } );
		expect( vibrate ).not.toHaveBeenCalled();

		const refused = create( { navigator: { vibrate: () => false } } );
		expect( await refused.vibrate( 200 ) ).toEqual( { ok: false, error: 'denied' } );
	} );

	it( 'stays on when storage throws, and fails on a bad pattern', async () => {
		const vibrate = vi.fn( () => true );
		const device = create( { navigator: { vibrate }, storage: { getItem() {
			throw new Error( 'blocked' );
		} } } );
		expect( ( await device.vibrate( 200 ) ).ok ).toBe( true );
		expect( await device.vibrate( 'buzz' ) ).toEqual( { ok: false, error: 'failed' } );
	} );

	it( 'answers unsupported without the API, on an iPhone', async () => {
		expect( await create( { navigator: {} } ).vibrate( 200 ) ).toEqual( { ok: false, error: 'unsupported' } );
	} );

	it( 'stops a running pattern when the app goes out of sight', async () => {
		const vibrate = vi.fn( () => true );
		const doc = page();
		const device = create( { navigator: { vibrate }, document: doc } );
		doc.hide();
		expect( vibrate ).not.toHaveBeenCalled();

		doc.visibilityState = 'visible';
		await device.vibrate( 300 );
		doc.hide();
		expect( vibrate ).toHaveBeenLastCalledWith( 0 );
	} );
} );

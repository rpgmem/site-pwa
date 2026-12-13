/**
 * @vitest-environment jsdom
 */
import { describe, it, expect, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { OPEN_SETTLE, create } = require( '../../assets/js/device.js' );

/** A window whose launch queue hands `params` to the consumer, or nothing. */
function launched( params ) {
	const launchQueue = {
		setConsumer: vi.fn( ( consumer ) => {
			if ( undefined !== params ) {
				consumer( params );
			}
		} ),
	};
	return { launchQueue };
}

/** A timer the test fires by hand. */
function clock() {
	const pending = [];
	return {
		pending,
		timer: ( fn, ms ) => {
			pending.push( { fn, ms } );
			return pending.length;
		},
		clearTimer: vi.fn(),
		fire: () => pending.forEach( ( { fn } ) => fn() ),
	};
}

const device = ( window, c = clock() ) => create( { navigator: {}, document, window, timer: c.timer, clearTimer: c.clearTimer } );

describe( 'openedFiles (#249)', () => {
	it( 'is unsupported without a launch queue', async () => {
		const d = device( {} );
		expect( d.supports( 'openedFiles' ) ).toBe( false );
		expect( await d.openedFiles() ).toEqual( { ok: false, error: 'unsupported' } );
		expect( device( null ).supports( 'openedFiles' ) ).toBe( false );
	} );

	it( 'hands over the files the app was opened with, once for every caller', async () => {
		const a = new File( [ 'a' ], 'a.csv', { type: 'text/csv' } );
		const window = launched( { files: [ { getFile: () => Promise.resolve( a ) }, { kind: 'directory' }, null ] } );
		const c = clock();
		const d = device( window, c );
		expect( d.supports( 'openedFiles' ) ).toBe( true );
		const first = d.openedFiles();
		expect( d.openedFiles() ).toBe( first );
		expect( await first ).toEqual( { ok: true, value: { files: [ a ] } } );
		expect( window.launchQueue.setConsumer ).toHaveBeenCalledTimes( 1 );
		expect( c.clearTimer ).toHaveBeenCalledWith( 1 );
		c.fire();
		expect( ( await d.openedFiles() ).value.files ).toEqual( [ a ] );
	} );

	it( 'answers none when the page was opened another way', async () => {
		const c = clock();
		const window = launched();
		const result = device( window, c ).openedFiles();
		expect( c.pending[ 0 ].ms ).toBe( OPEN_SETTLE );
		c.fire();
		expect( await result ).toEqual( { ok: true, value: { files: [] } } );
	} );

	it( 'answers none for a launch without files, and ignores a late one', async () => {
		expect( await device( launched( {} ) ).openedFiles() ).toEqual( { ok: true, value: { files: [] } } );

		let consumer = null;
		const c = clock();
		const window = { launchQueue: { setConsumer: ( fn ) => {
			consumer = fn;
		} } };
		const result = device( window, c ).openedFiles();
		c.fire();
		consumer( { files: [ { getFile: () => Promise.resolve( 'late' ) } ] } );
		expect( ( await result ).value.files ).toEqual( [] );
	} );

	it( 'fails when the browser cannot read a file', async () => {
		const window = launched( { files: [ { getFile: () => Promise.reject( new Error( 'NotReadableError' ) ) } ] } );
		expect( await device( window ).openedFiles() ).toEqual( { ok: false, error: 'failed' } );
	} );
} );

describe( 'openedFiles when a launch reuses a window (#310)', () => {
	/** A queue that keeps the consumer, as the browser's does, and launches later. */
	function reused() {
		let consumer = null;
		return {
			window: { launchQueue: { setConsumer: vi.fn( ( given ) => {
				consumer = given;
			} ) } },
			launch: ( params ) => consumer( params ),
		};
	}

	it( 'reads a launch that reaches the page after the consumer is set', async () => {
		const a = new File( [ 'a' ], 'a.csv', { type: 'text/csv' } );
		const queue = reused();
		const c = clock();
		const d = device( queue.window, c );
		const answer = d.openedFiles();
		await Promise.resolve();
		queue.launch( { targetURL: 'https://example.org/app/s/import/', files: [ { getFile: () => Promise.resolve( a ) } ] } );
		expect( await answer ).toEqual( { ok: true, value: { files: [ a ] } } );
		expect( c.clearTimer ).toHaveBeenCalledWith( 1 );
	} );

	it( 'answers a launch without files, as a shortcut or a link brings, with none', async () => {
		const queue = reused();
		const d = device( queue.window );
		const answer = d.openedFiles();
		await Promise.resolve();
		queue.launch( { targetURL: 'https://example.org/app/s/import/?link=web%2Bx%3A1' } );
		expect( await answer ).toEqual( { ok: true, value: { files: [] } } );
	} );

	it( 'keeps its first answer when a second launch reaches the same page', async () => {
		const a = new File( [ 'a' ], 'a.csv', { type: 'text/csv' } );
		const b = new File( [ 'b' ], 'b.csv', { type: 'text/csv' } );
		const queue = reused();
		const d = device( queue.window );
		const answer = d.openedFiles();
		await Promise.resolve();
		queue.launch( { files: [ { getFile: () => Promise.resolve( a ) } ] } );
		queue.launch( { files: [ { getFile: () => Promise.resolve( b ) } ] } );
		expect( ( await answer ).value.files ).toEqual( [ a ] );
	} );
} );

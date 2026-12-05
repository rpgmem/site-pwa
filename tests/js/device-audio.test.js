import { describe, it, expect, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { AUDIO_KEY, AUDIO_EVERY, create } = require( '../../assets/js/device.js' );

/** An object that keeps its listeners, so a test can fire events. */
function target( extra = {} ) {
	const listeners = {};
	return Object.assign( {
		listeners,
		addEventListener( type, fn ) {
			( listeners[ type ] = listeners[ type ] || [] ).push( fn );
		},
		removeEventListener( type, fn ) {
			listeners[ type ] = ( listeners[ type ] || [] ).filter( ( f ) => f !== fn );
		},
		fire( type ) {
			( listeners[ type ] || [] ).slice().forEach( ( fn ) => fn() );
		},
	}, extra );
}

/**
 * A phone whose microphone gives samples of `amplitude`, with timers a test
 * runs by hand.
 */
function phone( { amplitude = 0.5, refuse = null } = {} ) {
	const track = target( { stop: vi.fn() } );
	const stream = { getTracks: () => [ track ] };
	const nodes = { connected: [], source: null };
	const contexts = [];
	class AudioContext {
		constructor() {
			this.close = vi.fn( () => Promise.resolve() );
			contexts.push( this );
		}
		createMediaStreamSource( s ) {
			expect( s ).toBe( stream );
			nodes.source = { connect: ( node ) => nodes.connected.push( node ), disconnect: vi.fn() };
			return nodes.source;
		}
		createAnalyser() {
			return {
				fftSize: 0,
				getFloatTimeDomainData: ( buf ) => buf.fill( amplitude ),
			};
		}
	}
	const getUserMedia = vi.fn( () => ( refuse ? Promise.reject( refuse ) : Promise.resolve( stream ) ) );
	const timers = [];
	const doc = target( { visibilityState: 'visible' } );
	const win = target();
	return {
		track,
		nodes,
		contexts,
		getUserMedia,
		timers,
		doc,
		win,
		env: ( extra = {} ) => ( {
			navigator: { mediaDevices: { getUserMedia } },
			AudioContext,
			document: doc,
			window: win,
			now: () => 5000,
			timer: ( fn, ms ) => {
				timers.push( { fn, ms } );
				return timers.length;
			},
			clearTimer: vi.fn(),
			...extra,
		} ),
		/** Run the newest pending timer. */
		tick() {
			timers[ timers.length - 1 ].fn();
		},
	};
}

describe( 'audioLevel (#237)', () => {
	it( 'is supported only with a microphone and Web Audio', () => {
		const p = phone();
		expect( create( p.env() ).supports( 'audioLevel' ) ).toBe( true );
		expect( create( p.env( { AudioContext: undefined } ) ).supports( 'audioLevel' ) ).toBe( false );
		expect( create( { navigator: {} } ).supports( 'audioLevel' ) ).toBe( false );
	} );

	it( 'hands the level, never the sound, and reaches no output', async () => {
		const p = phone( { amplitude: 0.5 } );
		const got = [];
		const result = await create( p.env() ).audioLevel( ( r ) => got.push( r ) );
		expect( result.ok ).toBe( true );
		expect( p.getUserMedia ).toHaveBeenCalledWith( { audio: { echoCancellation: false, noiseSuppression: false, autoGainControl: false }, video: false } );
		expect( p.nodes.connected ).toHaveLength( 1 );
		expect( p.timers[ 0 ].ms ).toBe( AUDIO_EVERY );
		p.tick();
		p.tick();
		expect( got ).toHaveLength( 2 );
		expect( got[ 0 ].level ).toBeCloseTo( 0.5 );
		expect( got[ 0 ].db ).toBeCloseTo( -6.02, 1 );
		expect( got[ 0 ].at ).toBe( 5000 );
	} );

	it( 'reads silence as minus infinity and holds the pace to its floor', async () => {
		const p = phone( { amplitude: 0 } );
		const got = [];
		await create( p.env() ).audioLevel( ( r ) => got.push( r ), { every: 1 } );
		expect( p.timers[ 0 ].ms ).toBe( 50 );
		p.tick();
		expect( got[ 0 ] ).toEqual( { level: 0, db: -Infinity, at: 5000 } );
	} );

	it( 'stops the microphone on stop(), hide, pagehide and a track that ends, saying which', async () => {
		for ( const [ how, reason ] of [ [ 'stop', 'stopped' ], [ 'hide', 'hidden' ], [ 'pagehide', 'hidden' ], [ 'ended', 'ended' ] ] ) {
			const p = phone();
			const onStop = vi.fn();
			const device = create( p.env() );
			// The contract keeps its own listeners on the page (vibration, the wake lock).
			const own = ( p.doc.listeners.visibilitychange || [] ).length;
			const result = await device.audioLevel( () => {}, { onStop } );
			if ( 'stop' === how ) {
				result.value.stop();
			} else if ( 'hide' === how ) {
				p.doc.visibilityState = 'hidden';
				p.doc.fire( 'visibilitychange' );
			} else if ( 'pagehide' === how ) {
				p.win.fire( 'pagehide' );
			} else {
				p.track.fire( 'ended' );
			}
			result.value.stop();
			expect( onStop ).toHaveBeenCalledTimes( 1 );
			expect( onStop ).toHaveBeenCalledWith( reason );
			expect( p.track.stop ).toHaveBeenCalled();
			expect( p.contexts[ 0 ].close ).toHaveBeenCalled();
			expect( p.nodes.source.disconnect ).toHaveBeenCalled();
			expect( p.doc.listeners.visibilitychange ).toHaveLength( own );
			expect( p.win.listeners.pagehide ).toEqual( [] );
			expect( ( await device.audioLevel( () => {} ) ).ok ).toBe( true );
		}
	} );

	it( 'ignores a visible change and a tick after the end, and a throwing listener', async () => {
		const p = phone();
		const listener = vi.fn( () => {
			throw new Error( 'screen bug' );
		} );
		const result = await create( p.env() ).audioLevel( listener, { onStop: () => {
			throw new Error( 'screen bug' );
		} } );
		p.doc.fire( 'visibilitychange' );
		expect( () => p.tick() ).not.toThrow();
		const pending = p.timers[ p.timers.length - 1 ];
		expect( () => result.value.stop() ).not.toThrow();
		pending.fn();
		expect( listener ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'answers failed for a second listener and without a listener', async () => {
		const p = phone();
		const device = create( p.env() );
		await device.audioLevel( () => {} );
		expect( await device.audioLevel( () => {} ) ).toEqual( { ok: false, error: 'failed' } );
		expect( await device.audioLevel() ).toEqual( { ok: false, error: 'failed' } );
	} );

	it( 'answers denied when refused or switched off, unsupported without a microphone, and can try again', async () => {
		const refused = phone( { refuse: Object.assign( new Error( 'no' ), { name: 'NotAllowedError' } ) } );
		const device = create( refused.env() );
		expect( await device.audioLevel( () => {} ) ).toEqual( { ok: false, error: 'denied' } );
		expect( await device.audioLevel( () => {} ) ).toEqual( { ok: false, error: 'denied' } );

		const none = phone( { refuse: Object.assign( new Error( 'none' ), { name: 'NotFoundError' } ) } );
		expect( await create( none.env() ).audioLevel( () => {} ) ).toEqual( { ok: false, error: 'unsupported' } );

		const off = phone();
		const storage = { getItem: ( k ) => ( AUDIO_KEY === k ? '0' : null ) };
		expect( await create( off.env( { storage } ) ).audioLevel( () => {} ) ).toEqual( { ok: false, error: 'denied' } );
		expect( off.getUserMedia ).not.toHaveBeenCalled();
	} );

	it( 'stops the microphone when Web Audio fails to start', async () => {
		const p = phone();
		class Broken {
			constructor() {
				throw new Error( 'no audio' );
			}
		}
		const device = create( p.env( { AudioContext: Broken } ) );
		expect( await device.audioLevel( () => {} ) ).toEqual( { ok: false, error: 'failed' } );
		expect( p.track.stop ).toHaveBeenCalled();
	} );
} );

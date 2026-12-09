import { describe, it, expect, vi, beforeEach } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { create } = require( '../../assets/js/device.js' );

const DIALOG = `
	<button id="opener">Scan</button>
	<div data-site-pwa-scanner data-hint="Point the camera at the code." hidden>
		<button type="button" data-scanner-close>Close</button>
		<video></video>
		<p data-scanner-hint></p>
	</div>`;

const named = ( name ) => Object.assign( new Error( name ), { name } );
const flush = () => new Promise( ( done ) => setTimeout( done, 0 ) );

/** A camera stream whose tracks record being stopped. */
function camera() {
	const track = { stop: vi.fn() };
	return { track, stream: { getTracks: () => [ track ] } };
}

/** Timers a test runs by hand. */
function clock() {
	const queue = [];
	return {
		timer: ( fn ) => {
			queue.push( fn );
			return queue.length;
		},
		clearTimer: () => {},
		async step() {
			const fn = queue.shift();
			if ( fn ) {
				fn();
			}
			await flush();
		},
	};
}

/** The contract over the document, a camera and a decoder. */
function device( { media, detector, load, getUserMedia } = {} ) {
	const time = clock();
	const env = {
		navigator: {
			mediaDevices: { getUserMedia: getUserMedia || vi.fn().mockResolvedValue( media.stream ) },
			vibrate: vi.fn( () => true ),
		},
		document,
		timer: time.timer,
		clearTimer: time.clearTimer,
		load,
		decoder: 'https://site.test/libs/js/jsqr-1.4.0.js',
	};
	if ( detector ) {
		env.BarcodeDetector = function ( options ) {
			detector.options = options;
			return detector;
		};
	}
	return { app: create( env ), env, time };
}

const box = () => document.querySelector( '[data-site-pwa-scanner]' );
const video = () => box().querySelector( 'video' );

describe( 'scan (#231)', () => {
	beforeEach( () => {
		document.body.innerHTML = DIALOG;
		Object.defineProperty( HTMLMediaElement.prototype, 'readyState', { configurable: true, get: () => 4 } );
		HTMLMediaElement.prototype.play = () => Promise.resolve();
	} );

	it( 'is supported where the browser can open a camera', () => {
		expect( create( { navigator: { mediaDevices: { getUserMedia() {} } } } ).supports( 'scan' ) ).toBe( true );
		expect( create( { navigator: {} } ).supports( 'scan' ) ).toBe( false );
	} );

	it( 'reads a code with BarcodeDetector, then stops the camera, hides the dialog and gives the focus back', async () => {
		const media = camera();
		const detector = { detect: vi.fn().mockResolvedValueOnce( [] ).mockResolvedValueOnce( [ { rawValue: 'ABC-123', format: 'qr_code' } ] ) };
		const { app, env, time } = device( { media, detector } );
		document.getElementById( 'opener' ).focus();

		const pending = app.scan( { hint: 'Show the ticket.' } );
		await flush();
		expect( box().hidden ).toBe( false );
		expect( box().querySelector( '[data-scanner-hint]' ).textContent ).toBe( 'Show the ticket.' );
		expect( document.activeElement ).toBe( box().querySelector( '[data-scanner-close]' ) );
		expect( app.isBusy() ).toBe( true );
		expect( env.navigator.mediaDevices.getUserMedia ).toHaveBeenCalledWith( { video: { facingMode: { ideal: 'environment' } }, audio: false } );
		expect( detector.options ).toEqual( { formats: [ 'qr_code' ] } );

		await time.step();
		await time.step();

		expect( await pending ).toEqual( { ok: true, value: { text: 'ABC-123', format: 'qr_code' } } );
		expect( media.track.stop ).toHaveBeenCalled();
		expect( box().hidden ).toBe( true );
		expect( app.isBusy() ).toBe( false );
		expect( document.activeElement ).toBe( document.getElementById( 'opener' ) );
		expect( env.navigator.vibrate ).toHaveBeenCalledWith( [ 60 ] );
	} );

	it( 'answers cancelled when the person closes it, presses Escape or the app hides', async () => {
		for ( const close of [
			() => box().querySelector( '[data-scanner-close]' ).click(),
			() => document.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape' } ) ),
			() => {
				Object.defineProperty( document, 'visibilityState', { configurable: true, get: () => 'hidden' } );
				document.dispatchEvent( new Event( 'visibilitychange' ) );
				delete document.visibilityState;
			},
		] ) {
			const media = camera();
			const { app } = device( { media, detector: { detect: () => Promise.resolve( [] ) } } );
			const pending = app.scan();
			await flush();
			close();
			expect( await pending ).toEqual( { ok: false, error: 'cancelled' } );
			expect( media.track.stop ).toHaveBeenCalled();
			expect( box().hidden ).toBe( true );
		}
	} );

	it( 'answers denied when the camera is refused, and unsupported without one', async () => {
		const refused = device( { getUserMedia: vi.fn().mockRejectedValue( named( 'NotAllowedError' ) ) } );
		expect( await refused.app.scan() ).toEqual( { ok: false, error: 'denied' } );
		expect( box().hidden ).toBe( true );

		const none = device( { getUserMedia: vi.fn().mockRejectedValue( named( 'NotFoundError' ) ) } );
		expect( await none.app.scan() ).toEqual( { ok: false, error: 'unsupported' } );
		expect( await create( { navigator: {} } ).scan() ).toEqual( { ok: false, error: 'unsupported' } );
	} );

	it( 'refuses a second scan while one is open, and answers unsupported without the dialog', async () => {
		const { app } = device( { media: camera(), detector: { detect: () => Promise.resolve( [] ) } } );
		const first = app.scan();
		expect( await app.scan() ).toEqual( { ok: false, error: 'failed' } );
		box().querySelector( '[data-scanner-close]' ).click();
		await first;

		document.body.innerHTML = '';
		expect( await app.scan() ).toEqual( { ok: false, error: 'unsupported' } );
	} );

	it( 'falls back to the vendored decoder without BarcodeDetector, loading it once', async () => {
		const jsQR = vi.fn().mockReturnValueOnce( null ).mockReturnValueOnce( { data: 'https://site.test/v/abc' } );
		const load = vi.fn().mockResolvedValue( jsQR );
		HTMLCanvasElement.prototype.getContext = () => ( {
			drawImage: vi.fn(),
			getImageData: ( x, y, w, h ) => ( { data: new Uint8ClampedArray( w * h * 4 ), width: w, height: h } ),
		} );
		Object.defineProperty( HTMLVideoElement.prototype, 'videoWidth', { configurable: true, get: () => 1280 } );
		Object.defineProperty( HTMLVideoElement.prototype, 'videoHeight', { configurable: true, get: () => 720 } );

		const { app, time } = device( { media: camera(), load } );
		const pending = app.scan();
		await flush();
		await time.step();
		await time.step();
		expect( await pending ).toEqual( { ok: true, value: { text: 'https://site.test/v/abc', format: 'qr_code' } } );
		expect( load ).toHaveBeenCalledWith( 'https://site.test/libs/js/jsqr-1.4.0.js' );
		// Scaled down to the widest picture it reads.
		expect( jsQR.mock.calls[ 0 ].slice( 1, 3 ) ).toEqual( [ 640, 360 ] );

		const again = app.scan();
		await flush();
		box().querySelector( '[data-scanner-close]' ).click();
		await again;
		expect( load ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'answers unsupported for a format the fallback cannot read, and failed when it cannot load', async () => {
		const { app } = device( { media: camera(), load: vi.fn() } );
		expect( await app.scan( { formats: [ 'ean_13' ] } ) ).toEqual( { ok: false, error: 'unsupported' } );

		const broken = device( { media: camera(), load: vi.fn().mockRejectedValue( new Error( 'offline' ) ) } );
		expect( await broken.app.scan() ).toEqual( { ok: false, error: 'failed' } );
	} );

	it( 'keeps reading after a frame the detector could not read', async () => {
		const detector = { detect: vi.fn().mockRejectedValueOnce( new Error( 'busy' ) ).mockResolvedValueOnce( [ { rawValue: 'X' } ] ) };
		const { app, time } = device( { media: camera(), detector } );
		const pending = app.scan( { formats: [ 'ean_13', 7 ] } );
		await flush();
		await time.step();
		await time.step();
		expect( await pending ).toEqual( { ok: true, value: { text: 'X', format: 'ean_13' } } );
		expect( detector.options ).toEqual( { formats: [ 'ean_13' ] } );
	} );
} );

describe( 'scan picks the camera facing the way asked', () => {
	beforeEach( () => {
		document.body.innerHTML = DIALOG;
		Object.defineProperty( HTMLMediaElement.prototype, 'readyState', { configurable: true, get: () => 4 } );
		HTMLMediaElement.prototype.play = () => Promise.resolve();
	} );

	/** A stream whose one video track reports these settings. */
	function facing( settings ) {
		const track = { stop: vi.fn(), getSettings: () => settings };
		return { track, stream: { getTracks: () => [ track ], getVideoTracks: () => [ track ] } };
	}

	/** Scan once with these cameras, closing the dialog when it opened. */
	async function opened( { getUserMedia, devices, options } ) {
		const { app, env } = device( { getUserMedia, detector: { detect: () => Promise.resolve( [] ) } } );
		if ( undefined !== devices ) {
			env.navigator.mediaDevices.enumerateDevices = 'function' === typeof devices ? devices : vi.fn().mockResolvedValue( devices );
		}
		const pending = app.scan( options );
		for ( let i = 0; i < 6; i++ ) {
			await flush();
		}
		box().querySelector( '[data-scanner-close]' ).click();
		await pending;
		return getUserMedia.mock.calls.map( ( call ) => call[ 0 ].video );
	}

	it( 'asks for the front camera when told, and keeps a camera that faces the way asked', async () => {
		const front = facing( { facingMode: 'user', deviceId: 'f' } );
		const asked = await opened( { getUserMedia: vi.fn().mockResolvedValue( front.stream ), devices: [], options: { facing: 'user' } } );
		expect( asked ).toEqual( [ { facingMode: { ideal: 'user' } } ] );

		const back = facing( { facingMode: 'environment', deviceId: 'b' } );
		const odd = await opened( { getUserMedia: vi.fn().mockResolvedValue( back.stream ), devices: [], options: { facing: 'sideways' } } );
		expect( odd ).toEqual( [ { facingMode: { ideal: 'environment' } } ], 'an unknown side reads as the back camera' );
	} );

	it( 'opens the camera named for the side when the browser opened another', async () => {
		const front = facing( { facingMode: 'user', deviceId: 'f' } );
		const back = facing( { facingMode: 'environment', deviceId: 'b' } );
		const getUserMedia = vi.fn().mockResolvedValueOnce( front.stream ).mockResolvedValueOnce( back.stream );
		const asked = await opened( {
			getUserMedia,
			devices: [
				{ kind: 'audioinput', deviceId: 'm', label: 'Microphone' },
				{ kind: 'videoinput', deviceId: 'f', label: 'camera2 1, facing front' },
				{ kind: 'videoinput', deviceId: 'b', label: 'camera2 0, facing back' },
			],
		} );
		expect( asked ).toEqual( [ { facingMode: { ideal: 'environment' } }, { deviceId: { exact: 'b' } } ] );
		expect( front.track.stop ).toHaveBeenCalled();
	} );

	it( 'tries the exact side when no camera is named for it, and the ideal one after', async () => {
		const front = facing( { facingMode: 'user', deviceId: 'f' } );
		const unnamed = [ { kind: 'videoinput', deviceId: 'f', label: '' }, { kind: 'videoinput', deviceId: 'x', label: '' } ];
		const exact = vi.fn().mockResolvedValueOnce( front.stream ).mockResolvedValueOnce( facing( { facingMode: 'environment' } ).stream );
		expect( await opened( { getUserMedia: exact, devices: unnamed } ) ).toEqual( [ { facingMode: { ideal: 'environment' } }, { facingMode: { exact: 'environment' } } ] );

		const refused = vi.fn()
			.mockResolvedValueOnce( facing( { facingMode: 'user', deviceId: 'f' } ).stream )
			.mockRejectedValueOnce( named( 'OverconstrainedError' ) )
			.mockResolvedValueOnce( front.stream );
		expect( await opened( { getUserMedia: refused, devices: unnamed } ) ).toEqual( [
			{ facingMode: { ideal: 'environment' } },
			{ facingMode: { exact: 'environment' } },
			{ facingMode: { ideal: 'environment' } },
		] );
	} );

	it( 'keeps the first camera when nothing tells the cameras apart', async () => {
		const plain = facing( { deviceId: 'w' } );
		const unnamed = vi.fn().mockResolvedValue( plain.stream );
		expect( await opened( { getUserMedia: unnamed, devices: [ { kind: 'videoinput', deviceId: 'w', label: 'USB webcam' } ] } ) ).toEqual( [ { facingMode: { ideal: 'environment' } } ] );

		const failing = vi.fn().mockResolvedValue( facing( { facingMode: 'user' } ).stream );
		expect( await opened( { getUserMedia: failing, devices: vi.fn().mockRejectedValue( new Error( 'no' ) ) } ) ).toEqual( [ { facingMode: { ideal: 'environment' } } ] );

		const old = vi.fn().mockResolvedValue( facing( { facingMode: 'user' } ).stream );
		expect( await opened( { getUserMedia: old } ) ).toEqual( [ { facingMode: { ideal: 'environment' } } ], 'without enumerateDevices the first camera stays' );
	} );
} );

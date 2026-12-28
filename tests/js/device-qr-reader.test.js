import { describe, it, expect, vi, beforeEach } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { create, decoderUrl } = require( '../../assets/js/device.js' );

const DECODER = 'https://site.test/wp-content/plugins/site-pwa/libs/js/jsqr-1.4.0.min.js';
const SCANNER = '<div data-site-pwa-scanner hidden></div>';

describe( 'qrReader (#251)', () => {
	beforeEach( () => {
		document.body.innerHTML = SCANNER;
		HTMLCanvasElement.prototype.getContext = () => ( {
			drawImage: vi.fn(),
			getImageData: ( x, y, w, h ) => ( { data: new Uint8ClampedArray( w * h * 4 ), width: w, height: h } ),
		} );
	} );

	it( 'is supported with BarcodeDetector or with the decoder beside device.js', () => {
		expect( create( { navigator: {}, document, BarcodeDetector: function () {} } ).supports( 'qrReader' ) ).toBe( true );
		expect( create( { navigator: {}, document, decoder: DECODER } ).supports( 'qrReader' ) ).toBe( true );
		expect( create( { navigator: {}, document } ).supports( 'qrReader' ) ).toBe( false );
	} );

	it( 'builds the decoder address from its own script, never from the page', () => {
		expect( decoderUrl( 'https://site.test/wp-content/plugins/site-pwa/assets/js/device.min.js?ver=1.4.0' ) ).toBe( DECODER );
		expect( decoderUrl( 'https://site.test/wp-content/plugins/site-pwa/assets/js/device.js' ) ).toBe( DECODER );
		expect( decoderUrl( 'https://evil.test/x.js' ) ).toBe( '' );
		expect( decoderUrl( 'javascript:alert(1)' ) ).toBe( '' );
		expect( decoderUrl( '' ) ).toBe( '' );
		expect( decoderUrl( null ) ).toBe( '' );
		expect( decoderUrl( 'not a url' ) ).toBe( '' );
	} );

	it( 'hands over the native detector, which reads any source', async () => {
		const detector = { detect: vi.fn().mockResolvedValueOnce( [] ).mockResolvedValueOnce( [ { rawValue: 'T-1', format: 'qr_code' } ] ) };
		const app = create( {
			navigator: {},
			document,
			BarcodeDetector: function ( options ) {
				detector.options = options;
				return detector;
			},
		} );
		const result = await app.qrReader();
		expect( result.ok ).toBe( true );
		expect( detector.options ).toEqual( { formats: [ 'qr_code' ] } );

		const canvas = document.createElement( 'canvas' );
		expect( await result.value.detect( canvas ) ).toBeNull();
		expect( await result.value.detect( canvas ) ).toEqual( { text: 'T-1', format: 'qr_code' } );
		expect( detector.detect ).toHaveBeenCalledWith( canvas );
	} );

	it( 'falls back to the decoder, loaded once, and reads a canvas or an image by its own size', async () => {
		const jsQR = vi.fn().mockReturnValueOnce( null ).mockReturnValue( { data: 'T-2' } );
		const load = vi.fn().mockResolvedValue( jsQR );
		const app = create( { navigator: {}, document, load, decoder: DECODER } );

		const first = await app.qrReader();
		const canvas = document.createElement( 'canvas' );
		canvas.width = 320;
		canvas.height = 240;
		expect( await first.value.detect( canvas ) ).toBeNull();
		expect( jsQR.mock.calls[ 0 ].slice( 1, 3 ) ).toEqual( [ 320, 240 ] );

		const image = { naturalWidth: 1280, naturalHeight: 960 };
		expect( await first.value.detect( image ) ).toEqual( { text: 'T-2', format: 'qr_code' } );
		// Scaled down to the widest picture it reads.
		expect( jsQR.mock.calls[ 1 ].slice( 1, 3 ) ).toEqual( [ 640, 480 ] );

		await app.qrReader();
		expect( load ).toHaveBeenCalledTimes( 1 );
		expect( load ).toHaveBeenCalledWith( DECODER );
	} );

	it( 'answers null for a source with no size yet', async () => {
		const app = create( { navigator: {}, document, load: vi.fn().mockResolvedValue( vi.fn() ), decoder: DECODER } );
		const result = await app.qrReader();
		expect( await result.value.detect( { videoWidth: 0, videoHeight: 0 } ) ).toBeNull();
	} );

	it( 'answers unsupported for another format, failed when the decoder cannot load, and loads again after', async () => {
		const load = vi.fn().mockRejectedValueOnce( new Error( 'offline' ) ).mockResolvedValue( vi.fn() );
		const app = create( { navigator: {}, document, load, decoder: DECODER } );
		expect( await app.qrReader( { formats: [ 'ean_13', 4 ] } ) ).toEqual( { ok: false, error: 'unsupported' } );
		expect( await app.qrReader() ).toEqual( { ok: false, error: 'failed' } );
		expect( ( await app.qrReader() ).ok ).toBe( true );
		expect( load ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'answers unsupported where neither reader is there', async () => {
		document.body.innerHTML = '';
		expect( await create( { navigator: {}, document } ).qrReader() ).toEqual( { ok: false, error: 'unsupported' } );
	} );
} );

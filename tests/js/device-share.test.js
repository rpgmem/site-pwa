import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { NOTICE, LEAVING, selectionCopy, create } = require( '../../assets/js/device.js' );

const URL_ = 'https://example.org/2026/11/reuniao/';

/** An error as a browser API throws it. */
const named = ( name ) => Object.assign( new Error( name ), { name } );

/** A document whose selection copy answers `copied`. */
function withSelection( copied ) {
	document.execCommand = vi.fn( () => copied );
	return document;
}

describe( 'copy and share (#225)', () => {
	beforeEach( () => {
		document.body.innerHTML = '<p data-site-pwa-toast data-copied="Copied." data-link-copied="Link copied." hidden></p>';
	} );

	afterEach( () => {
		vi.useRealTimers();
		vi.restoreAllMocks();
		delete document.execCommand;
	} );

	const toast = () => document.querySelector( '[data-site-pwa-toast]' );

	it( 'supports copy with the Clipboard API or a selection, and share with a sheet or copy', () => {
		expect( create( { navigator: { clipboard: { writeText() {} } }, document: {} } ).supports( 'copy' ) ).toBe( true );
		expect( create( { navigator: {}, document: { execCommand() {} } } ).supports( 'copy' ) ).toBe( true );
		expect( create( { navigator: {}, document: {} } ).supports( 'copy' ) ).toBe( false );
		expect( create( { navigator: { share() {} }, document: {} } ).supports( 'share' ) ).toBe( true );
		expect( create( { navigator: {}, document: { execCommand() {} } } ).supports( 'share' ) ).toBe( true );
		expect( create( { navigator: {}, document: {} } ).supports( 'share' ) ).toBe( false );
	} );

	it( 'copies through the Clipboard API and shows the notice, which goes on its own', async () => {
		vi.useFakeTimers();
		const writeText = vi.fn().mockResolvedValue( undefined );
		const device = create( { navigator: { clipboard: { writeText } }, document } );

		expect( await device.copy( 'abc' ) ).toEqual( { ok: true, value: null } );
		expect( writeText ).toHaveBeenCalledWith( 'abc' );
		expect( toast().hidden ).toBe( false );
		expect( toast().textContent ).toBe( 'Copied.' );

		vi.advanceTimersByTime( NOTICE );
		expect( toast().hidden ).toBe( true );
	} );

	it( 'leaves the notice to the caller when asked', async () => {
		const device = create( { navigator: { clipboard: { writeText: vi.fn().mockResolvedValue() } }, document } );
		expect( ( await device.copy( 'abc', { notice: false } ) ).ok ).toBe( true );
		expect( toast().hidden ).toBe( true );
	} );

	it( 'falls back to a selection where the Clipboard API is refused or missing', async () => {
		withSelection( true );
		const refused = create( { navigator: { clipboard: { writeText: vi.fn().mockRejectedValue( named( 'NotAllowedError' ) ) } }, document } );
		expect( await refused.copy( 'abc' ) ).toEqual( { ok: true, value: null } );
		expect( document.execCommand ).toHaveBeenCalledWith( 'copy' );
		// The hidden field is gone afterwards.
		expect( document.querySelector( 'textarea' ) ).toBeNull();

		const missing = create( { navigator: {}, document } );
		expect( ( await missing.copy( 'abc' ) ).ok ).toBe( true );
	} );

	it( 'answers the browser\'s code when nothing could copy, and failed for nothing to copy', async () => {
		withSelection( false );
		const device = create( { navigator: { clipboard: { writeText: vi.fn().mockRejectedValue( named( 'NotAllowedError' ) ) } }, document } );
		expect( await device.copy( 'abc' ) ).toEqual( { ok: false, error: 'denied' } );
		expect( toast().hidden ).toBe( true );
		expect( await device.copy( '' ) ).toEqual( { ok: false, error: 'failed' } );
		expect( await device.copy( 42 ) ).toEqual( { ok: false, error: 'failed' } );
		expect( await create( { navigator: {}, document: {} } ).copy( 'abc' ) ).toEqual( { ok: false, error: 'unsupported' } );
	} );

	it( 'restores the focus a selection copy took', () => {
		withSelection( true );
		document.body.insertAdjacentHTML( 'beforeend', '<button id="b">x</button>' );
		const button = document.getElementById( 'b' );
		button.focus();
		expect( selectionCopy( document, 'abc' ) ).toBe( true );
		expect( document.activeElement ).toBe( button );
		expect( selectionCopy( {}, 'abc' ) ).toBe( false );
	} );

	it( 'opens the sheet with the given strings only, and tells the app the person leaves', async () => {
		const share = vi.fn().mockResolvedValue( undefined );
		const leaving = vi.fn();
		document.addEventListener( LEAVING, leaving );
		const device = create( { navigator: { share }, document } );

		expect( await device.share( { title: 'Reunião', url: URL_, text: 7 } ) ).toEqual( { ok: true, value: { via: 'sheet' } } );
		expect( share ).toHaveBeenCalledWith( { title: 'Reunião', url: URL_ } );
		expect( leaving ).toHaveBeenCalledTimes( 1 );
		document.removeEventListener( LEAVING, leaving );
	} );

	it( 'answers cancelled when the person closes the sheet', async () => {
		const device = create( { navigator: { share: vi.fn().mockRejectedValue( named( 'AbortError' ) ) }, document } );
		expect( await device.share( { url: URL_ } ) ).toEqual( { ok: false, error: 'cancelled' } );
	} );

	it( 'copies the link where the browser has no sheet, or cannot share this data', async () => {
		const writeText = vi.fn().mockResolvedValue( undefined );
		const plain = create( { navigator: { clipboard: { writeText } }, document } );
		expect( await plain.share( { title: 'Reunião', url: URL_ } ) ).toEqual( { ok: true, value: { via: 'copy' } } );
		expect( writeText ).toHaveBeenCalledWith( URL_ );
		expect( toast().textContent ).toBe( 'Link copied.' );

		const share = vi.fn();
		const picky = create( { navigator: { share, canShare: () => false, clipboard: { writeText } }, document } );
		expect( ( await picky.share( { text: 'hello' } ) ).value ).toEqual( { via: 'copy' } );
		expect( share ).not.toHaveBeenCalled();
		expect( writeText ).toHaveBeenLastCalledWith( 'hello' );
		expect( toast().textContent ).toBe( 'Copied.' );
	} );

	it( 'fails with nothing to share, and answers a code when nothing could take it', async () => {
		withSelection( false );
		const device = create( { navigator: { clipboard: { writeText: vi.fn().mockRejectedValue( new Error( 'x' ) ) } }, document } );
		expect( await device.share( { title: 'only a title' } ) ).toEqual( { ok: false, error: 'failed' } );
		expect( await device.share() ).toEqual( { ok: false, error: 'failed' } );
		expect( await device.share( { url: URL_ } ) ).toEqual( { ok: false, error: 'failed' } );
	} );

	it( 'shows nothing on a page without the frame\'s notice', async () => {
		document.body.innerHTML = '';
		const device = create( { navigator: { clipboard: { writeText: vi.fn().mockResolvedValue() } }, document } );
		expect( ( await device.copy( 'abc' ) ).ok ).toBe( true );
	} );
} );

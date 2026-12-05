/**
 * @vitest-environment jsdom
 */
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { PICK_SETTLE, LEAVING, create } = require( '../../assets/js/device.js' );

/** A file the person chose. */
const file = ( name, type, size ) => ( { name, type, size } );

/** The input the helper opened. */
const input = () => document.querySelector( 'input[type="file"]' );

/** Choose `files` in the open picker. */
function choose( files ) {
	const el = input();
	Object.defineProperty( el, 'files', { value: files, configurable: true } );
	el.dispatchEvent( new Event( 'change' ) );
}

const toast = () => document.querySelector( '[data-site-pwa-toast]' );

/** A device whose timers a test runs by hand. */
function device() {
	const timers = [];
	const d = create( {
		navigator: {},
		document,
		window,
		timer: ( fn ) => {
			timers.push( fn );
			return timers.length;
		},
		clearTimer: vi.fn(),
	} );
	d.timers = timers;
	return d;
}

describe( 'pickFile (#239)', () => {
	beforeEach( () => {
		document.documentElement.lang = 'pt-BR';
		document.body.innerHTML = '<p data-site-pwa-toast data-file-kind="wrong kind" data-file-size="too large, limit %s" hidden></p>';
		HTMLInputElement.prototype.click = vi.fn();
	} );

	it( 'is supported in a page with a body', () => {
		expect( create( { navigator: {}, document } ).supports( 'pickFile' ) ).toBe( true );
		expect( create( { navigator: {}, document: { createElement() {} } } ).supports( 'pickFile' ) ).toBe( false );
	} );

	it( 'opens a hidden input with the options, says the app is left on purpose, and hands the files', async () => {
		const left = vi.fn();
		document.addEventListener( LEAVING, left );
		const pending = device().pickFile( { accept: 'image/*, .PDF', maxBytes: 5 * 1048576, multiple: true, capture: 'environment' } );
		const el = input();
		expect( el.hidden ).toBe( true );
		expect( el.accept ).toBe( 'image/*,.pdf' );
		expect( el.multiple ).toBe( true );
		expect( el.getAttribute( 'capture' ) ).toBe( 'environment' );
		expect( el.click ).toHaveBeenCalled();
		expect( left ).toHaveBeenCalled();

		const files = [ file( 'photo.jpg', 'image/jpeg', 1000 ), file( 'Report.pdf', '', 2000 ) ];
		choose( files );
		expect( await pending ).toEqual( { ok: true, value: { files } } );
		expect( input() ).toBeNull();
		document.removeEventListener( LEAVING, left );
	} );

	it( 'takes any file without accept, and ignores a capture it does not know', async () => {
		const pending = device().pickFile( { accept: [ '' ], capture: 'front' } );
		expect( input().hasAttribute( 'accept' ) ).toBe( false );
		expect( input().hasAttribute( 'capture' ) ).toBe( false );
		expect( input().multiple ).toBe( false );
		choose( [ file( 'notes.txt', 'text/plain', 10 ) ] );
		expect( ( await pending ).ok ).toBe( true );
	} );

	it( 'answers failed with the app\'s notice for a kind not accepted', async () => {
		for ( const [ accept, chosen ] of [
			[ 'image/*', file( 'a.pdf', 'application/pdf', 1 ) ],
			[ 'image/*', file( 'a', '', 1 ) ],
			[ '.pdf', file( 'pdf', 'application/pdf', 1 ) ],
			[ 'application/pdf', file( 'a.pdf', 'text/plain', 1 ) ],
		] ) {
			const pending = device().pickFile( { accept } );
			choose( [ chosen ] );
			expect( await pending ).toEqual( { ok: false, error: 'failed' } );
			expect( toast().textContent ).toBe( 'wrong kind' );
		}
	} );

	it( 'answers failed with the limit in the page\'s language for a file too large, or quietly when asked', async () => {
		let pending = device().pickFile( { maxBytes: 2.5 * 1048576 } );
		choose( [ file( 'a.jpg', 'image/jpeg', 3 * 1048576 ) ] );
		expect( await pending ).toEqual( { ok: false, error: 'failed' } );
		expect( toast().textContent ).toBe( 'too large, limit 2,5 MB' );

		toast().textContent = '';
		toast().hidden = true;
		pending = device().pickFile( { maxBytes: 1, notice: false } );
		choose( [ file( 'a.jpg', 'image/jpeg', 2 ) ] );
		expect( await pending ).toEqual( { ok: false, error: 'failed' } );
		expect( toast().hidden ).toBe( true );
	} );

	it( 'answers cancelled when the picker closes, by its event or by the focus coming back with nothing', async () => {
		let d = device();
		let pending = d.pickFile();
		input().dispatchEvent( new Event( 'cancel' ) );
		expect( await pending ).toEqual( { ok: false, error: 'cancelled' } );
		expect( input() ).toBeNull();

		d = device();
		pending = d.pickFile();
		window.dispatchEvent( new Event( 'focus' ) );
		expect( d.timers ).toHaveLength( 1 );
		d.timers[ 0 ]();
		expect( await pending ).toEqual( { ok: false, error: 'cancelled' } );

		d = device();
		pending = d.pickFile();
		choose( [] );
		expect( await pending ).toEqual( { ok: false, error: 'cancelled' } );
	} );

	it( 'keeps waiting when the focus comes back before the change, and refuses a second picker', async () => {
		const d = device();
		const pending = d.pickFile();
		expect( await d.pickFile() ).toEqual( { ok: false, error: 'failed' } );
		window.dispatchEvent( new Event( 'focus' ) );
		const files = [ file( 'a.png', 'image/png', 1 ) ];
		Object.defineProperty( input(), 'files', { value: files, configurable: true } );
		d.timers[ 0 ]();
		input().dispatchEvent( new Event( 'change' ) );
		expect( await pending ).toEqual( { ok: true, value: { files } } );
		expect( PICK_SETTLE ).toBeGreaterThan( 0 );
	} );
} );

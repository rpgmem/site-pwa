import { describe, it, expect, vi, beforeEach } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { init } = require( '../../assets/js/share.js' );

const PERMALINK = 'https://example.org/2026/11/reuniao/';
const ERRORS = { CANCELLED: 'cancelled' };

/** `window.SitePwa` with a share that answers `result`. */
const app = ( result, supported = true ) => ( {
	errors: ERRORS,
	supports: vi.fn( () => supported ),
	share: vi.fn().mockResolvedValue( result ),
} );

describe( 'share.js', () => {
	let box;

	beforeEach( () => {
		document.body.innerHTML = `
			<div class="site-pwa-share" data-url="${ PERMALINK }" data-title="Reunião" data-copy-failed="Copy this link:">
				<button type="button" data-share hidden>Share</button>
				<p data-status></p>
			</div>`;
		box = document.querySelector( '.site-pwa-share' );
	} );

	const flush = () => new Promise( ( done ) => setTimeout( done, 0 ) );
	const status = () => box.querySelector( '[data-status]' ).textContent;

	it( 'keeps Share hidden without the contract, or where nothing can share', () => {
		init( box, null );
		expect( box.querySelector( '[data-share]' ).hidden ).toBe( true );
		init( box, app( { ok: true }, false ) );
		expect( box.querySelector( '[data-share]' ).hidden ).toBe( true );
	} );

	it( 'shares the permalink through the contract, never the app URL', async () => {
		const device = app( { ok: true, value: { via: 'sheet' } } );
		init( box, device );

		const button = box.querySelector( '[data-share]' );
		expect( button.hidden ).toBe( false );
		button.click();
		await flush();

		expect( device.supports ).toHaveBeenCalledWith( 'share' );
		expect( device.share ).toHaveBeenCalledWith( { title: 'Reunião', url: PERMALINK } );
		expect( status() ).toBe( '' );
	} );

	it( 'says nothing when the person closes the sheet', async () => {
		init( box, app( { ok: false, error: 'cancelled' } ) );
		box.querySelector( '[data-share]' ).click();
		await flush();
		expect( status() ).toBe( '' );
	} );

	it( 'shows the link as text when nothing could take it', async () => {
		init( box, app( { ok: false, error: 'denied' } ) );
		box.querySelector( '[data-share]' ).click();
		await flush();
		expect( status() ).toBe( 'Copy this link: ' + PERMALINK );
	} );
} );

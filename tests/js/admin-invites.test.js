import { describe, it, expect, beforeEach, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { init } = require( '../../assets/js/admin-invites.js' );

function page() {
	document.body.innerHTML = `
		<section id="site-pwa-invites">
			<div class="site-pwa-invite-actions">
				<input type="text" value="https://x.test/app/install/?invite=fake-token" readonly data-site-pwa-invite-url>
				<button type="button" data-site-pwa-copy data-copied="Copied"><svg></svg><span>Copy</span></button>
			</div>
			<button type="button" class="other">Other</button>
		</section>`;
	return document.getElementById( 'site-pwa-invites' );
}

const flush = () => new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

describe( 'admin-invites.js', () => {
	beforeEach( () => {
		document.body.innerHTML = '';
	} );

	it( 'copies the link and says so for a moment', async () => {
		const root = page();
		const clipboard = { writeText: vi.fn( () => Promise.resolve() ) };
		let restore = null;
		init( root, clipboard, ( fn ) => {
			restore = fn;
		} );
		const button = root.querySelector( '[data-site-pwa-copy]' );
		button.querySelector( 'svg' ).dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) );
		await flush();

		expect( clipboard.writeText ).toHaveBeenCalledWith( 'https://x.test/app/install/?invite=fake-token' );
		expect( button.querySelector( 'span' ).textContent ).toBe( 'Copied' );
		restore();
		expect( button.querySelector( 'span' ).textContent ).toBe( 'Copy' );
	} );

	it( 'selects the link when there is no clipboard or it refuses', async () => {
		const root = page();
		init( root, undefined );
		const field = root.querySelector( '[data-site-pwa-invite-url]' );
		root.querySelector( '[data-site-pwa-copy]' ).click();
		expect( document.activeElement ).toBe( field );
		expect( field.selectionEnd - field.selectionStart ).toBe( field.value.length );

		const other = page();
		init( other, { writeText: () => Promise.reject( new Error( 'denied' ) ) } );
		other.querySelector( '[data-site-pwa-copy]' ).click();
		await flush();
		expect( document.activeElement ).toBe( other.querySelector( '[data-site-pwa-invite-url]' ) );
	} );

	it( 'ignores other clicks and a button without a link', () => {
		const root = page();
		const clipboard = { writeText: vi.fn( () => Promise.resolve() ) };
		init( root, clipboard );
		root.querySelector( '.other' ).click();
		root.querySelector( '[data-site-pwa-invite-url]' ).remove();
		root.querySelector( '[data-site-pwa-copy]' ).click();
		expect( clipboard.writeText ).not.toHaveBeenCalled();
	} );

	it( 'keeps the label when the button has none to change', async () => {
		const root = page();
		root.querySelector( '[data-site-pwa-copy] span' ).remove();
		const clipboard = { writeText: vi.fn( () => Promise.resolve() ) };
		init( root, clipboard );
		root.querySelector( '[data-site-pwa-copy]' ).click();
		await flush();
		expect( clipboard.writeText ).toHaveBeenCalled();
	} );
} );

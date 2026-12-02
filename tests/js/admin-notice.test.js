import { describe, it, expect, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { address, refresh, bind, DELAY } = require( '../../assets/js/admin-notice.js' );

function page() {
	document.body.innerHTML = `
		<form>
			<select name="audience"><option value="all">All</option><option value="role:editor" selected>Editors</option></select>
			<input type="checkbox" name="segments[]" value="ffc_audiences:12" checked>
			<input type="checkbox" name="segments[]" value="ffc_audiences:15">
			<input type="checkbox" name="segments[]" value="ffc_audiences:18" checked>
			<p data-site-pwa-notice-count data-url="https://x.test/wp-json/site-pwa/v1/notices/count" data-nonce="fake-nonce">
				People: <strong data-site-pwa-notice-total>4</strong>
			</p>
		</form>`;
	const form = document.querySelector( 'form' );
	const box = document.querySelector( '[data-site-pwa-notice-count]' );
	return { form, box, total: box.querySelector( 'strong' ) };
}

function env( over ) {
	const p = page();
	return Object.assign( {
		form: p.form,
		box: p.box,
		total: p.total,
		fetch: vi.fn( () => Promise.resolve( { ok: true, json: () => Promise.resolve( { count: 1234 } ) } ) ),
		format: ( n ) => n.toLocaleString( 'en-US' ),
		setTimeout: ( fn, ms ) => setTimeout( fn, ms ),
		clearTimeout: ( t ) => clearTimeout( t ),
	}, over );
}

describe( 'admin-notice.js', () => {
	it( 'asks with the audience and only the ticked groups', () => {
		const { form } = page();
		const url = new URL( address( form, 'https://x.test/wp-json/site-pwa/v1/notices/count' ) );
		expect( url.searchParams.get( 'audience' ) ).toBe( 'role:editor' );
		expect( url.searchParams.getAll( 'segments[]' ) ).toEqual( [ 'ffc_audiences:12', 'ffc_audiences:18' ] );
		expect( address( form, 'https://x.test/?rest_route=/site-pwa/v1/notices/count' ) ).toContain( '/notices/count&audience=' );
	} );

	it( 'shows the number, sending the REST nonce', async () => {
		const e = env();
		expect( await refresh( e ) ).toBe( 1234 );
		expect( e.total.textContent ).toBe( '1,234' );
		expect( e.fetch.mock.calls[ 0 ][ 1 ].headers[ 'X-WP-Nonce' ] ).toBe( 'fake-nonce' );
	} );

	it( 'shows a dash, never a stale number, when the site refuses or fails', async () => {
		let e = env( { fetch: () => Promise.resolve( { ok: false } ) } );
		expect( await refresh( e ) ).toBe( null );
		expect( e.total.textContent ).toBe( '—' );
		e = env( { fetch: () => Promise.reject( new Error( 'offline' ) ) } );
		expect( await refresh( e ) ).toBe( null );
		expect( e.total.textContent ).toBe( '—' );
		e = env( { fetch: () => Promise.resolve( { ok: true, json: () => Promise.resolve( { code: 'x' } ) } ) } );
		expect( await refresh( e ) ).toBe( null );
	} );

	it( 'does nothing without its address or nonce', async () => {
		const e = env();
		e.box.removeAttribute( 'data-nonce' );
		expect( await refresh( e ) ).toBe( null );
		expect( e.fetch ).not.toHaveBeenCalled();
	} );

	it( 'refreshes once after a burst of changes', () => {
		vi.useFakeTimers();
		const e = env();
		bind( e );
		e.form.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		e.form.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		vi.advanceTimersByTime( DELAY );
		expect( e.fetch ).toHaveBeenCalledTimes( 1 );
		vi.useRealTimers();
	} );
} );

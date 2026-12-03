import { describe, it, expect, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { init, follow } = require( '../../assets/js/admin-tabs.js' );

function page( active = 'general' ) {
	document.body.innerHTML = `
		<div data-site-pwa-tabs>
			<nav><ul>
				<li><a href="https://x.test/wp-admin/options-general.php?page=site-pwa&tab=general" data-site-pwa-tab="general" data-site-pwa-form="1" class="${ 'general' === active ? 'is-active' : '' }">General</a></li>
				<li><a href="https://x.test/wp-admin/options-general.php?page=site-pwa&tab=design" data-site-pwa-tab="design" data-site-pwa-form="1" class="${ 'design' === active ? 'is-active' : '' }">Design</a></li>
				<li><a href="https://x.test/wp-admin/options-general.php?page=site-pwa&tab=usage" data-site-pwa-tab="usage" data-site-pwa-form="0" class="${ 'usage' === active ? 'is-active' : '' }">Usage</a></li>
			</ul></nav>
			<form id="site-pwa-settings-form">
				<input type="hidden" name="_wp_http_referer" value="/wp-admin/options-general.php?page=site-pwa">
				<div data-site-pwa-panel="general"></div>
				<div data-site-pwa-panel="design"><input name="name" required></div>
			</form>
			<div data-site-pwa-panel="usage"><a href="#" data-site-pwa-tab-link="design">Open</a><a href="#" data-site-pwa-tab-link="gone">Gone</a></div>
			<div data-site-pwa-save></div>
			<div data-site-pwa-only="usage" hidden></div>
		</div>`;
	return document.querySelector( '[data-site-pwa-tabs]' );
}

const win = () => ( { location: { href: 'https://x.test/wp-admin/options-general.php?page=site-pwa' }, history: { replaceState: vi.fn() } } );
const active = ( root ) => root.querySelector( '[data-site-pwa-panel].is-active' ).getAttribute( 'data-site-pwa-panel' );

describe( 'admin-tabs.js', () => {
	it( 'opens the tab the server chose and switches in place', () => {
		const root = page( 'design' );
		const w = win();
		init( root, w );
		expect( root.classList.contains( 'is-ready' ) ).toBe( true );
		expect( active( root ) ).toBe( 'design' );
		expect( w.history.replaceState ).not.toHaveBeenCalled();

		root.querySelector( '[data-site-pwa-tab="usage"]' ).click();
		expect( active( root ) ).toBe( 'usage' );
		expect( root.querySelector( '[data-site-pwa-tab="usage"]' ).getAttribute( 'aria-current' ) ).toBe( 'page' );
		expect( root.querySelector( '[data-site-pwa-tab="design"]' ).hasAttribute( 'aria-current' ) ).toBe( false );
		expect( root.querySelector( '[data-site-pwa-save]' ).hidden ).toBe( true, 'no Save outside the form' );
		expect( w.history.replaceState ).toHaveBeenCalledWith( null, '', expect.stringContaining( 'tab=usage' ) );
		expect( root.querySelector( 'input[name=_wp_http_referer]' ).value ).toBe( '/wp-admin/options-general.php?page=site-pwa&tab=usage' );
	} );

	it( 'shows what belongs to one tab, and follows a link to a tab', () => {
		const root = page();
		const w = { ...win(), scrollTo: vi.fn() };
		init( root, w );
		const only = root.querySelector( '[data-site-pwa-only]' );
		expect( only.hidden ).toBe( true );
		root.querySelector( '[data-site-pwa-tab="usage"]' ).click();
		expect( only.hidden ).toBe( false );

		root.querySelector( '[data-site-pwa-tab-link="design"]' ).click();
		expect( active( root ) ).toBe( 'design' );
		expect( only.hidden ).toBe( true );
		expect( w.scrollTo ).toHaveBeenCalledWith( 0, 0 );

		const gone = new MouseEvent( 'click', { bubbles: true, cancelable: true } );
		root.querySelector( '[data-site-pwa-tab-link="gone"]' ).dispatchEvent( gone );
		expect( gone.defaultPrevented ).toBe( false );
	} );

	it( 'leaves a modified click to the browser', () => {
		const root = page();
		init( root, win() );
		const look = root.querySelector( '[data-site-pwa-tab="design"]' );
		const event = new MouseEvent( 'click', { bubbles: true, cancelable: true, ctrlKey: true } );
		look.dispatchEvent( event );
		expect( event.defaultPrevented ).toBe( false );
		expect( active( root ) ).toBe( 'general' );
	} );

	it( 'opens the tab of a required field left empty', () => {
		const root = page();
		init( root, win() );
		root.querySelector( 'input[name=name]' ).dispatchEvent( new Event( 'invalid' ) );
		expect( active( root ) ).toBe( 'design' );
		expect( root.querySelector( '[data-site-pwa-save]' ).hidden ).toBe( false );
	} );

	it( 'falls back to the first tab and ignores an unknown one', () => {
		const root = page( 'none' );
		const tabs = init( root, { location: { href: 'https://x.test/' } } );
		expect( active( root ) ).toBe( 'general' );
		tabs.show( 'missing', true );
		expect( active( root ) ).toBe( 'general' );
	} );

	it( 'filters the documentation topics and their tiles together', () => {
		const root = page( 'usage' );
		root.insertAdjacentHTML( 'beforeend', `
			<div class="site-pwa-doc" id="site-pwa-doc-push"><h2>Notifications</h2><p>Push reaches the app.</p></div>
			<div class="site-pwa-doc" id="site-pwa-doc-news"><h2>News</h2><p>Posts and pages.</p></div>
			<input type="search" id="site-pwa-doc-search">
			<ul class="site-pwa-doc-contents"><li><a href="#site-pwa-doc-push">Notifications</a></li><li><a href="#site-pwa-doc-news">News</a></li></ul>
			<p class="site-pwa-doc-search-empty" hidden>None</p>` );
		init( root, win() );
		const search = root.querySelector( '#site-pwa-doc-search' );
		const rows = root.querySelectorAll( '.site-pwa-doc-contents li' );
		const empty = root.querySelector( '.site-pwa-doc-search-empty' );

		search.value = 'PUSH';
		search.dispatchEvent( new Event( 'input' ) );
		expect( root.querySelector( '#site-pwa-doc-news' ).hidden ).toBe( true );
		expect( [ rows[ 0 ].hidden, rows[ 1 ].hidden ] ).toEqual( [ false, true ] );
		expect( empty.hidden ).toBe( true );

		search.value = 'nothing like this';
		search.dispatchEvent( new Event( 'input' ) );
		expect( [ rows[ 0 ].hidden, rows[ 1 ].hidden ] ).toEqual( [ true, true ] );
		expect( empty.hidden ).toBe( false );

		search.value = '  ';
		search.dispatchEvent( new Event( 'input' ) );
		expect( [ rows[ 0 ].hidden, rows[ 1 ].hidden ] ).toEqual( [ false, false ] );
		expect( empty.hidden ).toBe( true );
	} );

	it( 'shows and hides the rows that follow a checkbox (#198)', () => {
		document.body.innerHTML = `
			<div id="r">
				<input type="checkbox" id="lean" checked>
				<p data-site-pwa-shown-by="lean" hidden>dual</p>
				<p data-site-pwa-hidden-by="lean">single</p>
				<p data-site-pwa-hidden-by="gone">kept</p>
			</div>`;
		follow( document.getElementById( 'r' ) );
		const [ dual, single, kept ] = document.querySelectorAll( 'p' );
		expect( [ dual.hidden, single.hidden, kept.hidden ] ).toEqual( [ false, true, false ] );
		const lean = document.getElementById( 'lean' );
		lean.checked = false;
		lean.dispatchEvent( new Event( 'change' ) );
		expect( [ dual.hidden, single.hidden ] ).toEqual( [ true, false ] );
	} );
} );

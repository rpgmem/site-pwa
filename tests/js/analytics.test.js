import { describe, it, expect, beforeEach } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { start, consent, location, permalink, configured } = require( '../../assets/js/analytics.js' );

function fakeWindow( href, standalone = false ) {
	return {
		location: { href },
		navigator: { standalone },
		matchMedia: () => ( { matches: false } ),
	};
}

function calls( win ) {
	return win.dataLayer.map( ( args ) => Array.from( args ) );
}

describe( 'analytics.js (#216)', () => {
	beforeEach( () => {
		document.head.innerHTML = '';
	} );

	it( 'grants analytics and never advertising', () => {
		expect( consent() ).toEqual( { analytics_storage: 'granted', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied' } );
	} );

	it( 'keeps the app path and a numeric p, and drops every other argument', () => {
		expect( location( { href: 'https://site.test/app/news/?pg=2&utm_source=x' } ) ).toBe( 'https://site.test/app/news/' );
		expect( location( { href: 'https://site.test/app/?p=42&email=a@b.test' } ) ).toBe( 'https://site.test/app/?p=42' );
		expect( location( { href: 'https://site.test/app/?p=abc' } ) ).toBe( 'https://site.test/app/' );
	} );

	it( 'takes a permalink only on this site', () => {
		const loc = { href: 'https://site.test/app/?p=7' };
		expect( permalink( 'https://site.test/a-post/', loc ) ).toBe( 'https://site.test/a-post/' );
		expect( permalink( 'https://elsewhere.test/a-post/', loc ) ).toBe( '' );
		expect( permalink( null, loc ) ).toBe( '' );
		expect( permalink( 'http://[bad', loc ) ).toBe( '' );
	} );

	it( 'sets the consent before config, names the surface, then asks for gtag.js', () => {
		const win = fakeWindow( 'https://site.test/app/?p=7&token=secret', true );
		expect( start( { win, doc: document, id: 'G-ABC123', location: 'https://site.test/a-post/' } ) ).toBe( true );

		const sent = calls( win );
		expect( sent[ 0 ] ).toEqual( [ 'consent', 'default', consent() ] );
		expect( sent[ 1 ][ 0 ] ).toBe( 'js' );
		expect( sent[ 2 ] ).toEqual( [ 'config', 'G-ABC123', { page_location: 'https://site.test/a-post/', surface: 'app', app_display_mode: 'standalone' } ] );

		const script = document.head.querySelector( 'script' );
		expect( script.src ).toBe( 'https://www.googletagmanager.com/gtag/js?id=G-ABC123' );
		expect( script.async ).toBe( true );
	} );

	it( 'falls back to the app path and says browser outside the installed app', () => {
		const win = fakeWindow( 'https://site.test/app/news/' );
		start( { win, doc: document, id: 'G-ABC123', location: null } );
		expect( calls( win )[ 2 ][ 2 ] ).toEqual( { page_location: 'https://site.test/app/news/', surface: 'app', app_display_mode: 'browser' } );
	} );

	it( 'does not configure twice or load gtag.js a second time', () => {
		const win = fakeWindow( 'https://site.test/app/' );
		win.dataLayer = [ [ 'config', 'G-ABC123' ] ];
		expect( configured( win.dataLayer, 'G-ABC123' ) ).toBe( true );
		expect( start( { win, doc: document, id: 'G-ABC123' } ) ).toBe( false );
		expect( win.dataLayer ).toHaveLength( 1 );

		document.head.innerHTML = '<script src="https://www.googletagmanager.com/gtag/js?id=G-OTHER1"></script>';
		const other = fakeWindow( 'https://site.test/app/' );
		expect( start( { win: other, doc: document, id: 'G-ABC123' } ) ).toBe( true );
		expect( document.head.querySelectorAll( 'script' ) ).toHaveLength( 1 );
	} );

	it( 'does nothing without an ID in GA4 shape', () => {
		const win = fakeWindow( 'https://site.test/app/' );
		expect( start( { win, doc: document, id: 'UA-1-1' } ) ).toBe( false );
		expect( start( { win, doc: document, id: null } ) ).toBe( false );
		expect( win.dataLayer ).toBeUndefined();
		expect( document.head.querySelector( 'script' ) ).toBeNull();
	} );
} );

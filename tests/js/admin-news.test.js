import { describe, it, expect, beforeEach } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { init } = require( '../../assets/js/admin-news.js' );

function row( id, name ) {
	return `<li data-site-pwa-news-item>
		<label><input type="checkbox" name="site_pwa_settings[news_categories][]" value="${ id }" checked> ${ name }</label>
		<button type="button" data-site-pwa-news-move="up" hidden>up</button>
		<button type="button" data-site-pwa-news-move="down" hidden>down</button>
	</li>`;
}

function order() {
	return [ ...document.querySelectorAll( 'input[type="checkbox"]' ) ].map( ( input ) => input.value );
}

function button( id, direction ) {
	return document.querySelector( `input[value="${ id }"]` ).closest( 'li' ).querySelector( `[data-site-pwa-news-move="${ direction }"]` );
}

describe( 'admin-news.js', () => {
	beforeEach( () => {
		document.body.innerHTML = `<ul data-site-pwa-news-order>${ row( 1, 'Notices' ) }${ row( 2, 'Events' ) }${ row( 3, 'Training' ) }</ul>`;
		init( document.querySelector( '[data-site-pwa-news-order]' ) );
	} );

	it( 'shows the buttons and disables the moves off either end', () => {
		expect( button( 1, 'up' ).hidden ).toBe( false );
		expect( button( 1, 'up' ).disabled ).toBe( true );
		expect( button( 1, 'down' ).disabled ).toBe( false );
		expect( button( 3, 'down' ).disabled ).toBe( true );
	} );

	it( 'moves a category up and down, which is the order the form posts', () => {
		button( 3, 'up' ).click();
		expect( order() ).toEqual( [ '1', '3', '2' ] );

		button( 1, 'down' ).click();
		expect( order() ).toEqual( [ '3', '1', '2' ] );
		expect( button( 3, 'up' ).disabled ).toBe( true );
		expect( button( 2, 'down' ).disabled ).toBe( true );
	} );

	it( 'keeps the keyboard on the row that moved, and on its other button at an end', () => {
		button( 2, 'up' ).click();
		expect( document.activeElement ).toBe( button( 2, 'down' ) );

		button( 2, 'down' ).click();
		expect( document.activeElement ).toBe( button( 2, 'down' ) );
	} );

	it( 'ignores a disabled move', () => {
		button( 1, 'up' ).click();
		expect( order() ).toEqual( [ '1', '2', '3' ] );
	} );
} );

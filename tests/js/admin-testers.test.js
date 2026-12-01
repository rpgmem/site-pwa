import { describe, it, expect, beforeEach, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { init } = require( '../../assets/js/admin-testers.js' );

function page( mode ) {
	document.body.innerHTML = `
		<input type="radio" name="s[access]" value="off" data-site-pwa-access ${ 'off' === mode ? 'checked' : '' }>
		<input type="radio" name="s[access]" value="testers" data-site-pwa-access ${ 'testers' === mode ? 'checked' : '' }>
		<input type="radio" name="s[access]" value="everyone" data-site-pwa-access ${ 'everyone' === mode ? 'checked' : '' }>
		<table><tr data-site-pwa-testers-row><td>
			<div data-site-pwa-testers data-rest="https://x.test/wp-json/wp/v2/users" data-nonce="fake-nonce" data-field="s[testers]" data-remove-label="Remove %s">
				<template data-site-pwa-close-icon><svg class="site-pwa-icon"></svg></template>
				<input type="search" data-site-pwa-testers-search>
				<ul data-site-pwa-testers-results></ul>
				<ul data-site-pwa-testers-list>
					<li data-site-pwa-tester="7"><input type="hidden" name="s[testers][]" value="7"><button type="button" data-site-pwa-tester-remove>x</button></li>
				</ul>
			</div>
		</td></tr></table>
		<section data-site-pwa-testers-row></section>`;
	return document.querySelector( '[data-site-pwa-testers]' );
}

function users( list ) {
	return vi.fn( () => Promise.resolve( { ok: true, json: () => Promise.resolve( list ) } ) );
}

const now = ( fn ) => fn();
const posted = () => [ ...document.querySelectorAll( 'input[name="s[testers][]"]' ) ].map( ( i ) => i.value );

describe( 'admin-testers.js', () => {
	beforeEach( () => {
		document.body.innerHTML = '';
	} );

	it( 'shows the tester list only while "Testers only" is chosen', () => {
		init( page( 'everyone' ), users( [] ), now );
		const block = document.querySelector( '[data-site-pwa-testers-row]' );
		const invites = document.querySelector( 'section[data-site-pwa-testers-row]' );
		expect( block.hidden ).toBe( true );
		expect( invites.hidden ).toBe( true );

		const testers = document.querySelector( 'input[value="testers"]' );
		testers.checked = true;
		testers.dispatchEvent( new Event( 'change' ) );
		expect( block.hidden ).toBe( false );
		expect( invites.hidden ).toBe( false, 'the invite links follow the tester list' );
	} );

	it( 'searches users with the REST nonce and adds the picked one as a posted field', async () => {
		const fetch = users( [ { id: 9, name: 'Bruno Lima', email: 'bruno@example.org' }, { id: 7, name: 'Already Here', email: '' } ] );
		const root = page( 'testers' );
		const picker = init( root, fetch, now );
		const search = root.querySelector( '[data-site-pwa-testers-search]' );
		search.value = 'br';
		search.dispatchEvent( new Event( 'input' ) );
		await picker.ask( 'br' );

		expect( fetch.mock.calls[ 0 ][ 0 ] ).toBe( 'https://x.test/wp-json/wp/v2/users?context=edit&per_page=10&search=br' );
		expect( fetch.mock.calls[ 0 ][ 1 ].headers[ 'X-WP-Nonce' ] ).toBe( 'fake-nonce' );
		const offered = [ ...root.querySelectorAll( '[data-site-pwa-testers-results] button' ) ].map( ( b ) => b.textContent );
		expect( offered ).toEqual( [ 'Bruno Lima — bruno@example.org' ] );

		root.querySelector( '[data-site-pwa-testers-results] button' ).click();
		expect( posted() ).toEqual( [ '7', '9' ] );
		const remove = root.querySelector( '[data-site-pwa-tester="9"] [data-site-pwa-tester-remove]' );
		expect( remove.getAttribute( 'aria-label' ) ).toBe( 'Remove Bruno Lima' );
		expect( remove.querySelector( 'svg' ) ).not.toBeNull();
		expect( root.querySelector( '[data-site-pwa-testers-results]' ).children ).toHaveLength( 0 );
	} );

	it( 'removes a tester from what the form posts', () => {
		const root = page( 'testers' );
		init( root, users( [] ), now );
		root.querySelector( '[data-site-pwa-tester-remove]' ).click();
		expect( posted() ).toEqual( [] );
	} );

	it( 'asks nothing under two letters and ignores a failed or stale answer', async () => {
		const fetch = users( [] );
		const root = page( 'testers' );
		const picker = init( root, fetch, now );
		const search = root.querySelector( '[data-site-pwa-testers-search]' );
		search.value = 'b';
		search.dispatchEvent( new Event( 'input' ) );
		expect( fetch ).not.toHaveBeenCalled();

		const failing = vi.fn( () => Promise.resolve( { ok: false } ) );
		const broken = init( page( 'testers' ), failing, now );
		await broken.ask( 'zz' );
		expect( document.querySelector( '[data-site-pwa-testers-results]' ).children ).toHaveLength( 0 );

		const slow = users( [ { id: 3, name: 'Late', email: '' } ] );
		const second = init( page( 'testers' ), slow, now );
		const first = second.ask( 'la' );
		await second.ask( 'lat' );
		await first;
		expect( document.querySelectorAll( '[data-site-pwa-testers-results] li' ) ).toHaveLength( 1 );
		expect( picker ).toBeDefined();
	} );
} );

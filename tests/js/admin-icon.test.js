import { describe, it, expect, beforeEach, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { init, mask } = require( '../../assets/js/admin-icon.js' );

function fakeFrame( picked ) {
	const handlers = {};
	const media = {
		open: vi.fn( () => handlers.select && handlers.select() ),
		on: ( name, fn ) => {
			handlers[ name ] = fn;
		},
		state: () => ( { get: () => ( { first: () => ( { toJSON: () => picked } ) } ) } ),
	};
	return { media, frame: vi.fn( () => media ) };
}

describe( 'admin-icon.js', () => {
	beforeEach( () => {
		document.body.innerHTML = `
			<input type="radio" name="site_pwa_settings[icon_source]" value="site" checked>
			<input type="radio" name="site_pwa_settings[icon_source]" value="custom">
			<div data-site-pwa-icon>
				<input type="hidden" value="0" data-site-pwa-icon-id>
				<img alt="" hidden data-site-pwa-icon-preview>
				<button type="button" data-site-pwa-icon-choose>Choose</button>
			</div>`;
	} );

	it( 'fills the field, shows the thumbnail and selects the custom icon', () => {
		const { frame } = fakeFrame( { id: 42, url: 'https://x.test/full.png', sizes: { thumbnail: { url: 'https://x.test/thumb.png' } } } );
		init( document.querySelector( '[data-site-pwa-icon]' ), frame, { title: 'T', button: 'B' } );
		document.querySelector( '[data-site-pwa-icon-choose]' ).click();

		expect( frame ).toHaveBeenCalledWith( expect.objectContaining( { title: 'T', library: { type: 'image/png' }, multiple: false } ) );
		expect( document.querySelector( '[data-site-pwa-icon-id]' ).value ).toBe( '42' );
		const preview = document.querySelector( '[data-site-pwa-icon-preview]' );
		expect( preview.src ).toBe( 'https://x.test/thumb.png' );
		expect( preview.hidden ).toBe( false );
		expect( document.querySelector( 'input[value="custom"]' ).checked ).toBe( true );
	} );

	it( 'opens one frame however often the button is pressed, and uses the full image without a thumbnail', () => {
		const { frame } = fakeFrame( { id: 7, url: 'https://x.test/full.png' } );
		init( document.querySelector( '[data-site-pwa-icon]' ), frame, {} );
		const button = document.querySelector( '[data-site-pwa-icon-choose]' );
		button.click();
		button.click();
		expect( frame ).toHaveBeenCalledOnce();
		expect( document.querySelector( '[data-site-pwa-icon-preview]' ).src ).toBe( 'https://x.test/full.png' );
	} );

	it( 'does nothing on a picker missing its parts', () => {
		document.body.innerHTML = '<div data-site-pwa-icon></div>';
		const { frame } = fakeFrame( {} );
		init( document.querySelector( '[data-site-pwa-icon]' ), frame, {} );
		expect( frame ).not.toHaveBeenCalled();
	} );

	describe( 'the safe-margin preview (#154)', () => {
		beforeEach( () => {
			document.body.insertAdjacentHTML( 'beforeend', '<div data-site-pwa-icon-mask data-site="https://x.test/site.png" data-custom="" hidden><img alt=""></div>' );
		} );

		it( 'shows the chosen source\'s picture and hides itself without one', () => {
			const box = document.querySelector( '[data-site-pwa-icon-mask]' );
			mask( document );
			expect( box.hidden ).toBe( false );
			expect( box.querySelector( 'img' ).src ).toBe( 'https://x.test/site.png' );

			document.querySelector( 'input[value="custom"]' ).checked = true;
			mask( document );
			expect( box.hidden ).toBe( true );
		} );

		it( 'follows a custom icon picked in the Media Library', () => {
			const { frame } = fakeFrame( { id: 42, url: 'https://x.test/full.png', sizes: { medium: { url: 'https://x.test/medium.png' } } } );
			init( document.querySelector( '[data-site-pwa-icon]' ), frame, {} );
			document.querySelector( '[data-site-pwa-icon-choose]' ).click();
			const box = document.querySelector( '[data-site-pwa-icon-mask]' );
			expect( box.getAttribute( 'data-custom' ) ).toBe( 'https://x.test/medium.png' );
			expect( box.hidden ).toBe( false );
			expect( box.querySelector( 'img' ).src ).toBe( 'https://x.test/medium.png' );
		} );

		it( 'is hidden for the plugin\'s icon and does nothing without the box', () => {
			document.body.insertAdjacentHTML( 'beforeend', '<input type="radio" name="site_pwa_settings[icon_source]" value="default">' );
			document.querySelector( 'input[value="default"]' ).checked = true;
			mask( document );
			expect( document.querySelector( '[data-site-pwa-icon-mask]' ).hidden ).toBe( true );
			document.querySelector( '[data-site-pwa-icon-mask]' ).remove();
			expect( () => mask( document ) ).not.toThrow();
		} );
	} );

	describe( 'the preview follows the options (#200)', () => {
		beforeEach( () => {
			document.body.insertAdjacentHTML( 'beforeend', `
				<div data-site-pwa-icon-mask data-mode="legacy" data-site="https://x.test/site.png" data-custom=""><img alt=""></div>
				<input type="checkbox" id="site-pwa-icon-maskable">
				<input type="checkbox" id="site-pwa-icon-ground-on">
				<input type="color" id="site-pwa-icon-ground" value="#112233">
				<input type="range" id="site-pwa-icon-scale" value="70">
				<output data-site-pwa-icon-scale-value></output>` );
		} );
		const box = () => document.querySelector( '[data-site-pwa-icon-mask]' );

		it( 'draws the white circle while the icon is neither maskable nor on a background', () => {
			mask( document );
			expect( box().getAttribute( 'data-mode' ) ).toBe( 'legacy' );
		} );

		it( 'crops a maskable icon', () => {
			document.getElementById( 'site-pwa-icon-maskable' ).checked = true;
			mask( document );
			expect( box().getAttribute( 'data-mode' ) ).toBe( 'crop' );
		} );

		it( 'draws on the background colour at the size chosen, over the safe margin', () => {
			document.getElementById( 'site-pwa-icon-maskable' ).checked = true;
			document.getElementById( 'site-pwa-icon-ground-on' ).checked = true;
			mask( document );
			expect( box().getAttribute( 'data-mode' ) ).toBe( 'ground' );
			expect( box().style.getPropertyValue( '--site-pwa-icon-ground' ) ).toBe( '#112233' );
			expect( box().style.getPropertyValue( '--site-pwa-icon-scale' ) ).toBe( '70' );
			expect( document.querySelector( '[data-site-pwa-icon-scale-value]' ).textContent ).toBe( '70%' );
		} );

		it( 'ignores a background the site cannot draw, and a colour that is not #rrggbb', () => {
			const on = document.getElementById( 'site-pwa-icon-ground-on' );
			on.checked = true;
			on.disabled = true;
			document.getElementById( 'site-pwa-icon-ground' ).type = 'text';
			document.getElementById( 'site-pwa-icon-ground' ).value = 'red;x';
			document.getElementById( 'site-pwa-icon-scale' ).type = 'text';
			document.getElementById( 'site-pwa-icon-scale' ).value = 'nope';
			mask( document );
			expect( box().getAttribute( 'data-mode' ) ).toBe( 'legacy' );
			expect( box().style.getPropertyValue( '--site-pwa-icon-ground' ) ).toBe( '' );
			expect( box().style.getPropertyValue( '--site-pwa-icon-scale' ) ).toBe( '60' );
		} );
	} );
} );

import { describe, it, expect, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { groups, subtree, enhance } = require( '../../assets/js/admin-transfer.js' );

function page() {
	document.body.innerHTML = `
		<form>
			<fieldset data-site-pwa-transfer>
				<legend>Audiences</legend>
				<label><input type="checkbox" name="segments[]" value="a:1" data-key="1" data-name="Teachers" data-parent="" data-depth="0" data-color="#d97706" data-count="23"> Teachers</label>
				<label><input type="checkbox" name="segments[]" value="a:2" data-key="2" data-name="Primary" data-parent="1" data-depth="1" data-color="#2563eb" data-count="6"> Primary</label>
				<label><input type="checkbox" name="segments[]" value="a:3" data-key="3" data-name="Night &lt;b&gt;shift&lt;/b&gt;" data-parent="2" data-depth="2" data-color="javascript:x"> Night</label>
				<label><input type="checkbox" name="segments[]" value="a:4" data-key="4" data-name="Interns" data-parent="" data-depth="0"> Interns</label>
			</fieldset>
			<template data-site-pwa-transfer-template>
				<div class="site-pwa-transfer">
					<div data-transfer-available><input type="search" class="site-pwa-transfer-search"><ul class="site-pwa-transfer-items"></ul></div>
					<div><button type="button" data-transfer-add></button><button type="button" data-transfer-add-all></button><button type="button" data-transfer-remove></button><button type="button" data-transfer-remove-all></button><button type="button" data-transfer-up hidden></button><button type="button" data-transfer-down hidden></button></div>
					<div data-transfer-selected><ul class="site-pwa-transfer-items"></ul></div>
				</div>
			</template>
		</form>`;
	const form = document.querySelector( 'form' );
	const fieldset = form.querySelector( 'fieldset' );
	const template = form.querySelector( 'template' );
	return { form, fieldset, template };
}

const keys = ( list ) => Array.from( list.children ).map( ( item ) => item.getAttribute( 'data-key' ) );
const checked = ( form ) => Array.from( form.querySelectorAll( 'input[name="segments[]"]:checked' ) ).map( ( box ) => box.value );

describe( 'admin-transfer.js', () => {
	it( 'reads the groups, refusing a colour that is not #rrggbb', () => {
		const { fieldset } = page();
		const all = groups( fieldset );
		expect( all.map( ( g ) => g.key ) ).toEqual( [ '1', '2', '3', '4' ] );
		expect( all[ 0 ] ).toMatchObject( { name: 'Teachers', depth: 0, color: '#d97706', count: 23 } );
		expect( all[ 2 ].color ).toBe( '' );
		expect( all[ 3 ].count ).toBe( null );
	} );

	it( 'takes a group with every group under it', () => {
		const { fieldset } = page();
		const all = groups( fieldset );
		expect( subtree( all, '1' ) ).toEqual( [ '1', '2', '3' ] );
		expect( subtree( all, '2' ) ).toEqual( [ '2', '3' ] );
		expect( subtree( all, '4' ) ).toEqual( [ '4' ] );
	} );

	it( 'draws the picker once, with the name as text, the depth, the dot and the count', () => {
		const { fieldset, template } = page();
		expect( enhance( fieldset, template ) ).not.toBe( null );
		expect( enhance( fieldset, template ) ).toBe( null );
		expect( fieldset.classList.contains( 'is-enhanced' ) ).toBe( true );
		const available = fieldset.querySelector( '[data-transfer-available] ul' );
		expect( keys( available ) ).toEqual( [ '1', '2', '3', '4' ] );
		const night = available.children[ 2 ];
		expect( night.querySelector( '.site-pwa-transfer-label' ).textContent ).toBe( '— — Night <b>shift</b>' );
		expect( night.querySelector( 'b' ) ).toBe( null );
		expect( night.style.getPropertyValue( '--site-pwa-transfer-depth' ) ).toBe( '2' );
		expect( night.querySelector( '.site-pwa-transfer-dot' ).style.getPropertyValue( '--site-pwa-transfer-color' ) ).toBe( '' );
		expect( available.children[ 0 ].querySelector( '.site-pwa-transfer-dot' ).style.getPropertyValue( '--site-pwa-transfer-color' ) ).toBe( '#d97706' );
		expect( available.children[ 0 ].querySelector( '.site-pwa-transfer-count' ).textContent ).toBe( '(23)' );
		expect( available.children[ 3 ].querySelector( '.site-pwa-transfer-count' ) ).toBe( null );
	} );

	it( 'ticks a parent with its subtree, and tells the form once', () => {
		const { form, fieldset, template } = page();
		const onChange = vi.fn();
		form.addEventListener( 'change', onChange );
		enhance( fieldset, template );
		const available = fieldset.querySelector( '[data-transfer-available] ul' );
		available.children[ 0 ].click();
		expect( available.children[ 0 ].getAttribute( 'aria-selected' ) ).toBe( 'true' );
		fieldset.querySelector( '[data-transfer-add]' ).click();
		expect( checked( form ) ).toEqual( [ 'a:1', 'a:2', 'a:3' ] );
		expect( onChange ).toHaveBeenCalledTimes( 1 );
		expect( keys( fieldset.querySelector( '[data-transfer-selected] ul' ) ) ).toEqual( [ '1', '2', '3' ] );
		expect( keys( available ) ).toEqual( [ '4' ] );
	} );

	it( 'removes a child alone, and a parent with its subtree', () => {
		const { form, fieldset, template } = page();
		const picker = enhance( fieldset, template );
		picker.move( [ '1' ], true );
		const selected = fieldset.querySelector( '[data-transfer-selected] ul' );
		selected.dispatchEvent( new Event( 'dblclick', { bubbles: true } ) );
		selected.children[ 2 ].dispatchEvent( new MouseEvent( 'dblclick', { bubbles: true } ) );
		expect( checked( form ) ).toEqual( [ 'a:1', 'a:2' ] );
		selected.children[ 0 ].click();
		fieldset.querySelector( '[data-transfer-remove]' ).click();
		expect( checked( form ) ).toEqual( [] );
	} );

	it( 'adds what the filter shows, and removes everything', () => {
		const { form, fieldset, template } = page();
		const onChange = vi.fn();
		form.addEventListener( 'change', onChange );
		enhance( fieldset, template );
		const search = fieldset.querySelector( '.site-pwa-transfer-search' );
		search.value = 'INT';
		search.dispatchEvent( new Event( 'input' ) );
		search.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		expect( onChange ).not.toHaveBeenCalled();
		expect( keys( fieldset.querySelector( '[data-transfer-available] ul' ) ) ).toEqual( [ '4' ] );
		fieldset.querySelector( '[data-transfer-add-all]' ).click();
		expect( checked( form ) ).toEqual( [ 'a:4' ] );
		fieldset.querySelector( '[data-transfer-remove-all]' ).click();
		expect( checked( form ) ).toEqual( [] );
		fieldset.querySelector( '[data-transfer-remove-all]' ).click();
		expect( onChange ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'answers the keyboard: Space marks, Enter moves', () => {
		const { form, fieldset, template } = page();
		enhance( fieldset, template );
		const available = fieldset.querySelector( '[data-transfer-available] ul' );
		const interns = available.children[ 3 ];
		interns.dispatchEvent( new KeyboardEvent( 'keydown', { key: ' ', bubbles: true } ) );
		expect( interns.getAttribute( 'aria-selected' ) ).toBe( 'true' );
		interns.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Enter', bubbles: true } ) );
		expect( checked( form ) ).toEqual( [ 'a:4' ] );
		available.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Enter', bubbles: true } ) );
		expect( checked( form ) ).toEqual( [ 'a:4' ] );
	} );

	it( 'leaves a fieldset with no groups, or no template, as it is', () => {
		const { fieldset } = page();
		expect( enhance( fieldset, null ) ).toBe( null );
		fieldset.querySelectorAll( 'label' ).forEach( ( label ) => label.remove() );
		expect( enhance( fieldset, document.querySelector( 'template' ) ) ).toBe( null );
		expect( fieldset.classList.contains( 'is-enhanced' ) ).toBe( false );
	} );

	it( 'keeps the up and down moves hidden where nothing is ordered', () => {
		const { fieldset, template } = page();
		enhance( fieldset, template );
		expect( fieldset.querySelector( '[data-transfer-up]' ).hidden ).toBe( true );
		expect( fieldset.querySelector( '[data-transfer-down]' ).hidden ).toBe( true );
	} );

	describe( 'an ordered source (#176)', () => {
		function news() {
			const { form, template } = page();
			const fieldset = document.createElement( 'fieldset' );
			fieldset.setAttribute( 'data-site-pwa-transfer', '' );
			fieldset.setAttribute( 'data-site-pwa-transfer-ordered', '' );
			fieldset.innerHTML = [ [ 7, 'Events', true ], [ 5, 'Notices', true ], [ 9, 'Training', false ], [ 3, 'Archive', false ] ]
				.map( ( [ id, name, on ] ) => `<label><input type="checkbox" name="cats[]" value="${ id }" data-key="${ id }" data-name="${ name }"${ on ? ' checked' : '' }> ${ name }</label>` )
				.join( '' );
			form.appendChild( fieldset );
			return { form, fieldset, picker: enhance( fieldset, template ) };
		}
		const posted = ( form ) => Array.from( form.querySelectorAll( 'input[name="cats[]"]:checked' ) ).map( ( box ) => box.value );
		const selectedOf = ( fieldset ) => fieldset.querySelector( '[data-transfer-selected] ul' );

		it( 'lists Selected in the order the boxes post, with no colour dots', () => {
			const { form, fieldset } = news();
			expect( keys( selectedOf( fieldset ) ) ).toEqual( [ '7', '5' ] );
			expect( posted( form ) ).toEqual( [ '7', '5' ] );
			expect( fieldset.querySelector( '.site-pwa-transfer-dot' ) ).toBe( null );
			expect( fieldset.querySelector( '[data-transfer-up]' ).hidden ).toBe( false );
		} );

		it( 'adds a category at the end, whatever its place in the page', () => {
			const { form, fieldset, picker } = news();
			picker.move( [ '3' ], true );
			picker.move( [ '9' ], true );
			expect( posted( form ) ).toEqual( [ '7', '5', '3', '9' ] );
			expect( keys( selectedOf( fieldset ) ) ).toEqual( [ '7', '5', '3', '9' ] );
		} );

		it( 'moves the highlighted categories up and down, and keeps them highlighted', () => {
			const { form, fieldset } = news();
			const selected = selectedOf( fieldset );
			selected.children[ 1 ].click();
			fieldset.querySelector( '[data-transfer-up]' ).click();
			expect( posted( form ) ).toEqual( [ '5', '7' ] );
			expect( selected.children[ 0 ].getAttribute( 'aria-selected' ) ).toBe( 'true' );
			fieldset.querySelector( '[data-transfer-up]' ).click();
			expect( posted( form ) ).toEqual( [ '5', '7' ] );
			fieldset.querySelector( '[data-transfer-down]' ).click();
			fieldset.querySelector( '[data-transfer-down]' ).click();
			expect( posted( form ) ).toEqual( [ '7', '5' ] );
		} );

		it( 'moves two neighbours together without swapping them', () => {
			const { form, fieldset, picker } = news();
			picker.move( [ '9' ], true );
			picker.shift( [ '5', '9' ], -1 );
			expect( posted( form ) ).toEqual( [ '5', '9', '7' ] );
			picker.shift( [ '5', '9' ], 1 );
			expect( posted( form ) ).toEqual( [ '7', '5', '9' ] );
		} );

		it( 'moves with Alt and an arrow key in Selected, keeping the focus', () => {
			const { form, fieldset } = news();
			const selected = selectedOf( fieldset );
			selected.children[ 0 ].dispatchEvent( new KeyboardEvent( 'keydown', { key: 'ArrowDown', altKey: true, bubbles: true } ) );
			expect( posted( form ) ).toEqual( [ '5', '7' ] );
			expect( document.activeElement.getAttribute( 'data-key' ) ).toBe( '7' );
			const available = fieldset.querySelector( '[data-transfer-available] ul' );
			available.children[ 0 ].dispatchEvent( new KeyboardEvent( 'keydown', { key: 'ArrowUp', altKey: true, bubbles: true } ) );
			expect( posted( form ) ).toEqual( [ '5', '7' ] );
		} );

		it( 'removes a category and keeps the order of the rest', () => {
			const { form, picker } = news();
			picker.move( [ '9' ], true );
			picker.move( [ '5' ], false );
			expect( posted( form ) ).toEqual( [ '7', '9' ] );
		} );
	} );

	describe( 'Other plugins (#198)', () => {
		function plugins( { hidden = false } = {} ) {
			document.body.innerHTML = `
				<form>
					<fieldset data-site-pwa-transfer data-label-available="Not loaded" data-label-selected="Loaded" data-extra-label="Hide content">
						<label><input type="checkbox" checked disabled data-pinned data-key="ffc/ffc.php" data-name="Certificates" data-note="Adds screens"> Certificates</label>
						<label><input type="checkbox" name="app[]" value="aios/aios.php" data-key="aios/aios.php" data-name="Security" data-extra="mute-a" checked> Security</label>
						<label><input type="checkbox" name="app[]" value="el/el.php" data-key="el/el.php" data-name="Builder" data-extra="mute-b"> Builder</label>
					</fieldset>
					<input type="checkbox" id="mute-a" name="mute[]" value="aios/aios.php"${ hidden ? ' checked' : '' }>
					<input type="checkbox" id="mute-b" name="mute[]" value="el/el.php">
					<template data-site-pwa-transfer-template>
						<div class="site-pwa-transfer">
							<div data-transfer-available><div class="site-pwa-transfer-head">Available</div><input type="search" class="site-pwa-transfer-search"><ul class="site-pwa-transfer-items"></ul></div>
							<div><button type="button" data-transfer-add></button><button type="button" data-transfer-add-all></button><button type="button" data-transfer-remove></button><button type="button" data-transfer-remove-all></button></div>
							<div data-transfer-selected><div class="site-pwa-transfer-head">Selected</div><ul class="site-pwa-transfer-items"></ul></div>
							<span hidden data-transfer-lock><svg class="lock"></svg></span>
							<span hidden data-transfer-eye><svg class="eye"></svg></span>
						</div>
					</template>
				</form>`;
			const form = document.querySelector( 'form' );
			const fieldset = form.querySelector( 'fieldset' );
			const picker = enhance( fieldset, form.querySelector( 'template' ) );
			return { form, fieldset, picker };
		}
		const values = ( form, name ) => Array.from( form.querySelectorAll( `input[name="${ name }[]"]:checked` ) ).map( ( box ) => box.value );
		const sel = ( fieldset ) => fieldset.querySelector( '[data-transfer-selected] ul' );
		const avail = ( fieldset ) => fieldset.querySelector( '[data-transfer-available] ul' );

		it( 'names the columns from the fieldset', () => {
			const { fieldset } = plugins();
			const heads = Array.from( fieldset.querySelectorAll( '.site-pwa-transfer-head' ) ).map( ( h ) => h.textContent );
			expect( heads ).toEqual( [ 'Not loaded', 'Loaded' ] );
			expect( avail( fieldset ).getAttribute( 'aria-label' ) ).toBe( 'Not loaded' );
			expect( sel( fieldset ).getAttribute( 'aria-label' ) ).toBe( 'Loaded' );
		} );

		it( 'pins a plugin that adds screens, with its lock and note, and never moves it', () => {
			const { fieldset, picker } = plugins();
			const pinned = sel( fieldset ).children[ 0 ];
			expect( pinned.classList.contains( 'is-pinned' ) ).toBe( true );
			expect( pinned.getAttribute( 'aria-disabled' ) ).toBe( 'true' );
			expect( pinned.querySelector( 'svg.lock' ) ).not.toBe( null );
			expect( pinned.querySelector( '.site-pwa-transfer-note' ).textContent ).toBe( 'Adds screens' );
			expect( pinned.querySelector( '.site-pwa-transfer-extra' ) ).toBe( null );
			pinned.click();
			expect( pinned.getAttribute( 'aria-selected' ) ).toBe( 'false' );
			pinned.dispatchEvent( new MouseEvent( 'dblclick', { bubbles: true } ) );
			pinned.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Enter', bubbles: true } ) );
			fieldset.querySelector( '[data-transfer-remove-all]' ).click();
			picker.move( [ 'ffc/ffc.php' ], false );
			expect( keys( sel( fieldset ) ) ).toEqual( [ 'ffc/ffc.php' ] );
		} );

		it( 'draws the hide switch on a loaded row only, and it ticks the hide box', () => {
			const { form, fieldset } = plugins();
			const onChange = vi.fn();
			form.addEventListener( 'change', onChange );
			const row = sel( fieldset ).children[ 1 ];
			expect( avail( fieldset ).querySelector( '.site-pwa-transfer-extra' ) ).toBe( null );
			const extra = row.querySelector( '.site-pwa-transfer-extra' );
			expect( extra.textContent ).toBe( 'Hide content' );
			expect( extra.querySelector( 'svg.eye' ) ).not.toBe( null );
			const mirror = extra.querySelector( 'input' );
			expect( mirror.name ).toBe( '' );
			mirror.click();
			expect( values( form, 'mute' ) ).toEqual( [ 'aios/aios.php' ] );
			expect( onChange ).toHaveBeenCalledTimes( 1 );
			expect( row.getAttribute( 'aria-selected' ) ).toBe( 'false' );
			mirror.dispatchEvent( new KeyboardEvent( 'keydown', { key: ' ', bubbles: true } ) );
			mirror.dispatchEvent( new MouseEvent( 'dblclick', { bubbles: true } ) );
			expect( values( form, 'app' ) ).toEqual( [ 'aios/aios.php' ] );
		} );

		it( 'unticks the hide box when its plugin stops loading', () => {
			const { form, fieldset } = plugins( { hidden: true } );
			expect( sel( fieldset ).children[ 1 ].querySelector( '.site-pwa-transfer-extra input' ).checked ).toBe( true );
			fieldset.querySelector( '[data-transfer-remove-all]' ).click();
			expect( values( form, 'app' ) ).toEqual( [] );
			expect( values( form, 'mute' ) ).toEqual( [] );
			fieldset.querySelector( '[data-transfer-add-all]' ).click();
			expect( values( form, 'app' ) ).toEqual( [ 'aios/aios.php', 'el/el.php' ] );
			expect( values( form, 'mute' ) ).toEqual( [] );
		} );
	} );
} );

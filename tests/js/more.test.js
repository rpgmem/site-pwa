import { describe, it, expect, beforeEach, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { init, read, size, applySize, initSize, initReadAloud, contrast, isHigh, initContrast, initStats } = require( '../../assets/js/more.js' );

function memory( initial = {} ) {
	const data = new Map( Object.entries( initial ) );
	return {
		data,
		getItem: ( k ) => ( data.has( k ) ? data.get( k ) : null ),
		setItem: ( k, v ) => data.set( k, String( v ) ),
		removeItem: ( k ) => data.delete( k ),
	};
}

function checked( group ) {
	const radio = group.querySelector( 'input:checked' );
	return radio ? radio.value : null;
}

function choose( group, value ) {
	const radio = group.querySelector( `input[value="${ value }"]` );
	radio.checked = true;
	radio.dispatchEvent( new Event( 'change' ) );
}

describe( 'more.js', () => {
	let group;

	beforeEach( () => {
		document.body.innerHTML = '<fieldset data-site-pwa-theme data-site-pwa-theme-default="light">'
			+ '<input type="radio" name="t" value="auto"><input type="radio" name="t" value="dark"><input type="radio" name="t" value="light">'
			+ '</fieldset>';
		group = document.querySelector( 'fieldset' );
	} );

	it( 'shows the site\'s scheme until this device chooses one', () => {
		init( group, memory(), vi.fn() );
		expect( checked( group ) ).toBe( 'light' );

		init( group, memory( { 'site-pwa-scheme': 'auto' } ), vi.fn() );
		expect( checked( group ) ).toBe( 'auto' );
	} );

	it( 'reads the old dark switch as Dark', () => {
		expect( read( memory( { 'site-pwa-dark': '1' } ) ) ).toBe( 'dark' );
		expect( read( memory( { 'site-pwa-scheme': 'light', 'site-pwa-dark': '1' } ) ) ).toBe( 'light' );
		expect( read( memory( { 'site-pwa-scheme': 'sepia' } ) ) ).toBeNull();
		expect( read( null ) ).toBeNull();
	} );

	it( 'a choice is kept on this device, the old key forgotten, and the page reloads to apply it', () => {
		const storage = memory( { 'site-pwa-dark': '1' } );
		const reload = vi.fn();
		init( group, storage, reload );
		expect( checked( group ) ).toBe( 'dark' );

		choose( group, 'auto' );

		expect( storage.data.get( 'site-pwa-scheme' ) ).toBe( 'auto' );
		expect( storage.data.has( 'site-pwa-dark' ) ).toBe( false );
		expect( reload ).toHaveBeenCalledOnce();
	} );

	it( 'does not reload when storage refuses, since nothing would survive it', () => {
		const refusing = { getItem() { throw new Error( 'denied' ); }, setItem() { throw new Error( 'denied' ); }, removeItem() {} };
		const reload = vi.fn();
		init( group, refusing, reload );
		expect( checked( group ) ).toBe( 'light' );
		choose( group, 'dark' );
		expect( reload ).not.toHaveBeenCalled();

		init( group, null, reload );
		choose( group, 'auto' );
		expect( reload ).not.toHaveBeenCalled();
	} );

	it( 'ignores a value that is not one of the three', () => {
		group.insertAdjacentHTML( 'beforeend', '<input type="radio" name="t" value="sepia">' );
		const storage = memory();
		const reload = vi.fn();
		init( group, storage, reload );
		choose( group, 'sepia' );
		expect( storage.data.size ).toBe( 0 );
		expect( reload ).not.toHaveBeenCalled();
	} );
} );

describe( 'Reading (#159)', () => {
	const STEPS = '<fieldset data-site-pwa-text-size>' + [ '100', '115', '130', '150' ].map( ( v ) => `<label><input type="radio" name="s" value="${ v }"></label>` ).join( '' ) + '</fieldset>';

	beforeEach( () => {
		document.documentElement.className = '';
		document.body.innerHTML = STEPS + '<input type="checkbox" role="switch" data-site-pwa-read-aloud-switch>';
	} );

	it( 'reads a kept size, 100 for none or anything else', () => {
		expect( size( memory( { 'site-pwa-text-size': '130' } ) ) ).toBe( '130' );
		expect( size( memory( { 'site-pwa-text-size': '999' } ) ) ).toBe( '100' );
		expect( size( memory() ) ).toBe( '100' );
		expect( size( null ) ).toBe( '100' );
		expect( size( { getItem: () => {
			throw new Error( 'blocked' );
		} } ) ).toBe( '100' );
	} );

	it( 'puts one size class on the root, none for 100', () => {
		const root = document.documentElement;
		applySize( root, '130' );
		expect( root.className ).toBe( 'site-pwa-text-130' );
		applySize( root, '150' );
		expect( root.className ).toBe( 'site-pwa-text-150' );
		applySize( root, '100' );
		expect( root.className ).toBe( '' );
		applySize( root, 'x' );
		expect( root.className ).toBe( '' );
	} );

	it( 'shows the kept size and applies a new one at once, keeping it', () => {
		const storage = memory( { 'site-pwa-text-size': '115' } );
		const group = document.querySelector( '[data-site-pwa-text-size]' );
		initSize( group, storage, document.documentElement );
		expect( checked( group ) ).toBe( '115' );
		choose( group, '150' );
		expect( document.documentElement.classList.contains( 'site-pwa-text-150' ) ).toBe( true );
		expect( storage.getItem( 'site-pwa-text-size' ) ).toBe( '150' );
		choose( group, '100' );
		expect( document.documentElement.className ).toBe( '' );
		expect( storage.getItem( 'site-pwa-text-size' ) ).toBe( null );
	} );

	it( 'still applies a size when storage refuses it', () => {
		const group = document.querySelector( '[data-site-pwa-text-size]' );
		initSize( group, null, document.documentElement );
		expect( checked( group ) ).toBe( '100' );
		choose( group, '130' );
		expect( document.documentElement.className ).toBe( 'site-pwa-text-130' );
	} );

	it( 'keeps the Read aloud switch off by default, and on once turned on', () => {
		const storage = memory();
		const input = document.querySelector( '[data-site-pwa-read-aloud-switch]' );
		initReadAloud( input, storage );
		expect( input.checked ).toBe( false );
		input.checked = true;
		input.dispatchEvent( new Event( 'change' ) );
		expect( storage.getItem( 'site-pwa-read-aloud' ) ).toBe( '1' );
		input.checked = false;
		input.dispatchEvent( new Event( 'change' ) );
		expect( storage.getItem( 'site-pwa-read-aloud' ) ).toBe( null );

		const again = document.querySelector( '[data-site-pwa-read-aloud-switch]' );
		const kept = memory( { 'site-pwa-read-aloud': '1' } );
		initReadAloud( again, kept );
		expect( again.checked ).toBe( true );
	} );

	it( 'ignores a step that is not offered, and reads the switch as off when storage throws', () => {
		const group = document.querySelector( '[data-site-pwa-text-size]' );
		const odd = document.createElement( 'input' );
		odd.type = 'radio';
		odd.name = 's';
		odd.value = '999';
		group.appendChild( odd );
		const sizes = memory();
		initSize( group, sizes, document.documentElement );
		odd.checked = true;
		odd.dispatchEvent( new Event( 'change' ) );
		expect( document.documentElement.className ).toBe( '' );
		expect( sizes.data.size ).toBe( 0 );

		const input = document.querySelector( '[data-site-pwa-read-aloud-switch]' );
		input.checked = true;
		initReadAloud( input, { getItem: () => {
			throw new Error( 'refused' );
		} } );
		expect( input.checked ).toBe( false );
	} );

	it( 'turns the switch back off when storage refuses it', () => {
		const input = document.querySelector( '[data-site-pwa-read-aloud-switch]' );
		initReadAloud( input, null );
		input.checked = true;
		input.dispatchEvent( new Event( 'change' ) );
		expect( input.checked ).toBe( false );
	} );
} );

describe( 'Contrast (#160)', () => {
	const CLASSES = JSON.stringify( [ 'site-pwa-contrast-high', 'ffc-contrast' ] );
	const GROUP = `<fieldset data-site-pwa-contrast='${ CLASSES }'>` + [ 'auto', 'high', 'normal' ].map( ( v ) => `<label><input type="radio" name="c" value="${ v }"></label>` ).join( '' ) + '</fieldset>';
	const media = ( matches ) => () => ( { matches } );

	beforeEach( () => {
		document.documentElement.className = '';
		document.body.innerHTML = GROUP;
	} );

	it( 'reads a kept choice, Automatic for none or anything else', () => {
		expect( contrast( memory( { 'site-pwa-contrast': 'high' } ) ) ).toBe( 'high' );
		expect( contrast( memory( { 'site-pwa-contrast': 'normal' } ) ) ).toBe( 'normal' );
		expect( contrast( memory( { 'site-pwa-contrast': 'max' } ) ) ).toBe( 'auto' );
		expect( contrast( null ) ).toBe( 'auto' );
		expect( contrast( { getItem: () => {
			throw new Error( 'blocked' );
		} } ) ).toBe( 'auto' );
	} );

	it( 'follows the phone on Automatic, and High or Normal override it', () => {
		expect( isHigh( 'auto', media( true ) ) ).toBe( true );
		expect( isHigh( 'auto', media( false ) ) ).toBe( false );
		expect( isHigh( 'auto', null ) ).toBe( false );
		expect( isHigh( 'high', media( false ) ) ).toBe( true );
		expect( isHigh( 'normal', media( true ) ) ).toBe( false );
	} );

	it( 'applies every root class at once and keeps the choice', () => {
		const storage = memory();
		const group = document.querySelector( '[data-site-pwa-contrast]' );
		const root = document.documentElement;
		initContrast( group, storage, root, media( false ) );
		expect( checked( group ) ).toBe( 'auto' );

		choose( group, 'high' );
		expect( root.className ).toBe( 'site-pwa-contrast-high ffc-contrast' );
		expect( storage.getItem( 'site-pwa-contrast' ) ).toBe( 'high' );

		choose( group, 'normal' );
		expect( root.className ).toBe( '' );
		expect( storage.getItem( 'site-pwa-contrast' ) ).toBe( 'normal' );

		choose( group, 'auto' );
		expect( storage.getItem( 'site-pwa-contrast' ) ).toBe( null );
		expect( root.className ).toBe( '' );
	} );

	it( 'shows the kept choice, and still applies one when storage or the class list fails', () => {
		document.body.innerHTML = GROUP.replace( CLASSES, 'not json' );
		const group = document.querySelector( '[data-site-pwa-contrast]' );
		initContrast( group, memory( { 'site-pwa-contrast': 'normal' } ), document.documentElement, media( true ) );
		expect( checked( group ) ).toBe( 'normal' );
		choose( group, 'high' );
		expect( document.documentElement.className ).toBe( '' );

		document.body.innerHTML = GROUP;
		const other = document.querySelector( '[data-site-pwa-contrast]' );
		initContrast( other, null, document.documentElement, media( true ) );
		choose( other, 'auto' );
		expect( document.documentElement.className ).toBe( 'site-pwa-contrast-high ffc-contrast' );
	} );
} );

describe( 'Usage statistics (#216)', () => {
	function stage( checked ) {
		document.body.innerHTML = `<input type="checkbox" role="switch" data-site-pwa-stats-switch data-id="G-ABC123"${ checked ? ' checked' : '' }>`;
		return document.querySelector( 'input' );
	}

	it( 'keeps the choice in a cookie the server reads, on either answer', () => {
		const doc = { cookie: '' };
		const input = stage( false );
		initStats( input, doc, { location: { protocol: 'https:' } } );
		input.checked = true;
		input.dispatchEvent( new Event( 'change' ) );
		expect( doc.cookie ).toBe( 'site_pwa_stats=1; path=/; max-age=31536000; SameSite=Lax; Secure' );

		const plain = { cookie: '' };
		const other = stage( true );
		initStats( other, plain, { location: { protocol: 'http:' } } );
		other.checked = false;
		other.dispatchEvent( new Event( 'change' ) );
		expect( plain.cookie ).toBe( 'site_pwa_stats=0; path=/; max-age=31536000; SameSite=Lax' );
	} );

	it( 'stops the tag already on the page when turned off', () => {
		const win = { location: { protocol: 'https:' }, gtag: vi.fn() };
		const input = stage( true );
		initStats( input, { cookie: '' }, win );
		input.checked = false;
		input.dispatchEvent( new Event( 'change' ) );
		expect( win[ 'ga-disable-G-ABC123' ] ).toBe( true );
		expect( win.gtag ).toHaveBeenCalledWith( 'consent', 'update', { analytics_storage: 'denied' } );

		const bare = { location: { protocol: 'https:' } };
		const unnamed = stage( true );
		unnamed.removeAttribute( 'data-id' );
		initStats( unnamed, { cookie: '' }, bare );
		unnamed.checked = false;
		expect( () => unnamed.dispatchEvent( new Event( 'change' ) ) ).not.toThrow();
		expect( Object.keys( bare ) ).toEqual( [ 'location' ] );
	} );
} );

describe( 'the switches of Permissions (#229, #233, #299)', () => {
	const { initDeviceSwitch } = require( '../../assets/js/more.js' );
	const app = ( ...can ) => ( { supports: ( name ) => can.includes( name ) } );

	function markup() {
		document.body.innerHTML = '<section data-site-pwa-device-prefs hidden>'
			+ '<label hidden><input type="checkbox" role="switch" data-site-pwa-vibrate-switch checked></label>'
			+ '<label hidden><input type="checkbox" role="switch" data-site-pwa-locate-switch checked></label>'
			+ '</section>';
		return {
			buzz: document.querySelector( '[data-site-pwa-vibrate-switch]' ),
			where: document.querySelector( '[data-site-pwa-locate-switch]' ),
		};
	}

	function store( initial = {} ) {
		const data = new Map( Object.entries( initial ) );
		return {
			getItem: ( k ) => ( data.has( k ) ? data.get( k ) : null ),
			setItem: ( k, v ) => data.set( k, String( v ) ),
			removeItem: ( k ) => data.delete( k ),
		};
	}

	it( 'stays hidden where the phone cannot do it, or without the contract', () => {
		const { buzz } = markup();
		expect( initDeviceSwitch( buzz, store(), app(), 'vibrate', 'site-pwa-vibrate' ) ).toBe( false );
		expect( initDeviceSwitch( buzz, store(), null, 'vibrate', 'site-pwa-vibrate' ) ).toBe( false );
		expect( buzz.closest( 'section' ).hidden ).toBe( true );
		expect( buzz.closest( 'label' ).hidden ).toBe( true );
	} );

	it( 'shows only the switches the phone can use, and the section with them', () => {
		const { buzz, where } = markup();
		const iphone = app( 'locate' );
		expect( initDeviceSwitch( buzz, store(), iphone, 'vibrate', 'site-pwa-vibrate' ) ).toBe( false );
		expect( initDeviceSwitch( where, store(), iphone, 'locate', 'site-pwa-locate' ) ).toBe( true );
		expect( buzz.closest( 'label' ).hidden ).toBe( true );
		expect( where.closest( 'label' ).hidden ).toBe( false );
		expect( where.closest( 'section' ).hidden ).toBe( false );
	} );

	it( 'shows every group around the switch, as the Notifications section holding only it (#299)', () => {
		document.body.innerHTML = '<section data-site-pwa-device-prefs hidden><h2>Notifications</h2>'
			+ '<div data-site-pwa-device-prefs hidden><label hidden><input type="checkbox" role="switch" data-site-pwa-notify-switch checked></label></div>'
			+ '</section>';
		const ask = document.querySelector( '[data-site-pwa-notify-switch]' );
		expect( initDeviceSwitch( ask, store(), app( 'notify' ), 'notify', 'site-pwa-notify' ) ).toBe( true );
		expect( ask.closest( 'div' ).hidden ).toBe( false );
		expect( ask.closest( 'section' ).hidden ).toBe( false );
	} );

	it( 'is on by default, stores 0 when turned off and forgets it when turned on', () => {
		const { where } = markup();
		const storage = store();
		expect( initDeviceSwitch( where, storage, app( 'locate' ), 'locate', 'site-pwa-locate' ) ).toBe( true );
		expect( where.checked ).toBe( true );

		where.checked = false;
		where.dispatchEvent( new Event( 'change' ) );
		expect( storage.getItem( 'site-pwa-locate' ) ).toBe( '0' );
		where.checked = true;
		where.dispatchEvent( new Event( 'change' ) );
		expect( storage.getItem( 'site-pwa-locate' ) ).toBe( null );

		const again = markup().buzz;
		initDeviceSwitch( again, store( { 'site-pwa-vibrate': '0' } ), app( 'vibrate' ), 'vibrate', 'site-pwa-vibrate' );
		expect( again.checked ).toBe( false );
	} );

	it( 'falls back to on when storage throws on reading', () => {
		const { buzz } = markup();
		buzz.checked = false;
		initDeviceSwitch( buzz, { getItem: () => {
			throw new Error( 'refused' );
		} }, app( 'vibrate' ), 'vibrate', 'site-pwa-vibrate' );
		expect( buzz.checked ).toBe( true );
	} );

	it( 'falls back to on when storage refuses', () => {
		const { buzz } = markup();
		initDeviceSwitch( buzz, null, app( 'vibrate' ), 'vibrate', 'site-pwa-vibrate' );
		expect( buzz.checked ).toBe( true );
		buzz.checked = false;
		buzz.dispatchEvent( new Event( 'change' ) );
		expect( buzz.checked ).toBe( true );
	} );
} );

/**
 * Preferences kept on this device only.
 *
 * The appearance choice (#23, #62): Automatic, Dark or Light, kept on this
 * device only, in this browser's storage. Without a stored choice the site's
 * scheme applies, and the choice shows as the site's. The head script
 * (Frame::darkScript()) applies the stored choice before the first paint, so
 * a change saves and reloads. When storage refuses, the choice cannot be kept,
 * so nothing reloads and the page stays as it is.
 *
 * Reading (#159): the text size applies at once, by the same root class the
 * head script (Frame::textScript()) sets before the first paint, and the Read
 * aloud switch only stores `1` or nothing, read by read-aloud.js.
 */
( function () {
	'use strict';

	var KEY = 'site-pwa-scheme';
	var LEGACY_KEY = 'site-pwa-dark';
	var CHOICES = [ 'auto', 'dark', 'light' ];
	var TEXT_KEY = 'site-pwa-text-size';
	var SIZES = [ '100', '115', '130', '150' ];
	var READ_KEY = 'site-pwa-read-aloud';

	/**
	 * Wire the choice.
	 *
	 * @param {Element}      group   The fieldset holding the radios.
	 * @param {Storage|null} storage Where the choice is kept.
	 * @param {Function}     reload  Reloads the page.
	 */
	function init( group, storage, reload ) {
		var radios = Array.prototype.slice.call( group.querySelectorAll( 'input[type=radio]' ) );
		var current = read( storage ) || group.getAttribute( 'data-site-pwa-theme-default' ) || 'auto';
		radios.forEach( function ( radio ) {
			radio.checked = radio.value === current;
			radio.addEventListener( 'change', function () {
				if ( ! radio.checked || -1 === CHOICES.indexOf( radio.value ) ) {
					return;
				}
				if ( save( storage, radio.value ) ) {
					reload();
				}
			} );
		} );
	}

	/**
	 * The stored choice, the legacy dark switch read as "dark", or null.
	 *
	 * @param {Storage|null} storage Where the choice is kept.
	 * @return {string|null} A choice.
	 */
	function read( storage ) {
		try {
			if ( ! storage ) {
				return null;
			}
			var value = storage.getItem( KEY );
			if ( -1 !== CHOICES.indexOf( value ) ) {
				return value;
			}
			return '1' === storage.getItem( LEGACY_KEY ) ? 'dark' : null;
		} catch {
			return null;
		}
	}

	/**
	 * Keep the choice and forget the legacy key.
	 *
	 * @param {Storage|null} storage Where the choice is kept.
	 * @param {string}       value   The choice.
	 * @return {boolean} Whether it was kept.
	 */
	function save( storage, value ) {
		try {
			if ( ! storage ) {
				return false;
			}
			storage.setItem( KEY, value );
			storage.removeItem( LEGACY_KEY );
			return true;
		} catch {
			return false;
		}
	}

	/**
	 * The text size kept on this device, '100' when none.
	 *
	 * @param {Storage|null} storage Where the choice is kept.
	 * @return {string} A size.
	 */
	function size( storage ) {
		try {
			var value = storage ? storage.getItem( TEXT_KEY ) : null;
			return -1 !== SIZES.indexOf( value ) ? value : '100';
		} catch {
			return '100';
		}
	}

	/**
	 * Put a text size on the root: the class app.css reads, none for 100.
	 *
	 * @param {Element} root  The document's root.
	 * @param {string}  value A size.
	 */
	function applySize( root, value ) {
		SIZES.forEach( function ( each ) {
			root.classList.remove( 'site-pwa-text-' + each );
		} );
		if ( '100' !== value && -1 !== SIZES.indexOf( value ) ) {
			root.classList.add( 'site-pwa-text-' + value );
		}
	}

	/**
	 * Wire the text size steps.
	 *
	 * @param {Element}      group   The fieldset holding the radios.
	 * @param {Storage|null} storage Where the choice is kept.
	 * @param {Element}      root    The document's root.
	 */
	function initSize( group, storage, root ) {
		var current = size( storage );
		group.querySelectorAll( 'input[type=radio]' ).forEach( function ( radio ) {
			radio.checked = radio.value === current;
			radio.addEventListener( 'change', function () {
				if ( ! radio.checked || -1 === SIZES.indexOf( radio.value ) ) {
					return;
				}
				applySize( root, radio.value );
				try {
					if ( '100' === radio.value ) {
						storage.removeItem( TEXT_KEY );
					} else {
						storage.setItem( TEXT_KEY, radio.value );
					}
				} catch {
					// Not kept: the size holds until the page is left.
				}
			} );
		} );
	}

	/**
	 * Wire the Read aloud switch, off unless this device stored `1`.
	 *
	 * @param {HTMLInputElement} input   The switch.
	 * @param {Storage|null}     storage Where the choice is kept.
	 */
	function initReadAloud( input, storage ) {
		try {
			input.checked = !! storage && '1' === storage.getItem( READ_KEY );
		} catch {
			input.checked = false;
		}
		input.addEventListener( 'change', function () {
			try {
				if ( input.checked ) {
					storage.setItem( READ_KEY, '1' );
				} else {
					storage.removeItem( READ_KEY );
				}
			} catch {
				input.checked = false;
			}
		} );
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { init: init, read: read, size: size, applySize: applySize, initSize: initSize, initReadAloud: initReadAloud };
		return;
	}

	var storage = null;
	try {
		storage = window.localStorage;
	} catch {
		storage = null;
	}
	var group = document.querySelector( '[data-site-pwa-theme]' );
	if ( group ) {
		init( group, storage, function () {
			window.location.reload();
		} );
	}
	var sizes = document.querySelector( '[data-site-pwa-text-size]' );
	if ( sizes ) {
		initSize( sizes, storage, document.documentElement );
	}
	var listen = document.querySelector( '[data-site-pwa-read-aloud-switch]' );
	if ( listen ) {
		initReadAloud( listen, storage );
	}
}() );

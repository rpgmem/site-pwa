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
 *
 * Contrast (#160): Automatic, High or Normal, applied at once with the root
 * classes the head script (Frame::contrastScript()) sets before the first
 * paint; Automatic follows the phone's own setting.
 */
( function () {
	'use strict';

	var KEY = 'site-pwa-scheme';
	var LEGACY_KEY = 'site-pwa-dark';
	var CHOICES = [ 'auto', 'dark', 'light' ];
	var TEXT_KEY = 'site-pwa-text-size';
	var SIZES = [ '100', '115', '130', '150' ];
	var READ_KEY = 'site-pwa-read-aloud';

	/** The switches of Permissions (and Notifications from screens), read by device.js: `0` is off, absent is on. */
	var VIBRATE_KEY = 'site-pwa-vibrate';
	var NOTIFY_KEY = 'site-pwa-notify';
	var LOCATE_KEY = 'site-pwa-locate';
	var MOTION_KEY = 'site-pwa-motion';
	var AUDIO_KEY = 'site-pwa-microphone';
	var CONTRAST_KEY = 'site-pwa-contrast';
	var STATS_COOKIE = 'site_pwa_stats';
	var CONTRASTS = [ 'auto', 'high', 'normal' ];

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

	/**
	 * A switch of Permissions or Notifications from screens (#229, #233): on unless this device stored
	 * `0`, read by device.js. The switch, and its section, show only where
	 * the phone can do what it turns off, so an iPhone gets no Vibration.
	 *
	 * @param {HTMLInputElement} input   The switch.
	 * @param {Storage|null}     storage This device's storage.
	 * @param {Object|null}      app     The device contract, `window.SitePwa`.
	 * @param {string}           name    The helper, as `supports()` names it.
	 * @param {string}           key     The storage key.
	 * @return {boolean} Whether the switch is shown.
	 */
	function initDeviceSwitch( input, storage, app, name, key ) {
		if ( ! app || 'function' !== typeof app.supports || ! app.supports( name ) ) {
			return false;
		}
		var row = input.closest( 'label' );
		// Every group around the switch, the Notifications section included where it holds only this one (#299).
		var group = input.closest( '[data-site-pwa-device-prefs]' );
		if ( row ) {
			row.hidden = false;
		}
		while ( group ) {
			group.hidden = false;
			group = group.parentElement ? group.parentElement.closest( '[data-site-pwa-device-prefs]' ) : null;
		}
		try {
			input.checked = ! storage || '0' !== storage.getItem( key );
		} catch {
			input.checked = true;
		}
		input.addEventListener( 'change', function () {
			try {
				if ( input.checked ) {
					storage.removeItem( key );
				} else {
					storage.setItem( key, '0' );
				}
			} catch {
				input.checked = true;
			}
		} );
		return true;
	}

	/**
	 * The usage statistics switch (#216): the choice is a cookie the server
	 * reads, so a device that said no gets no analytics script at all.
	 * Turning it off stops the tag already on this page; turning it on
	 * applies from the next screen.
	 *
	 * @param {HTMLInputElement} input The switch, with `data-id`.
	 * @param {Document}         doc   The document.
	 * @param {Window}           win   The window.
	 */
	function initStats( input, doc, win ) {
		input.addEventListener( 'change', function () {
			var secure = 'https:' === win.location.protocol ? '; Secure' : '';
			doc.cookie = STATS_COOKIE + '=' + ( input.checked ? '1' : '0' ) + '; path=/; max-age=31536000; SameSite=Lax' + secure;
			if ( ! input.checked ) {
				var id = input.getAttribute( 'data-id' ) || '';
				if ( id ) {
					win[ 'ga-disable-' + id ] = true;
				}
				if ( 'function' === typeof win.gtag ) {
					win.gtag( 'consent', 'update', { analytics_storage: 'denied' } );
				}
			}
		} );
	}

	/**
	 * The contrast kept on this device, 'auto' when none.
	 *
	 * @param {Storage|null} storage Where the choice is kept.
	 * @return {string} `auto`, `high` or `normal`.
	 */
	function contrast( storage ) {
		try {
			var value = storage ? storage.getItem( CONTRAST_KEY ) : null;
			return 'high' === value || 'normal' === value ? value : 'auto';
		} catch {
			return 'auto';
		}
	}

	/**
	 * Whether a choice means high contrast: High, or Automatic on a phone
	 * set to increase contrast.
	 *
	 * @param {string}        value A choice.
	 * @param {Function|null} media `window.matchMedia`, when there is one.
	 * @return {boolean} Whether the palette is on.
	 */
	function isHigh( value, media ) {
		if ( 'auto' !== value ) {
			return 'high' === value;
		}
		return !! media && media( '(prefers-contrast: more)' ).matches;
	}

	/**
	 * Wire the contrast choice: it applies at once and is kept on the device.
	 *
	 * @param {Element}       group   The fieldset holding the radios, with the root classes in `data-site-pwa-contrast`.
	 * @param {Storage|null}  storage Where the choice is kept.
	 * @param {Element}       root    The document's root.
	 * @param {Function|null} media   `window.matchMedia`, when there is one.
	 */
	function initContrast( group, storage, root, media ) {
		var classes = [];
		try {
			classes = JSON.parse( group.getAttribute( 'data-site-pwa-contrast' ) || '[]' );
		} catch {
			classes = [];
		}
		var current = contrast( storage );
		group.querySelectorAll( 'input[type=radio]' ).forEach( function ( radio ) {
			radio.checked = radio.value === current;
			radio.addEventListener( 'change', function () {
				if ( ! radio.checked || -1 === CONTRASTS.indexOf( radio.value ) ) {
					return;
				}
				var high = isHigh( radio.value, media );
				classes.forEach( function ( name ) {
					root.classList.toggle( name, high );
				} );
				try {
					if ( 'auto' === radio.value ) {
						storage.removeItem( CONTRAST_KEY );
					} else {
						storage.setItem( CONTRAST_KEY, radio.value );
					}
				} catch {
					// Not kept: the contrast holds until the page is left.
				}
			} );
		} );
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { init: init, read: read, size: size, applySize: applySize, initSize: initSize, initReadAloud: initReadAloud, initDeviceSwitch: initDeviceSwitch, contrast: contrast, isHigh: isHigh, initContrast: initContrast, initStats: initStats };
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
	var contrastGroup = document.querySelector( '[data-site-pwa-contrast]' );
	if ( contrastGroup ) {
		initContrast( contrastGroup, storage, document.documentElement, window.matchMedia ? window.matchMedia.bind( window ) : null );
	}
	var listen = document.querySelector( '[data-site-pwa-read-aloud-switch]' );
	if ( listen ) {
		initReadAloud( listen, storage );
	}
	[
		[ '[data-site-pwa-vibrate-switch]', 'vibrate', VIBRATE_KEY ],
		[ '[data-site-pwa-notify-switch]', 'notify', NOTIFY_KEY ],
		[ '[data-site-pwa-locate-switch]', 'locate', LOCATE_KEY ],
		[ '[data-site-pwa-motion-switch]', 'motion', MOTION_KEY ],
		[ '[data-site-pwa-microphone-switch]', 'audioLevel', AUDIO_KEY ],
	].forEach( function ( item ) {
		var input = document.querySelector( item[ 0 ] );
		if ( input ) {
			initDeviceSwitch( input, storage, window.SitePwa || null, item[ 1 ], item[ 2 ] );
		}
	} );
	var stats = document.querySelector( '[data-site-pwa-stats-switch]' );
	if ( stats ) {
		initStats( stats, document, window );
	}
}() );

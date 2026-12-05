/**
 * The site's GA4 property on the app's screens (#216). Loads gtag.js under
 * Consent Mode v2: analytics storage stays denied, so Google receives only
 * cookieless pings, until the person turns on "Share usage statistics" on
 * this device; every advertising consent is always denied. No user id is
 * sent, and the page location is the app path alone.
 */
( function () {
	'use strict';

	var ID = /^G-[A-Z0-9]{4,20}$/;

	/**
	 * Whether this device agreed to share statistics.
	 *
	 * @param {Storage|null} storage The storage.
	 * @param {string}       key     The key.
	 * @return {boolean} Agreed.
	 */
	function agreed( storage, key ) {
		try {
			return !! storage && '1' === storage.getItem( key );
		} catch {
			return false;
		}
	}

	/**
	 * The consent for a choice; advertising is never granted.
	 *
	 * @param {boolean} granted Whether analytics storage is granted.
	 * @return {Object} The consent state.
	 */
	function consent( granted ) {
		return {
			analytics_storage: granted ? 'granted' : 'denied',
			ad_storage: 'denied',
			ad_user_data: 'denied',
			ad_personalization: 'denied',
		};
	}

	/**
	 * The page as Google sees it: the app path, and `p` (a post in the app)
	 * as the only query argument kept.
	 *
	 * @param {Location} loc The location.
	 * @return {string} The URL.
	 */
	function location( loc ) {
		var url = new URL( loc.href );
		var post = url.searchParams.get( 'p' );
		return url.origin + url.pathname + ( post && /^\d+$/.test( post ) ? '?p=' + post : '' );
	}

	/**
	 * Whether the page runs as the installed app.
	 *
	 * @param {Window} win The window.
	 * @return {boolean} Installed.
	 */
	function installed( win ) {
		if ( true === win.navigator.standalone ) {
			return true;
		}
		return 'function' === typeof win.matchMedia && win.matchMedia( '(display-mode: standalone)' ).matches;
	}

	/**
	 * Set up gtag and load it.
	 *
	 * @param {Object} env `{ win, doc, id, key, storage }`.
	 * @return {boolean} Whether gtag.js was asked for.
	 */
	function start( env ) {
		if ( ! ID.test( env.id || '' ) ) {
			return false;
		}
		var win = env.win;
		win.dataLayer = win.dataLayer || [];
		win.gtag = win.gtag || function () {
			win.dataLayer.push( arguments );
		};
		win.gtag( 'consent', 'default', consent( agreed( env.storage, env.key ) ) );
		win.gtag( 'js', new Date() );
		win.gtag( 'config', env.id, {
			page_location: location( win.location ),
			app_display_mode: installed( win ) ? 'standalone' : 'browser',
		} );
		var script = env.doc.createElement( 'script' );
		script.async = true;
		script.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent( env.id );
		env.doc.head.appendChild( script );
		return true;
	}

	/**
	 * Wire the Preferences switch: keep the choice on this device and tell
	 * gtag at once.
	 *
	 * @param {HTMLInputElement|null} input   The switch.
	 * @param {Storage|null}          storage The storage.
	 * @param {string}                key     The key.
	 * @param {Function}              gtag    gtag.
	 */
	function initSwitch( input, storage, key, gtag ) {
		if ( ! input ) {
			return;
		}
		input.checked = agreed( storage, key );
		input.addEventListener( 'change', function () {
			try {
				if ( input.checked ) {
					storage.setItem( key, '1' );
				} else {
					storage.removeItem( key );
				}
			} catch {
				// Nothing kept means nothing granted.
				input.checked = false;
			}
			gtag( 'consent', 'update', consent( input.checked ) );
		} );
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { start: start, initSwitch: initSwitch, consent: consent, location: location, agreed: agreed };
		return;
	}

	var script = document.currentScript || document.querySelector( 'script[data-id][data-key]' );
	var key = ( script && script.getAttribute( 'data-key' ) ) || 'site-pwa-stats';
	var storage = null;
	try {
		storage = window.localStorage;
	} catch {
		storage = null;
	}
	if ( start( { win: window, doc: document, id: script && script.getAttribute( 'data-id' ), key: key, storage: storage } ) ) {
		var wire = function () {
			initSwitch( document.querySelector( '[data-site-pwa-stats-switch]' ), storage, key, window.gtag );
		};
		if ( 'loading' === document.readyState ) {
			document.addEventListener( 'DOMContentLoaded', wire );
		} else {
			wire();
		}
	}
}() );

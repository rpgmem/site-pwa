/**
 * The site's GA4 property on the app's screens (#216). The server enqueues
 * this only where the device agreed, so it grants analytics storage, keeps
 * every advertising consent denied, sends no user id, and names the page by
 * the app path (or a post's permalink) with `surface: app`.
 */
( function () {
	'use strict';

	var ID = /^G-[A-Z0-9]{4,20}$/;
	var GTAG = 'https://www.googletagmanager.com/gtag/js';

	/**
	 * The consent: analytics granted, advertising never.
	 *
	 * @return {Object} The consent state.
	 */
	function consent() {
		return {
			analytics_storage: 'granted',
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
	 * A permalink handed by the server, kept only on this site.
	 *
	 * @param {string|null} value The attribute.
	 * @param {Location}    loc   The location.
	 * @return {string} The URL, or ''.
	 */
	function permalink( value, loc ) {
		try {
			var url = new URL( value || '', loc.href );
			return value && url.origin === new URL( loc.href ).origin ? url.origin + url.pathname + url.search : '';
		} catch {
			return '';
		}
	}

	/**
	 * Whether the page runs as the installed app.
	 *
	 * @param {Window} win The window.
	 * @return {boolean} Installed.
	 */
	function installed( win ) {
		// The device contract's check (device.js, #227), printed in the head;
		// a page without it is not the installed app.
		var app = win.SitePwa;
		return !! ( app && 'function' === typeof app.installed && app.installed() );
	}

	/**
	 * Whether a tag already configured this ID on the page, so it is not
	 * counted twice.
	 *
	 * @param {Array}  layer The dataLayer.
	 * @param {string} id    The ID.
	 * @return {boolean} Configured.
	 */
	function configured( layer, id ) {
		return Array.prototype.some.call( layer || [], function ( entry ) {
			return !! entry && 'config' === entry[ 0 ] && id === entry[ 1 ];
		} );
	}

	/**
	 * Set up gtag and load it, once per page.
	 *
	 * @param {Object} env `{ win, doc, id, location }`.
	 * @return {boolean} Whether this page was configured here.
	 */
	function start( env ) {
		var win = env.win;
		if ( ! ID.test( env.id || '' ) || configured( win.dataLayer, env.id ) ) {
			return false;
		}
		win.dataLayer = win.dataLayer || [];
		win.gtag = win.gtag || function () {
			win.dataLayer.push( arguments );
		};
		win.gtag( 'consent', 'default', consent() );
		win.gtag( 'js', new Date() );
		win.gtag( 'config', env.id, {
			page_location: permalink( env.location, win.location ) || location( win.location ),
			surface: 'app',
			app_display_mode: installed( win ) ? 'standalone' : 'browser',
		} );
		if ( ! env.doc.querySelector( 'script[src^="' + GTAG + '"]' ) ) {
			var script = env.doc.createElement( 'script' );
			script.async = true;
			script.src = GTAG + '?id=' + encodeURIComponent( env.id );
			env.doc.head.appendChild( script );
		}
		return true;
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { start: start, consent: consent, location: location, permalink: permalink, configured: configured };
		return;
	}

	var tag = document.currentScript || document.querySelector( 'script[data-id]' );
	start( {
		win: window,
		doc: document,
		id: tag && tag.getAttribute( 'data-id' ),
		location: tag && tag.getAttribute( 'data-location' ),
	} );
}() );

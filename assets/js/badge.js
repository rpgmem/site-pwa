/**
 * The count on the installed app's icon (#141). Asks the site for the sum of
 * what plugins count for the person when the page opens and when it comes
 * back into sight, and sets the icon's badge, or clears it at zero. A browser
 * without the Badging API is left alone.
 */
( function () {
	'use strict';

	/**
	 * Set the badge, or clear it at zero.
	 *
	 * @param {Navigator} nav   The navigator.
	 * @param {number}    count The count.
	 * @return {Promise<boolean>} Whether the badge was set or cleared.
	 */
	function apply( nav, count ) {
		if ( 'function' !== typeof nav.setAppBadge || 'function' !== typeof nav.clearAppBadge ) {
			return Promise.resolve( false );
		}
		var done = count > 0 ? nav.setAppBadge( count ) : nav.clearAppBadge();
		return Promise.resolve( done ).then( function () {
			return true;
		}, function () {
			return false;
		} );
	}

	/**
	 * Ask the site for the count and show it.
	 *
	 * @param {Object} env `{ nav, script, fetch }`.
	 * @return {Promise<boolean>} Whether the badge was updated.
	 */
	function refresh( env ) {
		var url = env.script && env.script.getAttribute( 'data-url' );
		var nonce = env.script && env.script.getAttribute( 'data-nonce' );
		if ( ! url || ! nonce || 'function' !== typeof env.nav.setAppBadge ) {
			return Promise.resolve( false );
		}
		return env.fetch( url, {
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': nonce },
		} ).then( function ( response ) {
			return response.ok ? response.json() : null;
		} ).then( function ( data ) {
			var count = data && 'number' === typeof data.count ? Math.max( 0, Math.floor( data.count ) ) : null;
			return null === count ? false : apply( env.nav, count );
		}, function () {
			return false;
		} );
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { apply: apply, refresh: refresh };
		return;
	}

	var env = {
		nav: window.navigator,
		script: document.currentScript || document.querySelector( 'script[src*="badge"][data-url]' ),
		fetch: window.fetch.bind( window ),
	};
	refresh( env );
	document.addEventListener( 'visibilitychange', function () {
		if ( 'visible' === document.visibilityState ) {
			refresh( env );
		}
	} );
}() );

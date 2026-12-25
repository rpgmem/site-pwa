/**
 * The direct push channel's page side (#375): `SitePwa.push.subscribe()`
 * asks the browser for permission and a push subscription with the site's
 * key, with no account and no request to the site, and resolves to
 * `{endpoint, p256dh, auth}`, or to null where push is unsupported, refused
 * or off. The consumer keeps what it resolves to and sends with the
 * `site_pwa_push_to` action. Call it from a tap: browsers ask for
 * permission only then.
 *
 * The worker it registers is the app's, at the site's root, which answers
 * only the app's own addresses, so registering it from another page changes
 * nothing else on the site.
 */
( function () {
	'use strict';

	/**
	 * A base64url key as the bytes `applicationServerKey` takes.
	 *
	 * @param {string} text Base64url.
	 * @return {Uint8Array} The bytes.
	 */
	function bytes( text ) {
		var padded = String( text ) + '==='.slice( ( String( text ).length + 3 ) % 4 );
		var raw = atob( padded.replace( /-/g, '+' ).replace( /_/g, '/' ) );
		var out = new Uint8Array( raw.length );
		for ( var i = 0; i < raw.length; i++ ) {
			out[ i ] = raw.charCodeAt( i );
		}
		return out;
	}

	/**
	 * A subscription as the consumer keeps it, or null without its keys.
	 *
	 * @param {PushSubscription} subscription The browser's subscription.
	 * @return {Object|null} `{endpoint, p256dh, auth}`.
	 */
	function plain( subscription ) {
		var json = subscription && 'function' === typeof subscription.toJSON ? subscription.toJSON() : null;
		var keys = json && json.keys;
		if ( ! json || ! json.endpoint || ! keys || ! keys.p256dh || ! keys.auth ) {
			return null;
		}
		return { endpoint: json.endpoint, p256dh: keys.p256dh, auth: keys.auth };
	}

	/**
	 * Subscribe this browser.
	 *
	 * @param {Window} win    The window.
	 * @param {Object} config `key`, `sw` and `scope`, printed by the site.
	 * @return {Promise<Object|null>} The subscription, or null.
	 */
	function subscribe( win, config ) {
		var nav = win.navigator;
		if ( ! config || ! config.key || ! nav || ! nav.serviceWorker || ! win.PushManager || ! win.Notification ) {
			return Promise.resolve( null );
		}
		return Promise.resolve( win.Notification.requestPermission() ).then( function ( permission ) {
			if ( 'granted' !== permission ) {
				return null;
			}
			return nav.serviceWorker.register( config.sw, { scope: config.scope } ).then( function () {
				return nav.serviceWorker.ready;
			} ).then( function ( registration ) {
				return registration.pushManager.getSubscription().then( function ( existing ) {
					return existing || registration.pushManager.subscribe( { userVisibleOnly: true, applicationServerKey: bytes( config.key ) } );
				} );
			} ).then( plain );
		} ).catch( function () {
			return null;
		} );
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { subscribe: subscribe, plain: plain, bytes: bytes };
		return;
	}

	window.SitePwa = window.SitePwa || {};
	window.SitePwa.push = window.SitePwa.push || {};
	window.SitePwa.push.subscribe = function () {
		return subscribe( window, window.SitePwaPushTo );
	};
}() );

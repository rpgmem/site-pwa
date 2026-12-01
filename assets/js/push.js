/**
 * More → Preferences → Notifications (#117). Shows the one state that fits
 * this browser, turns notifications on (the browser's own permission, then a
 * push subscription the site keeps), sends a test, turns them off, and saves
 * the switch of each kind. The site's REST routes act on the signed-in
 * account only; this script never names a user.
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
	 * Whether this is an iPhone or iPad, where a web app gets notifications
	 * only once installed on the home screen.
	 *
	 * @param {Navigator} nav The navigator.
	 * @return {boolean} iOS.
	 */
	function ios( nav ) {
		var agent = String( nav.userAgent || '' );
		return /iphone|ipad|ipod/i.test( agent ) || ( /macintosh/i.test( agent ) && nav.maxTouchPoints > 1 );
	}

	/**
	 * Whether the page runs as the installed app.
	 *
	 * @param {Window} win The window.
	 * @return {boolean} Installed.
	 */
	function installed( win ) {
		return true === win.navigator.standalone || ( 'function' === typeof win.matchMedia && win.matchMedia( '(display-mode: standalone)' ).matches );
	}

	/**
	 * Wire the card.
	 *
	 * @param {Element} root The card (`[data-site-pwa-push]`).
	 * @param {Window}  win  The window.
	 * @return {Promise<string>} The state first shown.
	 */
	function init( root, win ) {
		var nav = win.navigator;
		var status = root.querySelector( '[data-push-status]' );
		var text = function ( name ) {
			return root.getAttribute( 'data-' + name ) || '';
		};

		function show( state ) {
			root.querySelectorAll( '[data-push-state]' ).forEach( function ( element ) {
				element.hidden = element.getAttribute( 'data-push-state' ) !== state;
			} );
			root.querySelectorAll( '[data-push-type-row]' ).forEach( function ( element ) {
				element.hidden = 'on' !== state;
			} );
			return state;
		}

		function say( message ) {
			if ( status ) {
				status.textContent = message || '';
			}
		}

		function call( path, method, body ) {
			return win.fetch( text( 'rest' ) + path, {
				method: method,
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': text( 'nonce' ) },
				body: body ? JSON.stringify( body ) : undefined,
			} ).then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( String( response.status ) );
				}
				return response.json();
			} );
		}

		function current() {
			return nav.serviceWorker.ready.then( function ( registration ) {
				return registration.pushManager.getSubscription().then( function ( subscription ) {
					return { registration: registration, subscription: subscription };
				} );
			} );
		}

		if ( ios( nav ) && ! installed( win ) ) {
			return Promise.resolve( show( 'install' ) );
		}
		if ( ! nav.serviceWorker || ! win.PushManager || ! win.Notification ) {
			return Promise.resolve( show( 'unsupported' ) );
		}
		if ( 'denied' === win.Notification.permission ) {
			return Promise.resolve( show( 'denied' ) );
		}

		var on = root.querySelector( '[data-push-on]' );
		var off = root.querySelector( '[data-push-off]' );
		var test = root.querySelector( '[data-push-test]' );

		if ( on ) {
			on.addEventListener( 'click', function () {
				say( '' );
				win.Notification.requestPermission().then( function ( permission ) {
					if ( 'granted' !== permission ) {
						show( 'denied' === permission ? 'denied' : 'off' );
						return null;
					}
					return current().then( function ( state ) {
						return state.subscription || state.registration.pushManager.subscribe( { userVisibleOnly: true, applicationServerKey: bytes( text( 'key' ) ) } );
					} ).then( function ( subscription ) {
						return call( 'subscription', 'POST', subscription.toJSON() );
					} ).then( function () {
						show( 'on' );
					} );
				} ).catch( function () {
					say( text( 'failed' ) );
				} );
			} );
		}

		if ( off ) {
			off.addEventListener( 'click', function () {
				say( '' );
				current().then( function ( state ) {
					if ( ! state.subscription ) {
						return null;
					}
					var endpoint = state.subscription.endpoint;
					return state.subscription.unsubscribe().then( function () {
						return call( 'subscription', 'DELETE', { endpoint: endpoint } );
					} );
				} ).then( function () {
					show( 'off' );
				} ).catch( function () {
					say( text( 'failed' ) );
				} );
			} );
		}

		if ( test ) {
			test.addEventListener( 'click', function () {
				say( '' );
				call( 'test', 'POST' ).then( function ( data ) {
					var sent = data && 'number' === typeof data.sent ? data.sent : 0;
					say( 0 === sent ? text( 'sent-none' ) : ( 1 === sent ? text( 'sent-one' ) : text( 'sent-many' ).replace( '%d', String( sent ) ) ) );
				} ).catch( function () {
					say( text( 'failed' ) );
				} );
			} );
		}

		root.querySelectorAll( '[data-push-type]' ).forEach( function ( input ) {
			input.addEventListener( 'change', function () {
				call( 'types', 'POST', { type: input.getAttribute( 'data-push-type' ), on: input.checked } ).then( function () {
					say( text( 'saved' ) );
				} ).catch( function () {
					input.checked = ! input.checked;
					say( text( 'failed' ) );
				} );
			} );
		} );

		// The site keeps the subscription the browser holds, so a device whose
		// keys changed, or that another account used, is set right on a visit.
		return current().then( function ( state ) {
			if ( state.subscription ) {
				call( 'subscription', 'POST', state.subscription.toJSON() ).catch( function () {} );
				return show( 'on' );
			}
			return show( 'off' );
		} ).catch( function () {
			return show( 'unsupported' );
		} );
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { init: init, bytes: bytes, ios: ios };
		return;
	}

	var root = document.querySelector( '[data-site-pwa-push]' );
	if ( root ) {
		init( root, window );
	}
}() );

/**
 * More → Preferences → Notifications (#117). Shows the one state that fits
 * this browser, turns notifications on (the browser's own permission, then a
 * push subscription the site keeps), sends a test, turns them off, and saves
 * the switch of each kind. The site's REST routes act on the signed-in
 * account only; this script never names a user. The same script wires the
 * invite on the home screen (#143).
 */
( function () {
	'use strict';

	var DAY = 24 * 60 * 60 * 1000;
	var QUIET_DAYS = 30;
	var FROM_OPENING = 3;
	var QUIET = 'site-pwa-push-invite';
	var OPENS = 'site-pwa-push-opens';
	var OPENED = 'site-pwa-push-opened';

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
		// The device contract's check (device.js, #227), printed in the head;
		// a page without it is not the installed app.
		var app = win.SitePwa;
		return !! ( app && 'function' === typeof app.installed && app.installed() );
	}

	/**
	 * Read a stored value, or null when storage is unavailable.
	 *
	 * @param {Storage|null} storage The storage.
	 * @param {string}       key     Key.
	 * @return {string|null} The value.
	 */
	function read( storage, key ) {
		try {
			return storage ? storage.getItem( key ) : null;
		} catch {
			return null;
		}
	}

	/**
	 * Store a value, ignoring a storage that refuses it.
	 *
	 * @param {Storage|null} storage The storage.
	 * @param {string}       key     Key.
	 * @param {string}       value   Value.
	 */
	function write( storage, key, value ) {
		try {
			if ( storage ) {
				storage.setItem( key, value );
			}
		} catch {
			// Private mode or full storage: the invite simply counts again.
		}
	}

	/**
	 * Whether this browser can receive notifications from the app at all.
	 *
	 * @param {Window} win The window.
	 * @return {boolean} Supported.
	 */
	function supported( win ) {
		return !! ( win.navigator.serviceWorker && win.PushManager && win.Notification );
	}

	/**
	 * Turn notifications on: the browser's own permission, then the push
	 * subscription, which the site keeps for the signed-in account. Shared by
	 * Preferences and the invite on the home screen (#143).
	 *
	 * @param {Window} win   The window.
	 * @param {string} rest  The push REST base, ending in a slash.
	 * @param {string} nonce The REST nonce.
	 * @param {string} key   The site's public key, base64url.
	 * @return {Promise<string>} `on`, `denied`, or `off` when the prompt was closed.
	 */
	function enable( win, rest, nonce, key ) {
		return win.Notification.requestPermission().then( function ( permission ) {
			if ( 'granted' !== permission ) {
				return 'denied' === permission ? 'denied' : 'off';
			}
			return win.navigator.serviceWorker.ready.then( function ( registration ) {
				return registration.pushManager.getSubscription().then( function ( subscription ) {
					return subscription || registration.pushManager.subscribe( { userVisibleOnly: true, applicationServerKey: bytes( key ) } );
				} );
			} ).then( function ( subscription ) {
				return win.fetch( rest + 'subscription', {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
					body: JSON.stringify( subscription.toJSON() ),
				} );
			} ).then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( String( response.status ) );
				}
				return 'on';
			} );
		} );
	}

	/**
	 * The invite on the home screen (#143). It shows only in the installed
	 * app, where the browser has not been asked yet, from the third opening,
	 * and not within 30 days of Not now. Everything it remembers stays on the
	 * device.
	 *
	 * @param {Element}      card    The card (`[data-site-pwa-push-invite]`).
	 * @param {Window}       win     The window.
	 * @param {Storage|null} storage Local storage.
	 * @param {Storage|null} session Session storage.
	 * @param {number}       now     The current time, ms.
	 * @return {boolean} Whether the card shows.
	 */
	function invite( card, win, storage, session, now ) {
		if ( ! installed( win ) || ! supported( win ) || 'default' !== win.Notification.permission ) {
			return false;
		}
		// One opening is one session of the app, however many screens it shows.
		var opens = parseInt( read( storage, OPENS ), 10 ) || 0;
		if ( null === read( session, OPENED ) ) {
			write( session, OPENED, '1' );
			opens += 1;
			write( storage, OPENS, String( opens ) );
		}
		if ( opens < FROM_OPENING ) {
			return false;
		}
		var when = parseInt( read( storage, QUIET ), 10 );
		if ( ! isNaN( when ) && now - when < QUIET_DAYS * DAY ) {
			return false;
		}

		var status = card.querySelector( '[data-push-status]' );
		var later = function () {
			write( storage, QUIET, String( now ) );
			card.hidden = true;
		};
		card.querySelectorAll( '[data-push-later]' ).forEach( function ( button ) {
			button.addEventListener( 'click', later );
		} );
		var on = card.querySelector( '[data-push-on]' );
		if ( on ) {
			on.addEventListener( 'click', function () {
				if ( status ) {
					status.textContent = '';
				}
				enable( win, card.getAttribute( 'data-rest' ) || '', card.getAttribute( 'data-nonce' ) || '', card.getAttribute( 'data-key' ) || '' ).then( function ( state ) {
					if ( 'off' === state ) {
						later();
						return;
					}
					card.hidden = true;
				} ).catch( function () {
					if ( status ) {
						status.textContent = card.getAttribute( 'data-failed' ) || '';
					}
				} );
			} );
		}
		card.hidden = false;
		return true;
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
		if ( ! supported( win ) ) {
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
				enable( win, text( 'rest' ), text( 'nonce' ), text( 'key' ) ).then( show ).catch( function () {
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
		module.exports = { init: init, bytes: bytes, ios: ios, enable: enable, invite: invite };
		return;
	}

	var root = document.querySelector( '[data-site-pwa-push]' );
	if ( root ) {
		init( root, window );
	}
	var card = document.querySelector( '[data-site-pwa-push-invite]' );
	if ( card ) {
		var local = null;
		var session = null;
		try {
			local = window.localStorage;
			session = window.sessionStorage;
		} catch {
			// Storage refused: the invite counts no openings, so it stays hidden.
		}
		invite( card, window, local, session, Date.now() );
	}
}() );

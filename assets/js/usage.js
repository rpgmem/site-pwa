/**
 * Who opens the installed app (#112). When the page runs as the installed
 * app, tell the site once a day, with the kind of device. A browser tab sends
 * nothing, and nothing else is sent: the site keeps the date and the kind.
 */
( function () {
	'use strict';

	var KEY = 'site-pwa-seen';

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
	 * The kind of device: android, ios or desktop. An iPad that asks for
	 * desktop pages names itself a Mac, so touch tells it apart.
	 *
	 * @param {Navigator} nav The navigator.
	 * @return {string} The kind.
	 */
	function platform( nav ) {
		var agent = String( nav.userAgent || '' );
		if ( /android/i.test( agent ) ) {
			return 'android';
		}
		if ( /iphone|ipad|ipod/i.test( agent ) || ( /macintosh/i.test( agent ) && nav.maxTouchPoints > 1 ) ) {
			return 'ios';
		}
		return 'desktop';
	}

	/**
	 * Today, in UTC, as the server counts days.
	 *
	 * @param {Date} now The time.
	 * @return {string} `YYYY-MM-DD`.
	 */
	function day( now ) {
		return now.toISOString().slice( 0, 10 );
	}

	function read( storage ) {
		try {
			return storage.getItem( KEY ) || '';
		} catch {
			return '';
		}
	}

	function write( storage, value ) {
		try {
			storage.setItem( KEY, value );
		} catch {
			// A private window or blocked storage: the server's own daily
			// limit still holds.
		}
	}

	/**
	 * Send today's opening, once.
	 *
	 * @param {Object} env `{ win, script, fetch, storage, now }`.
	 * @return {Promise<boolean>} Whether it was sent and accepted.
	 */
	function report( env ) {
		var url = env.script && env.script.getAttribute( 'data-url' );
		var nonce = env.script && env.script.getAttribute( 'data-nonce' );
		var kind = platform( env.win.navigator );
		var today = day( env.now );
		if ( ! url || ! nonce || ! installed( env.win ) || read( env.storage ) === today + '|' + kind ) {
			return Promise.resolve( false );
		}
		return env.fetch( url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
			body: JSON.stringify( { platform: kind } ),
		} ).then( function ( response ) {
			if ( response.ok ) {
				write( env.storage, today + '|' + kind );
			}
			return response.ok;
		}, function () {
			return false;
		} );
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { report: report, platform: platform, installed: installed };
		return;
	}

	var storage = null;
	try {
		storage = window.localStorage;
	} catch {
		storage = null;
	}
	report( {
		win: window,
		script: document.currentScript || document.querySelector( 'script[data-url][data-nonce]' ),
		fetch: window.fetch.bind( window ),
		storage: storage || { getItem: function () {
			return '';
		}, setItem: function () {} },
		now: new Date(),
	} );
}() );

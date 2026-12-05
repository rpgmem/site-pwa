/**
 * The device contract (#221): what every helper a plugin calls on
 * `window.SitePwa` to reach the phone shares, so a plugin writes one line and
 * never handles a browser's differences itself.
 *
 * - `SitePwa.api` is the contract's version. It rises only for a change that
 *   breaks a caller of the previous one; a new helper or a new error code
 *   does not raise it.
 * - `SitePwa.supports( name )` says, before any call, whether the app offers
 *   that helper and this browser can do it. It asks for no permission and
 *   opens no device.
 * - `SitePwa.errors` names the codes a helper answers with, the same in every
 *   helper.
 * - A helper that waits on the browser returns a Promise that always
 *   resolves, never rejects and never throws: `{ ok: true, value }` or
 *   `{ ok: false, error }`, `error` one of `SitePwa.errors`.
 *
 * Printed in the frame's head, before any other plugin's script, so a caller
 * needs no dependency on this file's handle and no wait for an event; outside
 * the app `window.SitePwa` is not defined, so a caller guards with
 * `window.SitePwa &&`.
 */
( function () {
	'use strict';

	/** The contract's version. */
	var API = 1;

	/** The codes a helper answers with. */
	var ERRORS = Object.freeze( {
		/** The browser cannot do it, or the app does not offer it. */
		UNSUPPORTED: 'unsupported',
		/** The person or a policy refused a permission. */
		DENIED: 'denied',
		/** The person closed or dismissed it. */
		CANCELLED: 'cancelled',
		/** Anything else went wrong. */
		FAILED: 'failed',
	} );

	/**
	 * The detectors of the helpers the app offers, by name. Each answers
	 * whether this browser can do it; a helper joins here in the PR that
	 * adds it.
	 *
	 * @param {Object} env `navigator` and `document`.
	 * @return {Object<string, function(): boolean>} The detectors.
	 */
	function detectors( env ) {
		var nav = env.navigator || {};
		return {
			keepAwake: function () {
				return !! nav.wakeLock && 'function' === typeof nav.wakeLock.request;
			},
		};
	}

	/**
	 * A success.
	 *
	 * @param {*} value What the helper produced.
	 * @return {{ok: true, value: *}} The result.
	 */
	function ok( value ) {
		return { ok: true, value: undefined === value ? null : value };
	}

	/**
	 * A failure.
	 *
	 * @param {string} error One of ERRORS.
	 * @return {{ok: false, error: string}} The result.
	 */
	function fail( error ) {
		var known = Object.keys( ERRORS ).map( function ( key ) {
			return ERRORS[ key ];
		} );
		return { ok: false, error: -1 !== known.indexOf( error ) ? error : ERRORS.FAILED };
	}

	/**
	 * The code for an error a browser API threw or rejected with.
	 *
	 * @param {*} err The error.
	 * @return {string} One of ERRORS.
	 */
	function code( err ) {
		switch ( err && err.name ) {
			case 'NotAllowedError':
			case 'SecurityError':
			case 'PermissionDeniedError':
				return ERRORS.DENIED;
			case 'AbortError':
				return ERRORS.CANCELLED;
			case 'NotSupportedError':
			case 'TypeError':
				return ERRORS.UNSUPPORTED;
			default:
				return ERRORS.FAILED;
		}
	}

	/**
	 * The contract over an environment.
	 *
	 * @param {Object} env `navigator` and `document`.
	 * @return {Object} `api`, `errors`, `supports( name )`, and `run( name, task )`, which a helper uses.
	 */
	function create( env ) {
		var detect = detectors( env );

		function supports( name ) {
			if ( 'string' !== typeof name || ! Object.prototype.hasOwnProperty.call( detect, name ) ) {
				return false;
			}
			try {
				return true === detect[ name ]();
			} catch {
				return false;
			}
		}

		/**
		 * Run a helper's task under the contract: unsupported without asking
		 * the browser, a result for whatever the task returns, a code for
		 * whatever it throws or rejects with.
		 *
		 * @param {string}   name The helper.
		 * @param {Function} task Returns a value or a Promise of one.
		 * @return {Promise<Object>} Always resolves.
		 */
		function run( name, task ) {
			if ( ! supports( name ) ) {
				return Promise.resolve( fail( ERRORS.UNSUPPORTED ) );
			}
			return new Promise( function ( resolve ) {
				resolve( task() );
			} ).then( ok, function ( err ) {
				return fail( code( err ) );
			} );
		}

		return { api: API, errors: ERRORS, supports: supports, run: run };
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { API: API, ERRORS: ERRORS, ok: ok, fail: fail, code: code, create: create };
		return;
	}

	var device = create( { navigator: window.navigator, document: document } );
	window.SitePwa = window.SitePwa || {};
	window.SitePwa.api = device.api;
	window.SitePwa.errors = device.errors;
	window.SitePwa.supports = device.supports;
}() );

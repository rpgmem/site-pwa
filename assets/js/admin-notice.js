/**
 * Tools → App notice (#172): keep "People it reaches now" in step with the
 * choices. It asks the site for a number, never for who.
 */
( function () {
	'use strict';

	var DELAY = 250;

	/**
	 * The address of the count for the form's current choices.
	 *
	 * @param {HTMLFormElement} form The notice's form.
	 * @param {string}          base The route's address.
	 * @return {string} The address.
	 */
	function address( form, base ) {
		var params = new URLSearchParams();
		var audience = form.querySelector( '[name="audience"]' );
		params.append( 'audience', audience ? audience.value : '' );
		form.querySelectorAll( 'input[name="segments[]"]:checked' ).forEach( function ( box ) {
			params.append( 'segments[]', box.value );
		} );
		return base + ( base.indexOf( '?' ) === -1 ? '?' : '&' ) + params.toString();
	}

	/**
	 * Ask for the count and show it. A failed request leaves a dash: a stale
	 * number would read as an answer.
	 *
	 * @param {Object} env `{ form, box, fetch, format }`.
	 * @return {Promise<?number>} The count shown, or null.
	 */
	function refresh( env ) {
		var total = env.box.querySelector( '[data-site-pwa-notice-total]' );
		var url = env.box.getAttribute( 'data-url' );
		var nonce = env.box.getAttribute( 'data-nonce' );
		if ( ! total || ! url || ! nonce ) {
			return Promise.resolve( null );
		}
		return env.fetch( address( env.form, url ), {
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': nonce },
		} ).then( function ( response ) {
			return response.ok ? response.json() : null;
		} ).then( function ( data ) {
			var count = data && 'number' === typeof data.count ? data.count : null;
			total.textContent = null === count ? '—' : env.format( count );
			return count;
		}, function () {
			total.textContent = '—';
			return null;
		} );
	}

	/**
	 * Refresh on every change of the audience or a group, debounced.
	 *
	 * @param {Object} env `{ form, box, fetch, format, setTimeout, clearTimeout }`.
	 * @return {Function} The change handler, for tests.
	 */
	function bind( env ) {
		var timer = null;
		var onChange = function () {
			env.clearTimeout( timer );
			timer = env.setTimeout( function () {
				refresh( env );
			}, DELAY );
		};
		env.form.addEventListener( 'change', onChange );
		return onChange;
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { address: address, refresh: refresh, bind: bind, DELAY: DELAY };
		return;
	}

	var box = document.querySelector( '[data-site-pwa-notice-count]' );
	var form = box ? box.closest( 'form' ) : null;
	if ( ! box || ! form ) {
		return;
	}
	bind( {
		form: form,
		box: box,
		fetch: window.fetch.bind( window ),
		format: function ( n ) {
			return n.toLocaleString( document.documentElement.lang || undefined );
		},
		setTimeout: window.setTimeout.bind( window ),
		clearTimeout: window.clearTimeout.bind( window ),
	} );
}() );

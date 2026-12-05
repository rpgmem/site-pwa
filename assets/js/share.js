/**
 * Share on a post inside the app, through the device contract (#225): the
 * system share sheet, or the link copied with the app's notice where the
 * browser has none. It hands out the post's permalink (`data-url`), never the
 * app URL, so a shared link opens on the normal site.
 */
( function () {
	'use strict';

	/**
	 * Wire one share box.
	 *
	 * @param {HTMLElement} box Element carrying `data-url`, `data-title` and
	 *                          `data-copy-failed`.
	 * @param {Object|null} app `window.SitePwa` (injected for tests).
	 */
	function init( box, app ) {
		var url = box.getAttribute( 'data-url' );
		var title = box.getAttribute( 'data-title' ) || '';
		var button = box.querySelector( '[data-share]' );
		var status = box.querySelector( '[data-status]' );

		if ( ! button || ! app || 'function' !== typeof app.share || ! app.supports( 'share' ) ) {
			return;
		}
		button.hidden = false;
		button.addEventListener( 'click', function () {
			status.textContent = '';
			app.share( { title: title, url: url } ).then( function ( result ) {
				if ( ! result.ok && app.errors.CANCELLED !== result.error ) {
					// Nothing could take it: the link as text, to select by hand.
					status.textContent = box.getAttribute( 'data-copy-failed' ) + ' ' + url;
				}
			} );
		} );
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { init: init };
		return;
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var boxes = document.querySelectorAll( '.site-pwa-share' );
		for ( var i = 0; i < boxes.length; i++ ) {
			init( boxes[ i ], window.SitePwa || null );
		}
	} );
}() );

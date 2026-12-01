/**
 * Settings → Site PWA: copy an invite link (#106). The link also sits in a
 * read-only field, so without this script, or where the clipboard is refused,
 * it is selected for the person to copy.
 */
( function () {
	'use strict';

	/**
	 * Wire every Copy button under a root.
	 *
	 * @param {Element}  root      Where the invites are.
	 * @param {Object}   clipboard `navigator.clipboard`, or undefined.
	 * @param {Function} [later]   Scheduler: (fn, ms) => handle.
	 */
	function init( root, clipboard, later ) {
		var wait = later || function ( fn, ms ) {
			return setTimeout( fn, ms );
		};

		function select( field ) {
			field.focus();
			field.select();
		}

		root.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-site-pwa-copy]' );
			if ( ! button ) {
				return;
			}
			var field = button.parentNode.querySelector( '[data-site-pwa-invite-url]' );
			if ( ! field ) {
				return;
			}
			if ( ! clipboard || 'function' !== typeof clipboard.writeText ) {
				select( field );
				return;
			}
			clipboard.writeText( field.value ).then( function () {
				var label = button.querySelector( 'span' );
				if ( ! label ) {
					return;
				}
				var before = label.textContent;
				label.textContent = button.getAttribute( 'data-copied' ) || before;
				wait( function () {
					label.textContent = before;
				}, 2000 );
			}, function () {
				select( field );
			} );
		} );
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { init: init };
		return;
	}

	var root = document.getElementById( 'site-pwa-invites' );
	if ( root ) {
		init( root, window.navigator.clipboard );
	}
}() );

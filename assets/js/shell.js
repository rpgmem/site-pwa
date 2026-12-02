/**
 * The frame's two signs of the network (#149, #150).
 *
 * - A thin bar at the top while the next app screen loads: the installed app
 *   has no browser progress bar, so a tap would otherwise look dead. It shows
 *   only after a short delay, so a fast screen never flashes it, and only for
 *   a navigation that stays in this window under the app's path.
 * - A notice while the device is offline, following the browser's `online`
 *   and `offline` events. Nothing is stored for it.
 *
 * Both elements are printed hidden by the frame, which also gives the bar the
 * app's path in `data-app-path`; this script holds no strings.
 */
( function () {
	'use strict';

	// How long a navigation runs before the bar shows, and how long the bar
	// waits for the page to go before it gives up (a download, a 204).
	var DELAY = 150;
	var GIVE_UP = 20000;

	/**
	 * Whether a URL is the start of a navigation the bar should follow: same
	 * origin, under the app's path, and not only a change of fragment.
	 *
	 * @param {string}   href    The address the navigation goes to.
	 * @param {Location} here    The current location.
	 * @param {string}   appPath The app's path, with its trailing slash.
	 * @return {boolean} Whether the bar shows for it.
	 */
	function follows( href, here, appPath ) {
		var url;
		try {
			url = new URL( href, here.href );
		} catch {
			return false;
		}
		if ( url.origin !== here.origin || ! appPath ) {
			return false;
		}
		if ( url.pathname + '/' !== appPath && url.pathname.indexOf( appPath ) !== 0 ) {
			return false;
		}
		return ! ( url.hash && url.pathname === here.pathname && url.search === here.search );
	}

	/**
	 * Whether a click on a link leaves for the next app screen in this window.
	 *
	 * @param {MouseEvent} event   The click, after the page's own handlers.
	 * @param {Location}   here    The current location.
	 * @param {string}     appPath The app's path.
	 * @return {boolean} Whether the bar shows for it.
	 */
	function clicked( event, here, appPath ) {
		if ( event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
			return false;
		}
		var link = event.target && event.target.closest ? event.target.closest( 'a[href]' ) : null;
		if ( ! link || link.hasAttribute( 'download' ) ) {
			return false;
		}
		var target = link.getAttribute( 'target' );
		if ( target && target !== '_self' ) {
			return false;
		}
		return follows( link.getAttribute( 'href' ), here, appPath );
	}

	/**
	 * Whether a submit sends the form to an app screen in this window.
	 *
	 * @param {SubmitEvent} event   The submit, after the page's own handlers.
	 * @param {Location}    here    The current location.
	 * @param {string}      appPath The app's path.
	 * @return {boolean} Whether the bar shows for it.
	 */
	function submitted( event, here, appPath ) {
		var form = event.target;
		if ( event.defaultPrevented || ! form || form.tagName !== 'FORM' ) {
			return false;
		}
		var submitter = event.submitter || null;
		var target = ( submitter && submitter.getAttribute( 'formtarget' ) ) || form.getAttribute( 'target' );
		if ( target && target !== '_self' ) {
			return false;
		}
		var action = ( submitter && submitter.getAttribute( 'formaction' ) ) || form.getAttribute( 'action' ) || here.href;
		return follows( action, here, appPath );
	}

	/**
	 * Wire the bar and the notice into a document.
	 *
	 * @param {Document} doc The document.
	 * @param {Window}   win Its window.
	 * @return {Object|null} `{ start, stop }` for the bar, or null without it.
	 */
	function boot( doc, win ) {
		var notice = doc.querySelector( '.site-pwa-offline' );
		if ( notice ) {
			var update = function () {
				notice.hidden = win.navigator.onLine !== false;
			};
			win.addEventListener( 'online', update );
			win.addEventListener( 'offline', update );
			update();
		}

		var bar = doc.querySelector( '.site-pwa-progress' );
		if ( ! bar ) {
			return null;
		}
		var appPath = bar.getAttribute( 'data-app-path' ) || '';
		var timers = [];

		function stop() {
			timers.forEach( function ( id ) {
				win.clearTimeout( id );
			} );
			timers = [];
			bar.hidden = true;
		}

		function start() {
			stop();
			timers.push( win.setTimeout( function () {
				bar.hidden = false;
			}, DELAY ) );
			timers.push( win.setTimeout( stop, GIVE_UP ) );
		}

		// Listened on the window, in the bubble phase, so the page's own
		// handlers have run and a cancelled click or submit is seen as such.
		win.addEventListener( 'click', function ( event ) {
			if ( clicked( event, win.location, appPath ) ) {
				start();
			}
		} );
		win.addEventListener( 'submit', function ( event ) {
			if ( submitted( event, win.location, appPath ) ) {
				start();
			}
		} );
		// A page restored from the back/forward cache starts clean.
		win.addEventListener( 'pageshow', stop );
		return { start: start, stop: stop };
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { follows: follows, clicked: clicked, submitted: submitted, boot: boot, DELAY: DELAY, GIVE_UP: GIVE_UP };
		return;
	}

	boot( document, window );
}() );

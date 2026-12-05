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
 * - Pull to refresh in the installed app (#144), which has no reload button:
 *   a pull down from the top of the screen past `THRESHOLD` reloads it,
 *   unless a screen declares itself busy (`SitePwa.busy()`) or the app is
 *   locked. In a browser tab nothing happens, because the browser has its own.
 *
 * The elements are printed hidden by the frame, which also gives the bar the
 * app's path in `data-app-path`; this script holds no strings.
 */
( function () {
	'use strict';

	// How long a navigation runs before the bar shows, and how long the bar
	// waits for the page to go before it gives up (a download, a 204).
	var DELAY = 150;
	var GIVE_UP = 20000;

	// How far, after resistance, a pull must go to reload, and the farthest the
	// sign follows the finger. The finger travels twice the distance.
	var THRESHOLD = 70;
	var MAX_PULL = 110;
	var RESISTANCE = 0.5;
	var LOCKED = 'site-pwa-locked';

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
	 * Whether the page runs as the installed app.
	 *
	 * @param {Window} win The window.
	 * @return {boolean} Whether it is installed.
	 */
	function installed( win ) {
		// The device contract's check (device.js, #227), printed in the head;
		// a page without it is not the installed app.
		var app = win.SitePwa;
		return !! ( app && 'function' === typeof app.installed && app.installed() );
	}

	/**
	 * How far the sign moves for a finger's travel: half of it, up to the most.
	 *
	 * @param {number} travel Pixels the finger moved down since the start.
	 * @return {number} Pixels the sign moves, 0 for a move up.
	 */
	function distance( travel ) {
		return travel > 0 ? Math.min( MAX_PULL, travel * RESISTANCE ) : 0;
	}

	/**
	 * Whether a reload must wait: a screen holds the busy hook, or the app is
	 * locked.
	 *
	 * @param {Document} doc The document.
	 * @param {Window}   win Its window.
	 * @return {boolean} Whether to leave the page as it is.
	 */
	function blocked( doc, win ) {
		var app = win.SitePwa;
		if ( app && typeof app.isBusy === 'function' && app.isBusy() ) {
			return true;
		}
		return doc.documentElement.classList.contains( LOCKED );
	}

	/**
	 * Whether a touch starts at the top: the page is not scrolled, and nothing
	 * scrolled sits between the finger and the page (a list inside a card).
	 *
	 * @param {Element|null} target The element touched.
	 * @param {Window}       win    Its window.
	 * @return {boolean} Whether a pull may start there.
	 */
	function atTop( target, win ) {
		if ( ( win.scrollY || win.pageYOffset || 0 ) > 0 ) {
			return false;
		}
		for ( var node = target; node && node.nodeType === 1; node = node.parentElement ) {
			if ( node.scrollTop > 0 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Wire pull to refresh, in the installed app only.
	 *
	 * @param {Document} doc The document.
	 * @param {Window}   win Its window.
	 * @return {boolean} Whether it was wired.
	 */
	function pull( doc, win ) {
		var sign = doc.querySelector( '.site-pwa-pull' );
		if ( ! sign || ! installed( win ) ) {
			return false;
		}
		var start = null;
		var moved = 0;

		function reset() {
			start = null;
			moved = 0;
			sign.hidden = true;
			sign.classList.remove( 'is-ready' );
			sign.style.removeProperty( '--site-pwa-pull' );
		}

		win.addEventListener( 'touchstart', function ( event ) {
			reset();
			if ( event.touches.length !== 1 || ! atTop( event.target, win ) || blocked( doc, win ) ) {
				return;
			}
			start = event.touches[ 0 ].clientY;
		}, { passive: true } );

		win.addEventListener( 'touchmove', function ( event ) {
			if ( start === null ) {
				return;
			}
			if ( event.touches.length !== 1 ) {
				reset();
				return;
			}
			moved = distance( event.touches[ 0 ].clientY - start );
			sign.hidden = moved <= 0;
			sign.classList.toggle( 'is-ready', moved >= THRESHOLD );
			sign.style.setProperty( '--site-pwa-pull', moved + 'px' );
		}, { passive: true } );

		win.addEventListener( 'touchend', function () {
			if ( start !== null && moved >= THRESHOLD && ! blocked( doc, win ) ) {
				start = null;
				sign.classList.add( 'is-loading' );
				win.location.reload();
				return;
			}
			reset();
		} );
		win.addEventListener( 'touchcancel', reset );
		win.addEventListener( 'pageshow', function () {
			sign.classList.remove( 'is-loading' );
			reset();
		} );
		return true;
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
		module.exports = {
			follows: follows,
			clicked: clicked,
			submitted: submitted,
			boot: boot,
			installed: installed,
			distance: distance,
			blocked: blocked,
			atTop: atTop,
			pull: pull,
			DELAY: DELAY,
			GIVE_UP: GIVE_UP,
			THRESHOLD: THRESHOLD,
			MAX_PULL: MAX_PULL,
		};
		return;
	}

	boot( document, window );
	pull( document, window );
}() );

/**
 * The invite to install the app: a card on the app's home screen
 * (`.site-pwa-install`), a banner on the site's own pages
 * (`.site-pwa-site-banner`) that leads to the install page, and the install
 * page itself (`[data-install-page]`, #34), which picks one state for the
 * browser it runs in. The card and the banner show on phones only. Both start hidden and stay hidden unless every
 * condition holds:
 * - the device is a phone or tablet, never a desktop;
 * - the app is not already running installed;
 * - the visitor has not dismissed it on this device in the last 30 days, or
 *   installed the app.
 * The card then shows the browser's own install button where the browser has
 * offered one (`beforeinstallprompt`), or the two steps on iOS Safari, which
 * has no install event. Any other browser gets nothing, never a dead button.
 * The install page also asks `navigator.install()` (the Web Install API,
 * enabled on desktop Chrome and Edge from 158, #312) where the browser has
 * it, and keeps `beforeinstallprompt` as the fallback.
 */
( function () {
	'use strict';

	var DAY = 24 * 60 * 60 * 1000;
	var QUIET_DAYS = 30;
	var INSTALLED = 'installed';
	// How long the install page waits for the browser to offer the install
	// before it says this browser offers no button.
	var WAIT_MS = 3000;

	/**
	 * Whether the device is a phone or tablet. The client hint answers where
	 * the browser offers it; otherwise a coarse pointer on a narrow screen.
	 *
	 * @param {Window} win The window.
	 * @return {boolean} Whether to treat it as mobile.
	 */
	function isMobile( win ) {
		var hint = win.navigator && win.navigator.userAgentData;
		if ( hint && typeof hint.mobile === 'boolean' && hint.mobile ) {
			return true;
		}
		if ( typeof win.matchMedia !== 'function' ) {
			return false;
		}
		return win.matchMedia( '(pointer: coarse)' ).matches && win.matchMedia( '(max-width: 1024px)' ).matches;
	}

	/**
	 * Whether the app is running installed.
	 *
	 * @param {Window} win The window.
	 * @return {boolean} Whether it runs as an installed app.
	 */
	function isStandalone( win ) {
		var standalone = typeof win.matchMedia === 'function' && win.matchMedia( '(display-mode: standalone)' ).matches;
		return standalone || ( win.navigator && win.navigator.standalone === true );
	}

	/**
	 * Whether this is Safari on an iPhone or iPad, where Add to Home Screen
	 * is the only way to install. An iPad reports itself as a Mac with touch.
	 *
	 * @param {Navigator} nav The navigator.
	 * @return {boolean} Whether to show the iOS steps.
	 */
	function isIosSafari( nav ) {
		var ua = nav.userAgent || '';
		var ios = /iPad|iPhone|iPod/.test( ua ) || ( nav.platform === 'MacIntel' && nav.maxTouchPoints > 1 );
		return ios && /Safari\//.test( ua ) && ! /CriOS|FxiOS|EdgiOS|OPiOS/.test( ua );
	}

	/**
	 * Whether this is another app's own browser: an Android WebView (the
	 * `; wv)` token) or the in-app view of a social or messaging app, on
	 * Android or iOS. Such a view cannot install the app, has no Add to Home
	 * Screen, and may expose an install API that does nothing, so the install
	 * page asks to open the address in the device's browser instead (#378).
	 *
	 * @param {Navigator} nav The navigator.
	 * @return {boolean} Whether to show the in-app steps.
	 */
	function isInAppBrowser( nav ) {
		return /; wv\)|FBAN|FBAV|Instagram|Line\/|MicroMessenger|Snapchat|musical_ly|BytedanceWebview|LinkedInApp/.test( nav.userAgent || '' );
	}

	/**
	 * What to tell a browser that offers no install button (#380, #382).
	 * Only Chrome (with Google services) and Samsung Internet (on a Samsung
	 * device) install a site as an app on Android; Opera, Firefox and Edge
	 * there only add a shortcut that opens the site inside them, so they
	 * get `shortcut` and no menu steps. `samsung` keeps its menu steps;
	 * `none` is Firefox on a computer, which does not install at all; `menu`
	 * is any other browser.
	 *
	 * @param {Navigator} nav The navigator.
	 * @return {string} The hint: `shortcut`, `samsung`, `none` or `menu`.
	 */
	function menuHint( nav ) {
		var ua = nav.userAgent || '';
		if ( /SamsungBrowser\//.test( ua ) ) {
			return 'samsung';
		}
		var android = /Android/.test( ua );
		if ( android && /OPR\/|Firefox\/|EdgA\//.test( ua ) ) {
			return 'shortcut';
		}
		if ( /Firefox\//.test( ua ) ) {
			return 'none';
		}
		return 'menu';
	}

	/**
	 * Which iPhone or iPad browser this is, or null off iOS: `safari` (Safari
	 * on an iPhone, whose Share is at the bottom), `other` (Safari on an iPad,
	 * whose Share is at the top beside the address, and Chrome, Edge,
	 * Firefox... on iOS 16.4 or later, which add web apps to the home screen
	 * through their own Share menu) or `old` (another browser on an earlier
	 * iOS, where only Safari can). An iPad asking for the desktop site reports
	 * no iOS version, and is taken as recent.
	 *
	 * @param {Navigator} nav The navigator.
	 * @return {string|null} The kind, or null.
	 */
	function iosBrowser( nav ) {
		var ua = nav.userAgent || '';
		var ios = /iPad|iPhone|iPod/.test( ua ) || ( nav.platform === 'MacIntel' && nav.maxTouchPoints > 1 );
		if ( ! ios ) {
			return null;
		}
		var ipad = /iPad/.test( ua ) || ( nav.platform === 'MacIntel' && nav.maxTouchPoints > 1 );
		if ( isIosSafari( nav ) ) {
			return ipad ? 'other' : 'safari';
		}
		var version = /OS (\d+)_(\d+)/.exec( ua );
		if ( version ) {
			var major = parseInt( version[ 1 ], 10 );
			var minor = parseInt( version[ 2 ], 10 );
			if ( major < 16 || ( major === 16 && minor < 4 ) ) {
				return 'old';
			}
		}
		return 'other';
	}

	/**
	 * Read a stored value, or null when storage is unavailable.
	 *
	 * @param {Storage|null} storage Local storage.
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
	 * @param {Storage|null} storage Local storage.
	 * @param {string}       key     Key.
	 * @param {string}       value   Value.
	 */
	function write( storage, key, value ) {
		try {
			if ( storage ) {
				storage.setItem( key, value );
			}
		} catch {
			// Private mode or full storage: the invite simply shows again.
		}
	}

	/**
	 * Whether the invite is quiet: dismissed less than 30 days ago, or the
	 * app installed.
	 *
	 * @param {Storage|null} storage Local storage.
	 * @param {string}       key     Key.
	 * @param {number}       now     Current time, ms.
	 * @return {boolean} Whether to keep it hidden.
	 */
	function isQuiet( storage, key, now ) {
		var value = read( storage, key );
		if ( value === INSTALLED ) {
			return true;
		}
		var when = parseInt( value, 10 );
		return ! isNaN( when ) && now - when < QUIET_DAYS * DAY;
	}

	/**
	 * Wire the card on the app's home screen.
	 *
	 * @param {HTMLElement} card    The card.
	 * @param {Window}      win     The window.
	 * @param {Storage}     storage Local storage.
	 * @param {Function}    now     Returns the current time, ms.
	 */
	function card( card, win, storage, now ) {
		var key = card.getAttribute( 'data-key' );
		var prompt = card.querySelector( '[data-install-prompt]' );
		var ios = card.querySelector( '[data-install-ios]' );
		var button = card.querySelector( '[data-install]' );
		var deferred = null;

		var hide = function ( value ) {
			card.hidden = true;
			write( storage, key, value );
		};

		card.querySelector( '[data-dismiss]' ).addEventListener( 'click', function () {
			hide( String( now() ) );
		} );
		win.addEventListener( 'appinstalled', function () {
			hide( INSTALLED );
		} );

		if ( ! isMobile( win ) || isStandalone( win ) || isQuiet( storage, key, now() ) ) {
			return;
		}

		if ( isIosSafari( win.navigator ) ) {
			ios.hidden = false;
			card.hidden = false;
			return;
		}

		win.addEventListener( 'beforeinstallprompt', function ( event ) {
			event.preventDefault();
			deferred = event;
			prompt.hidden = false;
			card.hidden = false;
		} );
		button.addEventListener( 'click', function () {
			if ( ! deferred ) {
				return;
			}
			deferred.prompt();
			deferred.userChoice.then( function ( choice ) {
				if ( choice && choice.outcome === 'accepted' ) {
					hide( INSTALLED );
				}
			} );
			deferred = null;
		} );
	}

	/**
	 * Wire the banner on the site's own pages: a link to the install page.
	 *
	 * @param {HTMLElement} banner  The banner.
	 * @param {Window}      win     The window.
	 * @param {Storage}     storage Local storage.
	 * @param {Function}    now     Returns the current time, ms.
	 */
	function banner( banner, win, storage, now ) {
		var key = banner.getAttribute( 'data-key' );
		banner.querySelector( '[data-dismiss]' ).addEventListener( 'click', function () {
			banner.hidden = true;
			write( storage, key, String( now() ) );
		} );
		if ( isMobile( win ) && ! isStandalone( win ) && ! isQuiet( storage, key, now() ) ) {
			banner.hidden = false;
		}
	}

	/**
	 * A URL on the page's own origin, or '' for anything else.
	 *
	 * The page reads where to send the visitor from its markup. Resolving it
	 * and comparing origins keeps that navigation on this site whatever the
	 * attribute holds: another site, `javascript:` or a malformed value all
	 * come back empty (#88).
	 *
	 * @param {?string} value A URL, absolute or relative to the page.
	 * @param {Window}  win   The window.
	 * @return {string} The resolved URL, or ''.
	 */
	function sameOriginUrl( value, win ) {
		if ( ! value || ! win.location || ! win.location.href ) {
			return '';
		}
		try {
			var base = new URL( win.location.href );
			var url = new URL( value, base );
			return url.origin === base.origin ? url.href : '';
		} catch {
			return '';
		}
	}

	/**
	 * Wire the install page: show the one state that fits this browser.
	 *
	 * @param {HTMLElement} page The `[data-install-page]` element.
	 * @param {Window}      win  The window.
	 * @return {string} The state shown first (`app` when it left for the app).
	 */
	function installPage( page, win ) {
		var nav = win.navigator || {};
		var panels = page.querySelectorAll( '[data-state]' );
		var status = page.querySelector( '[data-copy-status]' );
		var current = '';
		var show = function ( state ) {
			current = state;
			Array.prototype.forEach.call( panels, function ( panel ) {
				panel.hidden = panel.getAttribute( 'data-state' ) !== state;
			} );
		};

		// Inside the installed app this page has nothing to offer, so it
		// leaves for the app's home, but only on its own origin (#88).
		var home = sameOriginUrl( page.getAttribute( 'data-home' ), win );
		if ( isStandalone( win ) && home ) {
			win.location.replace( home );
			return 'app';
		}

		Array.prototype.forEach.call( page.querySelectorAll( '[data-copy]' ), function ( button ) {
			button.addEventListener( 'click', function () {
				var field = button.closest( '[data-state]' ).querySelector( '[data-address]' );
				var say = function ( key ) {
					if ( status ) {
						status.textContent = page.getAttribute( key ) || '';
					}
				};
				var fallback = function () {
					field.focus();
					field.select();
					say( 'data-copy-failed' );
				};
				if ( nav.clipboard && typeof nav.clipboard.writeText === 'function' ) {
					nav.clipboard.writeText( field.value ).then( function () {
						say( 'data-copied' );
					}, fallback );
				} else {
					fallback();
				}
			} );
		} );

		if ( isInAppBrowser( nav ) ) {
			show( 'in-app' );
			return current;
		}

		var hint = menuHint( nav );
		Array.prototype.forEach.call( page.querySelectorAll( '[data-menu-hint]' ), function ( el ) {
			el.hidden = el.getAttribute( 'data-menu-hint' ) !== hint;
		} );
		var alternative = page.querySelector( '[data-install-alternative]' );
		if ( alternative ) {
			alternative.hidden = hint === 'shortcut';
		}

		var ios = iosBrowser( nav );
		if ( ios ) {
			show( 'ios-' + ios );
			return current;
		}

		var deferred = null;
		var settled = false;
		var settle = function ( state ) {
			settled = true;
			show( state );
		};
		// The Web Install API needs no event: where it exists, the button
		// works from the first click, so the page does not wait (#312).
		var webInstall = typeof nav.install === 'function';
		show( 'wait' );
		if ( webInstall ) {
			settle( 'prompt' );
		}

		win.addEventListener( 'beforeinstallprompt', function ( event ) {
			event.preventDefault();
			deferred = event;
			settle( 'prompt' );
		} );
		win.addEventListener( 'appinstalled', function () {
			deferred = null;
			settle( INSTALLED );
		} );
		var promptDeferred = function () {
			if ( ! deferred ) {
				return false;
			}
			var event = deferred;
			deferred = null;
			event.prompt();
			event.userChoice.then( function ( choice ) {
				if ( choice && choice.outcome === 'accepted' ) {
					settle( INSTALLED );
				}
			} );
			return true;
		};
		page.querySelector( '[data-install]' ).addEventListener( 'click', function () {
			if ( ! webInstall ) {
				promptDeferred();
				return;
			}
			// No argument installs this page's app, whose manifest declares
			// its id. A cancel keeps the button; any other refusal (no
			// manifest for this visitor, a blocked frame) falls back to the
			// browser's own offer, or says this browser offers no button.
			nav.install().then( function () {
				settle( INSTALLED );
			}, function ( error ) {
				if ( error && error.name === 'AbortError' ) {
					return;
				}
				webInstall = false;
				if ( ! promptDeferred() ) {
					settle( 'unsupported' );
				}
			} );
		} );
		// The manifest names the app itself, so a browser that supports
		// this answers whether it is already on the device.
		if ( typeof nav.getInstalledRelatedApps === 'function' ) {
			nav.getInstalledRelatedApps().then( function ( apps ) {
				if ( apps && apps.length > 0 && ! deferred ) {
					settle( INSTALLED );
				}
			}, function () {} );
		}
		win.setTimeout( function () {
			if ( ! settled ) {
				settle( 'unsupported' );
			}
		}, WAIT_MS );
		return current;
	}

	/**
	 * Wire every invite in a document.
	 *
	 * @param {Document} doc The document.
	 * @param {Window}   win The window.
	 */
	function init( doc, win ) {
		var storage = null;
		try {
			storage = win.localStorage;
		} catch {
			storage = null;
		}
		var now = function () {
			return Date.now();
		};
		Array.prototype.forEach.call( doc.querySelectorAll( '.site-pwa-install' ), function ( el ) {
			card( el, win, storage, now );
		} );
		Array.prototype.forEach.call( doc.querySelectorAll( '.site-pwa-site-banner' ), function ( el ) {
			banner( el, win, storage, now );
		} );
		Array.prototype.forEach.call( doc.querySelectorAll( '[data-install-page]' ), function ( el ) {
			installPage( el, win );
		} );
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { isMobile: isMobile, isInAppBrowser: isInAppBrowser, menuHint: menuHint, isStandalone: isStandalone, isIosSafari: isIosSafari, iosBrowser: iosBrowser, isQuiet: isQuiet, card: card, banner: banner, installPage: installPage, sameOriginUrl: sameOriginUrl, init: init, WAIT_MS: WAIT_MS };
		return;
	}

	// beforeinstallprompt can fire early, so wire as soon as the markup
	// exists; the script is loaded in the footer, after it.
	init( document, window );
}() );

/**
 * Registers the app's service worker. The script tag carries the worker's
 * URL and scope in `data-sw` and `data-scope`, and the release the page was
 * built for (the worker's cache name) in `data-release`.
 *
 * Also sends a link to another site to the phone's own browser (#40): inside
 * an installed app a plain link to another origin opens an in-app browser tab,
 * so it gets `target="_blank"` the moment it is followed. Links to this site,
 * downloads and `mailto:`/`tel:` links are left as they are.
 *
 * And keeps an installed app on the current release (#84): an app left in the
 * background keeps the code it booted with, so when it comes back after at
 * least `AWAY` out of sight it asks the worker for an update and compares the
 * release the site serves now with its own. A different one reloads the page,
 * once, unless a screen declares itself busy through `SitePwa.busy()` or the
 * lock screen is up; then the reload waits for a later return.
 *
 * And keeps the screen on while a screen asks for it through
 * `SitePwa.keepAwake()` (#219).
 */
( function () {
	'use strict';

	/** How long out of sight before a return checks the release: 30 minutes. */
	var AWAY = 30 * 60 * 1000;

	/** How long to wait for the worker's answer. */
	var ANSWER = 5000;

	/** Session key: the release this tab last reloaded for. */
	var RELOADED = 'site-pwa-release-reloaded';

	/** The lock screen's class on `<html>` (lock.js). */
	var LOCKED = 'site-pwa-locked';

	/**
	 * The busy hook: a screen that must not be reloaded under the person says
	 * so by name, and releases its own name when done.
	 *
	 * @return {{busy: function(string, boolean=): boolean, isBusy: function(): boolean}} The hook.
	 */
	function holders() {
		var held = {};
		return {
			/**
			 * Declare a screen busy, or no longer busy.
			 *
			 * @param {string}  name Who holds it, e.g. `ffc-presence`.
			 * @param {boolean} on   `false` releases it; anything else holds it.
			 * @return {boolean} Whether anything is busy now.
			 */
			busy: function ( name, on ) {
				if ( 'string' === typeof name && '' !== name ) {
					if ( false === on ) {
						delete held[ name ];
					} else {
						held[ name ] = true;
					}
				}
				return Object.keys( held ).length > 0;
			},
			isBusy: function () {
				return Object.keys( held ).length > 0;
			},
		};
	}

	/**
	 * The wake hook (#219): a screen that must stay lit (a code read from a
	 * distance, a terminal) holds the screen on by name, and releases its own
	 * name when done. The browser drops a wake lock whenever the page is
	 * hidden, so the lock is asked for again each time the page is shown while
	 * anything still holds it.
	 *
	 * @param {Object} env `doc` (the document) and `lock` (`navigator.wakeLock`, or null).
	 * @return {{keepAwake: function(string, boolean=): boolean, isAwake: function(): boolean}} The hook.
	 */
	function awake( env ) {
		var held = {};
		var sentinel = null;
		var pending = false;

		function holding() {
			return Object.keys( held ).length > 0;
		}

		function drop( lock ) {
			try {
				Promise.resolve( lock.release() ).catch( function () {} );
			} catch {
				// Already released.
			}
		}

		function acquire() {
			if ( sentinel || pending || ! holding() || ! env.lock || 'visible' !== env.doc.visibilityState ) {
				return;
			}
			pending = true;
			Promise.resolve()
				.then( function () {
					return env.lock.request( 'screen' );
				} )
				.then(
					function ( lock ) {
						pending = false;
						if ( ! holding() ) {
							// Everyone let go while the browser answered.
							drop( lock );
							return;
						}
						sentinel = lock;
						if ( 'function' === typeof lock.addEventListener ) {
							lock.addEventListener( 'release', function () {
								if ( sentinel === lock ) {
									sentinel = null;
								}
							} );
						}
					},
					function () {
						// Refused (battery saver, a hidden page, a policy): the screen
						// keeps its own timeout, and the next return asks again.
						pending = false;
					}
				);
		}

		env.doc.addEventListener( 'visibilitychange', function () {
			if ( 'visible' === env.doc.visibilityState ) {
				if ( sentinel && sentinel.released ) {
					sentinel = null;
				}
				acquire();
			}
		} );

		return {
			/**
			 * Hold the screen on, or let go of it.
			 *
			 * @param {string}  name Who holds it, e.g. `ffc-presence`.
			 * @param {boolean} on   `false` releases it; anything else holds it.
			 * @return {boolean} Whether anything holds the screen on now.
			 */
			keepAwake: function ( name, on ) {
				if ( 'string' === typeof name && '' !== name ) {
					if ( false === on ) {
						delete held[ name ];
					} else {
						held[ name ] = true;
					}
				}
				if ( holding() ) {
					acquire();
				} else if ( sentinel ) {
					drop( sentinel );
					sentinel = null;
				}
				return holding();
			},
			isAwake: function () {
				return null !== sentinel;
			},
		};
	}

	/**
	 * Ask a worker which release it serves.
	 *
	 * @param {ServiceWorker|null} worker The worker.
	 * @param {Object}             env    `channel()` and `timer( fn, ms )`.
	 * @return {Promise<string|null>} Its cache name, or null without an answer.
	 */
	function ask( worker, env ) {
		if ( ! worker || 'function' !== typeof worker.postMessage ) {
			return Promise.resolve( null );
		}
		return new Promise( function ( resolve ) {
			var channel = env.channel();
			env.timer( function () {
				resolve( null );
			}, ANSWER );
			channel.port1.onmessage = function ( event ) {
				var release = event.data && event.data.release;
				resolve( 'string' === typeof release && '' !== release ? release : null );
			};
			worker.postMessage( { type: 'site-pwa-release' }, [ channel.port2 ] );
		} );
	}

	/**
	 * Watch the app's returns to sight and reload it onto a new release.
	 *
	 * @param {Object} env `doc`, `release` (the page's own), `now()`,
	 *                     `registration()` (a promise of the worker's
	 *                     registration or null), `isBusy()`, `reload()`,
	 *                     `session` (storage or null), `channel()` and
	 *                     `timer( fn, ms )`.
	 * @return {{hide: function(): void, show: function(): Promise<boolean>}} The watcher.
	 */
	function watch( env ) {
		var doc = env.doc;
		var hiddenAt = 0;
		var pending = null;

		function read() {
			try {
				return env.session ? env.session.getItem( RELOADED ) : null;
			} catch {
				return null;
			}
		}

		function write( value ) {
			try {
				if ( env.session ) {
					env.session.setItem( RELOADED, value );
				}
			} catch {
				// Storage refused: the reload still happens at most once per return.
			}
		}

		function busy() {
			return env.isBusy() || doc.documentElement.classList.contains( LOCKED );
		}

		/** The release the site serves now, after asking the worker for an update. */
		function latest() {
			return env.registration().then( function ( registration ) {
				if ( ! registration ) {
					return null;
				}
				return registration.update().then( function () {
					return ask( registration.installing || registration.waiting || registration.active, env );
				} );
			} );
		}

		function hide() {
			hiddenAt = env.now();
		}

		/**
		 * Back in sight.
		 *
		 * @return {Promise<boolean>} Whether the page is reloading.
		 */
		function show() {
			var away = hiddenAt ? env.now() - hiddenAt : 0;
			hiddenAt = 0;
			if ( ! env.release || ( null === pending && away < AWAY ) ) {
				return Promise.resolve( false );
			}
			var found = null !== pending ? Promise.resolve( pending ) : latest();
			return found.then( function ( release ) {
				pending = null;
				// The same release, no answer, or one this tab already reloaded
				// for (a cached page still printing the old one): nothing to do.
				if ( ! release || release === env.release || release === read() ) {
					return false;
				}
				// Busy, or out of sight again: wait for a later return.
				if ( busy() || 'hidden' === doc.visibilityState ) {
					pending = release;
					return false;
				}
				write( release );
				env.reload();
				return true;
			} ).catch( function () {
				// Offline, or the worker is gone: the app keeps working as it is.
				return false;
			} );
		}

		doc.addEventListener( 'visibilitychange', function () {
			if ( 'hidden' === doc.visibilityState ) {
				hide();
			} else {
				show();
			}
		} );

		return { hide: hide, show: show };
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { AWAY: AWAY, holders: holders, awake: awake, ask: ask, watch: watch };
		return;
	}

	document.addEventListener( 'click', function ( event ) {
		if ( event.defaultPrevented || 0 !== event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
			return;
		}
		var link = event.target && event.target.closest ? event.target.closest( 'a[href]' ) : null;
		if ( ! link || link.hasAttribute( 'download' ) ) {
			return;
		}
		var url;
		try {
			url = new URL( link.getAttribute( 'href' ), window.location.href );
		} catch {
			return;
		}
		if ( ( 'http:' !== url.protocol && 'https:' !== url.protocol ) || url.origin === window.location.origin ) {
			return;
		}
		link.setAttribute( 'target', '_blank' );
		link.setAttribute( 'rel', 'noopener noreferrer' );
	} );

	// The busy and wake hooks exist whether or not the browser has a worker
	// or a wake lock, so a screen can call them without checking for one.
	var hook = holders();
	window.SitePwa = window.SitePwa || {};
	window.SitePwa.busy = hook.busy;
	window.SitePwa.isBusy = hook.isBusy;
	var wake = awake( { doc: document, lock: navigator.wakeLock || null } );
	window.SitePwa.keepAwake = wake.keepAwake;
	window.SitePwa.isAwake = wake.isAwake;

	var tag = document.currentScript;
	if ( ! tag || ! ( 'serviceWorker' in navigator ) ) {
		return;
	}
	var sw = tag.getAttribute( 'data-sw' );
	var scope = tag.getAttribute( 'data-scope' );
	var registered = null;

	window.addEventListener( 'load', function () {
		registered = navigator.serviceWorker.register( sw, { scope: scope } ).catch( function () {
			// The app still works as a web page without its worker.
			return null;
		} );
	} );

	if ( 'function' !== typeof window.MessageChannel ) {
		return;
	}
	var session = null;
	try {
		session = window.sessionStorage;
	} catch {
		// Storage refused: see watch().
	}
	watch( {
		doc: document,
		release: tag.getAttribute( 'data-release' ) || '',
		now: function () {
			return Date.now();
		},
		registration: function () {
			return registered || Promise.resolve( null );
		},
		isBusy: hook.isBusy,
		reload: function () {
			window.location.reload();
		},
		session: session,
		channel: function () {
			return new window.MessageChannel();
		},
		timer: function ( fn, ms ) {
			return window.setTimeout( fn, ms );
		},
	} );
}() );

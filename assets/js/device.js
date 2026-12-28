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
 * - `SitePwa.installed()` answers at once whether the page runs as the
 *   installed app, the one check every script in the app shares.
 * - A hold is the other shape: something a screen keeps on by a name of its
 *   own until it lets go (`busy()`, `keepAwake()`). It answers at once
 *   whether anything holds it, because the caller cannot wait on a state
 *   the browser may take back at any time.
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

	/**
	 * The vendored QR decoder (#231), relative to the plugin's root. The
	 * address is built from this file's own, never read from the page, so no
	 * text in the document can name the script it loads; FrameTest holds it
	 * to `Frame::JSQR_VERSION`.
	 */
	var JSQR = 'libs/js/jsqr-1.4.0.min.js';

	/** How long the frame's notice stays up, in milliseconds. */
	var NOTICE = 2500;

	/** Where this device keeps the Vibration switch (#229): `0` is off, absent is on. */
	var VIBRATE_KEY = 'site-pwa-vibrate';

	/** The longest step of a vibration pattern, and the most steps, the app passes on. */
	var VIBRATE_STEP = 5000;
	var VIBRATE_STEPS = 10;

	/** How often the camera's picture is read while scanning, in milliseconds. */
	var SCAN_EVERY = 200;

	/**
	 * What a camera's name says about the way it faces, in the words devices
	 * use (English and Portuguese), for a browser that does not say it.
	 */
	var CAMERA_NAMES = {
		environment: /back|rear|environment|traseira|traseiro/i,
		user: /front|user|frontal|facetime|selfie/i,
	};

	/** The widest picture the fallback decoder reads, in pixels. */
	var SCAN_WIDTH = 640;

	/** Where this device keeps the Notifications from screens switch (#261): `0` is off, absent is on. */
	var NOTIFY_KEY = 'site-pwa-notify';

	/** The longest title and body a local notification shows, in characters. */
	var NOTIFY_TITLE_MAX = 80;
	var NOTIFY_BODY_MAX = 240;

	/** Where this device keeps the Location switch (#233): `0` is off, absent is on. */
	var LOCATE_KEY = 'site-pwa-locate';

	/** How long a position may take, by default and at most, and the oldest cached one taken by default, in milliseconds. */
	var LOCATE_TIMEOUT = 15000;
	var LOCATE_TIMEOUT_MAX = 60000;
	var LOCATE_AGE = 60000;

	/** Where this device keeps the Motion sensors switch (#235): `0` is off, absent is on. */
	var MOTION_KEY = 'site-pwa-motion';

	/** The shortest gap between two readings handed to a screen, by default and at least, in milliseconds. */
	var MOTION_EVERY = 100;
	var MOTION_EVERY_MIN = 16;

	/** Where this device keeps the Microphone level switch (#237): `0` is off, absent is on. */
	var AUDIO_KEY = 'site-pwa-microphone';

	/** The shortest gap between two sound levels handed to a screen, by default and at least, in milliseconds. */
	var AUDIO_EVERY = 100;
	var AUDIO_EVERY_MIN = 50;

	/** How long the page may hold the focus back with nothing chosen before a picker counts as closed, in milliseconds. */
	var PICK_SETTLE = 1000;

	/** How long the page waits for the files it was opened with before it answers none (#249), in milliseconds. */
	var OPEN_SETTLE = 1000;

	/** What every key `SitePwa.store()` writes starts with (#241), before the owner, the namespace and the key. */
	var STORE_PREFIX = 'site-pwa-store:';

	/** The longest value one key holds, in characters of its JSON, and the longest key. */
	var STORE_VALUE_MAX = 65536;
	var STORE_KEY_MAX = 100;

	/** A namespace: the caller's slug, lowercase letters, digits, `-` and `_`, at most 40 characters. */
	var STORE_NAMESPACE = /^[a-z0-9][a-z0-9_-]{0,39}$/;

	/** The name a kiosk keeps the screen lit by, and the class `<html>` carries while it runs (#243). */
	var KIOSK = 'site-pwa-kiosk';

	// How long speak() waits for a voice list a browser fills late, and the
	// bounds of its rate.
	var SPEAK_WAIT = 2000;
	// How long an utterance may take to start before the queue is taken as
	// stuck, reset and the utterance given once more (#348).
	var SPEAK_START_WAIT = 4000;
	var SPEAK_RATE_MIN = 0.5;
	var SPEAK_RATE_MAX = 2;

	/** The orientations a kiosk locks to. */
	var KIOSK_ORIENTATIONS = [ 'landscape', 'portrait' ];

	/** The event that tells the app the person leaves it on purpose (a share sheet). */
	var LEAVING = 'site-pwa-leaving';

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
	 * The fallback decoder's address, from the address this file was served
	 * at (`assets/js/device.js` or its `.min`): the plugin's own copy, two
	 * folders up. Anything else answers empty, and the decoder is not loaded.
	 *
	 * @param {string} script This file's address.
	 * @return {string} The decoder's address.
	 */
	function decoderUrl( script ) {
		if ( 'string' !== typeof script || '' === script || 'function' !== typeof URL ) {
			return '';
		}
		try {
			var own = new URL( script );
			if ( ! /\/assets\/js\/device(\.min)?\.js$/.test( own.pathname ) ) {
				return '';
			}
			return new URL( '../../' + JSQR, own.origin + own.pathname ).href;
		} catch {
			return '';
		}
	}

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
		var doc = env.document || {};
		function copy() {
			return ( !! nav.clipboard && 'function' === typeof nav.clipboard.writeText ) || 'function' === typeof doc.execCommand;
		}
		return {
			keepAwake: function () {
				return !! nav.wakeLock && 'function' === typeof nav.wakeLock.request;
			},
			copy: copy,
			vibrate: function () {
				return 'function' === typeof nav.vibrate;
			},
			locate: function () {
				return !! nav.geolocation && 'function' === typeof nav.geolocation.getCurrentPosition;
			},
			audioLevel: function () {
				return !! nav.mediaDevices && 'function' === typeof nav.mediaDevices.getUserMedia && 'function' === typeof env.AudioContext;
			},
			pickFile: function () {
				return 'function' === typeof doc.createElement && !! doc.body;
			},
			motion: function () {
				return 'function' === typeof env.DeviceMotionEvent && !! env.window && 'function' === typeof env.window.addEventListener;
			},
			scan: function () {
				return !! nav.mediaDevices && 'function' === typeof nav.mediaDevices.getUserMedia;
			},
			qrReader: function () {
				return 'function' === typeof env.BarcodeDetector || ( 'string' === typeof env.decoder && '' !== env.decoder );
			},
			share: function () {
				return 'function' === typeof nav.share || copy();
			},
			notify: function () {
				return 'function' === typeof env.Notification;
			},
			speak: function () {
				return !! env.speechSynthesis && 'function' === typeof env.speechSynthesis.speak && 'function' === typeof env.SpeechSynthesisUtterance;
			},
			openedFiles: function () {
				return !! env.window && !! env.window.launchQueue && 'function' === typeof env.window.launchQueue.setConsumer;
			},
			kiosk: function () {
				var root = doc.documentElement;
				return ( !! root && ( 'function' === typeof root.requestFullscreen || 'function' === typeof root.webkitRequestFullscreen ) ) || installed( env );
			},
			store: function () {
				if ( ! env.storage || 'string' !== typeof env.owner || '' === env.owner ) {
					return false;
				}
				try {
					env.storage.setItem( 'site-pwa-store-probe', '1' );
					env.storage.removeItem( 'site-pwa-store-probe' );
					return true;
				} catch {
					return false;
				}
			},
		};
	}

	/**
	 * A language tag in one shape: lower case, `-` between its parts.
	 *
	 * @param {string} tag A tag, such as `pt_BR` or `pt-BR`.
	 * @return {string} The tag, such as `pt-br`.
	 */
	function langTag( tag ) {
		return String( tag || '' ).replace( '_', '-' ).toLowerCase();
	}

	/**
	 * The voice for a language (#259): one of the same region first, then
	 * any voice of the language; within them a voice on the device before
	 * one served over the network, and the device's default first (#348).
	 * read-aloud.js picks the same way inside the frame.
	 *
	 * @param {Array}  voices The device's voices.
	 * @param {string} lang   The language, such as `pt-BR`.
	 * @return {SpeechSynthesisVoice|null} A voice, or null.
	 */
	function pickVoice( voices, lang ) {
		var want = langTag( lang );
		var base = want.split( '-' )[ 0 ];
		if ( ! base ) {
			return null;
		}
		var exact = [];
		var near = [];
		( voices || [] ).forEach( function ( voice ) {
			var tag = langTag( voice && voice.lang );
			if ( tag === want ) {
				exact.push( voice );
			} else if ( tag.split( '-' )[ 0 ] === base ) {
				near.push( voice );
			}
		} );
		var list = exact.length ? exact : near;
		var best = null;
		var rank = 4;
		list.forEach( function ( voice ) {
			// A network voice (`localService` false) is the one that goes
			// silent without an error (#348): the device's own voices first.
			var local = false !== voice.localService;
			var score = ( local ? 0 : 2 ) + ( voice.default ? 0 : 1 );
			if ( score < rank ) {
				best = voice;
				rank = score;
			}
		} );
		return best;
	}

	/**
	 * Every key `SitePwa.store()` wrote on this phone, whoever's.
	 *
	 * @param {Storage|null} storage Local storage.
	 * @return {string[]} The keys.
	 */
	function storedKeys( storage ) {
		var found = [];
		try {
			var count = storage ? storage.length : 0;
			for ( var i = 0; i < count; i++ ) {
				var key = storage.key( i );
				if ( 'string' === typeof key && 0 === key.indexOf( STORE_PREFIX ) ) {
					found.push( key );
				}
			}
		} catch {
			// Storage refused: nothing to list.
		}
		return found;
	}

	/**
	 * Remove what `SitePwa.store()` kept for anyone but the owner (#241): on
	 * each load, so one account never reads what another left on a shared
	 * phone, and with no owner (a visitor, a sign-out) everything.
	 *
	 * @param {Storage|null} storage Local storage.
	 * @param {string}       owner   The signed-in account's hash, or empty.
	 * @return {number} How many keys were removed.
	 */
	function prune( storage, owner ) {
		var mine = owner ? STORE_PREFIX + owner + ':' : null;
		var removed = 0;
		storedKeys( storage ).forEach( function ( key ) {
			if ( mine && 0 === key.indexOf( mine ) ) {
				return;
			}
			try {
				storage.removeItem( key );
				removed++;
			} catch {
				// Storage refused: the next load tries again.
			}
		} );
		return removed;
	}

	/**
	 * A vibration pattern the app passes on: a number or a list of numbers
	 * (on, off, on…, in milliseconds), each step rounded and held to
	 * `VIBRATE_STEP`, at most `VIBRATE_STEPS` steps.
	 *
	 * @param {number|number[]} value The pattern.
	 * @return {number[]|null} The pattern, or null when it is not one.
	 */
	function pattern( value ) {
		var steps = 'number' === typeof value ? [ value ] : value;
		if ( ! Array.isArray( steps ) || 0 === steps.length || steps.length > VIBRATE_STEPS ) {
			return null;
		}
		var clean = [];
		for ( var i = 0; i < steps.length; i++ ) {
			if ( 'number' !== typeof steps[ i ] || ! isFinite( steps[ i ] ) || steps[ i ] < 0 ) {
				return null;
			}
			clean.push( Math.min( VIBRATE_STEP, Math.round( steps[ i ] ) ) );
		}
		return clean;
	}

	/**
	 * An error a helper rejects with to answer one of the contract's codes.
	 *
	 * @param {string} error One of ERRORS.
	 * @return {Error} The error.
	 */
	function refusal( error ) {
		return Object.assign( new Error( error ), { siteError: error } );
	}

	/**
	 * Whether the page runs as the installed app: `display-mode: standalone`,
	 * or iOS's own `navigator.standalone`. A page opened in a browser tab, or
	 * from a link inside another app, is not.
	 *
	 * @param {Object} env `navigator` and `matchMedia`.
	 * @return {boolean} Whether it runs installed.
	 */
	function installed( env ) {
		try {
			if ( env.navigator && true === env.navigator.standalone ) {
				return true;
			}
			return 'function' === typeof env.matchMedia && true === env.matchMedia( '(display-mode: standalone)' ).matches;
		} catch {
			return false;
		}
	}

	/**
	 * Copy text through a hidden selection, for a browser whose Clipboard API
	 * is missing or refused (an insecure context, an old WebView).
	 *
	 * @param {Document} doc  The document.
	 * @param {string}   text The text.
	 * @return {boolean} Whether the browser says it copied.
	 */
	function selectionCopy( doc, text ) {
		if ( ! doc || 'function' !== typeof doc.execCommand || ! doc.body ) {
			return false;
		}
		var before = doc.activeElement;
		var field = doc.createElement( 'textarea' );
		field.value = text;
		field.setAttribute( 'readonly', '' );
		field.setAttribute( 'aria-hidden', 'true' );
		field.style.position = 'fixed';
		field.style.top = '-1000px';
		field.style.opacity = '0';
		doc.body.appendChild( field );
		var copied = false;
		try {
			field.select();
			copied = true === doc.execCommand( 'copy' );
		} catch {
			copied = false;
		}
		doc.body.removeChild( field );
		if ( before && 'function' === typeof before.focus ) {
			before.focus();
		}
		return copied;
	}

	/**
	 * Show the frame's short notice (`[data-site-pwa-toast]`) with the text in
	 * one of its attributes. A page without it shows nothing.
	 *
	 * @param {Document} doc   The document.
	 * @param {string}   key   The attribute holding the translated text.
	 * @param {*}        value Put in place of the text's `%s`, when given.
	 */
	function notice( doc, key, value ) {
		var toast = doc && 'function' === typeof doc.querySelector ? doc.querySelector( '[data-site-pwa-toast]' ) : null;
		var text = toast ? toast.getAttribute( key ) : '';
		if ( ! text ) {
			return;
		}
		if ( undefined !== value ) {
			text = text.replace( '%s', String( value ) );
		}
		toast.textContent = text;
		toast.hidden = false;
		clearTimeout( toast.siteToastTimer );
		toast.siteToastTimer = setTimeout( function () {
			toast.hidden = true;
		}, NOTICE );
	}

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

		if ( ! env.doc || 'function' !== typeof env.doc.addEventListener ) {
			env.doc = { visibilityState: 'hidden', addEventListener: function () {} };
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
		// A helper's own refusal names its code.
		if ( err && 'string' === typeof err.siteError ) {
			return fail( err.siteError ).error;
		}
		switch ( err && err.name ) {
			case 'NotAllowedError':
			case 'SecurityError':
			case 'PermissionDeniedError':
				return ERRORS.DENIED;
			case 'AbortError':
				return ERRORS.CANCELLED;
			case 'NotSupportedError':
			case 'NotFoundError':
			case 'OverconstrainedError':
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

		/**
		 * The text on the clipboard: the Clipboard API, then a hidden
		 * selection where it is missing or refused.
		 *
		 * @param {string} text The text.
		 * @return {Promise<void>} Rejects with the browser's error when neither copied.
		 */
		function write( text ) {
			var nav = env.navigator || {};
			var api = nav.clipboard && 'function' === typeof nav.clipboard.writeText
				? Promise.resolve().then( function () {
					return nav.clipboard.writeText( text );
				} )
				: Promise.reject( new Error( 'no clipboard' ) );
			return api.then( function () {}, function ( err ) {
				if ( selectionCopy( env.document, text ) ) {
					return;
				}
				throw err;
			} );
		}

		/**
		 * Copy text, and say so with the frame's notice.
		 *
		 * @param {string} text    The text.
		 * @param {Object} options `notice: false` leaves the message to the caller.
		 * @return {Promise<Object>} The contract's result, value null.
		 */
		function copy( text, options ) {
			return run( 'copy', function () {
				if ( 'string' !== typeof text || '' === text ) {
					throw new Error( 'nothing to copy' );
				}
				return write( text ).then( function () {
					if ( ! options || false !== options.notice ) {
						notice( env.document, 'data-copied' );
					}
					return null;
				} );
			} );
		}

		/**
		 * Share a link or a text: the system sheet, or the link copied where
		 * the browser has no sheet.
		 *
		 * @param {Object} data `title`, `text` and `url`; a string each.
		 * @return {Promise<Object>} The contract's result, value `{ via: 'sheet' | 'copy' }`.
		 */
		function share( data ) {
			return run( 'share', function () {
				var given = {};
				[ 'title', 'text', 'url' ].forEach( function ( key ) {
					if ( data && 'string' === typeof data[ key ] && '' !== data[ key ] ) {
						given[ key ] = data[ key ];
					}
				} );
				if ( ! given.url && ! given.text ) {
					throw new Error( 'nothing to share' );
				}
				var nav = env.navigator || {};
				var sheet = 'function' === typeof nav.share && ( 'function' !== typeof nav.canShare || nav.canShare( given ) );
				if ( sheet ) {
					// The sheet takes the app out of sight on purpose: the lock
					// must not ask again on the way back.
					leaving();
					return nav.share( given ).then( function () {
						return { via: 'sheet' };
					} );
				}
				return write( given.url || given.text ).then( function () {
					notice( env.document, given.url ? 'data-link-copied' : 'data-copied' );
					return { via: 'copy' };
				} );
			} );
		}

		/**
		 * Whether the person turned a helper off on this device, under
		 * More → Preferences → Permissions.
		 *
		 * @param {string} key The switch's storage key.
		 * @return {boolean} Whether it is off.
		 */
		function switchedOff( key ) {
			try {
				return !! env.storage && '0' === env.storage.getItem( key );
			} catch {
				return false;
			}
		}

		var vibrated = false;

		/**
		 * Vibrate the phone, unless the person turned vibration off on this
		 * device (More → Preferences), which answers `denied`.
		 *
		 * @param {number|number[]} value The pattern, in milliseconds.
		 * @return {Promise<Object>} The contract's result, value null.
		 */
		function vibrate( value ) {
			return run( 'vibrate', function () {
				var steps = pattern( value );
				if ( ! steps ) {
					throw refusal( ERRORS.FAILED );
				}
				if ( switchedOff( VIBRATE_KEY ) ) {
					throw refusal( ERRORS.DENIED );
				}
				// The browser answers false when a policy refuses (no tap yet).
				if ( true !== env.navigator.vibrate( steps ) ) {
					throw refusal( ERRORS.DENIED );
				}
				vibrated = true;
				return null;
			} );
		}

		// A pattern still running when the app goes out of sight stops.
		if ( env.document && 'function' === typeof env.document.addEventListener ) {
			env.document.addEventListener( 'visibilitychange', function () {
				if ( vibrated && 'hidden' === env.document.visibilityState ) {
					vibrated = false;
					try {
						env.navigator.vibrate( 0 );
					} catch {
						// Nothing to stop.
					}
				}
			} );
		}

		/**
		 * A text made plain and cut, for a notification.
		 *
		 * @param {*}      value The text.
		 * @param {number} max   The most characters.
		 * @return {string} The plain text.
		 */
		function plainText( value, max ) {
			if ( 'string' !== typeof value ) {
				return '';
			}
			// Tags go until none is left, so a nested '<<b>script>' cannot
			// leave a tag behind.
			var text = value;
			var before;
			do {
				before = text;
				text = text.replace( /<[^>]*>/g, '' );
			} while ( text !== before );
			text = text.replace( /\s+/g, ' ' ).trim();
			return text.length > max ? text.slice( 0, max - 1 ).trimEnd() + '…' : text;
		}

		/**
		 * An address on this site, or '' for anything else.
		 *
		 * @param {*} value The address.
		 * @return {string} The absolute address.
		 */
		function sameSite( value ) {
			var here = env.window && env.window.location ? env.window.location : null;
			if ( 'string' !== typeof value || '' === value || ! here ) {
				return '';
			}
			try {
				var url = new URL( value, here.href );
				return url.origin === here.origin && /^https?:$/.test( url.protocol ) ? url.href : '';
			} catch {
				return '';
			}
		}

		/**
		 * Show a notification from the page itself (#261), for a screen open
		 * in the background: the person's consent is the browser's permission,
		 * asked on the first call made inside a tap (#295). Without a gesture it
		 * answers `denied` without asking, because a prompt nobody asked for
		 * makes the browser treat the whole site's prompts as abusive. The
		 * Notifications from screens switch (More → Preferences) answers
		 * `denied` without asking. It goes through the page's service worker
		 * where there is one, because Android shows no `new Notification`.
		 *
		 * @param {Object} message `title`, and optionally `body`, `tag` and `url` (on this site).
		 * @return {Promise<Object>} The contract's result, value null.
		 */
		function notify( message ) {
			return run( 'notify', function () {
				var given = message || {};
				var title = plainText( given.title, NOTIFY_TITLE_MAX );
				if ( '' === title ) {
					throw refusal( ERRORS.FAILED );
				}
				if ( switchedOff( NOTIFY_KEY ) ) {
					throw refusal( ERRORS.DENIED );
				}
				var Note = env.Notification;
				var ask = 'default' === Note.permission && 'function' === typeof Note.requestPermission;
				var activation = ( env.navigator || {} ).userActivation;
				if ( ask && activation && ! activation.isActive ) {
					throw refusal( ERRORS.DENIED );
				}
				var asked = ask ? Note.requestPermission() : Note.permission;
				var url = sameSite( given.url );
				var options = { body: plainText( given.body, NOTIFY_BODY_MAX ), data: url ? { url: url } : {} };
				if ( 'string' === typeof given.tag && '' !== given.tag ) {
					options.tag = given.tag;
				}
				return Promise.resolve( asked ).then( function ( permission ) {
					if ( 'granted' !== permission ) {
						throw refusal( ERRORS.DENIED );
					}
					var workers = env.navigator && env.navigator.serviceWorker;
					var found = workers && 'function' === typeof workers.getRegistration ? workers.getRegistration() : null;
					return Promise.resolve( found ).catch( function () {
						return null;
					} ).then( function ( registration ) {
						if ( registration && 'function' === typeof registration.showNotification ) {
							return registration.showNotification( title, options );
						}
						var shown = new Note( title, options );
						shown.onclick = function () {
							shown.close();
							if ( env.window && 'function' === typeof env.window.focus ) {
								env.window.focus();
							}
							if ( url ) {
								env.window.location.assign( url );
							}
						};
						return null;
					} ).then( function () {
						return null;
					} );
				} );
			} );
		}

		var scanning = false;
		var decoder = null;

		/**
		 * The fallback decoder (#231), loaded once, on the first scan of a
		 * browser without `BarcodeDetector` (an iPhone): the vendored jsQR the
		 * address `env.decoder` carries, built from this file's own.
		 *
		 * @param {string} url The decoder's address.
		 * @return {Promise<Function>} jsQR.
		 */
		function fallback( url ) {
			if ( ! decoder ) {
				decoder = ( env.load || load )( url ).catch( function ( err ) {
					decoder = null;
					throw err;
				} );
			}
			return decoder;
		}

		/**
		 * Load a script of the app's and answer the global it defines.
		 *
		 * @param {string} url The script.
		 * @return {Promise<Function>} `window.jsQR`.
		 */
		function load( url ) {
			return new Promise( function ( resolve, reject ) {
				var tag = env.document.createElement( 'script' );
				tag.src = url;
				tag.async = true;
				tag.onload = function () {
					if ( 'function' === typeof window.jsQR ) {
						resolve( window.jsQR );
					} else {
						reject( new Error( 'no decoder' ) );
					}
				};
				tag.onerror = function () {
					reject( new Error( 'no decoder' ) );
				};
				env.document.head.appendChild( tag );
			} );
		}

		/**
		 * A reader of one video frame: `BarcodeDetector` where the browser has
		 * it, otherwise the fallback, which reads QR codes only.
		 *
		 * @param {string[]} formats The formats asked for.
		 * @param {string}   url     The fallback's address.
		 * @return {Promise<function(HTMLVideoElement): Promise<Object|null>>} The reader.
		 */
		function reader( formats, url ) {
			var Native = env.BarcodeDetector;
			if ( 'function' === typeof Native ) {
				return Promise.resolve().then( function () {
					var detector = new Native( { formats: formats } );
					return function ( video ) {
						return detector.detect( video ).then( function ( codes ) {
							var code = codes && codes[ 0 ];
							return code && 'string' === typeof code.rawValue ? { text: code.rawValue, format: String( code.format || formats[ 0 ] ) } : null;
						} );
					};
				} );
			}
			if ( -1 === formats.indexOf( 'qr_code' ) || ! url ) {
				return Promise.reject( refusal( ERRORS.UNSUPPORTED ) );
			}
			return fallback( url ).then( function ( jsQR ) {
				var canvas = env.document.createElement( 'canvas' );
				var context = canvas.getContext( '2d', { willReadFrequently: true } );
				return function ( video ) {
					// A video, an image or a canvas: each names its size differently.
					var width = video.videoWidth || video.naturalWidth || video.width;
					var height = video.videoHeight || video.naturalHeight || video.height;
					if ( ! width || ! height || ! context ) {
						return Promise.resolve( null );
					}
					var scale = Math.min( 1, SCAN_WIDTH / width );
					canvas.width = Math.round( width * scale );
					canvas.height = Math.round( height * scale );
					context.drawImage( video, 0, 0, canvas.width, canvas.height );
					var image = context.getImageData( 0, 0, canvas.width, canvas.height );
					var code = jsQR( image.data, image.width, image.height, { inversionAttempts: 'attemptBoth' } );
					return Promise.resolve( code && 'string' === typeof code.data ? { text: code.data, format: 'qr_code' } : null );
				};
			} );
		}

		/**
		 * The camera a scan asks for, from its options: `user` or the default
		 * `environment`.
		 *
		 * @param {Object} options The scan's options.
		 * @return {string} A `facingMode`.
		 */
		function facingOf( options ) {
			return options && 'user' === options.facing ? 'user' : 'environment';
		}

		/**
		 * The cameras the browser lists, by `deviceId`.
		 *
		 * @param {Object} media `navigator.mediaDevices`.
		 * @return {Promise<string[]>} The ids, [] when the browser cannot list them.
		 */
		function cameras( media ) {
			if ( 'function' !== typeof media.enumerateDevices ) {
				return Promise.resolve( [] );
			}
			return Promise.resolve( media.enumerateDevices() ).then( function ( devices ) {
				return ( devices || [] ).filter( function ( d ) {
					return d && 'videoinput' === d.kind && d.deviceId;
				} ).map( function ( d ) {
					return d.deviceId;
				} );
			}, function () {
				return [];
			} );
		}

		/**
		 * Open the camera that faces the way asked. `ideal` alone is only a
		 * preference: a tablet that does not say which way its cameras face
		 * gets its default one, often the front. So the track is checked, and
		 * when it does not face the way asked, the camera whose name says so
		 * (back, rear, front…) is opened instead, then the exact constraint is
		 * tried; the first camera is kept when nothing tells them apart.
		 *
		 * @param {Object} media  `navigator.mediaDevices`.
		 * @param {string} facing `environment` or `user`.
		 * @return {Promise<MediaStream>} The stream.
		 */
		function openCamera( media, facing ) {
			function open( video ) {
				return media.getUserMedia( { video: video, audio: false } );
			}
			return open( { facingMode: { ideal: facing } } ).then( function ( first ) {
				var track = first && 'function' === typeof first.getVideoTracks ? first.getVideoTracks()[ 0 ] : null;
				var settings = track && 'function' === typeof track.getSettings ? track.getSettings() || {} : {};
				if ( settings.facingMode === facing || 'function' !== typeof media.enumerateDevices ) {
					return first;
				}
				return Promise.resolve( media.enumerateDevices() ).then( function ( devices ) {
					var pick = ( devices || [] ).filter( function ( d ) {
						return d && 'videoinput' === d.kind && d.deviceId && d.deviceId !== settings.deviceId && CAMERA_NAMES[ facing ].test( d.label || '' );
					} )[ 0 ];
					if ( ! pick && ! settings.facingMode ) {
						// Cameras that say nothing of their side: none to prefer.
						return first;
					}
					first.getTracks().forEach( function ( t ) {
						t.stop();
					} );
					var again = pick ? open( { deviceId: { exact: pick.deviceId } } ) : Promise.reject( new Error( 'unnamed' ) );
					return again.catch( function () {
						return open( { facingMode: { exact: facing } } );
					} ).catch( function () {
						return open( { facingMode: { ideal: facing } } );
					} );
				}, function () {
					return first;
				} );
			} );
		}

		/**
		 * Read a code with the camera, in the dialog the frame prints
		 * (`[data-site-pwa-scanner]`), hidden until a scan opens it. The camera
		 * stops when a code is read, the person closes the dialog, or the app
		 * goes out of sight.
		 *
		 * @param {Object} options `formats` (default `[ 'qr_code' ]`),
		 *                         `hint`, a plain text shown under the camera,
		 *                         and `facing`, `environment` (the back
		 *                         camera, the default) or `user` (the front
		 *                         one, for a totem facing the public), and
		 *                         `switchable`, true to show a button that
		 *                         turns to the device's next camera for
		 *                         this scan (#284), off by default.
		 * @return {Promise<Object>} The contract's result, value `{ text, format }`.
		 */
		function scan( options ) {
			return run( 'scan', function () {
				var doc = env.document;
				var box = doc && 'function' === typeof doc.querySelector ? doc.querySelector( '[data-site-pwa-scanner]' ) : null;
				if ( ! box ) {
					throw refusal( ERRORS.UNSUPPORTED );
				}
				if ( scanning ) {
					throw refusal( ERRORS.FAILED );
				}
				var formats = options && Array.isArray( options.formats ) && options.formats.length > 0
					? options.formats.filter( function ( f ) {
						return 'string' === typeof f;
					} )
					: [ 'qr_code' ];
				var video = box.querySelector( 'video' );
				var hint = box.querySelector( '[data-scanner-hint]' );
				var close = box.querySelector( '[data-scanner-close]' );
				var turn = box.querySelector( '[data-scanner-switch]' );
				var side = facingOf( options );
				var media = env.navigator.mediaDevices;
				var before = doc.activeElement;
				var stream = null;
				var turning = false;
				var timer = null;
				var settled = false;
				var later = env.timer || setTimeout;
				var stop = env.clearTimer || clearTimeout;
				scanning = true;

				if ( hint ) {
					hint.textContent = options && 'string' === typeof options.hint && '' !== options.hint
						? options.hint
						: box.getAttribute( 'data-hint' ) || '';
				}
				box.hidden = false;
				hook.busy( 'site-pwa-scan', true );
				wake.keepAwake( 'site-pwa-scan', true );
				if ( close && 'function' === typeof close.focus ) {
					close.focus();
				}

				return new Promise( function ( resolve, reject ) {
					function finish( error, value ) {
						if ( settled ) {
							return;
						}
						settled = true;
						scanning = false;
						stop( timer );
						if ( stream && 'function' === typeof stream.getTracks ) {
							stream.getTracks().forEach( function ( track ) {
								track.stop();
							} );
						}
						if ( video ) {
							video.srcObject = null;
						}
						box.hidden = true;
						hook.busy( 'site-pwa-scan', false );
						wake.keepAwake( 'site-pwa-scan', false );
						doc.removeEventListener( 'visibilitychange', hidden );
						doc.removeEventListener( 'keydown', escape );
						if ( close ) {
							close.removeEventListener( 'click', cancel );
						}
						if ( turn ) {
							turn.hidden = true;
							turn.removeEventListener( 'click', other );
						}
						if ( before && 'function' === typeof before.focus ) {
							before.focus();
						}
						if ( error ) {
							reject( error );
						} else {
							resolve( value );
						}
					}
					function cancel() {
						finish( refusal( ERRORS.CANCELLED ) );
					}
					function show( next ) {
						stream = next;
						if ( video ) {
							video.srcObject = next;
							Promise.resolve( video.play() ).catch( function () {} );
						}
					}
					// The switch (#284): the next camera the browser lists, for
					// this scan only, so the next one opens the side asked
					// again; a camera that does not open is replaced by it.
					function other() {
						if ( turning || settled ) {
							return;
						}
						turning = true;
						var track = stream && 'function' === typeof stream.getVideoTracks ? stream.getVideoTracks()[ 0 ] : null;
						var current = track && 'function' === typeof track.getSettings ? ( track.getSettings() || {} ).deviceId : '';
						cameras( media ).then( function ( ids ) {
							var next = ids[ ( ids.indexOf( current ) + 1 ) % ids.length ];
							if ( ! next || next === current ) {
								return null;
							}
							var old = stream;
							if ( old && 'function' === typeof old.getTracks ) {
								old.getTracks().forEach( function ( t ) {
									t.stop();
								} );
							}
							return media.getUserMedia( { video: { deviceId: { exact: next } }, audio: false } ).then( function ( fresh ) {
								if ( settled ) {
									fresh.getTracks().forEach( function ( t ) {
										t.stop();
									} );
									return;
								}
								show( fresh );
							}, function () {
								return openCamera( media, side ).then( function ( back ) {
									if ( settled ) {
										back.getTracks().forEach( function ( t ) {
											t.stop();
										} );
										return;
									}
									show( back );
								} );
							} );
						} ).catch( function ( err ) {
							finish( err );
						} ).then( function () {
							turning = false;
						} );
					}
					function hidden() {
						if ( 'hidden' === doc.visibilityState ) {
							cancel();
						}
					}
					function escape( event ) {
						if ( 'Escape' === event.key ) {
							cancel();
						}
					}
					doc.addEventListener( 'visibilitychange', hidden );
					doc.addEventListener( 'keydown', escape );
					if ( close ) {
						close.addEventListener( 'click', cancel );
					}

					Promise.resolve()
						.then( function () {
							return openCamera( media, side );
						} )
						.then( function ( opened ) {
							stream = opened;
							if ( settled ) {
								// Closed while the browser asked for the camera.
								finish( refusal( ERRORS.CANCELLED ) );
								opened.getTracks().forEach( function ( track ) {
									track.stop();
								} );
								return null;
							}
							show( opened );
							if ( turn && options && true === options.switchable ) {
								cameras( media ).then( function ( ids ) {
									if ( ids.length > 1 && ! settled ) {
										turn.hidden = false;
										turn.addEventListener( 'click', other );
									}
								} );
							}
							return reader( formats, env.decoder );
						} )
						.then( function ( read ) {
							if ( ! read || settled ) {
								return;
							}
							( function tick() {
								timer = later( function () {
									if ( settled ) {
										return;
									}
									Promise.resolve( video && video.readyState >= 2 ? read( video ) : null ).then( function ( found ) {
										if ( found ) {
											finish( null, found );
											vibrate( 60 );
										} else if ( ! settled ) {
											tick();
										}
									}, function () {
										if ( ! settled ) {
											tick();
										}
									} );
								}, SCAN_EVERY );
							}() );
						} )
						.catch( function ( err ) {
							finish( err );
						} );
				} );
			} );
		}

		/**
		 * The decoder alone, for a screen that draws its own camera (#251): a
		 * terminal reading one code after another inside its own view.
		 * `detect( source )` takes a video, an image or a canvas and resolves
		 * `{ text, format }`, or null when it holds no code. Where the browser
		 * has no `BarcodeDetector`, the app's decoder is loaded once, and reads
		 * QR codes only.
		 *
		 * @param {Object} options `formats`, default `[ 'qr_code' ]`.
		 * @return {Promise<Object>} The contract's result, value `{ detect }`.
		 */
		function qrReader( options ) {
			return run( 'qrReader', function () {
				var formats = options && Array.isArray( options.formats ) && options.formats.length > 0
					? options.formats.filter( function ( f ) {
						return 'string' === typeof f;
					} )
					: [ 'qr_code' ];
				return reader( formats, env.decoder ).then( function ( read ) {
					return { detect: read };
				} );
			} );
		}

		var locating = false;

		/**
		 * The browser's answer for the location permission: `granted`,
		 * `denied`, or `prompt` while it is still to be asked or the browser
		 * cannot say.
		 *
		 * @return {Promise<string>} The state.
		 */
		function permission() {
			var nav = env.navigator || {};
			if ( ! nav.permissions || 'function' !== typeof nav.permissions.query ) {
				return Promise.resolve( 'prompt' );
			}
			return Promise.resolve()
				.then( function () {
					return nav.permissions.query( { name: 'geolocation' } );
				} )
				.then( function ( status ) {
					var state = status && status.state;
					return 'granted' === state || 'denied' === state ? state : 'prompt';
				}, function () {
					return 'prompt';
				} );
		}

		/**
		 * The app's explanation before the browser asks (#233): the frame's
		 * dialog (`[data-site-pwa-locate]`) with the screen's reason, Continue
		 * and Not now. Not now, Escape or the app going out of sight answer
		 * `cancelled`; a page without the dialog goes straight to the browser.
		 *
		 * @param {string} reason The screen's reason, plain text.
		 * @return {Promise<void>} Resolves on Continue.
		 */
		function explain( reason ) {
			var doc = env.document;
			var box = doc && 'function' === typeof doc.querySelector ? doc.querySelector( '[data-site-pwa-locate]' ) : null;
			if ( ! box ) {
				return Promise.resolve();
			}
			var text = box.querySelector( '[data-locate-reason]' );
			var go = box.querySelector( '[data-locate-continue]' );
			var no = box.querySelector( '[data-locate-cancel]' );
			var before = doc.activeElement;
			if ( text ) {
				text.textContent = 'string' === typeof reason && '' !== reason ? reason : box.getAttribute( 'data-reason' ) || '';
			}
			box.hidden = false;
			hook.busy( 'site-pwa-locate', true );
			if ( go && 'function' === typeof go.focus ) {
				go.focus();
			}
			return new Promise( function ( resolve, reject ) {
				function done( yes ) {
					box.hidden = true;
					hook.busy( 'site-pwa-locate', false );
					if ( go ) {
						go.removeEventListener( 'click', accept );
					}
					if ( no ) {
						no.removeEventListener( 'click', dismiss );
					}
					doc.removeEventListener( 'keydown', key );
					doc.removeEventListener( 'visibilitychange', hide );
					if ( before && 'function' === typeof before.focus ) {
						before.focus();
					}
					if ( yes ) {
						resolve();
					} else {
						reject( refusal( ERRORS.CANCELLED ) );
					}
				}
				function accept() {
					done( true );
				}
				function dismiss() {
					done( false );
				}
				function key( event ) {
					if ( 'Escape' === event.key ) {
						done( false );
					}
				}
				function hide() {
					if ( 'hidden' === doc.visibilityState ) {
						done( false );
					}
				}
				if ( go ) {
					go.addEventListener( 'click', accept );
				}
				if ( no ) {
					no.addEventListener( 'click', dismiss );
				}
				doc.addEventListener( 'keydown', key );
				doc.addEventListener( 'visibilitychange', hide );
			} );
		}

		/**
		 * A whole number of milliseconds within bounds, or the default.
		 *
		 * @param {*}      value    The value given.
		 * @param {number} fallback The default.
		 * @param {number} most     The most allowed.
		 * @return {number} The value.
		 */
		function bounded( value, fallback, most ) {
			return 'number' === typeof value && isFinite( value ) && value >= 0 ? Math.min( most, Math.round( value ) ) : fallback;
		}

		/**
		 * The phone's position (#233), after the app's explanation while the
		 * browser has yet to ask, unless the person turned Location off on
		 * this device. The app sends it nowhere: the screen decides.
		 *
		 * @param {Object} options `reason` (plain text for the explanation),
		 *                         `accuracy` (`high` asks for the GPS),
		 *                         `timeout` and `maxAge` in milliseconds, and
		 *                         `notice: false` to leave the messages to the caller.
		 * @return {Promise<Object>} The contract's result, value `{ latitude, longitude, accuracy, at }`.
		 */
		function locate( options ) {
			var opts = options || {};
			var told = false !== opts.notice;
			return run( 'locate', function () {
				return Promise.resolve().then( function () {
					return position( opts );
				} ).catch( function ( err ) {
					if ( told && err && err.siteNotice ) {
						notice( env.document, err.siteNotice );
					}
					throw err;
				} );
			} );
		}

		/**
		 * The work of `locate()`, rejecting with the contract's code and the
		 * notice that says it.
		 *
		 * @param {Object} opts The options of `locate()`.
		 * @return {Promise<Object>} The position.
		 */
		function position( opts ) {
			if ( switchedOff( LOCATE_KEY ) ) {
				throw Object.assign( refusal( ERRORS.DENIED ), { siteNotice: 'data-locate-off' } );
			}
			if ( locating ) {
				throw refusal( ERRORS.FAILED );
			}
			locating = true;
			return permission()
				.then( function ( state ) {
					if ( 'denied' === state ) {
						throw Object.assign( refusal( ERRORS.DENIED ), { siteNotice: 'data-locate-denied' } );
					}
					return 'granted' === state ? null : explain( opts.reason );
				} )
				.then( function () {
					return new Promise( function ( resolve, reject ) {
						env.navigator.geolocation.getCurrentPosition(
							resolve,
							function ( err ) {
								var denied = err && 1 === err.code;
								reject( Object.assign( refusal( denied ? ERRORS.DENIED : ERRORS.FAILED ), { siteNotice: denied ? 'data-locate-denied' : 'data-locate-failed' } ) );
							},
							{
								enableHighAccuracy: 'high' === opts.accuracy,
								timeout: bounded( opts.timeout, LOCATE_TIMEOUT, LOCATE_TIMEOUT_MAX ),
								maximumAge: bounded( opts.maxAge, LOCATE_AGE, Number.MAX_SAFE_INTEGER ),
							}
						);
					} );
				} )
				.then( function ( found ) {
					locating = false;
					var c = found && found.coords;
					if ( ! c || ! isFinite( c.latitude ) || ! isFinite( c.longitude ) ) {
						throw Object.assign( refusal( ERRORS.FAILED ), { siteNotice: 'data-locate-failed' } );
					}
					return { latitude: c.latitude, longitude: c.longitude, accuracy: isFinite( c.accuracy ) ? c.accuracy : null, at: 'number' === typeof found.timestamp ? found.timestamp : Date.now() };
				}, function ( err ) {
					locating = false;
					throw err;
				} );
		}

		var asked = {};

		/**
		 * The browser's permission for a kind of sensor event (#235). Only
		 * iOS asks, through `requestPermission()`, which must run inside the
		 * caller's tap: it is called before any wait. One request serves
		 * every caller while it is pending, and a grant serves the page.
		 *
		 * @param {Function} Kind `DeviceMotionEvent` or `DeviceOrientationEvent`.
		 * @param {string}   name `motion` or `orientation`.
		 * @return {Promise<void>} Rejects `denied` on a refusal.
		 */
		function sensorPermission( Kind, name ) {
			if ( ! Kind || 'function' !== typeof Kind.requestPermission ) {
				return Promise.resolve();
			}
			if ( ! asked[ name ] ) {
				var request;
				try {
					request = Promise.resolve( Kind.requestPermission() );
				} catch ( err ) {
					request = Promise.reject( err );
				}
				asked[ name ] = request.then( function ( state ) {
					if ( 'granted' !== state ) {
						throw refusal( ERRORS.DENIED );
					}
				} ).catch( function ( err ) {
					// A refusal, or a call outside a tap, is asked again next time.
					delete asked[ name ];
					throw err && err.siteError ? err : refusal( ERRORS.DENIED );
				} );
			}
			return asked[ name ];
		}

		/**
		 * A number from a sensor event, or null where the device gives none.
		 *
		 * @param {*} value The value.
		 * @return {number|null} The number.
		 */
		function reading( value ) {
			return 'number' === typeof value && isFinite( value ) ? value : null;
		}

		/**
		 * Read the phone's motion, or its tilt with `orientation: true`
		 * (#235), unless the person turned Motion sensors off on this device.
		 * On an iPhone, call it from a tap: the app asks the browser once for
		 * every plugin.
		 *
		 * @param {Function} listener Receives each reading: `{ x, y, z, at }`
		 *                            (m/s², gravity included), or
		 *                            `{ alpha, beta, gamma, absolute, at }`.
		 * @param {Object}   options  `orientation` and `every` (milliseconds
		 *                            between two readings).
		 * @return {Promise<Object>} The contract's result, value `{ stop }`.
		 */
		function motion( listener, options ) {
			var opts = options || {};
			return run( 'motion', function () {
				if ( 'function' !== typeof listener ) {
					throw refusal( ERRORS.FAILED );
				}
				if ( switchedOff( MOTION_KEY ) ) {
					throw refusal( ERRORS.DENIED );
				}
				var tilt = true === opts.orientation;
				var Kind = tilt ? env.DeviceOrientationEvent : env.DeviceMotionEvent;
				if ( 'function' !== typeof Kind ) {
					throw refusal( ERRORS.UNSUPPORTED );
				}
				var every = 'number' === typeof opts.every && isFinite( opts.every ) ? Math.max( MOTION_EVERY_MIN, Math.round( opts.every ) ) : MOTION_EVERY;
				return sensorPermission( Kind, tilt ? 'orientation' : 'motion' ).then( function () {
					var win = env.window;
					var type = tilt ? 'deviceorientation' : 'devicemotion';
					var last = -Infinity;
					var stopped = false;
					var clock = env.now || Date.now;
					function handle( event ) {
						var at = clock();
						if ( at - last < every ) {
							return;
						}
						last = at;
						var value;
						if ( tilt ) {
							value = { alpha: reading( event.alpha ), beta: reading( event.beta ), gamma: reading( event.gamma ), absolute: true === event.absolute, at: at };
						} else {
							var a = event.accelerationIncludingGravity || {};
							value = { x: reading( a.x ), y: reading( a.y ), z: reading( a.z ), at: at };
						}
						try {
							listener( value );
						} catch {
							// A screen's error stays the screen's.
						}
					}
					function stop() {
						if ( stopped ) {
							return;
						}
						stopped = true;
						win.removeEventListener( type, handle );
						win.removeEventListener( 'pagehide', stop );
					}
					win.addEventListener( type, handle );
					win.addEventListener( 'pagehide', stop );
					return { stop: stop };
				} );
			} );
		}

		var listening = false;

		/**
		 * Read the room's sound level with the microphone (#237), unless the
		 * person turned Microphone level off on this device. The sound feeds
		 * an analyser only: nothing reaches an output, is recorded or sent.
		 * The microphone stops on `stop()`, when the app goes out of sight,
		 * on `pagehide` and when the track ends.
		 *
		 * @param {Function} listener Receives `{ level, db, at }`: the RMS level
		 *                            from 0 to 1, the same in dBFS.
		 * @param {Object}   options  `every` (milliseconds between two levels)
		 *                            and `onStop( reason )`, reason one of
		 *                            `stopped`, `hidden`, `ended`.
		 * @return {Promise<Object>} The contract's result, value `{ stop }`.
		 */
		function audioLevel( listener, options ) {
			var opts = options || {};
			return run( 'audioLevel', function () {
				if ( 'function' !== typeof listener ) {
					throw refusal( ERRORS.FAILED );
				}
				if ( switchedOff( AUDIO_KEY ) ) {
					throw refusal( ERRORS.DENIED );
				}
				if ( listening ) {
					throw refusal( ERRORS.FAILED );
				}
				listening = true;
				var every = 'number' === typeof opts.every && isFinite( opts.every ) ? Math.max( AUDIO_EVERY_MIN, Math.round( opts.every ) ) : AUDIO_EVERY;
				var later = env.timer || setTimeout;
				var cancel = env.clearTimer || clearTimeout;
				var clock = env.now || Date.now;
				var doc = env.document;
				var win = env.window;
				return env.navigator.mediaDevices.getUserMedia( {
					audio: { echoCancellation: false, noiseSuppression: false, autoGainControl: false },
					video: false,
				} ).then( function ( stream ) {
					var context;
					var source;
					var analyser;
					try {
						context = new env.AudioContext();
						source = context.createMediaStreamSource( stream );
						analyser = context.createAnalyser();
						analyser.fftSize = 2048;
						// The analyser only: nothing is connected to an output.
						source.connect( analyser );
					} catch ( err ) {
						stream.getTracks().forEach( function ( track ) {
							track.stop();
						} );
						throw err;
					}
					var samples = new Float32Array( analyser.fftSize );
					var timer = null;
					var done = false;
					var tracks = stream.getTracks();

					function end( reason ) {
						if ( done ) {
							return;
						}
						done = true;
						listening = false;
						cancel( timer );
						tracks.forEach( function ( track ) {
							track.removeEventListener( 'ended', ended );
							track.stop();
						} );
						try {
							source.disconnect();
						} catch {
							// Already disconnected.
						}
						Promise.resolve( context.close() ).catch( function () {} );
						if ( doc ) {
							doc.removeEventListener( 'visibilitychange', hide );
						}
						if ( win ) {
							win.removeEventListener( 'pagehide', leave );
						}
						if ( 'function' === typeof opts.onStop ) {
							try {
								opts.onStop( reason );
							} catch {
								// A screen's error stays the screen's.
							}
						}
					}
					function hide() {
						if ( 'hidden' === doc.visibilityState ) {
							end( 'hidden' );
						}
					}
					function leave() {
						end( 'hidden' );
					}
					function ended() {
						end( 'ended' );
					}
					function tick() {
						timer = later( function () {
							if ( done ) {
								return;
							}
							analyser.getFloatTimeDomainData( samples );
							var sum = 0;
							for ( var i = 0; i < samples.length; i++ ) {
								sum += samples[ i ] * samples[ i ];
							}
							var level = Math.min( 1, Math.sqrt( sum / samples.length ) );
							try {
								listener( { level: level, db: level > 0 ? 20 * Math.log10( level ) : -Infinity, at: clock() } );
							} catch {
								// A screen's error stays the screen's.
							}
							tick();
						}, every );
					}

					tracks.forEach( function ( track ) {
						track.addEventListener( 'ended', ended );
					} );
					if ( doc ) {
						doc.addEventListener( 'visibilitychange', hide );
					}
					if ( win ) {
						win.addEventListener( 'pagehide', leave );
					}
					tick();
					return {
						stop: function () {
							end( 'stopped' );
						},
					};
				} ).catch( function ( err ) {
					listening = false;
					throw err;
				} );
			} );
		}

		/**
		 * Whether a file matches an `accept` list: an extension (`.pdf`), a
		 * type (`application/pdf`) or a family (`image/*`). An empty list
		 * takes any file.
		 *
		 * @param {File}     file   The file.
		 * @param {string[]} tokens The list, lower-case.
		 * @return {boolean} Whether it matches.
		 */
		function accepts( file, tokens ) {
			if ( 0 === tokens.length ) {
				return true;
			}
			var name = String( file.name || '' ).toLowerCase();
			var type = String( file.type || '' ).toLowerCase();
			return tokens.some( function ( token ) {
				if ( '.' === token.charAt( 0 ) ) {
					return name.length > token.length && name.slice( -token.length ) === token;
				}
				if ( '/*' === token.slice( -2 ) ) {
					return '' !== type && 0 === type.indexOf( token.slice( 0, -1 ) );
				}
				return type === token;
			} );
		}

		/**
		 * A size in megabytes, in the page's language.
		 *
		 * @param {number} bytes The size.
		 * @return {string} The size, `2.5 MB`.
		 */
		function megabytes( bytes ) {
			var lang = env.document && env.document.documentElement ? env.document.documentElement.lang : '';
			var number = bytes / 1048576;
			try {
				return number.toLocaleString( lang || undefined, { maximumFractionDigits: 1 } ) + ' MB';
			} catch {
				return ( Math.round( number * 10 ) / 10 ) + ' MB';
			}
		}

		var picking = false;

		/**
		 * Let the person choose a file (#239) and hand it to the screen. The
		 * app uploads nothing: the value is the browser's `File` objects.
		 * Call it from a tap.
		 *
		 * @param {Object} options `accept` (a string or a list, as the input
		 *                         takes it), `maxBytes`, `multiple`, `capture`
		 *                         (`environment` / `user`) and `notice: false`
		 *                         to leave the messages to the caller.
		 * @return {Promise<Object>} The contract's result, value `{ files }`.
		 */
		function pickFile( options ) {
			var opts = options || {};
			var told = false !== opts.notice;
			return run( 'pickFile', function () {
				if ( picking ) {
					throw refusal( ERRORS.FAILED );
				}
				var doc = env.document;
				var win = env.window;
				var list = Array.isArray( opts.accept ) ? opts.accept : String( opts.accept || '' ).split( ',' );
				var tokens = list.map( function ( token ) {
					return String( token ).trim().toLowerCase();
				} ).filter( function ( token ) {
					return '' !== token;
				} );
				var most = 'number' === typeof opts.maxBytes && isFinite( opts.maxBytes ) && opts.maxBytes > 0 ? opts.maxBytes : 0;
				var input = doc.createElement( 'input' );
				input.type = 'file';
				input.hidden = true;
				if ( tokens.length > 0 ) {
					input.accept = tokens.join( ',' );
				}
				if ( true === opts.multiple ) {
					input.multiple = true;
				}
				if ( 'environment' === opts.capture || 'user' === opts.capture ) {
					input.setAttribute( 'capture', opts.capture );
				}
				doc.body.appendChild( input );
				picking = true;

				var outcome = new Promise( function ( resolve, reject ) {
					var settled = false;
					var timer = null;
					var later = env.timer || setTimeout;
					var cancel = env.clearTimer || clearTimeout;

					function finish( error, value ) {
						if ( settled ) {
							return;
						}
						settled = true;
						picking = false;
						cancel( timer );
						input.removeEventListener( 'change', change );
						input.removeEventListener( 'cancel', closed );
						if ( win ) {
							win.removeEventListener( 'focus', back );
						}
						if ( input.parentNode ) {
							input.parentNode.removeChild( input );
						}
						if ( error ) {
							reject( error );
						} else {
							resolve( value );
						}
					}
					function change() {
						var files = Array.prototype.slice.call( input.files || [] );
						if ( 0 === files.length ) {
							finish( refusal( ERRORS.CANCELLED ) );
							return;
						}
						for ( var i = 0; i < files.length; i++ ) {
							if ( ! accepts( files[ i ], tokens ) ) {
								if ( told ) {
									notice( doc, 'data-file-kind' );
								}
								finish( refusal( ERRORS.FAILED ) );
								return;
							}
							if ( most && files[ i ].size > most ) {
								if ( told ) {
									notice( doc, 'data-file-size', megabytes( most ) );
								}
								finish( refusal( ERRORS.FAILED ) );
								return;
							}
						}
						finish( null, { files: files } );
					}
					function closed() {
						finish( refusal( ERRORS.CANCELLED ) );
					}
					// A browser without the input's cancel event: the page gets
					// the focus back, and nothing was chosen a moment later.
					function back() {
						cancel( timer );
						timer = later( function () {
							if ( ! input.files || 0 === input.files.length ) {
								closed();
							}
						}, PICK_SETTLE );
					}
					input.addEventListener( 'change', change );
					input.addEventListener( 'cancel', closed );
					if ( win ) {
						win.addEventListener( 'focus', back );
					}
				} );

				// The picker takes the app out of sight on purpose.
				leaving();
				input.click();
				return outcome;
			} );
		}

		/**
		 * A place on the phone for one plugin's data, for the signed-in
		 * account only (#241). Synchronous, and never throws: a read that
		 * fails answers the fallback, a write that fails answers false.
		 *
		 * @param {string} namespace The caller's slug, e.g. `ffc`.
		 * @return {Object|null} `get`, `set`, `remove`, `keys` and `clear`, or
		 *                       null for a bad namespace, no account or no storage.
		 */
		function store( namespace ) {
			var storage = env.storage;
			if ( ! supports( 'store' ) || 'string' !== typeof namespace || ! STORE_NAMESPACE.test( namespace ) ) {
				return null;
			}
			var base = STORE_PREFIX + owner + ':' + namespace + ':';
			function valid( key ) {
				return 'string' === typeof key && '' !== key && key.length <= STORE_KEY_MAX;
			}
			function keys() {
				return storedKeys( storage )
					.filter( function ( key ) {
						return 0 === key.indexOf( base );
					} )
					.map( function ( key ) {
						return key.slice( base.length );
					} );
			}
			function remove( key ) {
				if ( ! valid( key ) ) {
					return false;
				}
				try {
					storage.removeItem( base + key );
					return true;
				} catch {
					return false;
				}
			}
			return Object.freeze( {
				get: function ( key, fallback ) {
					var missing = undefined === fallback ? null : fallback;
					if ( ! valid( key ) ) {
						return missing;
					}
					try {
						var raw = storage.getItem( base + key );
						return null === raw ? missing : JSON.parse( raw );
					} catch {
						return missing;
					}
				},
				set: function ( key, value ) {
					if ( ! valid( key ) ) {
						return false;
					}
					var raw;
					try {
						raw = JSON.stringify( value );
					} catch {
						return false;
					}
					if ( 'string' !== typeof raw || raw.length > STORE_VALUE_MAX ) {
						return false;
					}
					try {
						storage.setItem( base + key, raw );
						return true;
					} catch {
						// Full, or refused.
						return false;
					}
				},
				remove: remove,
				keys: keys,
				clear: function () {
					var removed = 0;
					keys().forEach( function ( key ) {
						if ( remove( key ) ) {
							removed++;
						}
					} );
					return removed;
				},
			} );
		}

		var opened = null;

		var speaking = 0;

		/**
		 * Call `then` with the device's voices: at once when the list is in,
		 * so a call made inside a tap still counts as that tap; otherwise
		 * after the list arrives, or SPEAK_WAIT, whichever is first.
		 *
		 * @param {Function} then Given the voices.
		 * @return {*} What `then` returns, or a Promise of it.
		 */
		function withVoices( then ) {
			var engine = env.speechSynthesis;
			var list = engine.getVoices() || [];
			if ( list.length ) {
				return then( list );
			}
			return new Promise( function ( resolve ) {
				var done = false;
				function finish() {
					if ( ! done ) {
						done = true;
						resolve( engine.getVoices() || [] );
					}
				}
				if ( 'function' === typeof engine.addEventListener ) {
					engine.addEventListener( 'voiceschanged', finish );
				}
				setTimeout( finish, SPEAK_WAIT );
			} ).then( then );
		}

		/**
		 * The language asked for, or the page's.
		 *
		 * @param {*} lang A language tag.
		 * @return {string} The tag.
		 */
		function speechLang( lang ) {
			if ( 'string' === typeof lang && '' !== lang ) {
				return lang;
			}
			var root = env.document && env.document.documentElement;
			return ( root && root.lang ) || '';
		}

		/**
		 * The voice `speak()` would use for a language (#259), so a page can
		 * say whether this device will be heard.
		 *
		 * @param {string} [lang] The language; the page's by default.
		 * @return {Promise<Object>} The contract's result, value `{ name, lang, local }`, or `unsupported` with no voice.
		 */
		function voice( lang ) {
			return run( 'speak', function () {
				return withVoices( function ( list ) {
					var found = pickVoice( list, speechLang( lang ) );
					if ( ! found ) {
						throw refusal( ERRORS.UNSUPPORTED );
					}
					return { name: found.name, lang: found.lang, local: !! found.localService };
				} );
			} );
		}

		/**
		 * Say a text aloud in a voice of the page's language (#259). It
		 * resolves when the speech ends. A browser that has had no tap yet
		 * refuses speech, so the helper answers `denied` without asking it;
		 * the page asks again inside a tap, which unlocks it. A device with
		 * no voice in the language answers `unsupported`, and a speech cut
		 * short answers `cancelled`. Leaving the page stops it.
		 *
		 * @param {string} text    What to say.
		 * @param {Object} options `lang`, `rate` (0.5–2), `volume` (0–1), and
		 *                         `interrupt: true` to cut off what is being said.
		 * @return {Promise<Object>} The contract's result, value `{ name, lang }` of the voice.
		 */
		function speak( text, options ) {
			return run( 'speak', function () {
				var opts = options || {};
				var words = 'string' === typeof text || 'number' === typeof text ? String( text ).trim() : '';
				if ( '' === words ) {
					throw refusal( ERRORS.FAILED );
				}
				var activation = ( env.navigator || {} ).userActivation;
				if ( activation && false === activation.hasBeenActive ) {
					throw refusal( ERRORS.DENIED );
				}
				return withVoices( function ( list ) {
					var found = pickVoice( list, speechLang( opts.lang ) );
					if ( ! found ) {
						throw refusal( ERRORS.UNSUPPORTED );
					}
					return say( words, found, opts );
				} );
			} );
		}

		/**
		 * Ready the engine for an utterance (#348). A paused engine is
		 * resumed. With `interrupt`, an engine that has something speaking or
		 * queued is cancelled, which also clears a queue Chrome left stuck
		 * saying it speaks with nothing coming out. An idle engine is never
		 * cancelled. Without `interrupt` the utterance queues behind what is
		 * said.
		 *
		 * @param {SpeechSynthesis} engine    The engine.
		 * @param {boolean}         interrupt Whether this utterance replaces what is said.
		 * @return {string} `cancelled` (the utterance waits a task), `queued` (it waits its turn) or `idle`.
		 */
		function prepare( engine, interrupt ) {
			var busy = !! ( engine.speaking || engine.pending );
			if ( engine.paused && 'function' === typeof engine.resume ) {
				engine.resume();
			}
			if ( busy && interrupt ) {
				engine.cancel();
				return 'cancelled';
			}
			return busy ? 'queued' : 'idle';
		}

		/**
		 * Hand one utterance to the engine, and watch that it starts.
		 *
		 * An utterance that should start at once (nothing ahead of it) and has
		 * not started within SPEAK_START_WAIT ms is cancelled and given once
		 * more (#348); a second silence rejects with `failed`, so a caller can
		 * say the device did not speak. One queued behind another speech is
		 * not watched, since its wait is that speech's length. After a
		 * cancel the utterance goes out on the next task, because Chrome drops
		 * one queued in the same task as the cancel. Without a cancel it goes
		 * out at once, so a call inside a tap still unlocks speech.
		 *
		 * @param {string}               words The text.
		 * @param {SpeechSynthesisVoice} found The voice.
		 * @param {Object}               opts  speak()'s options.
		 * @return {Promise<Object>} The voice, once it is said.
		 */
		function say( words, found, opts ) {
			var engine = env.speechSynthesis;
			return new Promise( function ( resolve, reject ) {
				var tries = 0;
				function attempt() {
					tries++;
					var utterance = new env.SpeechSynthesisUtterance( words );
					utterance.voice = found;
					utterance.lang = found.lang;
					if ( 'number' === typeof opts.rate && isFinite( opts.rate ) ) {
						utterance.rate = Math.min( SPEAK_RATE_MAX, Math.max( SPEAK_RATE_MIN, opts.rate ) );
					}
					if ( 'number' === typeof opts.volume && isFinite( opts.volume ) ) {
						utterance.volume = Math.min( 1, Math.max( 0, opts.volume ) );
					}
					var settled = false;
					var timer = null;
					function settle() {
						if ( settled ) {
							return false;
						}
						settled = true;
						clearTimeout( timer );
						speaking = Math.max( 0, speaking - 1 );
						return true;
					}
					utterance.onstart = function () {
						clearTimeout( timer );
					};
					utterance.onend = function () {
						if ( settle() ) {
							resolve( { name: found.name, lang: found.lang } );
						}
					};
					utterance.onerror = function ( event ) {
						if ( ! settle() ) {
							return;
						}
						var reason = event && event.error;
						if ( 'not-allowed' === reason ) {
							reject( refusal( ERRORS.DENIED ) );
						} else if ( 'interrupted' === reason || 'canceled' === reason ) {
							reject( refusal( ERRORS.CANCELLED ) );
						} else if ( 'language-unavailable' === reason || 'voice-unavailable' === reason ) {
							reject( refusal( ERRORS.UNSUPPORTED ) );
						} else {
							reject( refusal( ERRORS.FAILED ) );
						}
					};
					// A try again needs no cancel here: the silence was cancelled.
					var ready = prepare( engine, true === opts.interrupt );
					function go() {
						watch();
						speaking++;
						timer = 'queued' === ready ? null : setTimeout( function () {
							if ( ! settle() ) {
								return;
							}
							engine.cancel();
							if ( tries < 2 ) {
								setTimeout( attempt, 0 );
							} else {
								reject( refusal( ERRORS.FAILED ) );
							}
						}, SPEAK_START_WAIT );
						engine.speak( utterance );
					}
					if ( 'cancelled' === ready ) {
						setTimeout( go, 0 );
					} else {
						go();
					}
				}
				attempt();
			} );
		}

		/**
		 * Stop speaking when the page is left or hidden: a voice must not
		 * outlive its page, nor speak to a hidden one. Bound on the first
		 * speech, so a page that never speaks carries no listener.
		 */
		var watching = false;
		function watch() {
			if ( watching ) {
				return;
			}
			watching = true;
			function silence() {
				if ( speaking > 0 ) {
					speaking = 0;
					env.speechSynthesis.cancel();
				}
			}
			if ( env.window && 'function' === typeof env.window.addEventListener ) {
				env.window.addEventListener( 'pagehide', silence );
			}
			if ( env.document && 'function' === typeof env.document.addEventListener ) {
				env.document.addEventListener( 'visibilitychange', function () {
					if ( 'hidden' === env.document.visibilityState ) {
						silence();
					}
				} );
			}
		}

		/**
		 * The files the installed app was opened with (#249): a screen named
		 * in `site_pwa_file_handlers` asks once, on load. The value is the
		 * browser's `File` objects, none when the page was opened another
		 * way; nothing is uploaded. Every call answers the same result.
		 *
		 * @return {Promise<Object>} The contract's result, value `{ files }`.
		 */
		function openedFiles() {
			if ( null === opened ) {
				opened = run( 'openedFiles', function () {
					return new Promise( function ( resolve, reject ) {
						var later = env.timer || setTimeout;
						var cancel = env.clearTimer || clearTimeout;
						var answered = false;
						var timer = later( function () {
							if ( ! answered ) {
								answered = true;
								resolve( { files: [] } );
							}
						}, OPEN_SETTLE );
						env.window.launchQueue.setConsumer( function ( params ) {
							if ( answered ) {
								return;
							}
							answered = true;
							cancel( timer );
							var handles = Array.prototype.slice.call( ( params && params.files ) || [] ).filter( function ( handle ) {
								return !! handle && 'function' === typeof handle.getFile;
							} );
							Promise.all( handles.map( function ( handle ) {
								return handle.getFile();
							} ) ).then( function ( files ) {
								resolve( { files: files } );
							}, reject );
						} );
					} );
				} );
			}
			return opened;
		}

		/**
		 * Hand the display to one screen (#243): fullscreen where the browser
		 * offers it, the orientation locked where it can be, the screen kept
		 * lit, and the frame's header and navigation out of the way. Leaving
		 * fullscreen, or `exit()`, gives everything back once.
		 *
		 * @param {Object} options `orientation` (`landscape` or `portrait`) and
		 *                         `onExit`, called once when the kiosk ends.
		 * @return {Promise<Object>} The contract's result, value
		 *                           `{ fullscreen, orientation, exit }`.
		 */
		function kiosk( options ) {
			var opts = options || {};
			return run( 'kiosk', function () {
				if ( kiosking ) {
					throw new Error( 'a kiosk already runs' );
				}
				kiosking = true;
				var doc = env.document;
				var root = doc.documentElement;
				var enter = root.requestFullscreen || root.webkitRequestFullscreen;
				var request;
				// Asked for before anything else, while the tap still counts.
				try {
					request = enter ? Promise.resolve( enter.call( root ) ) : Promise.reject( refusal( ERRORS.UNSUPPORTED ) );
				} catch ( err ) {
					request = Promise.reject( err );
				}
				return request
					.then(
						function () {
							return true;
						},
						function ( err ) {
							// The installed app's own window is the fallback.
							if ( installed( env ) ) {
								return false;
							}
							throw err;
						}
					)
					.then( function ( full ) {
						return orient( opts.orientation ).then( function ( locked ) {
							return start( full, locked, opts.onExit );
						} );
					} )
					.catch( function ( err ) {
						kiosking = false;
						throw err;
					} );
			} );
		}

		/**
		 * Lock the screen's orientation, where the browser lets it.
		 *
		 * @param {string} orientation `landscape` or `portrait`; anything else asks for no lock.
		 * @return {Promise<boolean>} Whether it is locked.
		 */
		function orient( orientation ) {
			var screen = env.window && env.window.screen;
			var current = screen && screen.orientation;
			if ( -1 === KIOSK_ORIENTATIONS.indexOf( orientation ) || ! current || 'function' !== typeof current.lock ) {
				return Promise.resolve( false );
			}
			return Promise.resolve()
				.then( function () {
					return current.lock( orientation );
				} )
				.then(
					function () {
						return true;
					},
					function () {
						return false;
					}
				);
		}

		/**
		 * Whether the document is fullscreen now.
		 *
		 * @param {Document} doc The document.
		 * @return {boolean} Whether it is.
		 */
		function fullscreen( doc ) {
			return !! ( doc.fullscreenElement || doc.webkitFullscreenElement );
		}

		/**
		 * The running kiosk, once fullscreen and the orientation are settled.
		 *
		 * @param {boolean}  full   Whether the document went fullscreen.
		 * @param {boolean}  locked Whether the orientation is locked.
		 * @param {Function} onExit Called once when it ends.
		 * @return {Object} `{ fullscreen, orientation, exit }`.
		 */
		function start( full, locked, onExit ) {
			var doc = env.document;
			var root = doc.documentElement;
			var ended = false;
			function change() {
				if ( ! fullscreen( doc ) ) {
					exit();
				}
			}
			function exit() {
				if ( ended ) {
					return;
				}
				ended = true;
				kiosking = false;
				doc.removeEventListener( 'fullscreenchange', change );
				doc.removeEventListener( 'webkitfullscreenchange', change );
				root.classList.remove( KIOSK );
				wake.keepAwake( KIOSK, false );
				var current = env.window && env.window.screen && env.window.screen.orientation;
				if ( locked && current && 'function' === typeof current.unlock ) {
					try {
						current.unlock();
					} catch {
						// Already unlocked.
					}
				}
				var leave = doc.exitFullscreen || doc.webkitExitFullscreen;
				if ( full && fullscreen( doc ) && leave ) {
					try {
						Promise.resolve( leave.call( doc ) ).catch( function () {} );
					} catch {
						// Already out.
					}
				}
				if ( 'function' === typeof onExit ) {
					try {
						onExit();
					} catch {
						// The caller's own error is not the kiosk's.
					}
				}
			}
			if ( full ) {
				doc.addEventListener( 'fullscreenchange', change );
				doc.addEventListener( 'webkitfullscreenchange', change );
			}
			root.classList.add( KIOSK );
			wake.keepAwake( KIOSK );
			return { fullscreen: full, orientation: locked, exit: exit };
		}

		/** Tell the app the person leaves it on purpose. */
		function leaving() {
			var doc = env.document;
			if ( doc && 'function' === typeof doc.dispatchEvent && 'function' === typeof CustomEvent ) {
				doc.dispatchEvent( new CustomEvent( LEAVING ) );
			}
		}

		// What another account left goes before any screen reads (#241), and
		// everything goes on a tap that signs out, before the page leaves.
		var owner = 'string' === typeof env.owner ? env.owner : '';
		prune( env.storage, owner );
		if ( env.document && 'function' === typeof env.document.addEventListener ) {
			env.document.addEventListener(
				'click',
				function ( event ) {
					var target = event && event.target && event.target.closest ? event.target.closest( '[data-site-pwa-signout]' ) : null;
					if ( target ) {
						prune( env.storage, '' );
					}
				},
				true
			);
		}

		var kiosking = false;
		var hook = holders();
		var lock = null;
		try {
			lock = supports( 'keepAwake' ) ? env.navigator.wakeLock : null;
		} catch {
			// A browser that throws on reading it has none to offer.
		}
		var wake = awake( { doc: env.document, lock: lock } );

		return {
			api: API,
			errors: ERRORS,
			supports: supports,
			run: run,
			busy: hook.busy,
			isBusy: hook.isBusy,
			keepAwake: wake.keepAwake,
			isAwake: wake.isAwake,
			copy: copy,
			share: share,
			vibrate: vibrate,
			scan: scan,
			qrReader: qrReader,
			locate: locate,
			motion: motion,
			pickFile: pickFile,
			audioLevel: audioLevel,
			store: store,
			kiosk: kiosk,
			openedFiles: openedFiles,
			speak: speak,
			voice: voice,
			notify: notify,
			installed: function () {
				return installed( env );
			},
		};
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { decoderUrl: decoderUrl, JSQR: JSQR, API: API, ERRORS: ERRORS, NOTICE: NOTICE, SCAN_EVERY: SCAN_EVERY, VIBRATE_KEY: VIBRATE_KEY, NOTIFY_KEY: NOTIFY_KEY, NOTIFY_TITLE_MAX: NOTIFY_TITLE_MAX, NOTIFY_BODY_MAX: NOTIFY_BODY_MAX, LOCATE_KEY: LOCATE_KEY, MOTION_KEY: MOTION_KEY, MOTION_EVERY: MOTION_EVERY, AUDIO_KEY: AUDIO_KEY, AUDIO_EVERY: AUDIO_EVERY, PICK_SETTLE: PICK_SETTLE, OPEN_SETTLE: OPEN_SETTLE, STORE_PREFIX: STORE_PREFIX, KIOSK: KIOSK, SPEAK_WAIT: SPEAK_WAIT, SPEAK_START_WAIT: SPEAK_START_WAIT, SPEAK_RATE_MIN: SPEAK_RATE_MIN, SPEAK_RATE_MAX: SPEAK_RATE_MAX, pickVoice: pickVoice, STORE_VALUE_MAX: STORE_VALUE_MAX, STORE_KEY_MAX: STORE_KEY_MAX, prune: prune, LOCATE_TIMEOUT: LOCATE_TIMEOUT, LOCATE_TIMEOUT_MAX: LOCATE_TIMEOUT_MAX, pattern: pattern, LEAVING: LEAVING, installed: installed, selectionCopy: selectionCopy, notice: notice, ok: ok, fail: fail, code: code, holders: holders, awake: awake, create: create };
		return;
	}

	var storage = null;
	try {
		storage = window.localStorage;
	} catch {
		// Storage refused: vibration stays on, the default.
	}
	var owner = document.querySelector( 'meta[name="site-pwa-owner"]' );
	var device = create( {
		decoder: decoderUrl( document.currentScript ? document.currentScript.src : '' ),
		owner: owner ? owner.getAttribute( 'content' ) || '' : '',
		navigator: window.navigator,
		document: document,
		storage: storage,
		BarcodeDetector: window.BarcodeDetector,
		window: window,
		DeviceMotionEvent: window.DeviceMotionEvent,
		AudioContext: window.AudioContext || window.webkitAudioContext,
		DeviceOrientationEvent: window.DeviceOrientationEvent,
		matchMedia: 'function' === typeof window.matchMedia ? window.matchMedia.bind( window ) : null,
		speechSynthesis: window.speechSynthesis,
		SpeechSynthesisUtterance: window.SpeechSynthesisUtterance,
		Notification: window.Notification,
	} );
	window.SitePwa = window.SitePwa || {};
	window.SitePwa.api = device.api;
	window.SitePwa.errors = device.errors;
	window.SitePwa.supports = device.supports;
	window.SitePwa.busy = device.busy;
	window.SitePwa.isBusy = device.isBusy;
	window.SitePwa.keepAwake = device.keepAwake;
	window.SitePwa.isAwake = device.isAwake;
	window.SitePwa.copy = device.copy;
	window.SitePwa.share = device.share;
	window.SitePwa.installed = device.installed;
	window.SitePwa.vibrate = device.vibrate;
	window.SitePwa.scan = device.scan;
	window.SitePwa.qrReader = device.qrReader;
	window.SitePwa.locate = device.locate;
	window.SitePwa.motion = device.motion;
	window.SitePwa.pickFile = device.pickFile;
	window.SitePwa.audioLevel = device.audioLevel;
	window.SitePwa.store = device.store;
	window.SitePwa.kiosk = device.kiosk;
	window.SitePwa.openedFiles = device.openedFiles;
	window.SitePwa.speak = device.speak;
	window.SitePwa.voice = device.voice;
	window.SitePwa.notify = device.notify;
}() );

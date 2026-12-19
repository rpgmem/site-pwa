/**
 * Read aloud (#159): the browser's own voice reads the screen's title and
 * text, so nothing is sent to a server.
 *
 * - The button is printed hidden in the header of a post and of a screen that
 *   asked for it. It shows only when this device turned Read aloud on under
 *   More → Preferences (`1` in `site-pwa-read-aloud`, off by default) and has
 *   a voice in the site's language, or another voice of the same language.
 *   The voice list loads late in some browsers, so it is awaited.
 * - It reads the headings and paragraphs of `<main>`, skipping navigation,
 *   buttons, forms, captions and anything hidden, one block at a time: Chrome
 *   cuts long utterances, and a block at a time is what marks the current one.
 * - A bar above the bottom navigation holds Pause / Continue and Stop.
 *   Leaving the screen stops it.
 *
 * The frame prints every string in data attributes; this script holds none.
 */
( function () {
	'use strict';

	var KEY = 'site-pwa-read-aloud';
	var READING = 'site-pwa-reading';
	var BLOCKS = 'h1, h2, h3, h4, h5, h6, p, li, blockquote, dd, dt, td, th';
	var SKIP = 'nav, button, form, figcaption, select, textarea, label, [hidden], [aria-hidden="true"], .site-pwa-visually-hidden, .site-pwa-post-actions';
	var WAIT = 3000;

	/**
	 * Whether this device turned Read aloud on.
	 *
	 * @param {Storage|null} storage The device's storage.
	 * @return {boolean} Whether the button may show.
	 */
	function enabled( storage ) {
		try {
			return !! storage && '1' === storage.getItem( KEY );
		} catch {
			return false;
		}
	}

	/**
	 * A language tag in one shape: lower case, `-` between its parts.
	 *
	 * @param {string} tag A tag, such as `pt_BR` or `pt-BR`.
	 * @return {string} The tag, such as `pt-br`.
	 */
	function norm( tag ) {
		return String( tag || '' ).replace( '_', '-' ).toLowerCase();
	}

	/**
	 * The voice for a language: one of the same region first, then any
	 * voice of the language; within them a voice on the device before one
	 * served over the network, and the device's default first (#348).
	 *
	 * @param {Array}  voices The device's voices.
	 * @param {string} lang   The site's language, such as `pt-BR`.
	 * @return {SpeechSynthesisVoice|null} A voice, or null.
	 */
	function pickVoice( voices, lang ) {
		var want = norm( lang );
		var base = want.split( '-' )[ 0 ];
		if ( ! base ) {
			return null;
		}
		var exact = [];
		var near = [];
		( voices || [] ).forEach( function ( voice ) {
			var tag = norm( voice.lang );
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
	 * The device's voices, waiting for them when the list is still empty.
	 *
	 * @param {SpeechSynthesis} speech The speech engine.
	 * @param {Window}          win    The window, for the timer.
	 * @return {Promise<Array>} The voices, empty when none came in time.
	 */
	function voices( speech, win ) {
		return new Promise( function ( resolve ) {
			var list = speech.getVoices();
			if ( list && list.length ) {
				resolve( list );
				return;
			}
			var done = false;
			var finish = function () {
				if ( done ) {
					return;
				}
				done = true;
				resolve( speech.getVoices() || [] );
			};
			if ( speech.addEventListener ) {
				speech.addEventListener( 'voiceschanged', finish );
			}
			win.setTimeout( finish, WAIT );
		} );
	}

	/**
	 * The blocks to read, in order: each heading or paragraph of the screen
	 * with text of its own, never one inside a skipped part, and never one
	 * holding another block, so nothing is read twice.
	 *
	 * @param {Element} main The screen's content.
	 * @return {Array<Element>} The blocks.
	 */
	function blocks( main ) {
		var all = Array.prototype.slice.call( main.querySelectorAll( BLOCKS ) );
		return all.filter( function ( el ) {
			if ( el.closest( SKIP ) ) {
				return false;
			}
			if ( el.querySelector( BLOCKS ) ) {
				return false;
			}
			return '' !== text( el );
		} );
	}

	/**
	 * A block's text without what is skipped inside it (a button in a
	 * paragraph), its spaces collapsed.
	 *
	 * @param {Element} el A block.
	 * @return {string} The text.
	 */
	function text( el ) {
		var copy = el.cloneNode( true );
		Array.prototype.slice.call( copy.querySelectorAll( SKIP ) ).forEach( function ( part ) {
			part.remove();
		} );
		return String( copy.textContent || '' ).replace( /\s+/g, ' ' ).trim();
	}

	/**
	 * The reader: speaks the blocks one at a time and keeps the bar in step.
	 *
	 * @param {Object} env `{ speech, voice, main, bar, button, win }`.
	 * @return {Object} `{ start, toggle, stop, active }`.
	 */
	function reader( env ) {
		var speech = env.speech;
		var bar = env.bar;
		var button = env.button;
		var pauseButton = bar ? bar.querySelector( '[data-reader-pause]' ) : null;
		var progress = bar ? bar.querySelector( '[data-reader-progress]' ) : null;
		var list = [];
		var index = 0;
		var run = 0;
		var paused = false;

		function mark() {
			list.forEach( function ( el, n ) {
				el.classList.toggle( READING, n === index );
			} );
			if ( progress && bar ) {
				progress.textContent = String( bar.getAttribute( 'data-progress' ) || '' )
					.replace( '%1$d', String( index + 1 ) )
					.replace( '%2$d', String( list.length ) );
			}
			if ( list[ index ] && list[ index ].scrollIntoView ) {
				list[ index ].scrollIntoView( { block: 'nearest' } );
			}
		}

		function label() {
			if ( pauseButton && bar ) {
				pauseButton.textContent = bar.getAttribute( paused ? 'data-resume' : 'data-pause' ) || '';
			}
		}

		function speak( token ) {
			if ( token !== run ) {
				return;
			}
			if ( index >= list.length ) {
				stop();
				return;
			}
			mark();
			var utterance = new env.win.SpeechSynthesisUtterance( text( list[ index ] ) );
			utterance.voice = env.voice;
			utterance.lang = env.voice.lang;
			utterance.onend = function () {
				if ( token !== run ) {
					return;
				}
				index++;
				speak( token );
			};
			utterance.onerror = utterance.onend;
			speech.speak( utterance );
		}

		function start() {
			list = blocks( env.main );
			if ( ! list.length ) {
				return false;
			}
			run++;
			index = 0;
			paused = false;
			speech.cancel();
			if ( bar ) {
				bar.hidden = false;
			}
			if ( button ) {
				button.setAttribute( 'aria-pressed', 'true' );
			}
			label();
			speak( run );
			return true;
		}

		function stop() {
			run++;
			paused = false;
			speech.cancel();
			list.forEach( function ( el ) {
				el.classList.remove( READING );
			} );
			list = [];
			if ( bar ) {
				bar.hidden = true;
			}
			if ( button ) {
				button.setAttribute( 'aria-pressed', 'false' );
			}
		}

		function toggle() {
			if ( ! list.length ) {
				return;
			}
			paused = ! paused;
			if ( paused ) {
				speech.pause();
			} else {
				speech.resume();
			}
			label();
		}

		return {
			start: start,
			stop: stop,
			toggle: toggle,
			active: function () {
				return list.length > 0;
			},
		};
	}

	/**
	 * Wire the button and the bar into a document.
	 *
	 * @param {Document}     doc     The document.
	 * @param {Window}       win     Its window.
	 * @param {Storage|null} storage The device's storage.
	 * @return {Promise<Object|null>} The reader once the button shows, or null.
	 */
	function boot( doc, win, storage ) {
		var button = doc.querySelector( '[data-site-pwa-listen]' );
		var main = doc.querySelector( 'main' );
		var speech = win.speechSynthesis;
		if ( ! button || ! main || ! speech || ! win.SpeechSynthesisUtterance || ! enabled( storage ) ) {
			return Promise.resolve( null );
		}
		return voices( speech, win ).then( function ( list ) {
			var voice = pickVoice( list, button.getAttribute( 'data-lang' ) || doc.documentElement.lang );
			if ( ! voice ) {
				return null;
			}
			var bar = doc.querySelector( '[data-site-pwa-reader]' );
			var read = reader( { speech: speech, voice: voice, main: main, bar: bar, button: button, win: win } );
			button.hidden = false;
			button.addEventListener( 'click', function () {
				if ( read.active() ) {
					read.stop();
				} else {
					read.start();
				}
			} );
			if ( bar ) {
				var pause = bar.querySelector( '[data-reader-pause]' );
				var stopButton = bar.querySelector( '[data-reader-stop]' );
				if ( pause ) {
					pause.addEventListener( 'click', read.toggle );
				}
				if ( stopButton ) {
					stopButton.addEventListener( 'click', read.stop );
				}
			}
			// Leaving the screen, or the browser keeping it for the back
			// button, ends the reading: a voice must not outlive its page.
			win.addEventListener( 'pagehide', read.stop );
			return read;
		} );
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { enabled: enabled, pickVoice: pickVoice, voices: voices, blocks: blocks, text: text, reader: reader, boot: boot, WAIT: WAIT };
		return;
	}

	var storage = null;
	try {
		storage = window.localStorage;
	} catch {
		storage = null;
	}
	boot( document, window, storage );
}() );

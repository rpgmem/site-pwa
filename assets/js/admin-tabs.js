/**
 * Settings → Site PWA: the vertical tabs. Every panel is in the page and every
 * form tab is part of the one settings form, so switching tabs only shows
 * another panel: an edit in one tab survives a visit to another, and "Save
 * Changes" saves them all. The address and the form's return address follow
 * the tab, so a save comes back to it. Without this script every panel shows.
 *
 * A row marked `data-site-pwa-shown-by="<id>"` shows while the checkbox with
 * that id is ticked, and one marked `data-site-pwa-hidden-by` while it is not
 * (#198). The server prints the right `hidden` already; this follows a flip.
 */
( function () {
	'use strict';

	/**
	 * Wire the tabs.
	 *
	 * @param {Element} root The layout (`[data-site-pwa-tabs]`).
	 * @param {Window}  win  The window.
	 * @return {{show: Function}} The switch.
	 */
	function init( root, win ) {
		var doc = root.ownerDocument;
		var tabs = Array.prototype.slice.call( root.querySelectorAll( '[data-site-pwa-tab]' ) );
		var panels = Array.prototype.slice.call( root.querySelectorAll( '[data-site-pwa-panel]' ) );
		var save = root.querySelector( '[data-site-pwa-save]' );
		var form = doc.getElementById( 'site-pwa-settings-form' );
		var referer = form ? form.querySelector( 'input[name="_wp_http_referer"]' ) : null;

		function find( id ) {
			for ( var i = 0; i < tabs.length; i++ ) {
				if ( tabs[ i ].getAttribute( 'data-site-pwa-tab' ) === id ) {
					return tabs[ i ];
				}
			}
			return null;
		}

		function show( id, remember ) {
			var tab = find( id );
			if ( ! tab ) {
				return;
			}
			tabs.forEach( function ( item ) {
				var on = item === tab;
				item.classList.toggle( 'is-active', on );
				if ( on ) {
					item.setAttribute( 'aria-current', 'page' );
				} else {
					item.removeAttribute( 'aria-current' );
				}
			} );
			panels.forEach( function ( panel ) {
				panel.classList.toggle( 'is-active', panel.getAttribute( 'data-site-pwa-panel' ) === id );
			} );
			if ( save ) {
				save.hidden = '1' !== tab.getAttribute( 'data-site-pwa-form' );
			}
			root.querySelectorAll( '[data-site-pwa-only]' ).forEach( function ( element ) {
				element.hidden = element.getAttribute( 'data-site-pwa-only' ) !== id;
			} );
			if ( remember && win.history && 'function' === typeof win.history.replaceState ) {
				win.history.replaceState( null, '', tab.href );
			}
			if ( referer ) {
				var back = new URL( referer.value, win.location.href );
				back.searchParams.set( 'tab', id );
				referer.value = back.pathname + back.search;
			}
		}

		tabs.forEach( function ( tab ) {
			tab.addEventListener( 'click', function ( event ) {
				if ( event.metaKey || event.ctrlKey || event.shiftKey || event.button ) {
					return;
				}
				event.preventDefault();
				show( tab.getAttribute( 'data-site-pwa-tab' ), true );
			} );
		} );

		// The documentation's "Open this tab" links switch in place too.
		root.querySelectorAll( '[data-site-pwa-tab-link]' ).forEach( function ( link ) {
			link.addEventListener( 'click', function ( event ) {
				if ( event.metaKey || event.ctrlKey || event.shiftKey || event.button || ! find( link.getAttribute( 'data-site-pwa-tab-link' ) ) ) {
					return;
				}
				event.preventDefault();
				show( link.getAttribute( 'data-site-pwa-tab-link' ), true );
				if ( 'function' === typeof win.scrollTo ) {
					win.scrollTo( 0, 0 );
				}
			} );
		} );

		// A required field left empty in a hidden tab: open its tab, so the
		// browser can point at it instead of refusing the save in silence.
		if ( form ) {
			form.addEventListener( 'invalid', function ( event ) {
				var panel = event.target.closest ? event.target.closest( '[data-site-pwa-panel]' ) : null;
				if ( panel && ! panel.classList.contains( 'is-active' ) ) {
					show( panel.getAttribute( 'data-site-pwa-panel' ), true );
				}
			}, true );
		}

		// The documentation's search: a topic card shows when its text holds
		// the query, and its tile follows it.
		var search = doc.getElementById( 'site-pwa-doc-search' );
		if ( search ) {
			var cards = Array.prototype.slice.call( root.querySelectorAll( '.site-pwa-doc' ) );
			var rows = Array.prototype.slice.call( root.querySelectorAll( '.site-pwa-doc-contents li' ) );
			var empty = root.querySelector( '.site-pwa-doc-search-empty' );
			search.addEventListener( 'input', function () {
				var query = search.value.trim().toLowerCase();
				var shown = 0;
				cards.forEach( function ( card ) {
					card.hidden = '' !== query && -1 === card.textContent.toLowerCase().indexOf( query );
				} );
				rows.forEach( function ( row ) {
					var link = row.querySelector( 'a' );
					var card = link ? doc.getElementById( link.getAttribute( 'href' ).slice( 1 ) ) : null;
					row.hidden = card ? card.hidden : false;
					shown += row.hidden ? 0 : 1;
				} );
				if ( empty ) {
					empty.hidden = 0 !== shown;
				}
			} );
		}

		follow( root );

		root.classList.add( 'is-ready' );
		var current = root.querySelector( '[data-site-pwa-tab].is-active' ) || tabs[ 0 ];
		if ( current ) {
			show( current.getAttribute( 'data-site-pwa-tab' ), false );
		}
		return { show: show };
	}

	/**
	 * Show and hide the rows that follow a checkbox.
	 *
	 * @param {Element} root Where the rows are.
	 */
	function follow( root ) {
		var doc = root.ownerDocument;
		[ [ 'shown', true ], [ 'hidden', false ] ].forEach( function ( pair ) {
			root.querySelectorAll( '[data-site-pwa-' + pair[ 0 ] + '-by]' ).forEach( function ( row ) {
				var box = doc.getElementById( row.getAttribute( 'data-site-pwa-' + pair[ 0 ] + '-by' ) );
				if ( ! box ) {
					return;
				}
				var sync = function () {
					row.hidden = box.checked !== pair[ 1 ];
				};
				box.addEventListener( 'change', sync );
				sync();
			} );
		} );
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { init: init, follow: follow };
		return;
	}

	var root = document.querySelector( '[data-site-pwa-tabs]' );
	if ( root ) {
		init( root, window );
	}
}() );

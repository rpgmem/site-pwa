/**
 * Settings → Site PWA: who may use the app (#105). Shows the tester list only
 * while "Testers only" is chosen, finds accounts through WordPress's own
 * users endpoint, and adds or removes them as hidden fields the form posts.
 * Without this script the list still posts what it holds.
 */
( function () {
	'use strict';

	/**
	 * Show the tester rows and the invite links only for the testers-only
	 * mode.
	 *
	 * @param {Document} doc The document.
	 */
	function syncVisibility( doc ) {
		var chosen = doc.querySelector( 'input[data-site-pwa-access]:checked' );
		if ( ! chosen ) {
			return;
		}
		doc.querySelectorAll( '[data-site-pwa-testers-row]' ).forEach( function ( block ) {
			block.hidden = 'testers' !== chosen.value;
		} );
	}

	/**
	 * One person in the list, with the field the form posts.
	 *
	 * @param {Document} doc    The document.
	 * @param {Element}  root   The picker.
	 * @param {Object}   person `{ id, name, email }`.
	 * @return {Element} The row.
	 */
	function row( doc, root, person ) {
		var li = doc.createElement( 'li' );
		li.setAttribute( 'data-site-pwa-tester', String( person.id ) );
		var who = doc.createElement( 'span' );
		who.className = 'site-pwa-testers-who';
		var name = doc.createElement( 'strong' );
		name.textContent = person.name;
		var email = doc.createElement( 'span' );
		email.textContent = person.email || '';
		who.appendChild( name );
		who.appendChild( email );
		var field = doc.createElement( 'input' );
		field.type = 'hidden';
		field.name = root.getAttribute( 'data-field' ) + '[]';
		field.value = String( person.id );
		var remove = doc.createElement( 'button' );
		remove.type = 'button';
		remove.className = 'site-pwa-btn site-pwa-btn-danger site-pwa-btn-icon';
		remove.setAttribute( 'data-site-pwa-tester-remove', '' );
		var label = ( root.getAttribute( 'data-remove-label' ) || '%s' ).replace( '%s', person.name );
		remove.setAttribute( 'aria-label', label );
		remove.title = label;
		var icon = root.querySelector( 'template[data-site-pwa-close-icon]' );
		if ( icon ) {
			remove.appendChild( icon.content.cloneNode( true ) );
		}
		li.appendChild( who );
		li.appendChild( field );
		li.appendChild( remove );
		return li;
	}

	/**
	 * Wire the picker.
	 *
	 * @param {Element}  root  The picker (`[data-site-pwa-testers]`).
	 * @param {Function} fetch A fetch implementation.
	 * @param {Function} [wait] Debounce scheduler: (fn, ms) => handle.
	 */
	function init( root, fetch, wait ) {
		var doc = root.ownerDocument;
		var search = root.querySelector( '[data-site-pwa-testers-search]' );
		var results = root.querySelector( '[data-site-pwa-testers-results]' );
		var list = root.querySelector( '[data-site-pwa-testers-list]' );
		var schedule = wait || function ( fn, ms ) {
			return setTimeout( fn, ms );
		};
		var pending = null;
		var asked = 0;

		function listed( id ) {
			return null !== list.querySelector( '[data-site-pwa-tester="' + String( id ) + '"]' );
		}

		function show( people ) {
			results.textContent = '';
			people.forEach( function ( person ) {
				if ( listed( person.id ) ) {
					return;
				}
				var li = doc.createElement( 'li' );
				var pick = doc.createElement( 'button' );
				pick.type = 'button';
				pick.textContent = person.email ? person.name + ' — ' + person.email : person.name;
				pick.addEventListener( 'click', function () {
					if ( ! listed( person.id ) ) {
						list.appendChild( row( doc, root, person ) );
					}
					results.textContent = '';
					search.value = '';
					search.focus();
				} );
				li.appendChild( pick );
				results.appendChild( li );
			} );
		}

		function ask( term ) {
			var ticket = ++asked;
			var url = root.getAttribute( 'data-rest' ) + '?context=edit&per_page=10&search=' + encodeURIComponent( term );
			return fetch( url, { credentials: 'same-origin', headers: { 'X-WP-Nonce': root.getAttribute( 'data-nonce' ) } } )
				.then( function ( response ) {
					return response.ok ? response.json() : [];
				} )
				.then( function ( users ) {
					if ( ticket !== asked ) {
						return;
					}
					show( ( Array.isArray( users ) ? users : [] ).map( function ( user ) {
						return { id: user.id, name: user.name || user.slug || String( user.id ), email: user.email || '' };
					} ) );
				} )
				.catch( function () {
					results.textContent = '';
				} );
		}

		if ( search && results && list ) {
			search.addEventListener( 'input', function () {
				var term = search.value.trim();
				if ( pending ) {
					clearTimeout( pending );
				}
				if ( term.length < 2 ) {
					asked++;
					results.textContent = '';
					return;
				}
				pending = schedule( function () {
					ask( term );
				}, 250 );
			} );
			list.addEventListener( 'click', function ( event ) {
				var remove = event.target.closest( '[data-site-pwa-tester-remove]' );
				if ( remove ) {
					remove.closest( 'li' ).remove();
					search.focus();
				}
			} );
		}

		doc.querySelectorAll( 'input[data-site-pwa-access]' ).forEach( function ( radio ) {
			radio.addEventListener( 'change', function () {
				syncVisibility( doc );
			} );
		} );
		syncVisibility( doc );

		return { ask: ask };
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { init: init };
		return;
	}

	var root = document.querySelector( '[data-site-pwa-testers]' );
	if ( root ) {
		init( root, window.fetch.bind( window ) );
	}
}() );

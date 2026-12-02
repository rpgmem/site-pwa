/**
 * Tools → App notice (#174): each source of groups as a two-column picker,
 * Free Form Certificate's transfer list in the app's admin family.
 *
 * The checkboxes the page prints stay the field: the picker only ticks and
 * unticks them, so the form posts what it posted before, admin-notice.js
 * counts from the same boxes, and without this script they work as they are.
 * Moving a group moves the groups under it.
 */
( function () {
	'use strict';

	/**
	 * The groups a fieldset offers, read from its checkboxes.
	 *
	 * @param {HTMLElement} fieldset The source's fieldset.
	 * @return {Array<Object>} `{ key, name, parent, depth, color, count, box }`.
	 */
	function groups( fieldset ) {
		return Array.prototype.map.call( fieldset.querySelectorAll( 'input[type="checkbox"][data-key]' ), function ( box ) {
			var count = box.getAttribute( 'data-count' );
			var color = box.getAttribute( 'data-color' ) || '';
			return {
				key: box.getAttribute( 'data-key' ),
				name: box.getAttribute( 'data-name' ) || '',
				parent: box.getAttribute( 'data-parent' ) || '',
				depth: Math.max( 0, parseInt( box.getAttribute( 'data-depth' ), 10 ) || 0 ),
				color: /^#[0-9a-f]{6}$/i.test( color ) ? color : '',
				count: null === count || '' === count ? null : parseInt( count, 10 ),
				box: box,
			};
		} );
	}

	/**
	 * A group and every group under it.
	 *
	 * @param {Array<Object>} all The source's groups.
	 * @param {string}        key The group.
	 * @return {Array<string>} Their keys, the group first.
	 */
	function subtree( all, key ) {
		var out = [ key ];
		for ( var i = 0; i < out.length; i++ ) {
			for ( var j = 0; j < all.length; j++ ) {
				if ( all[ j ].parent === out[ i ] && out.indexOf( all[ j ].key ) === -1 ) {
					out.push( all[ j ].key );
				}
			}
		}
		return out;
	}

	/**
	 * One row of a column. Text goes through textContent, so a group's name
	 * is never read as markup.
	 *
	 * @param {Object} group The group.
	 * @return {HTMLLIElement} The row.
	 */
	function row( group ) {
		var item = document.createElement( 'li' );
		item.className = 'site-pwa-transfer-item';
		item.setAttribute( 'role', 'option' );
		item.setAttribute( 'aria-selected', 'false' );
		item.setAttribute( 'tabindex', '0' );
		item.setAttribute( 'data-key', group.key );
		item.style.setProperty( '--site-pwa-transfer-depth', String( group.depth ) );

		var dot = document.createElement( 'span' );
		dot.className = 'site-pwa-transfer-dot';
		dot.setAttribute( 'aria-hidden', 'true' );
		if ( group.color ) {
			dot.style.setProperty( '--site-pwa-transfer-color', group.color );
		}
		item.appendChild( dot );

		var label = document.createElement( 'span' );
		label.className = 'site-pwa-transfer-label';
		label.textContent = new Array( group.depth + 1 ).join( '— ' ) + group.name;
		item.appendChild( label );

		if ( null !== group.count && ! isNaN( group.count ) ) {
			var count = document.createElement( 'span' );
			count.className = 'site-pwa-transfer-count';
			count.textContent = '(' + group.count + ')';
			item.appendChild( count );
		}
		return item;
	}

	/**
	 * Draw one source's picker over its checkboxes.
	 *
	 * @param {HTMLElement}         fieldset The source's fieldset.
	 * @param {HTMLTemplateElement} template The picker's markup.
	 * @return {?Object} `{ render, move }`, for tests; null when already drawn or empty.
	 */
	function enhance( fieldset, template ) {
		var all = groups( fieldset );
		if ( fieldset.classList.contains( 'is-enhanced' ) || ! all.length || ! template ) {
			return null;
		}
		var picker = template.content.firstElementChild.cloneNode( true );
		var available = picker.querySelector( '[data-transfer-available] .site-pwa-transfer-items' );
		var selected = picker.querySelector( '[data-transfer-selected] .site-pwa-transfer-items' );
		var search = picker.querySelector( '.site-pwa-transfer-search' );
		var byKey = {};
		all.forEach( function ( group ) {
			byKey[ group.key ] = group;
		} );

		function render() {
			var filter = search ? search.value.trim().toLowerCase() : '';
			available.textContent = '';
			selected.textContent = '';
			all.forEach( function ( group ) {
				if ( group.box.checked ) {
					selected.appendChild( row( group ) );
				} else if ( ! filter || group.name.toLowerCase().indexOf( filter ) !== -1 ) {
					available.appendChild( row( group ) );
				}
			} );
		}

		/**
		 * Tick or untick groups with the groups under them, then tell the
		 * form once, so the count asks once.
		 *
		 * @param {Array<string>} keys    The groups.
		 * @param {boolean}       checked Ticked or not.
		 */
		function move( keys, checked ) {
			var changed = null;
			keys.forEach( function ( key ) {
				subtree( all, key ).forEach( function ( sub ) {
					if ( byKey[ sub ] && byKey[ sub ].box.checked !== checked ) {
						byKey[ sub ].box.checked = checked;
						changed = byKey[ sub ].box;
					}
				} );
			} );
			render();
			if ( changed ) {
				changed.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		}

		function chosen( list ) {
			return Array.prototype.map.call( list.querySelectorAll( '[aria-selected="true"]' ), function ( item ) {
				return item.getAttribute( 'data-key' );
			} );
		}

		function keysOf( list ) {
			return Array.prototype.map.call( list.children, function ( item ) {
				return item.getAttribute( 'data-key' );
			} );
		}

		function toggle( item ) {
			item.setAttribute( 'aria-selected', 'true' === item.getAttribute( 'aria-selected' ) ? 'false' : 'true' );
		}

		[ available, selected ].forEach( function ( list ) {
			var into = list === available;
			list.addEventListener( 'click', function ( event ) {
				var item = event.target.closest( '.site-pwa-transfer-item' );
				if ( item ) {
					toggle( item );
				}
			} );
			list.addEventListener( 'dblclick', function ( event ) {
				var item = event.target.closest( '.site-pwa-transfer-item' );
				if ( item ) {
					move( [ item.getAttribute( 'data-key' ) ], into );
				}
			} );
			list.addEventListener( 'keydown', function ( event ) {
				var item = event.target.closest( '.site-pwa-transfer-item' );
				if ( ! item ) {
					return;
				}
				if ( ' ' === event.key ) {
					event.preventDefault();
					toggle( item );
				} else if ( 'Enter' === event.key ) {
					event.preventDefault();
					move( [ item.getAttribute( 'data-key' ) ], into );
				}
			} );
		} );

		picker.querySelector( '[data-transfer-add]' ).addEventListener( 'click', function () {
			move( chosen( available ), true );
		} );
		picker.querySelector( '[data-transfer-add-all]' ).addEventListener( 'click', function () {
			move( keysOf( available ), true );
		} );
		picker.querySelector( '[data-transfer-remove]' ).addEventListener( 'click', function () {
			move( chosen( selected ), false );
		} );
		picker.querySelector( '[data-transfer-remove-all]' ).addEventListener( 'click', function () {
			move( keysOf( selected ), false );
		} );
		if ( search ) {
			// A search field fires `change` too, which would ask for a count.
			search.addEventListener( 'change', function ( event ) {
				event.stopPropagation();
			} );
			search.addEventListener( 'input', render );
		}

		fieldset.classList.add( 'is-enhanced' );
		fieldset.appendChild( picker );
		render();
		return { render: render, move: move };
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { groups: groups, subtree: subtree, enhance: enhance };
		return;
	}

	var template = document.querySelector( '[data-site-pwa-transfer-template]' );
	document.querySelectorAll( '[data-site-pwa-transfer]' ).forEach( function ( fieldset ) {
		enhance( fieldset, template );
	} );
}() );

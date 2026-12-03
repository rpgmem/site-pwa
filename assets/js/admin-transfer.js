/**
 * The two-column picker, Free Form Certificate's transfer list in the app's
 * admin family: each source of groups on Tools → App notice (#174), and the
 * news categories and tags on Settings → Site PWA (#176).
 *
 * The checkboxes the page prints stay the field: the picker only ticks and
 * unticks them, so the form posts what it posted before, admin-notice.js
 * counts from the same boxes, and without this script they work as they are.
 * Moving a group moves the groups under it.
 *
 * A fieldset marked `data-site-pwa-transfer-ordered` keeps an order: its
 * Selected column lists the ticked boxes in the order they stand in the
 * fieldset, which is the order the form posts them; an item added joins the
 * end, and Move up / Move down (or Alt with an arrow key) move the box itself.
 *
 * Three more attributes serve Other plugins (#198):
 * - a fieldset's `data-label-available` and `data-label-selected` name its
 *   two columns in place of Available and Selected;
 * - a box marked `data-pinned` (ticked and disabled, so it posts nothing)
 *   stands in Selected with a lock and its `data-note`, and never moves;
 * - a box whose `data-extra` names another checkbox by id draws that box as
 *   a small switch on its row while it is in Selected, labelled by the
 *   fieldset's `data-extra-label`; moving the item back unticks it.
 */
( function () {
	'use strict';

	/**
	 * The groups a fieldset offers, read from its checkboxes.
	 *
	 * @param {HTMLElement} fieldset The source's fieldset.
	 * @return {Array<Object>} `{ key, name, parent, depth, color, count, box, item, pinned, note, extra }`.
	 */
	function groups( fieldset ) {
		return Array.prototype.map.call( fieldset.querySelectorAll( 'input[type="checkbox"][data-key]' ), function ( box ) {
			var count = box.getAttribute( 'data-count' );
			var color = box.getAttribute( 'data-color' ) || '';
			var extra = box.getAttribute( 'data-extra' );
			return {
				key: box.getAttribute( 'data-key' ),
				name: box.getAttribute( 'data-name' ) || '',
				parent: box.getAttribute( 'data-parent' ) || '',
				depth: Math.max( 0, parseInt( box.getAttribute( 'data-depth' ), 10 ) || 0 ),
				color: /^#[0-9a-f]{6}$/i.test( color ) ? color : '',
				count: null === count || '' === count ? null : parseInt( count, 10 ),
				box: box,
				item: box.closest( 'label' ) || box,
				pinned: box.hasAttribute( 'data-pinned' ),
				note: box.getAttribute( 'data-note' ) || '',
				extra: extra ? box.ownerDocument.getElementById( extra ) : null,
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
	 * @param {Object}   group The group.
	 * @param {boolean}  dots  Whether the source draws colour dots.
	 * @param {?Object=} parts The lock and the extra switch's label, for a row in Selected.
	 * @return {HTMLLIElement} The row.
	 */
	function row( group, dots, parts ) {
		var item = document.createElement( 'li' );
		item.className = 'site-pwa-transfer-item';
		item.setAttribute( 'role', 'option' );
		item.setAttribute( 'aria-selected', 'false' );
		item.setAttribute( 'tabindex', '0' );
		if ( group.pinned ) {
			item.classList.add( 'is-pinned' );
			item.setAttribute( 'aria-disabled', 'true' );
			if ( parts && parts.lock ) {
				item.appendChild( parts.lock.cloneNode( true ) );
			}
		}
		item.setAttribute( 'data-key', group.key );
		item.style.setProperty( '--site-pwa-transfer-depth', String( group.depth ) );

		if ( dots ) {
			var dot = document.createElement( 'span' );
			dot.className = 'site-pwa-transfer-dot';
			dot.setAttribute( 'aria-hidden', 'true' );
			if ( group.color ) {
				dot.style.setProperty( '--site-pwa-transfer-color', group.color );
			}
			item.appendChild( dot );
		}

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

		if ( group.note ) {
			var note = document.createElement( 'span' );
			note.className = 'site-pwa-transfer-note';
			note.textContent = group.note;
			label.appendChild( note );
		}

		if ( parts && group.extra && ! group.pinned ) {
			var wrap = document.createElement( 'label' );
			wrap.className = 'site-pwa-transfer-extra';
			var mirror = document.createElement( 'input' );
			mirror.type = 'checkbox';
			mirror.checked = group.extra.checked;
			mirror.addEventListener( 'change', function ( event ) {
				// The form hears the real box, once, not its stand-in.
				event.stopPropagation();
				group.extra.checked = mirror.checked;
				group.extra.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
			wrap.appendChild( mirror );
			if ( parts.eye ) {
				wrap.appendChild( parts.eye.cloneNode( true ) );
			}
			wrap.appendChild( document.createTextNode( parts.label ) );
			item.appendChild( wrap );
		}
		return item;
	}

	/**
	 * Whether an event started on a row's own switch, which is not a row click.
	 *
	 * @param {Event} event The event.
	 * @return {boolean} True for the switch.
	 */
	function onExtra( event ) {
		return !! ( event.target.closest && event.target.closest( '.site-pwa-transfer-extra' ) );
	}

	/**
	 * Groups in the order their boxes stand in the page.
	 *
	 * @param {Array<Object>} all The source's groups.
	 * @return {Array<Object>} A sorted copy.
	 */
	function inPageOrder( all ) {
		return all.slice().sort( function ( a, b ) {
			// compareDocumentPosition answers with a bit mask.
			return a.box.compareDocumentPosition( b.box ) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1;
		} );
	}

	/**
	 * Draw one source's picker over its checkboxes.
	 *
	 * @param {HTMLElement}         fieldset The source's fieldset.
	 * @param {HTMLTemplateElement} template The picker's markup.
	 * @return {?Object} `{ render, move, shift }`, for tests; null when already drawn or empty.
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
		var ordered = fieldset.hasAttribute( 'data-site-pwa-transfer-ordered' );
		var dots = all.some( function ( group ) {
			return '' !== group.color;
		} );
		var parts = {
			lock: picker.querySelector( '[data-transfer-lock] svg' ),
			eye: picker.querySelector( '[data-transfer-eye] svg' ),
			label: fieldset.getAttribute( 'data-extra-label' ) || '',
		};
		[ [ 'available', available ], [ 'selected', selected ] ].forEach( function ( pair ) {
			var name = fieldset.getAttribute( 'data-label-' + pair[ 0 ] );
			if ( name ) {
				pair[ 1 ].setAttribute( 'aria-label', name );
				pair[ 1 ].parentNode.querySelector( '.site-pwa-transfer-head' ).textContent = name;
			}
		} );
		var byKey = {};
		all.forEach( function ( group ) {
			byKey[ group.key ] = group;
		} );

		/**
		 * Redraw both columns, keeping the given rows highlighted.
		 *
		 * @param {Array<string>=} keep Keys to keep highlighted.
		 */
		function render( keep ) {
			var filter = search ? search.value.trim().toLowerCase() : '';
			available.textContent = '';
			selected.textContent = '';
			( ordered ? inPageOrder( all ) : all ).forEach( function ( group ) {
				var item;
				if ( group.box.checked ) {
					item = selected.appendChild( row( group, dots, parts ) );
				} else if ( ! filter || group.name.toLowerCase().indexOf( filter ) !== -1 ) {
					item = available.appendChild( row( group, dots ) );
				}
				if ( item && keep && keep.indexOf( group.key ) !== -1 ) {
					item.setAttribute( 'aria-selected', 'true' );
				}
			} );
		}

		/**
		 * The ticked groups, in the order they post.
		 *
		 * @return {Array<Object>} The groups.
		 */
		function ticked() {
			return inPageOrder( all ).filter( function ( group ) {
				return group.box.checked;
			} );
		}

		/**
		 * Move ticked groups one place up or down among the ticked ones, by
		 * moving their boxes in the page, which is the order they post in.
		 *
		 * @param {Array<string>} keys The groups.
		 * @param {number}        step -1 for up, 1 for down.
		 */
		function shift( keys, step ) {
			var list = ticked();
			var moving = list.filter( function ( group ) {
				return keys.indexOf( group.key ) !== -1;
			} );
			if ( step > 0 ) {
				moving.reverse();
			}
			moving.forEach( function ( group ) {
				var at = list.indexOf( group );
				var other = list[ at + step ];
				if ( ! other || keys.indexOf( other.key ) !== -1 ) {
					return;
				}
				if ( step < 0 ) {
					other.item.parentNode.insertBefore( group.item, other.item );
				} else {
					other.item.parentNode.insertBefore( group.item, other.item.nextSibling );
				}
				list[ at ] = other;
				list[ at + step ] = group;
			} );
			render( keys );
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
					var group = byKey[ sub ];
					if ( group && ! group.pinned && group.box.checked !== checked ) {
						if ( ordered && checked ) {
							// An added group joins the end of the order.
							var last = ticked().pop();
							if ( last && last.item.parentNode === group.item.parentNode ) {
								last.item.parentNode.insertBefore( group.item, last.item.nextSibling );
							}
						}
						group.box.checked = checked;
						changed = group.box;
						if ( ! checked && group.extra && group.extra.checked ) {
							group.extra.checked = false;
							group.extra.dispatchEvent( new Event( 'change', { bubbles: true } ) );
						}
					}
				} );
			} );
			render();
			if ( changed ) {
				changed.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		}

		function chosen( list ) {
			return Array.prototype.map.call( list.querySelectorAll( '[aria-selected="true"]:not(.is-pinned)' ), function ( item ) {
				return item.getAttribute( 'data-key' );
			} );
		}

		function keysOf( list ) {
			return Array.prototype.filter.call( list.children, function ( item ) {
				return ! item.classList.contains( 'is-pinned' );
			} ).map( function ( item ) {
				return item.getAttribute( 'data-key' );
			} );
		}

		function toggle( item ) {
			if ( item.classList.contains( 'is-pinned' ) ) {
				return;
			}
			item.setAttribute( 'aria-selected', 'true' === item.getAttribute( 'aria-selected' ) ? 'false' : 'true' );
		}

		[ available, selected ].forEach( function ( list ) {
			var into = list === available;
			list.addEventListener( 'click', function ( event ) {
				var item = event.target.closest( '.site-pwa-transfer-item' );
				if ( item && ! onExtra( event ) ) {
					toggle( item );
				}
			} );
			list.addEventListener( 'dblclick', function ( event ) {
				var item = event.target.closest( '.site-pwa-transfer-item' );
				if ( item && ! onExtra( event ) && ! item.classList.contains( 'is-pinned' ) ) {
					move( [ item.getAttribute( 'data-key' ) ], into );
				}
			} );
			list.addEventListener( 'keydown', function ( event ) {
				var item = event.target.closest( '.site-pwa-transfer-item' );
				if ( ! item || onExtra( event ) ) {
					return;
				}
				if ( ' ' === event.key ) {
					event.preventDefault();
					toggle( item );
				} else if ( ordered && ! into && event.altKey && ( 'ArrowUp' === event.key || 'ArrowDown' === event.key ) ) {
					event.preventDefault();
					var key = item.getAttribute( 'data-key' );
					shift( [ key ], 'ArrowUp' === event.key ? -1 : 1 );
					Array.prototype.forEach.call( selected.children, function ( moved ) {
						if ( moved.getAttribute( 'data-key' ) === key ) {
							moved.focus();
						}
					} );
				} else if ( 'Enter' === event.key && ! item.classList.contains( 'is-pinned' ) ) {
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
		[ [ 'up', -1 ], [ 'down', 1 ] ].forEach( function ( pair ) {
			var button = picker.querySelector( '[data-transfer-' + pair[ 0 ] + ']' );
			if ( ! button ) {
				return;
			}
			button.hidden = ! ordered;
			button.addEventListener( 'click', function () {
				shift( chosen( selected ), pair[ 1 ] );
			} );
		} );
		if ( search ) {
			// A search field fires `change` too, which would ask for a count.
			search.addEventListener( 'change', function ( event ) {
				event.stopPropagation();
			} );
			search.addEventListener( 'input', function () {
				render();
			} );
		}

		fieldset.classList.add( 'is-enhanced' );
		fieldset.appendChild( picker );
		render();
		return { render: render, move: move, shift: shift };
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { groups: groups, subtree: subtree, inPageOrder: inPageOrder, enhance: enhance };
		return;
	}

	var template = document.querySelector( '[data-site-pwa-transfer-template]' );
	document.querySelectorAll( '[data-site-pwa-transfer]' ).forEach( function ( fieldset ) {
		enhance( fieldset, template );
	} );
}() );

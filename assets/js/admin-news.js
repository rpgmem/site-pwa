/**
 * Settings → Site PWA: order the news categories with up / down buttons
 * (#101). The checkboxes post in the order they stand in the list, which is
 * the order the server keeps and the News screen's chips follow. Without
 * this script the buttons stay hidden and the list keeps its order.
 */
( function () {
	'use strict';

	/**
	 * Disable the moves that would leave the list: up on the first row,
	 * down on the last.
	 *
	 * @param {Element} list The list.
	 */
	function refresh( list ) {
		var rows = list.querySelectorAll( '[data-site-pwa-news-item]' );
		rows.forEach( function ( row, index ) {
			var up = row.querySelector( '[data-site-pwa-news-move="up"]' );
			var down = row.querySelector( '[data-site-pwa-news-move="down"]' );
			if ( up ) {
				up.disabled = 0 === index;
			}
			if ( down ) {
				down.disabled = index === rows.length - 1;
			}
		} );
	}

	/**
	 * Wire one list.
	 *
	 * @param {Element} list The list.
	 */
	function init( list ) {
		list.querySelectorAll( '[data-site-pwa-news-move]' ).forEach( function ( button ) {
			button.hidden = false;
		} );
		list.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-site-pwa-news-move]' );
			if ( ! button || button.disabled ) {
				return;
			}
			var row = button.closest( '[data-site-pwa-news-item]' );
			if ( 'up' === button.getAttribute( 'data-site-pwa-news-move' ) ) {
				if ( row.previousElementSibling ) {
					list.insertBefore( row, row.previousElementSibling );
				}
			} else if ( row.nextElementSibling ) {
				list.insertBefore( row.nextElementSibling, row );
			}
			refresh( list );
			// Keep the keyboard on the row that moved; at an end, the other button.
			( button.disabled ? row.querySelector( '[data-site-pwa-news-move]:not(:disabled)' ) || button : button ).focus();
		} );
		refresh( list );
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { init: init };
		return;
	}

	document.querySelectorAll( '[data-site-pwa-news-order]' ).forEach( init );
}() );

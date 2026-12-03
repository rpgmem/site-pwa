/**
 * Settings → Site PWA: choose the custom app icon in the Media Library
 * (#26). The server checks the image on save; this only fills the field,
 * shows the choice and selects "A custom icon". It also keeps the
 * safe-margin preview (#154) on the picture of the source chosen, and in
 * step with the options that change how a launcher draws it (#200): the
 * white circle around an icon that is not maskable, the crop of one that
 * is, or the drawing on its background colour at the size chosen.
 */
( function () {
	'use strict';

	/**
	 * Show the source chosen's picture in the safe-margin circle, or hide
	 * the circle for the plugin's icon and a source with no picture.
	 *
	 * @param {Document} doc The document.
	 */
	function mask( doc ) {
		var box = doc.querySelector( '[data-site-pwa-icon-mask]' );
		var chosen = doc.querySelector( 'input[type="radio"][name$="[icon_source]"]:checked' );
		if ( ! box ) {
			return;
		}
		var maskable = doc.getElementById( 'site-pwa-icon-maskable' );
		var groundOn = doc.getElementById( 'site-pwa-icon-ground-on' );
		var ground = doc.getElementById( 'site-pwa-icon-ground' );
		var scale = doc.getElementById( 'site-pwa-icon-scale' );
		var shown = doc.querySelector( '[data-site-pwa-icon-scale-value]' );
		var mode = 'legacy';
		if ( groundOn && groundOn.checked && ! groundOn.disabled ) {
			mode = 'ground';
		} else if ( maskable && maskable.checked ) {
			mode = 'crop';
		}
		box.setAttribute( 'data-mode', mode );
		if ( ground && /^#[0-9a-f]{6}$/i.test( ground.value ) ) {
			box.style.setProperty( '--site-pwa-icon-ground', ground.value );
		}
		if ( scale ) {
			var percent = Math.max( 1, Math.min( 100, parseInt( scale.value, 10 ) || 60 ) );
			box.style.setProperty( '--site-pwa-icon-scale', String( percent ) );
			if ( shown ) {
				shown.textContent = percent + '%';
			}
		}
		var source = chosen ? chosen.value : '';
		var url = ( 'site' === source || 'custom' === source ) ? box.getAttribute( 'data-' + source ) || '' : '';
		var img = box.querySelector( 'img' );
		if ( img && url ) {
			img.src = url;
		}
		box.hidden = ! url;
	}

	/**
	 * Wire one picker.
	 *
	 * @param {Element}  root    The picker.
	 * @param {Function} frame   Opens the media frame: (options) => frame.
	 * @param {Object}   strings Title and button label.
	 */
	function init( root, frame, strings ) {
		var input = root.querySelector( '[data-site-pwa-icon-id]' );
		var preview = root.querySelector( '[data-site-pwa-icon-preview]' );
		var choose = root.querySelector( '[data-site-pwa-icon-choose]' );
		if ( ! input || ! preview || ! choose ) {
			return;
		}
		var media = null;
		choose.addEventListener( 'click', function () {
			if ( ! media ) {
				media = frame( {
					title: strings.title,
					button: { text: strings.button },
					library: { type: 'image/png' },
					multiple: false,
				} );
				media.on( 'select', function () {
					var picked = media.state().get( 'selection' ).first().toJSON();
					var sizes = picked.sizes || {};
					input.value = String( picked.id );
					preview.src = ( sizes.thumbnail || picked ).url;
					preview.hidden = false;
					var custom = document.querySelector( 'input[type="radio"][value="custom"][name$="[icon_source]"]' );
					if ( custom ) {
						custom.checked = true;
					}
					var box = document.querySelector( '[data-site-pwa-icon-mask]' );
					if ( box ) {
						box.setAttribute( 'data-custom', ( sizes.medium || picked ).url );
					}
					mask( document );
				} );
			}
			media.open();
		} );
	}

	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = { init: init, mask: mask };
		return;
	}

	document.querySelectorAll( 'input[type="radio"][name$="[icon_source]"], #site-pwa-icon-maskable, #site-pwa-icon-ground-on, #site-pwa-icon-ground, #site-pwa-icon-scale' ).forEach( function ( input ) {
		input.addEventListener( 'change', function () {
			mask( document );
		} );
		input.addEventListener( 'input', function () {
			mask( document );
		} );
	} );
	mask( document );

	var root = document.querySelector( '[data-site-pwa-icon]' );
	if ( root && window.wp && window.wp.media ) {
		init( root, window.wp.media, window.sitePwaIcon || {} );
	}
}() );

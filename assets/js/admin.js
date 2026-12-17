/**
 * Danport Delivery Rate Calculator - admin scripts.
 *
 * Repeater rows for weight rules and holidays, plus the colour picker.
 */
( function () {
	'use strict';

	var CONFIG = window.DDRC_ADMIN || {};

	/**
	 * Reindex every input name in a repeater table so PHP receives a clean
	 * sequential array after rows are added or removed.
	 *
	 * @param {HTMLElement} table Repeater table.
	 */
	function reindex( table ) {
		var rows = table.querySelectorAll( 'tbody > tr.ddrc-row' );

		Array.prototype.forEach.call( rows, function ( row, index ) {
			var fields = row.querySelectorAll( '[name]' );

			Array.prototype.forEach.call( fields, function ( field ) {
				field.name = field.name.replace( /\[(?:__INDEX__|\d+)\]/, '[' + index + ']' );
			} );
		} );
	}

	/**
	 * Remove the "nothing configured" placeholder row once real rows exist.
	 *
	 * @param {HTMLElement} table Repeater table.
	 */
	function clearEmptyRow( table ) {
		var empty = table.querySelector( '.ddrc-empty-row' );

		if ( empty && empty.parentNode ) {
			empty.parentNode.removeChild( empty );
		}
	}

	function onAddRow( button ) {
		var table = document.querySelector( button.getAttribute( 'data-target' ) );
		var tpl = document.getElementById( button.getAttribute( 'data-template' ) );

		if ( ! table || ! tpl ) {
			return;
		}

		var body = table.querySelector( 'tbody' );

		if ( ! body ) {
			return;
		}

		clearEmptyRow( table );

		var holder = document.createElement( 'tbody' );
		holder.innerHTML = tpl.innerHTML.trim();

		var row = holder.querySelector( 'tr' );

		if ( ! row ) {
			return;
		}

		body.appendChild( row );
		reindex( table );

		var first = row.querySelector( 'input[type="text"], input[type="date"], input[type="number"]' );

		if ( first ) {
			first.focus();
		}
	}

	function onRemoveRow( button ) {
		var row = button.closest( 'tr.ddrc-row' );

		if ( ! row ) {
			return;
		}

		if ( CONFIG.confirmRemove && ! window.confirm( CONFIG.confirmRemove ) ) {
			return;
		}

		var table = button.closest( 'table' );

		row.parentNode.removeChild( row );

		if ( table ) {
			reindex( table );
		}
	}

	document.addEventListener( 'click', function ( event ) {
		var add = event.target.closest ? event.target.closest( '.ddrc-add-row' ) : null;

		if ( add ) {
			event.preventDefault();
			onAddRow( add );
			return;
		}

		var remove = event.target.closest ? event.target.closest( '.ddrc-remove-row' ) : null;

		if ( remove ) {
			event.preventDefault();
			onRemoveRow( remove );
		}
	} );

	// Colour picker (wp-color-picker is a jQuery plugin).
	document.addEventListener( 'DOMContentLoaded', function () {
		if ( window.jQuery && window.jQuery.fn && window.jQuery.fn.wpColorPicker ) {
			window.jQuery( '.ddrc-color-field' ).wpColorPicker();
		}
	} );
}() );

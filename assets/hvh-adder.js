/**
 * Shared "search + chips" adder used by two hub admin screens: the client Manage
 * page's "Add from library" picker and the video editor's "Just for these clients" box.
 *
 * Both screens render the same markup (a datalist-backed search field enhanced
 * into chips, each carrying a hidden field that submits the selection). The only
 * things that differ per screen are the hidden field's name, the labels, and what
 * happens after a change — so those are parameters and the DOM/keyboard behaviour
 * lives here once.
 *
 * The page works without this script: the <noscript> multi-select is the fallback
 * and the server recomputes from whatever submits, so this is pure enhancement.
 *
 * Usage:
 *   window.hvhInitAdder( rootEl, {
 *     hiddenName:    'hvh_video_clients[]', // name of each chip's hidden input
 *     l10n:          { remove, added, removed }, // '%s' templates; empty = silent
 *     onChange:      fn,   // called after any add/remove (e.g. to retally)
 *     focusOnRemove: bool, // return focus to the search field after removing a chip
 *   } );
 */
( function () {
	'use strict';

	window.hvhInitAdder = function ( root, opts ) {
		opts = opts || {};

		if ( ! root ) {
			return;
		}

		var hiddenName    = opts.hiddenName;
		var l10n          = opts.l10n || {};
		var onChange      = typeof opts.onChange === 'function' ? opts.onChange : function () {};
		var focusOnRemove = ! ! opts.focusOnRemove;

		var search = root.querySelector( '[data-hvh-adder-search]' );
		var addBtn = root.querySelector( '[data-hvh-adder-add]' );
		var chosen = root.querySelector( '[data-hvh-adder-chosen]' );

		// The datalist the field is bound to via its list="" attribute; fall back to
		// an explicit id if a caller ever needs to point elsewhere.
		var list = ( search && search.list )
			|| ( opts.datalistId ? document.getElementById( opts.datalistId ) : null );

		if ( ! search || ! chosen || ! list ) {
			return;
		}

		function fill( template, value ) {
			return ( template || '' ).replace( '%s', value );
		}

		// Only announce when there is a message and wp.a11y is present. The client
		// screen passes no labels, so this stays a no-op there.
		function announce( template, value ) {
			var message = fill( template, value );
			if ( message && window.wp && window.wp.a11y && window.wp.a11y.speak ) {
				window.wp.a11y.speak( message );
			}
		}

		// Resolve a typed title to the matching datalist option (exact match), so
		// picking a suggestion or typing a full title yields its id + canonical label.
		function resolveMatch( title ) {
			if ( ! title ) {
				return null;
			}
			var options = list.options;
			for ( var i = 0; i < options.length; i++ ) {
				if ( options[ i ].value === title ) {
					return { id: options[ i ].getAttribute( 'data-id' ), label: options[ i ].value };
				}
			}
			return null;
		}

		function chipFor( id ) {
			return chosen.querySelector( '[data-id="' + id + '"]' );
		}

		function addChip( id, label ) {
			if ( ! id || chipFor( id ) ) {
				return; // Unknown or already added.
			}

			var li = document.createElement( 'li' );
			li.className = 'hvh-adder__chip';
			li.setAttribute( 'data-id', id );

			var text = document.createElement( 'span' );
			text.textContent = label;
			li.appendChild( text );

			var hidden = document.createElement( 'input' );
			hidden.type = 'hidden';
			hidden.name = hiddenName;
			hidden.value = id;
			li.appendChild( hidden );

			var remove = document.createElement( 'button' );
			remove.type = 'button';
			remove.className = 'button-link hvh-adder__remove';
			remove.setAttribute( 'aria-label', fill( l10n.remove, label ) );
			remove.textContent = '×';
			remove.addEventListener( 'click', function () {
				if ( li.parentNode ) {
					li.parentNode.removeChild( li );
				}
				announce( l10n.removed, label );
				if ( focusOnRemove ) {
					search.focus();
				}
				onChange();
			} );
			li.appendChild( remove );

			chosen.appendChild( li );
			announce( l10n.added, label );
		}

		function addFromSearch() {
			var match = resolveMatch( search.value.trim() );
			if ( ! match ) {
				return;
			}
			addChip( match.id, match.label );
			search.value = '';
			search.focus();
			onChange();
		}

		if ( addBtn ) {
			addBtn.addEventListener( 'click', addFromSearch );
		}
		search.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key ) {
				event.preventDefault();
				addFromSearch();
			}
		} );
		// Picking a datalist suggestion fills the field with an exact title — add it.
		search.addEventListener( 'input', function () {
			if ( resolveMatch( search.value.trim() ) ) {
				addFromSearch();
			}
		} );

		root.hidden = false; // Reveal the picker now that JS is driving it.
	};
}() );

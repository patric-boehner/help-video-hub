/**
 * All Videos — toggle drag-to-reorder on the native list table.
 *
 * The "Reorder" button in the table nav turns the mode on (a drag handle is added
 * to each row; drag or use the arrow keys to move a row), and clicking it again —
 * now "Save order" — persists the new order via AJAX and turns the mode off.
 *
 * Progressive: with no JS the button never appears (it does nothing here) and the
 * list is unaffected. Row order is read from each row's `post-<id>` id.
 */
( function () {
	'use strict';

	var cfg    = window.hvhVideoReorder || {};
	var toggle = document.querySelector( '[data-hvh-reorder-toggle]' );
	var table  = document.querySelector( '.wp-list-table' );
	var tbody  = table ? table.querySelector( '#the-list' ) : null;
	if ( ! toggle || ! tbody ) {
		return;
	}

	var reordering = false;
	var dragged    = null;

	toggle.addEventListener( 'click', function () {
		if ( reordering ) {
			save();
			return;
		}
		// Only meaningful when the list is filtered to a collection; otherwise
		// explain that instead of entering reorder mode (there's no handle column).
		if ( '1' !== toggle.getAttribute( 'data-hvh-reorder-ready' ) ) {
			showNotice( cfg.needCollection || '' );
			return;
		}
		enter();
	} );

	function eachRow( fn ) {
		Array.prototype.forEach.call( tbody.querySelectorAll( 'tr' ), fn );
	}

	function enter() {
		reordering = true;
		table.classList.add( 'hvh-reordering' );
		toggle.textContent = cfg.save || 'Save order';
		removeNotice();
		eachRow( function ( row ) {
			if ( row.querySelector( '.hvh-drag-handle' ) ) {
				return;
			}
			var cell = row.querySelector( '.column-hvh_reorder' );
			if ( ! cell ) {
				return;
			}
			var handle = document.createElement( 'button' );
			handle.type = 'button';
			handle.className = 'hvh-drag-handle';
			handle.draggable = true;
			handle.setAttribute( 'aria-label', cfg.handleLabel || 'Drag to reorder' );
			// Icon markup comes from PHP (hvh_admin_icon): the 7.2 SVG, or the Dashicon on older WordPress.
			handle.innerHTML = cfg.handleIcon || '<span class="dashicons dashicons-menu" aria-hidden="true"></span>';
			cell.appendChild( handle );
		} );
	}

	function exit() {
		reordering = false;
		table.classList.remove( 'hvh-reordering' );
		toggle.textContent = cfg.enter || 'Reorder';
		eachRow( function ( row ) {
			var h = row.querySelector( '.hvh-drag-handle' );
			if ( h ) {
				h.parentNode.removeChild( h );
			}
			row.classList.remove( 'hvh-dragging' );
		} );
	}

	// Drag reorder (delegated on the tbody; only the handle starts a drag).
	tbody.addEventListener( 'dragstart', function ( e ) {
		var handle = e.target.closest ? e.target.closest( '.hvh-drag-handle' ) : null;
		if ( ! reordering || ! handle ) {
			return;
		}
		dragged = handle.closest( 'tr' );
		dragged.classList.add( 'hvh-dragging' );
		e.dataTransfer.effectAllowed = 'move';
		e.dataTransfer.setData( 'text/plain', '' );
	} );

	tbody.addEventListener( 'dragover', function ( e ) {
		if ( ! dragged ) {
			return;
		}
		e.preventDefault();
		var over = e.target.closest ? e.target.closest( 'tr' ) : null;
		if ( ! over || over === dragged || over.parentNode !== tbody ) {
			return;
		}
		var rect  = over.getBoundingClientRect();
		var after = ( e.clientY - rect.top ) > rect.height / 2;
		tbody.insertBefore( dragged, after ? over.nextSibling : over );
	} );

	tbody.addEventListener( 'drop', function ( e ) {
		if ( dragged ) {
			e.preventDefault();
		}
	} );

	tbody.addEventListener( 'dragend', function () {
		if ( dragged ) {
			dragged.classList.remove( 'hvh-dragging' );
			dragged = null;
		}
	} );

	// Keyboard reorder from a focused handle.
	tbody.addEventListener( 'keydown', function ( e ) {
		var handle = e.target.closest ? e.target.closest( '.hvh-drag-handle' ) : null;
		if ( ! handle ) {
			return;
		}
		var row = handle.closest( 'tr' );
		if ( 'ArrowUp' === e.key && row.previousElementSibling ) {
			e.preventDefault();
			tbody.insertBefore( row, row.previousElementSibling );
			handle.focus();
		} else if ( 'ArrowDown' === e.key && row.nextElementSibling ) {
			e.preventDefault();
			tbody.insertBefore( row.nextElementSibling, row );
			handle.focus();
		}
	} );

	function currentOrder() {
		var ids = [];
		eachRow( function ( row ) {
			var m = ( row.id || '' ).match( /post-(\d+)/ );
			if ( m ) {
				ids.push( m[ 1 ] );
			}
		} );
		return ids;
	}

	function save() {
		var ids = currentOrder();
		if ( ! ids.length ) {
			exit();
			return;
		}
		toggle.disabled = true;

		var body = new URLSearchParams();
		body.set( 'action', 'hvh_reorder_videos' );
		body.set( 'nonce', cfg.nonce || '' );
		if ( cfg.clientId ) {
			body.set( 'client', cfg.clientId ); // Reorder this client's custom videos.
		}
		ids.forEach( function ( id ) {
			body.append( 'order[]', id );
		} );

		fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		} ).then( function ( r ) {
			return r.json();
		} ).then( function ( json ) {
			toggle.disabled = false;
			exit();
			if ( json && json.success ) {
				showNotice( cfg.saved || '', 'success' );
			} else {
				showNotice( cfg.failed || '', 'error' );
			}
		} ).catch( function () {
			toggle.disabled = false;
			exit();
			showNotice( cfg.failed || '', 'error' );
		} );
	}

	function removeNotice() {
		var existing = document.querySelector( '.hvh-reorder-notice' );
		if ( existing && existing.parentNode ) {
			existing.parentNode.removeChild( existing );
		}
	}

	// Show a standard, dismissible wp-admin notice at the top of the page. `type`
	// sets the colour (info | success | error). We add the dismiss button ourselves
	// because WordPress only auto-wires notices present at page load, not ones
	// inserted dynamically, and announce the message via wp.a11y for screen readers.
	function showNotice( message, type ) {
		if ( ! message ) {
			return;
		}

		removeNotice();

		var notice = document.createElement( 'div' );
		notice.className = 'notice notice-' + ( type || 'info' ) + ' is-dismissible hvh-reorder-notice';

		var p = document.createElement( 'p' );
		p.textContent = message;
		notice.appendChild( p );

		var dismiss = document.createElement( 'button' );
		dismiss.type = 'button';
		dismiss.className = 'notice-dismiss';
		dismiss.innerHTML = '<span class="screen-reader-text">' + ( cfg.dismiss || 'Dismiss this notice.' ) + '</span>';
		dismiss.addEventListener( 'click', function () {
			if ( notice.parentNode ) {
				notice.parentNode.removeChild( notice );
			}
		} );
		notice.appendChild( dismiss );

		var wrap   = document.querySelector( '.wrap' );
		var anchor = wrap ? wrap.querySelector( '.wp-header-end' ) : null;
		if ( anchor && anchor.parentNode ) {
			anchor.parentNode.insertBefore( notice, anchor.nextSibling );
		} else if ( wrap ) {
			wrap.insertBefore( notice, wrap.firstChild );
		}

		if ( window.wp && wp.a11y && wp.a11y.speak ) {
			wp.a11y.speak( message, 'error' === type ? 'assertive' : 'polite' );
		}
	}
} )();

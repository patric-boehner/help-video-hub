/**
 * Progressive enhancement for the single-client management screen.
 *
 * The page works without JavaScript: every toggle is a real checkbox and the
 * save recomputes the deltas server-side. This layer just makes it feel live —
 * a switch inside a <summary> shouldn't also toggle the disclosure, switching a
 * collection off should dim its videos, and the counts should update as you go.
 */
( function () {
	'use strict';

	var root = document.querySelector( '.hvh-client' );
	if ( ! root ) {
		return;
	}

	// Localized UI strings (see hvh_client_page_assets); English fallbacks keep the
	// script working if the localize call is ever missing.
	var l10n = window.hvhClient || {};

	// Show/hide the one-time key reveal, and select it on focus for easy copying.
	var keyField = root.querySelector( '[data-hvh-key]' );
	if ( keyField ) {
		keyField.addEventListener( 'focus', function () {
			keyField.select();
		} );
		var keyToggle = root.querySelector( '[data-hvh-key-toggle]' );
		if ( keyToggle ) {
			keyToggle.addEventListener( 'click', function () {
				var reveal = 'password' === keyField.type;
				keyField.type = reveal ? 'text' : 'password';
				keyToggle.setAttribute( 'aria-pressed', reveal ? 'true' : 'false' );
				keyToggle.setAttribute( 'aria-label', reveal ? ( l10n.hideKey || 'Hide key' ) : ( l10n.showKey || 'Show key' ) );
				var icon = keyToggle.querySelector( '.dashicons' );
				if ( icon ) {
					icon.classList.toggle( 'dashicons-visibility', ! reveal );
					icon.classList.toggle( 'dashicons-hidden', reveal );
				}
			} );
		}

		var keyCopy   = root.querySelector( '[data-hvh-key-copy]' );
		var keyCopied = root.querySelector( '[data-hvh-key-copied]' );
		if ( keyCopy ) {
			keyCopy.addEventListener( 'click', function () {
				var flash = function () {
					if ( ! keyCopied ) {
						return;
					}
					keyCopied.textContent = keyCopied.getAttribute( 'data-hvh-copied-text' ) || l10n.copied || 'Copied';
					window.setTimeout( function () {
						keyCopied.textContent = '';
					}, 2000 );
				};
				var selectFallback = function () {
					keyField.select();
					try {
						document.execCommand( 'copy' );
						flash();
					} catch ( e ) {}
				};
				if ( window.navigator.clipboard && window.navigator.clipboard.writeText ) {
					window.navigator.clipboard.writeText( keyField.value ).then( flash, selectFallback );
				} else {
					selectFallback();
				}
			} );
		}
	}

	// Confirm before regenerating a key (it invalidates the current one).
	var regenBtn = root.querySelector( '[data-hvh-regen]' );
	if ( regenBtn && regenBtn.form ) {
		regenBtn.form.addEventListener( 'submit', function ( event ) {
			var message = regenBtn.getAttribute( 'data-hvh-confirm' ) || '';
			if ( message && ! window.confirm( message ) ) {
				event.preventDefault();
			}
		} );
	}

	// No restriction saved: show just a button, and the field once it's pressed.
	// The button goes away, so focus moves into the field it revealed.
	var bindingOpen  = root.querySelector( '[data-hvh-binding-open]' );
	var bindingField = root.querySelector( '[data-hvh-binding-field]' );
	if ( bindingOpen && bindingField ) {
		bindingField.hidden = true;
		bindingOpen.hidden  = false;
		bindingOpen.addEventListener( 'click', function () {
			bindingField.hidden = false;
			bindingOpen.remove();
			bindingField.querySelector( 'textarea' ).focus();
		} );
	}

	// "Restrict to domains": one-click fill the field from the domains the hub has
	// already seen, so binding uses correctly-spelled hosts instead of typing.
	var useDomains = root.querySelector( '[data-hvh-usedomains]' );
	var domainsField = root.querySelector( '#hvh-allowed-domains' );
	if ( useDomains && domainsField ) {
		useDomains.hidden = false;
		useDomains.addEventListener( 'click', function () {
			var hosts = [];
			var add = function ( value ) {
				value = value.trim();
				if ( value && hosts.indexOf( value ) === -1 ) {
					hosts.push( value );
				}
			};
			// Keep anything already typed, then merge in the seen domains.
			domainsField.value.split( /[\r\n,]+/ ).forEach( add );
			root.querySelectorAll( '.hvh-access__domain-chip' ).forEach( function ( chip ) {
				add( chip.textContent );
			} );
			domainsField.value = hosts.join( '\n' );
			domainsField.focus();
		} );
	}

	// A click on the subscribe control inside a <summary> must not also toggle the
	// disclosure.
	root.querySelectorAll( '.hvh-collection__summary .hvh-collection__subscribe' ).forEach( function ( wrap ) {
		wrap.addEventListener( 'click', function ( event ) {
			event.stopPropagation();
		} );
	} );

	var collections = root.querySelectorAll( '.hvh-collection' );

	collections.forEach( function ( details ) {
		var collectionToggle = details.querySelector( '.hvh-collection__toggle' );
		if ( ! collectionToggle ) {
			return;
		}

		collectionToggle.addEventListener( 'change', function () {
			syncCollection( details );
			updateTotals();
		} );

		details.querySelectorAll( '.hvh-video-toggle' ).forEach( function ( input ) {
			input.addEventListener( 'change', function () {
				updateRowState( input );
				syncCollectionCount( details );
				updateTotals();
			} );
		} );

		syncCollection( details );
	} );

	// Client-only videos: "Remove" disables the row's hidden keep-field until Save
	// (so nothing is lost by a stray click) and turns into "Undo".
	root.querySelectorAll( '[data-hvh-remove]' ).forEach( function ( button ) {
		var row = button.closest( 'tr' );
		var keep = row && row.querySelector( '[data-hvh-keep]' );
		if ( ! keep ) {
			return;
		}
		var title = button.getAttribute( 'data-title' ) || '';
		button.hidden = false;
		button.addEventListener( 'click', function () {
			keep.disabled = ! keep.disabled;
			var removed = keep.disabled;
			row.classList.toggle( 'is-off', removed );
			button.textContent = removed ? ( l10n.undo || 'Undo' ) : ( l10n.removeText || 'Remove' );
			button.setAttribute( 'aria-label', format( removed ? ( l10n.undoRemove || 'Undo removing %s' ) : ( l10n.remove || 'Remove %s' ), title ) );
			updateTotals();
		} );
	} );

	// "Add from library": native datalist search + chips of pending additions.
	// The chip/datalist/keyboard logic is shared with the video editor's Assigned
	// Clients picker (assets/hvh-adder.js); here we just wire in this screen's
	// hidden-field name and keep the footer tally in sync as chips change.
	var adder = root.querySelector( '[data-hvh-adder]' );
	if ( adder && 'function' === typeof window.hvhInitAdder ) {
		window.hvhInitAdder( adder, {
			hiddenName: 'hvh_extras_add[]',
			l10n: { remove: l10n.remove || 'Remove %s' },
			onChange: updateTotals,
		} );
	}

	updateTotals();

	/**
	 * Enable/disable a collection's video toggles to match its on/off state and
	 * refresh its "X of Y shown" count.
	 */
	function syncCollection( details ) {
		var on = isCollectionOn( details );
		details.querySelectorAll( '.hvh-video-toggle' ).forEach( function ( input ) {
			input.disabled = ! on;
			updateRowState( input );
		} );
		syncCollectionCount( details );
	}

	function isCollectionOn( details ) {
		var toggle = details.querySelector( '.hvh-collection__toggle' );
		return !! ( toggle && toggle.checked );
	}

	/** Reflect a video toggle's state on its row (strike-through when off). */
	function updateRowState( input ) {
		var row = input.closest( '.hvh-videolist__row' );
		if ( row ) {
			row.classList.toggle( 'is-off', ! input.checked );
		}
	}

	/** Update one collection's "X of Y shown" label. */
	function syncCollectionCount( details ) {
		var label = details.querySelector( '.hvh-collection__count' );
		if ( ! label ) {
			return;
		}
		var toggles = details.querySelectorAll( '.hvh-video-toggle' );
		var total = toggles.length;
		if ( ! isCollectionOn( details ) || total === 0 ) {
			return; // Leave the server-rendered "N videos" label as-is when off.
		}
		var shown = 0;
		toggles.forEach( function ( t ) {
			if ( t.checked ) {
				shown++;
			}
		} );
		label.textContent = shown + ' of ' + total + ' shown';
	}

	/**
	 * Recompute the footer tally from the live DOM. Uses a Set of video IDs so a
	 * video appearing in two on collections (or as an extra) is counted once —
	 * matching the server's resolved-set logic.
	 */
	function updateTotals() {
		var tally = root.querySelector( '[data-hvh-tally]' );
		if ( ! tally ) {
			return;
		}

		var served = new Set();

		collections.forEach( function ( details ) {
			if ( ! isCollectionOn( details ) ) {
				return;
			}
			details.querySelectorAll( '.hvh-video-toggle' ).forEach( function ( input ) {
				if ( input.checked ) {
					served.add( input.value );
				}
			} );
		} );

		var custom = new Set();
		root.querySelectorAll( 'input[name="hvh_extras[]"]:not(:disabled)' ).forEach( function ( input ) {
			custom.add( input.value );
		} );
		root.querySelectorAll( 'input[name="hvh_extras_add[]"]' ).forEach( function ( input ) {
			custom.add( input.value );
		} );

		custom.forEach( function ( id ) {
			served.add( id );
		} );

		var total = served.size;
		var customCount = custom.size;
		var fromCollections = Math.max( 0, total - customCount );

		// Update only the numbers; the surrounding (translated) words stay as the
		// server rendered them.
		setNumber( tally, '[data-hvh-total]', total );
		setNumber( tally, '[data-hvh-from]', fromCollections );
		setNumber( tally, '[data-hvh-custom]', customCount );
	}

	// Fill a single "%s" with a replacer function, so a "$" in a title is literal.
	function format( template, value ) {
		return String( template ).replace( '%s', function () {
			return value;
		} );
	}

	function setNumber( scope, selector, value ) {
		var el = scope.querySelector( selector );
		if ( el ) {
			el.textContent = String( value );
		}
	}
} )();

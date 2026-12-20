/**
 * "Just for these clients" meta box — enhance the "add a client" picker into a search +
 * chips control, sharing the adder used by the client screen (assets/hvh-adder.js).
 *
 * Scope: this only handles ADDING clients. The already-assigned clients render
 * as real checkboxes server-side, so they submit (and can be unchecked to
 * remove) with or without this script — a JS failure can't drop assignments.
 * Without JS the "add" picker falls back to the native multi-select in
 * <noscript>. Each chip carries a hidden hvh_video_clients[] input.
 */
( function () {
	'use strict';

	var root = document.querySelector( '[data-hvh-client-adder]' );
	if ( ! root || 'function' !== typeof window.hvhInitAdder ) {
		return;
	}

	window.hvhInitAdder( root, {
		hiddenName: 'hvh_video_clients[]',
		l10n: window.hvhVideoClients || {},
		focusOnRemove: true,
	} );
}() );

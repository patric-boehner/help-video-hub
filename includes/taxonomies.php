<?php
/**
 * Taxonomy for Help Videos.
 *
 *  - hvh_collection: WHO sees what, AND how videos are grouped for display. A
 *    client subscribes to collection(s); every video in a subscribed collection
 *    is served to that client and shown under that collection's heading. This is
 *    the by-reference assignment primitive — manage the collection once, every
 *    client referencing it updates. Videos assigned directly to a client (not via
 *    a collection) show under an "Additional Videos" section on the client side.
 *
 * Admin-only (the videos themselves are private) and uses WordPress's native
 * term-management UI — no custom tables, no custom term screens.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the collection taxonomy on hvh_video.
 *
 * Hierarchical so the video edit screen gets the managed checkbox UI (a
 * controlled vocabulary) instead of the free-text tag box.
 */
function hvh_register_taxonomies() {
	register_taxonomy(
		'hvh_collection',
		'hvh_video',
		array(
			'labels'             => array(
				'name'          => __( 'Collections', 'help-video-hub' ),
				'singular_name' => __( 'Collection', 'help-video-hub' ),
				'add_new_item'  => __( 'Add New Collection', 'help-video-hub' ),
				'edit_item'     => __( 'Edit Collection', 'help-video-hub' ),
				'all_items'     => __( 'All Collections', 'help-video-hub' ),
				'menu_name'     => __( 'Collections', 'help-video-hub' ),
			),
			'public'             => false,
			'show_ui'            => true,
			'show_in_menu'       => false,
			'show_admin_column'  => true,
			'show_in_rest'       => false,
			'hierarchical'       => true,
			// Admin-only, like the post types. The defaults would let Editors
			// rename or delete a collection, which changes what every
			// subscribed client sees.
			'capabilities'       => array(
				'manage_terms' => 'manage_options',
				'edit_terms'   => 'manage_options',
				'delete_terms' => 'manage_options',
				'assign_terms' => 'manage_options',
			),
		)
	);
}
add_action( 'init', 'hvh_register_taxonomies' );

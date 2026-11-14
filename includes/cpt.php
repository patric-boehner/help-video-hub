<?php
/**
 * Custom post types: Help Videos and Clients.
 *
 * Both are private (admin-only) — they exist to hold catalog and client data,
 * not to be browsed on the front end. The REST endpoint in rest.php is the only
 * public-facing surface, and it is token-gated.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Map the hub CPTs' PRIMITIVE capabilities to a single admin capability.
 *
 * These post types hold the catalog and the client API credentials, so managing
 * them must be admin-only — not available to Authors/Contributors who hold the
 * default 'post' capabilities.
 *
 * Important: we only remap primitive caps, never the meta caps (edit_post,
 * read_post, delete_post). Mapping a meta cap onto an existing capability like
 * manage_options registers that capability as a meta cap globally, which would
 * make every capless current_user_can('manage_options') check fail site-wide.
 * With map_meta_cap on, WordPress derives the meta caps from these primitives.
 *
 * @return array<string,string> Capability map for register_post_type().
 */
function hvh_admin_only_caps() {
	$cap = 'manage_options';
	return array(
		'edit_posts'             => $cap,
		'edit_others_posts'      => $cap,
		'edit_published_posts'   => $cap,
		'edit_private_posts'     => $cap,
		'publish_posts'          => $cap,
		'read_private_posts'     => $cap,
		'delete_posts'           => $cap,
		'delete_others_posts'    => $cap,
		'delete_published_posts' => $cap,
		'delete_private_posts'   => $cap,
		'create_posts'           => $cap,
	);
}

/**
 * Register the hvh_video and hvh_client post types.
 */
function hvh_register_post_types() {
	register_post_type(
		'hvh_video',
		array(
			'labels'        => array(
				'name'          => __( 'Help Videos', 'help-video-hub' ),
				'singular_name' => __( 'Help Video', 'help-video-hub' ),
				'add_new_item'  => __( 'Add New Help Video', 'help-video-hub' ),
				'edit_item'     => __( 'Edit Help Video', 'help-video-hub' ),
				'all_items'     => __( 'All Help Videos', 'help-video-hub' ),
			),
			'public'        => false,
			'show_ui'       => true,
			'show_in_menu'  => false,
			'show_in_rest'  => false,
			'menu_icon'     => 'dashicons-video-alt3',
			'menu_position' => 25,
			// Admin-only: the catalog feeds what every client receives.
			'capabilities'  => hvh_admin_only_caps(),
			'map_meta_cap'  => true,
			// page-attributes gives an "Order" field so videos can be
			// explicitly ordered within their collection section.
			'supports'      => array( 'title', 'page-attributes' ),
		)
	);

	register_post_type(
		'hvh_client',
		array(
			'labels'        => array(
				'name'          => __( 'Clients', 'help-video-hub' ),
				'singular_name' => __( 'Client', 'help-video-hub' ),
				'add_new_item'  => __( 'Add New Client', 'help-video-hub' ),
				'edit_item'     => __( 'Edit Client', 'help-video-hub' ),
				'all_items'     => __( 'All Clients', 'help-video-hub' ),
			),
			'public'        => false,
			'show_ui'       => true,
			'show_in_menu'  => false,
			'show_in_rest'  => false,
			'menu_icon'     => 'dashicons-groups',
			'menu_position' => 26,
			// Admin-only: clients hold the per-client API credentials.
			'capabilities'  => hvh_admin_only_caps(),
			'map_meta_cap'  => true,
			'supports'      => array( 'title' ),
		)
	);
}
add_action( 'init', 'hvh_register_post_types' );

/**
 * The post statuses a client record can hold.
 *
 * Clients are created as 'publish' but may be moved to any of the standard
 * editable states; the overview queries scan them all so a client is never
 * dropped from a count or column just because it isn't published. Kept in one
 * place so the set can't drift between the several queries that use it.
 *
 * @return string[]
 */
function hvh_client_post_statuses() {
	return array( 'publish', 'pending', 'draft', 'future', 'private' );
}

/**
 * All client post IDs, with their post meta primed in a single query.
 *
 * Several small overview functions load every client (the agency list is small)
 * and then read one meta value per client. A `fields => 'ids'` query skips
 * WP_Query's own meta priming, so we prime the whole set once here — turning an
 * N+1 of get_post_meta() queries into one.
 *
 * @return int[] Client post IDs.
 */
function hvh_get_client_ids() {
	$ids = get_posts(
		array(
			'post_type'   => 'hvh_client',
			'post_status' => hvh_client_post_statuses(),
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);
	$ids = array_map( 'absint', $ids );

	if ( ! empty( $ids ) ) {
		update_meta_cache( 'post', $ids );
	}

	return $ids;
}

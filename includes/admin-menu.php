<?php
/**
 * The hub's admin menu.
 *
 * A "Help Videos" top-level menu groups the hub's screens. All Videos and Clients
 * are the NATIVE CPT list tables (edit.php?post_type=…) — the CPTs register with
 * show_in_menu=false so we can place them under this custom parent. Collections is
 * a custom page (two-pane reorder manager), and the two per-client detail pages
 * (Add Client, Manage Client) are registered with an EMPTY parent: that keeps them
 * off the menu while staying reachable by link. (remove_submenu_page() can't hide
 * them — under a custom top-level it also breaks WordPress's page-access check,
 * because access resolves a page's parent from $submenu, which removal empties.)
 *
 * Render and asset-loading callbacks live in the individual page files; this
 * file only wires the information architecture.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The parent menu slug — the native Help Videos list table. */
const HVH_MENU_PARENT = 'edit.php?post_type=hvh_video';

/**
 * An admin icon: WordPress 7.2's SVG where available, else the matching Dashicon.
 *
 * Core swaps Dashicons for its new SVG icons only in the admin menu and admin
 * bar; icons inside our own screens have to opt in. wp_get_icon() exists from
 * 7.1 but the core-admin collection only from 7.2, so an empty result also
 * falls back. Both forms are decorative (aria-hidden): the surrounding control
 * keeps the accessible name.
 *
 * @param string $icon     Icon name in core's core-admin collection, e.g. 'chevron-right'.
 * @param string $dashicon Fallback Dashicon slug, without the "dashicons-" prefix.
 * @param string $class    Optional extra class names for the icon element.
 * @param int    $size     SVG width/height in pixels. Default 20, the Dashicon size.
 * @return string Icon markup, safe to output as-is.
 */
function hvh_admin_icon( $icon, $dashicon, $class = '', $size = 20 ) {
	if ( function_exists( 'wp_get_icon' ) ) {
		$svg = wp_get_icon(
			'core-admin/' . $icon,
			array(
				'size'  => $size,
				'class' => $class,
			)
		);
		if ( '' !== $svg ) {
			return $svg;
		}
	}

	return sprintf(
		'<span class="%s" aria-hidden="true"></span>',
		esc_attr( trim( 'dashicons dashicons-' . $dashicon . ' ' . $class ) )
	);
}

/**
 * Register the hub menu and attach each custom page's asset loader.
 */
function hvh_register_admin_menu() {
	// Top-level opens the native Help Videos list table.
	add_menu_page(
		__( 'Help Videos', 'help-video-hub' ),
		__( 'Help Videos', 'help-video-hub' ),
		'manage_options',
		HVH_MENU_PARENT,
		'',
		// WordPress 7.2 draws menu icons as SVGs from its icon library; older
		// versions would read the icon name as an image URL, so keep the
		// Dashicon there. dashicons-video-alt3 has no automatic 7.2 mapping.
		function_exists( 'wp_is_valid_icon_name' ) ? 'core-admin/capture-video' : 'dashicons-video-alt3',
		25
	);

	// Relabel the auto-created first submenu from "Help Videos" to "All Videos".
	add_submenu_page( HVH_MENU_PARENT, __( 'All Videos', 'help-video-hub' ), __( 'All Videos', 'help-video-hub' ), 'manage_options', HVH_MENU_PARENT );

	// The Collections overview is a near-core screen with no custom assets to load.
	add_submenu_page( HVH_MENU_PARENT, __( 'Collections', 'help-video-hub' ), __( 'Collections', 'help-video-hub' ), 'manage_options', 'hvh-collections', 'hvh_render_collections_page' );

	// The native Clients list table, placed under the Help Videos parent.
	add_submenu_page( HVH_MENU_PARENT, __( 'Clients', 'help-video-hub' ), __( 'Clients', 'help-video-hub' ), 'manage_options', 'edit.php?post_type=hvh_client' );

	// Off-menu detail pages. Empty parent ('') registers and grants access without
	// adding a visible menu line — reached via the "Add Client" / "Manage videos"
	// links. (Using '' rather than null avoids a PHP 8 null-to-string deprecation.)
	$hook = add_submenu_page( '', __( 'Add Client', 'help-video-hub' ), __( 'Add Client', 'help-video-hub' ), 'manage_options', 'hvh-add-client', 'hvh_render_add_client_page' );
	add_action( 'load-' . $hook, 'hvh_add_client_page_load' );

	$hook = add_submenu_page( '', __( 'Manage Client', 'help-video-hub' ), __( 'Manage Client', 'help-video-hub' ), 'manage_options', 'hvh-client', 'hvh_render_client_page' );
	add_action( 'load-' . $hook, 'hvh_client_page_load' );
}
add_action( 'admin_menu', 'hvh_register_admin_menu' );

/**
 * Keep the "Help Videos" top-level highlighted on the off-menu detail pages and
 * on the native client editor screens (whose natural parent isn't the top-level).
 *
 * @param string $parent_file The parent menu slug WordPress chose.
 * @return string
 */
function hvh_admin_menu_parent( $parent_file ) {
	global $plugin_page;

	if ( in_array( $plugin_page, array( 'hvh-add-client', 'hvh-client' ), true ) ) {
		return HVH_MENU_PARENT;
	}

	// Only the native CPT screens (list tables / editors) need remapping — they
	// have no $plugin_page. Our own submenu pages (e.g. Collections) live under
	// this parent already and report post_type=hvh_video, so we must NOT touch
	// them here or they'd steal another item's highlight.
	if ( empty( $plugin_page ) ) {
		$screen = get_current_screen();
		if ( $screen && in_array( $screen->post_type, array( 'hvh_video', 'hvh_client' ), true ) ) {
			return HVH_MENU_PARENT;
		}
	}

	return $parent_file;
}
add_filter( 'parent_file', 'hvh_admin_menu_parent' );

/**
 * Highlight the matching submenu for the off-menu detail pages and native screens.
 *
 * @param string|null $submenu_file The submenu slug WordPress chose.
 * @return string|null
 */
function hvh_admin_menu_submenu( $submenu_file ) {
	global $plugin_page;

	if ( in_array( $plugin_page, array( 'hvh-add-client', 'hvh-client' ), true ) ) {
		return 'edit.php?post_type=hvh_client';
	}

	// Only remap the native CPT screens (no $plugin_page). A submenu page such as
	// Collections reports post_type=hvh_video because it's registered under the
	// videos parent; without this guard it would be forced to highlight All Videos.
	if ( empty( $plugin_page ) ) {
		$screen = get_current_screen();
		if ( $screen ) {
			if ( 'hvh_client' === $screen->post_type ) {
				return 'edit.php?post_type=hvh_client';
			}
			if ( 'hvh_video' === $screen->post_type ) {
				return HVH_MENU_PARENT;
			}
		}
	}

	return $submenu_file;
}
add_filter( 'submenu_file', 'hvh_admin_menu_submenu' );

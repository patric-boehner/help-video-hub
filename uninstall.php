<?php
/**
 * Uninstall cleanup for Help Video Hub.
 *
 * Removes everything the hub persists: autoloaded options, the video/client
 * custom posts and all their meta, the collection taxonomy terms, and the
 * best-effort per-object transients. Runs only when WordPress deletes the plugin.
 *
 * The CPTs and taxonomy are NOT registered when uninstall.php runs (WordPress
 * loads only this file, not the plugin), so cleanup deliberately avoids helpers
 * that need a registered type — queries go by post_type string and terms are
 * found straight from the taxonomy tables.
 *
 * @package HelpVideoHub
 */

// Exit if not called by WordPress during an uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete all data the hub created on a single site.
 *
 * Factored into one function so both the single-site and the multisite
 * (per-blog) paths run the exact same cleanup.
 *
 * @global wpdb $wpdb WordPress database abstraction.
 */
function hvh_uninstall_site() {
	global $wpdb;

	/*
	 * Options — all autoloaded, so leaving them behind bloats the autoload
	 * cache on every request. These are the complete set the hub writes
	 * (grep-confirmed: keys.php, client-columns.php).
	 */
	delete_option( 'hvh_key_pepper' );
	delete_option( 'hvh_db_version' );
	delete_option( 'hvh_last_active_backfilled' );

	// Cached result of the "can client sites reach us?" check (reachability.php).
	delete_transient( 'hvh_endpoint_blocked' );

	/*
	 * Custom posts + their meta. Query by post_type string (the CPTs are not
	 * registered at uninstall) across every status, then force-delete each so
	 * WordPress also removes the attached post meta — key hashes/hints, client
	 * assignments, embed URLs, and the oEmbed HTML cache. Batched to avoid
	 * loading an unbounded dataset into memory at once.
	 */
	$post_types = array( 'hvh_video', 'hvh_client' );

	foreach ( $post_types as $post_type ) {
		do {
			// 'any' excludes trash/auto-draft, so pass the full status list explicitly.
			$post_ids = get_posts(
				array(
					'post_type'        => $post_type,
					'post_status'      => array( 'publish', 'pending', 'draft', 'future', 'private', 'trash', 'auto-draft', 'inherit' ),
					'numberposts'      => 200,
					'fields'           => 'ids',
					'no_found_rows'    => true,
					'suppress_filters' => true,
				)
			);

			foreach ( $post_ids as $post_id ) {
				// true = bypass trash and permanently delete, taking post meta with it.
				wp_delete_post( $post_id, true );
			}
		} while ( count( $post_ids ) === 200 );
	}

	/*
	 * Collection taxonomy terms. wp_delete_term() needs no registered taxonomy,
	 * so read the term_ids for 'hvh_collection' directly from the taxonomy
	 * table and delete each — this also clears the term_relationships and
	 * termmeta rows for us. ($wpdb->prepare guards the taxonomy literal.)
	 */
	$term_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s",
			'hvh_collection'
		)
	);

	foreach ( $term_ids as $term_id ) {
		wp_delete_term( (int) $term_id, 'hvh_collection' );
	}

	/*
	 * Best-effort transients. The hub sets per-object transients whose keys are
	 * unbounded (client id / post id / user id / hashed IP):
	 *   hvh_api_key_once_*   (keys.php)
	 *   hvh_video_url_error_* (meta-boxes.php)
	 *   hvh_authfail_*       (rate-limit.php)
	 * They all auto-expire, but sweeping them now keeps the options table clean.
	 * Both the value and the timeout row must go, for each prefix, and the LIKE
	 * pattern is escaped so the shared '_' wildcard can't match unintended rows.
	 */
	$transient_prefixes = array( 'hvh_api_key_once_', 'hvh_video_url_error_', 'hvh_authfail_' );

	// Any pending cleanup of an unviewed one-time key (keys.php).
	wp_unschedule_hook( 'hvh_expire_key_once' );

	foreach ( $transient_prefixes as $prefix ) {
		$like = $wpdb->esc_like( $prefix ) . '%';
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_' ) . $like,
				$wpdb->esc_like( '_transient_timeout_' ) . $like
			)
		);
	}
}

/*
 * Run the cleanup on every site of a network so a network-wide uninstall does
 * not orphan data on secondary blogs; otherwise run once on the single site.
 * get_sites() is called with number => 0 (no limit) so every blog is returned
 * and cleaned in this single pass.
 */
if ( is_multisite() ) {
	$site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0, // 0 = no limit; return every blog.
		)
	);

	foreach ( $site_ids as $site_id ) {
		switch_to_blog( $site_id );
		hvh_uninstall_site();
		restore_current_blog();
	}
} else {
	hvh_uninstall_site();
}

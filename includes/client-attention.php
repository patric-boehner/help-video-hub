<?php
/**
 * Which clients need a look: they were connected, then went quiet.
 *
 * Every companion checks in hourly (its key-status cron) and on each video
 * fetch, and each contact stamps hvh_last_active (domains.php). So a long
 * silence means the companion is gone, deactivated, or using a different key —
 * not just that nobody watched a video. A client that has never connected is
 * unfinished setup you already know about, not a breakage, so it stays "Not
 * connected yet" rather than being flagged.
 *
 * Flagged in the Clients list (its Connection column and a "Needs attention"
 * view) and in the client's Save box.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Days of silence before a client is flagged. A week rides out a slow WP-Cron
 * on a low-traffic site without leaving a real problem unnoticed for long.
 */
const HVH_ATTENTION_DAYS = 7;

/**
 * The timestamp before which a client's last contact counts as too long ago.
 *
 * @return int
 */
function hvh_attention_cutoff() {
	return time() - HVH_ATTENTION_DAYS * DAY_IN_SECONDS;
}

/**
 * Whether a client has connected before but the hub hasn't heard from it for
 * HVH_ATTENTION_DAYS.
 *
 * @param WP_Post $client Client post.
 * @return bool
 */
function hvh_client_needs_attention( $client ) {
	if ( ! $client->ID || 'publish' !== $client->post_status ) {
		return false;
	}
	$last_active = (int) get_post_meta( $client->ID, 'hvh_last_active', true );

	return $last_active > 0 && $last_active < hvh_attention_cutoff();
}

/**
 * Meta query matching the same clients as hvh_client_needs_attention(), so
 * the list view and its count agree with the per-row flag. (0 = never
 * connected, so the range starts at 1.)
 *
 * @return array
 */
function hvh_attention_meta_query() {
	return array(
		array(
			'key'     => 'hvh_last_active',
			'value'   => array( 1, hvh_attention_cutoff() - 1 ),
			'compare' => 'BETWEEN',
			'type'    => 'NUMERIC',
		),
	);
}

/**
 * Whether the Clients list is showing only flagged clients (?hvh_attention=1).
 *
 * @return bool
 */
function hvh_is_attention_view() {
	return ! empty( $_GET['hvh_attention'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
}

/**
 * Add a "Needs attention (N)" view beside All / Published. Like core's status
 * views it appears only when there's something in it.
 *
 * @param array<string,string> $views View links.
 * @return array<string,string>
 */
function hvh_client_attention_view( $views ) {
	$count = ( new WP_Query(
		array(
			'post_type'      => 'hvh_client',
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'meta_query'     => hvh_attention_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small, admin-only list.
		)
	) )->found_posts;

	$current = hvh_is_attention_view();
	if ( ! $count && ! $current ) {
		return $views;
	}

	// Only one view can be current: core marks "All" when no status is chosen.
	if ( $current ) {
		$views = str_replace( ' class="current" aria-current="page"', '', $views );
	}

	$views['hvh_attention'] = sprintf(
		'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
		esc_url( add_query_arg( 'hvh_attention', 1, hvh_clients_page_url() ) ),
		$current ? ' class="current" aria-current="page"' : '',
		esc_html__( 'Needs attention', 'help-video-hub' ),
		esc_html( number_format_i18n( $count ) )
	);
	return $views;
}
add_filter( 'views_edit-hvh_client', 'hvh_client_attention_view' );

/**
 * Narrow the Clients list to flagged clients when that view is chosen. Runs
 * after the Last active sort (priority 20) and keeps its meta clause.
 *
 * @param WP_Query $query The list-table query.
 */
function hvh_client_attention_filter( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || 'hvh_client' !== $query->get( 'post_type' ) || ! hvh_is_attention_view() ) {
		return;
	}

	$meta_query = array( hvh_attention_meta_query() );
	$existing   = $query->get( 'meta_query' );
	if ( ! empty( $existing ) ) {
		$meta_query[] = $existing;
	}

	$query->set( 'post_status', 'publish' );
	$query->set( 'meta_query', array_merge( array( 'relation' => 'AND' ), $meta_query ) );
}
add_action( 'pre_get_posts', 'hvh_client_attention_filter', 20 );

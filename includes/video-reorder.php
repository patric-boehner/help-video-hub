<?php
/**
 * Drag-to-reorder for the All Videos list table.
 *
 * A "Reorder" button in the list-table nav turns on a mode that adds a drag
 * handle to each row; dragging (or the arrow keys, for keyboard users) reorders
 * the rows, and the same button — now "Save order" — persists the new order and
 * turns the mode off. Order is stored in each video's menu_order (page-attributes)
 * and is what the REST feed uses to order videos within a client's collection
 * section.
 *
 * The list defaults to menu_order so rows show in saved order. Reordering is
 * offered only in that default view (not while searching or sorted by another
 * column), because dragging a differently-sorted list wouldn't map to an order.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default the All Videos admin list to the saved order (menu_order, then title)
 * unless the user has chosen an explicit column sort.
 *
 * @param WP_Query $query The list-table query.
 */
function hvh_video_default_order( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() ) {
		return;
	}
	if ( 'hvh_video' !== $query->get( 'post_type' ) ) {
		return;
	}
	if ( isset( $_GET['orderby'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- honouring the user's chosen sort.
		return;
	}
	// A client-filtered view is ordered by the client's saved custom order
	// (post__in, set in hvh_video_apply_client_filter) — don't override it.
	if ( ! empty( $_GET['hvh_client'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		return;
	}
	$query->set(
		'orderby',
		array(
			'menu_order' => 'ASC',
			'title'      => 'ASC',
		)
	);
}
add_action( 'pre_get_posts', 'hvh_video_default_order' );

/**
 * Whether reordering makes sense in the current view.
 *
 * Offered in two modes, both requiring no active search:
 *  - Client mode: filtered to a single client. Reorders that client's custom
 *    videos (its direct assignments), stored per-client — so it needs the
 *    client's saved order (the default sort, no explicit column sort).
 *  - Collection mode: filtered to a single collection — the unit a client sees
 *    ordered on their site. Writes the videos' global menu_order, so it accepts
 *    the default or an explicit menu_order sort.
 *
 * A selected client takes precedence over a collection (its view is fully
 * client-scoped).
 *
 * @return bool
 */
function hvh_video_reorder_allowed() {
	// Read-only GET checks; no state change, so no nonce. phpcs:disable WordPress.Security.NonceVerification.Recommended
	if ( ! empty( $_GET['s'] ) ) {
		return false;
	}
	$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';

	if ( ! empty( $_GET['hvh_client'] ) ) {
		return '' === $orderby; // Client list is in its saved (post__in) order.
	}
	if ( ! empty( $_GET['hvh_collection'] ) ) {
		return '' === $orderby || 'menu_order' === $orderby;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	return false;
}

/**
 * The client whose custom videos the current view reorders, or 0 when this is a
 * collection reorder (or reordering isn't available).
 *
 * @return int
 */
function hvh_video_reorder_client_id() {
	if ( ! hvh_video_reorder_allowed() || empty( $_GET['hvh_client'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		return 0;
	}
	return absint( wp_unslash( $_GET['hvh_client'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

/**
 * Whether to show the "filter first" hint: the view is reorder-capable in every
 * way except that no collection or client is selected yet. (When searching or
 * sorted by another column, reordering wouldn't apply anyway, so the hint would
 * mislead — don't show it then.)
 *
 * @return bool
 */
function hvh_video_reorder_hint_applicable() {
	// Read-only GET checks; no state change, so no nonce. phpcs:disable WordPress.Security.NonceVerification.Recommended
	if ( ! empty( $_GET['hvh_collection'] ) || ! empty( $_GET['hvh_client'] ) ) {
		return false;
	}
	if ( ! empty( $_GET['s'] ) ) {
		return false;
	}
	$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	return ( '' === $orderby || 'menu_order' === $orderby );
}

/**
 * Add a narrow drag-handle column at the far left of the list, before the
 * checkbox — only where reordering is available. The cell is empty until the
 * Reorder mode injects a handle into it.
 *
 * @param array<string,string> $columns Existing columns.
 * @return array<string,string>
 */
function hvh_video_reorder_column( $columns ) {
	if ( ! hvh_video_reorder_allowed() ) {
		return $columns;
	}
	$handle = array(
		'hvh_reorder' => '<span class="screen-reader-text">' . esc_html__( 'Reorder', 'help-video-hub' ) . '</span>',
	);
	return $handle + $columns;
}
add_filter( 'manage_hvh_video_posts_columns', 'hvh_video_reorder_column', 5 );

/**
 * Keep Title as the primary column even though the reorder column sits first
 * (otherwise WordPress would treat the far-left column as primary and move the
 * row actions and responsive toggle onto it).
 *
 * @param string $default   The column WordPress chose.
 * @param string $screen_id Current screen ID.
 * @return string
 */
function hvh_video_primary_column( $default, $screen_id ) {
	return ( 'edit-hvh_video' === $screen_id ) ? 'title' : $default;
}
add_filter( 'list_table_primary_column', 'hvh_video_primary_column', 10, 2 );

/**
 * Add the "Reorder" toggle (and its status region) to the top of the list-table
 * nav on the Help Videos list.
 *
 * The button shows whenever the view is orderable (default sort, no search). When
 * the list is filtered to a collection it enters reorder mode; otherwise clicking
 * it just explains that you need to filter to a collection first (a data attribute
 * carries that "ready" state to the script). It stays hidden while searching or
 * sorted by another column, where reordering couldn't apply at all.
 *
 * @param string $which Which nav — 'top' or 'bottom'.
 */
function hvh_video_reorder_button( $which ) {
	if ( 'top' !== $which ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || 'hvh_video' !== $screen->post_type ) {
		return;
	}
	if ( ! hvh_video_reorder_allowed() && ! hvh_video_reorder_hint_applicable() ) {
		return;
	}

	printf(
		'<button type="button" class="button" data-hvh-reorder-toggle data-hvh-reorder-ready="%1$s">%2$s</button>',
		esc_attr( hvh_video_reorder_allowed() ? '1' : '0' ),
		esc_html__( 'Reorder', 'help-video-hub' )
	);
}
add_action( 'manage_posts_extra_tablenav', 'hvh_video_reorder_button' );

/**
 * Enqueue the reorder script on the Help Videos list screen.
 *
 * @param string $hook Current admin page hook.
 */
function hvh_video_reorder_assets( $hook ) {
	if ( 'edit.php' !== $hook ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || 'hvh_video' !== $screen->post_type ) {
		return;
	}

	$client_id = hvh_video_reorder_client_id();

	wp_enqueue_script( 'hvh-admin-videos-reorder', HVH_URL . 'assets/admin-videos-reorder.js', array( 'wp-a11y' ), HVH_VERSION, true );
	wp_localize_script(
		'hvh-admin-videos-reorder',
		'hvhVideoReorder',
		array(
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'hvh_reorder_videos' ),
			// Client reorder mode when set; '' keeps it falsy in JS (localize
			// casts scalars to strings, so 0 would read as truthy "0").
			'clientId'     => $client_id ? (string) $client_id : '',
			'enter'        => __( 'Reorder', 'help-video-hub' ),
			'save'         => __( 'Save order', 'help-video-hub' ),
			'handleLabel'  => __( 'Drag to reorder, or use the up and down arrow keys', 'help-video-hub' ),
			// 24px, the icon's drawn size: scaled to 20 its thin lines read as faint.
			'handleIcon'   => hvh_admin_icon( 'menu', 'menu', '', 24 ),
			'saved'        => __( 'Order saved.', 'help-video-hub' ),
			'failed'       => __( 'Couldn’t save the new order — please try again.', 'help-video-hub' ),
			'needCollection' => __( 'Filter to a collection or client to reorder their videos.', 'help-video-hub' ),
			'dismiss'      => __( 'Dismiss this notice.', 'help-video-hub' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'hvh_video_reorder_assets' );

/**
 * AJAX: persist a new video order.
 *
 * Two modes, chosen by whether a `client` is posted:
 *  - Client mode: reorder that client's custom videos (its hvh_assigned_videos
 *    array) — per-client, touching no global state.
 *  - Collection mode (no client): reorder the videos' global menu_order.
 *
 * Both take the visible rows' IDs in their new order and splice that block back
 * into the full list at the block's current position, so reordering one page of
 * a longer list stays consistent.
 */
function hvh_ajax_reorder_videos() {
	check_ajax_referer( 'hvh_reorder_videos', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Not allowed.', 'help-video-hub' ) ), 403 );
	}

	$order = isset( $_POST['order'] ) && is_array( $_POST['order'] )
		? array_values( array_filter( array_map( 'absint', wp_unslash( $_POST['order'] ) ) ) )
		: array();

	if ( empty( $order ) ) {
		wp_send_json_error( array( 'message' => __( 'No order received.', 'help-video-hub' ) ), 400 );
	}

	$client_id = isset( $_POST['client'] ) ? absint( wp_unslash( $_POST['client'] ) ) : 0;
	if ( $client_id ) {
		if ( 'hvh_client' !== get_post_type( $client_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown client.', 'help-video-hub' ) ), 400 );
		}
		hvh_reorder_client_customs( $client_id, $order );
	} else {
		hvh_reorder_catalog( $order );
	}

	wp_send_json_success();
}
add_action( 'wp_ajax_hvh_reorder_videos', 'hvh_ajax_reorder_videos' );

/**
 * Reorder one client's custom videos to match the submitted order, preserving
 * any of its extras not present in the submission (e.g. on another page).
 *
 * @param int   $client_id Client post ID.
 * @param int[] $order     Video IDs in their new order.
 */
function hvh_reorder_client_customs( $client_id, $order ) {
	$extras = get_post_meta( $client_id, 'hvh_assigned_videos', true );
	$extras = is_array( $extras ) ? array_values( array_filter( array_map( 'absint', $extras ) ) ) : array();

	update_post_meta( $client_id, 'hvh_assigned_videos', hvh_reorder_splice( $extras, $order ) );
}

/**
 * Reorder the whole catalog's global menu_order to match the submitted order,
 * then renumber every video sequentially so the order is consistent across
 * pages and the all-unordered starting state is fixed.
 *
 * Writes menu_order directly so a pure ordering change doesn't fire save_post
 * side effects (oEmbed resolution, etc.).
 *
 * @param int[] $order Video IDs in their new order.
 */
function hvh_reorder_catalog( $order ) {
	$all = get_posts(
		array(
			'post_type'   => 'hvh_video',
			'post_status' => array( 'publish', 'pending', 'draft', 'future', 'private' ),
			'numberposts' => -1,
			'fields'      => 'ids',
			'orderby'     => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
		)
	);
	$all = array_map( 'absint', $all );

	global $wpdb;
	$position = 0;
	foreach ( hvh_reorder_splice( $all, $order ) as $id ) {
		++$position;
		$wpdb->update( $wpdb->posts, array( 'menu_order' => $position ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		clean_post_cache( $id );
	}
}

/**
 * Splice a reordered block back into a full ordered list: drop the submitted
 * IDs from their current spots and reinsert them, in their new order, where the
 * block first began. IDs not in $all are ignored; $all entries not submitted
 * keep their relative position.
 *
 * @param int[] $all   The full list in its current order.
 * @param int[] $order The submitted (visible) IDs in their new order.
 * @return int[] The rebuilt full order.
 */
function hvh_reorder_splice( array $all, array $order ) {
	$submitted = array_flip( $order );
	$result    = array();
	$inserted  = false;
	foreach ( $all as $id ) {
		if ( isset( $submitted[ $id ] ) ) {
			if ( ! $inserted ) {
				foreach ( $order as $oid ) {
					if ( in_array( $oid, $all, true ) ) {
						$result[] = $oid;
					}
				}
				$inserted = true;
			}
			continue;
		}
		$result[] = $id;
	}
	return $result;
}

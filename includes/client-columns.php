<?php
/**
 * Native list-table columns and link routing for the Clients screen.
 *
 * The Clients list is WordPress's native hvh_client list table. This file adds
 * the at-a-glance columns (resolved video count, subscribed collections, domains
 * seen, last active) and routes the native Edit / Add New links to the custom
 * "Manage Client" and "Add Client" pages — clients are created and edited there,
 * not in the bare native editor (they only support a title).
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin URL of the Clients list (the native hvh_client list table).
 *
 * Kept as a helper so the detail pages can link "back to all clients" without
 * hardcoding the screen slug.
 *
 * @return string
 */
function hvh_clients_page_url() {
	return admin_url( 'edit.php?post_type=hvh_client' );
}

/**
 * Define the Clients list-table columns: name, then the hub-specific summary
 * columns. Drops the native Date column, which isn't meaningful for a client.
 *
 * @param array<string,string> $columns Existing columns.
 * @return array<string,string>
 */
function hvh_client_admin_columns( $columns ) {
	$new = array();
	if ( isset( $columns['cb'] ) ) {
		$new['cb'] = $columns['cb'];
	}
	$new['title']           = __( 'Client', 'help-video-hub' );
	$new['hvh_videos']      = __( 'Videos', 'help-video-hub' );
	$new['hvh_collections'] = __( 'Collections', 'help-video-hub' );
	$new['hvh_domains']     = __( 'Domains seen', 'help-video-hub' );
	$new['hvh_key']         = __( 'Key', 'help-video-hub' );
	$new['hvh_lastactive']  = __( 'Connection', 'help-video-hub' );
	$new['hvh_dateadded']   = __( 'Date added', 'help-video-hub' );
	return $new;
}
add_filter( 'manage_hvh_client_posts_columns', 'hvh_client_admin_columns' );

/**
 * Make Connection (by last check-in) and Date added sortable.
 *
 * @param array<string,string> $columns Sortable columns.
 * @return array<string,string>
 */
function hvh_client_sortable_columns( $columns ) {
	$columns['hvh_lastactive'] = 'hvh_lastactive';
	$columns['hvh_dateadded']  = 'hvh_dateadded';
	return $columns;
}
add_filter( 'manage_edit-hvh_client_sortable_columns', 'hvh_client_sortable_columns' );

/**
 * Translate the custom sort keys into real query ordering: Last active by the
 * hvh_last_active timestamp meta, Date added by the post date.
 *
 * @param WP_Query $query The list-table query.
 */
function hvh_client_orderby( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() ) {
		return;
	}
	if ( 'hvh_client' !== $query->get( 'post_type' ) ) {
		return;
	}

	$orderby = $query->get( 'orderby' );
	if ( 'hvh_lastactive' === $orderby ) {
		// why: a bare meta_key forces an INNER JOIN that silently drops any client
		// without the hvh_last_active meta (e.g. one created in the window before
		// the meta was initialized, or predating the backfill). An OR EXISTS /
		// NOT EXISTS meta_query is a LEFT JOIN, so meta-less clients still appear
		// (sorted as NULL). Init-at-creation gives new clients a real 0 position;
		// this makes the sort itself safe regardless.
		$order = $query->get( 'order' ) ? $query->get( 'order' ) : 'DESC';
		$query->set(
			'meta_query',
			array(
				'relation'         => 'OR',
				'hvh_last_active'  => array(
					'key'     => 'hvh_last_active',
					'type'    => 'NUMERIC',
					'compare' => 'EXISTS',
				),
				'hvh_last_missing' => array(
					'key'     => 'hvh_last_active',
					'compare' => 'NOT EXISTS',
				),
			)
		);
		$query->set( 'orderby', array( 'hvh_last_active' => $order ) );
	} elseif ( 'hvh_dateadded' === $orderby ) {
		$query->set( 'orderby', 'date' );
	}
}
add_action( 'pre_get_posts', 'hvh_client_orderby' );

/**
 * One-time backfill so every existing client has an hvh_last_active timestamp
 * (from its most recent seen domain, or 0 if never seen). Without it, sorting by
 * the meta would drop clients that predate the meta.
 */
function hvh_client_backfill_last_active() {
	if ( get_option( 'hvh_last_active_backfilled' ) ) {
		return;
	}

	$clients = hvh_get_client_ids();
	foreach ( $clients as $client_id ) {
		if ( '' !== (string) get_post_meta( $client_id, 'hvh_last_active', true ) ) {
			continue;
		}
		$seen = get_post_meta( $client_id, 'hvh_seen_domains', true );
		$seen = is_array( $seen ) ? $seen : array();
		update_post_meta( $client_id, 'hvh_last_active', ! empty( $seen ) ? (int) max( $seen ) : 0 );
	}

	// Autoloaded (the default) so the gate read above is free on every admin_init
	// without a DB hit — a tiny boolean is the intended trade-off.
	update_option( 'hvh_last_active_backfilled', '1' );
}
add_action( 'admin_init', 'hvh_client_backfill_last_active' );

/**
 * Build a client-ID → resolved-video-count map once per request.
 *
 * The Clients list renders this count in a cell per row; resolving it inline
 * (hvh_resolve_client_video_ids) meant a fresh meta fan-out per client — an N+1
 * across the table. Priming every client's meta in one query (hvh_get_client_ids)
 * and resolving each here, memoised statically, turns N per-row builds into one.
 * Mirrors the static-map technique in hvh_video_client_map().
 *
 * @return array<int,int> client_id => resolved video count.
 */
function hvh_client_video_count_map() {
	static $map = null;
	if ( null !== $map ) {
		return $map;
	}
	$map = array();
	foreach ( hvh_get_client_ids() as $client_id ) {
		$map[ $client_id ] = count( hvh_resolve_client_video_ids( $client_id ) );
	}
	return $map;
}

/**
 * Render the custom client-row cells.
 *
 * @param string $column  Column key being rendered.
 * @param int    $post_id Client post ID.
 */
function hvh_client_admin_column_content( $column, $post_id ) {
	switch ( $column ) {
		case 'hvh_videos':
			$counts = hvh_client_video_count_map();
			// Read from the primed map; fall back to a direct resolve only for a
			// row somehow outside the walked set (shouldn't happen in practice).
			echo (int) ( array_key_exists( $post_id, $counts ) ? $counts[ $post_id ] : count( hvh_resolve_client_video_ids( $post_id ) ) );
			return;

		case 'hvh_collections':
			hvh_client_column_collections( $post_id );
			return;

		case 'hvh_domains':
			hvh_client_column_domains( $post_id );
			return;

		case 'hvh_lastactive':
			hvh_client_column_connection( $post_id );
			return;

		case 'hvh_dateadded':
			echo esc_html( get_the_date( '', $post_id ) );
			return;

		case 'hvh_key':
			hvh_client_column_key( $post_id );
			return;
	}
}

/**
 * Key cell: the last-four fingerprint of the client's API key, so you can match
 * it to the key a client site is using. Never the full key (only a hash is
 * stored anyway).
 *
 * @param int $post_id Client post ID.
 */
function hvh_client_column_key( $post_id ) {
	$hint = (string) get_post_meta( $post_id, 'hvh_api_key_hint', true );
	if ( '' === $hint ) {
		echo '<span class="description">' . esc_html__( 'No key', 'help-video-hub' ) . '</span>';
		return;
	}
	printf( '<code>&hellip;%s</code>', esc_html( $hint ) );
}
add_action( 'manage_hvh_client_posts_custom_column', 'hvh_client_admin_column_content', 10, 2 );

/**
 * Collections cell: the names of the collections this client subscribes to.
 *
 * @param int $post_id Client post ID.
 */
function hvh_client_column_collections( $post_id ) {
	$ids   = get_post_meta( $post_id, 'hvh_assigned_collections', true );
	$ids   = is_array( $ids ) ? array_map( 'absint', $ids ) : array();
	$names = array();
	foreach ( $ids as $term_id ) {
		$term = get_term( $term_id, 'hvh_collection' );
		if ( $term && ! is_wp_error( $term ) ) {
			$names[] = $term->name;
		}
	}

	if ( empty( $names ) ) {
		echo '<span aria-hidden="true">&mdash;</span>';
		return;
	}
	echo esc_html( implode( ', ', $names ) );
}

/**
 * Domains cell: the hosts this client's key has connected from, most recent
 * first. Hosts that look non-primary (staging/dev/local) get a muted hint so
 * unexpected use stands out — a spoofable cue, never a security decision.
 *
 * @param int $post_id Client post ID.
 */
function hvh_client_column_domains( $post_id ) {
	$seen = get_post_meta( $post_id, 'hvh_seen_domains', true );
	$seen = is_array( $seen ) ? $seen : array();
	if ( empty( $seen ) ) {
		echo '<span class="description">' . esc_html__( 'None yet', 'help-video-hub' ) . '</span>';
		return;
	}

	arsort( $seen );
	$parts = array();
	foreach ( $seen as $host => $ts ) {
		$host = (string) $host;
		if ( hvh_domain_looks_non_primary( $host ) ) {
			$parts[] = esc_html( $host ) . ' <span class="description">' . esc_html__( '(non-primary)', 'help-video-hub' ) . '</span>';
		} else {
			$parts[] = esc_html( $host );
		}
	}

	// Each host is escaped above; the separator is static markup.
	echo wp_kses_post( implode( '<br />', $parts ) );
}

/**
 * Connection cell: Connected, Not connected yet, or Needs attention (see
 * client-attention.php), with when the site last checked in underneath.
 *
 * @param int $post_id Client post ID.
 */
function hvh_client_column_connection( $post_id ) {
	$client      = get_post( $post_id );
	$last_active = (int) get_post_meta( $post_id, 'hvh_last_active', true );
	/* translators: %s: human-readable time difference, e.g. "6 days". */
	$ago = $last_active > 0 ? sprintf( __( '%s ago', 'help-video-hub' ), human_time_diff( $last_active, time() ) ) : '';

	if ( $client && hvh_client_needs_attention( $client ) ) {
		$state  = 'attention';
		$status = __( 'Needs attention', 'help-video-hub' );
		/* translators: %s: e.g. "2 weeks ago". */
		$detail = sprintf( __( 'Last seen %s', 'help-video-hub' ), $ago );
	} elseif ( $last_active > 0 ) {
		$state  = 'connected';
		$status = __( 'Connected', 'help-video-hub' );
		$detail = $ago;
	} else {
		$state  = 'pending';
		$status = __( 'Not connected yet', 'help-video-hub' );
		$detail = '';
	}

	// The status dot is CSS (admin-clients.css); the word carries the meaning.
	printf( '<span class="hvh-conn hvh-conn--%1$s">%2$s</span>', esc_attr( $state ), esc_html( $status ) );
	if ( '' !== $detail ) {
		echo '<span class="description hvh-conn__detail">' . esc_html( $detail ) . '</span>';
	}
}

/**
 * Enqueue the Clients list stylesheet (the Connection column's status dots),
 * only on that screen.
 *
 * @param string $hook Current admin page hook.
 */
function hvh_client_list_assets( $hook ) {
	if ( 'edit.php' !== $hook ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || 'hvh_client' !== $screen->post_type ) {
		return;
	}
	wp_enqueue_style( 'hvh-admin-base', HVH_URL . 'assets/admin-base.css', array(), HVH_VERSION );
	wp_enqueue_style( 'hvh-admin-clients', HVH_URL . 'assets/admin-clients.css', array( 'hvh-admin-base' ), HVH_VERSION );
}
add_action( 'admin_enqueue_scripts', 'hvh_client_list_assets' );

/**
 * Heuristic: does a host look like a non-primary (staging/dev/local) domain?
 *
 * A spoofable hint for the muted label only — never a security decision.
 *
 * @param string $host Hostname.
 * @return bool
 */
function hvh_domain_looks_non_primary( $host ) {
	$host = strtolower( $host );
	foreach ( array( 'staging', 'stage', 'dev', 'test', 'local', '.localhost' ) as $needle ) {
		if ( false !== strpos( $host, $needle ) ) {
			return true;
		}
	}
	return false;
}

/*
 * Note: routing the row title and "Edit" action to the Manage Client page is
 * already handled in client-page.php (the get_edit_post_link filter there), which
 * also adds the "Edit name" action pointing at the native title editor. We don't
 * duplicate that here, and we deliberately do NOT redirect the native editor, so
 * "Edit name" keeps working.
 */

/**
 * Send the native "Add New" client screen to the custom Add Client page, which
 * collects the name and initial assignments in one step. (Creating a client via
 * the native editor also works — the key is generated on save — but the custom
 * page is the intended entry point.)
 */
function hvh_client_redirect_new() {
	if ( isset( $_GET['post_type'] ) && 'hvh_client' === $_GET['post_type'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		wp_safe_redirect( hvh_add_client_page_url() );
		exit;
	}
}
add_action( 'load-post-new.php', 'hvh_client_redirect_new' );

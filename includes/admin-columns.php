<?php
/**
 * Admin list-table columns for Help Videos.
 *
 * Adds an "Assigned Clients" column so an editor can see, at a glance, which
 * clients receive each video — whether assigned directly (Extra Videos) or
 * pulled in via a subscribed Collection.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shape the video list table: a thumbnail before the title, then Assigned
 * Clients, the Collection column (free from the taxonomy's show_admin_column),
 * and Provider right after it.
 *
 * @param array<string,string> $columns Existing columns.
 * @return array<string,string>
 */
function hvh_video_admin_columns( $columns ) {
	$new            = array();
	$provider_added = false;
	foreach ( $columns as $key => $label ) {
		if ( 'title' === $key ) {
			$new['hvh_thumb'] = __( 'Thumbnail', 'help-video-hub' );
		}
		$new[ $key ] = $label;
		if ( 'title' === $key ) {
			$new['hvh_clients'] = __( 'Assigned Clients', 'help-video-hub' );
		}
		// Provider reads best right after the Collection taxonomy column.
		if ( 'taxonomy-hvh_collection' === $key ) {
			$new['hvh_provider'] = __( 'Provider', 'help-video-hub' );
			$provider_added      = true;
		}
	}
	if ( ! $provider_added ) {
		$new['hvh_provider'] = __( 'Provider', 'help-video-hub' );
	}
	return $new;
}
add_filter( 'manage_hvh_video_posts_columns', 'hvh_video_admin_columns' );

/**
 * Enqueue the small stylesheet that sizes the thumbnail column and badges,
 * only on the Help Videos list screen.
 *
 * @param string $hook Current admin page hook.
 */
function hvh_video_list_assets( $hook ) {
	if ( 'edit.php' !== $hook ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || 'hvh_video' !== $screen->post_type ) {
		return;
	}
	wp_enqueue_style( 'hvh-admin-base', HVH_URL . 'assets/admin-base.css', array(), HVH_VERSION );
	wp_enqueue_style( 'hvh-admin-videos', HVH_URL . 'assets/admin-videos.css', array( 'hvh-admin-base' ), HVH_VERSION );
}
add_action( 'admin_enqueue_scripts', 'hvh_video_list_assets' );

/**
 * Render the custom video-row cells.
 *
 * @param string $column  Column key being rendered.
 * @param int    $post_id Video post ID.
 */
function hvh_video_admin_column_content( $column, $post_id ) {
	switch ( $column ) {
		case 'hvh_thumb':
			hvh_video_column_thumb( $post_id );
			return;
		case 'hvh_provider':
			hvh_video_column_provider( $post_id );
			return;
		case 'hvh_clients':
			break;
		default:
			return;
	}

	$map = hvh_video_client_map();

	if ( empty( $map[ $post_id ] ) ) {
		printf(
			'<span aria-hidden="true">&mdash;</span><span class="screen-reader-text">%s</span>',
			esc_html__( 'No clients assigned', 'help-video-hub' )
		);
		return;
	}

	$links = array();
	foreach ( $map[ $post_id ] as $client_id => $title ) {
		$label = '' !== $title ? $title : __( '(no title)', 'help-video-hub' );
		$edit  = get_edit_post_link( $client_id );
		$links[] = $edit
			? '<a href="' . esc_url( $edit ) . '">' . esc_html( $label ) . '</a>'
			: esc_html( $label );
	}

	// Each link is escaped above; the separator is static markup.
	echo wp_kses_post( implode( ', ', $links ) );
}
add_action( 'manage_hvh_video_posts_custom_column', 'hvh_video_admin_column_content', 10, 2 );

/**
 * Thumbnail cell: the resolved oEmbed thumbnail, or a neutral placeholder so the
 * column never shows a broken image.
 *
 * @param int $post_id Video post ID.
 */
function hvh_video_column_thumb( $post_id ) {
	$thumb = (string) get_post_meta( $post_id, 'hvh_oembed_thumbnail', true );
	if ( '' !== $thumb ) {
		printf(
			'<img class="hvh-col-thumb" src="%s" alt="" loading="lazy" />',
			esc_url( $thumb )
		);
		return;
	}
	echo '<span class="hvh-col-thumb hvh-col-thumb--placeholder" aria-hidden="true"></span>';
}

/**
 * Provider cell: a short badge (e.g. "Loom").
 *
 * @param int $post_id Video post ID.
 */
function hvh_video_column_provider( $post_id ) {
	$label = hvh_provider_label( (string) get_post_meta( $post_id, 'hvh_provider', true ) );
	if ( '' === $label ) {
		echo '<span aria-hidden="true">&mdash;</span>';
		return;
	}
	echo '<span class="hvh-badge">' . esc_html( $label ) . '</span>';
}

/**
 * Add "Collection" and "Provider" dropdowns to the Help Videos list-table toolbar.
 *
 * @param string $post_type Current list-table post type.
 */
function hvh_video_collection_filter( $post_type ) {
	if ( 'hvh_video' !== $post_type ) {
		return;
	}

	// Read-only GET filters; no state change, so no nonce. phpcs:disable WordPress.Security.NonceVerification.Recommended
	$terms = get_terms(
		array(
			'taxonomy'   => 'hvh_collection',
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);
	if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
		$selected = isset( $_GET['hvh_collection'] ) ? sanitize_text_field( wp_unslash( $_GET['hvh_collection'] ) ) : '';

		echo '<label class="screen-reader-text" for="hvh_collection">' . esc_html__( 'Filter by collection', 'help-video-hub' ) . '</label>';
		echo '<select name="hvh_collection" id="hvh_collection">';
		echo '<option value="">' . esc_html__( 'All collections', 'help-video-hub' ) . '</option>';
		foreach ( $terms as $term ) {
			printf(
				'<option value="%1$s" %2$s>%3$s (%4$d)</option>',
				esc_attr( $term->slug ),
				selected( $selected, $term->slug, false ),
				esc_html( $term->name ),
				(int) $term->count
			);
		}
		echo '</select>';
	}

	$providers = hvh_video_providers_present();
	if ( ! empty( $providers ) ) {
		$selected = isset( $_GET['hvh_provider'] ) ? sanitize_text_field( wp_unslash( $_GET['hvh_provider'] ) ) : '';

		echo '<label class="screen-reader-text" for="hvh_provider">' . esc_html__( 'Filter by provider', 'help-video-hub' ) . '</label>';
		echo '<select name="hvh_provider" id="hvh_provider">';
		echo '<option value="">' . esc_html__( 'All providers', 'help-video-hub' ) . '</option>';
		foreach ( $providers as $slug => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $slug ),
				selected( $selected, $slug, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}
add_action( 'restrict_manage_posts', 'hvh_video_collection_filter' );

/**
 * The distinct providers actually present in the library, slug => label.
 *
 * @return array<string,string>
 */
function hvh_video_providers_present() {
	global $wpdb;

	// One DISTINCT query for the provider slugs actually stored on live videos,
	// rather than a get_post_meta() per video on every list-table render (N+1).
	$slugs = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT pm.meta_value
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key = %s
			AND pm.meta_value <> ''
			AND p.post_type = %s
			AND p.post_status NOT IN ( 'trash', 'auto-draft' )",
			'hvh_provider',
			'hvh_video'
		)
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lightweight distinct read for a filter dropdown.

	$supported = hvh_supported_providers();

	$providers = array();
	foreach ( $slugs as $slug ) {
		$slug = (string) $slug;
		// Keep only recognised providers; label via the single source of truth.
		if ( isset( $supported[ $slug ] ) ) {
			$providers[ $slug ] = hvh_provider_label( $slug );
		}
	}
	asort( $providers );

	return $providers;
}

/**
 * Apply the collection and provider filters to the Help Videos list query.
 *
 * @param WP_Query $query The list-table query.
 */
function hvh_video_apply_collection_filter( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() ) {
		return;
	}
	if ( 'hvh_video' !== $query->get( 'post_type' ) ) {
		return;
	}
	// A selected client fully scopes the list to its custom videos (see
	// hvh_video_apply_client_filter); don't also narrow by collection/provider.
	if ( ! empty( $_GET['hvh_client'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$slug = isset( $_GET['hvh_collection'] ) ? sanitize_text_field( wp_unslash( $_GET['hvh_collection'] ) ) : '';
	if ( '' !== $slug ) {
		$query->set(
			'tax_query',
			array(
				array(
					'taxonomy' => 'hvh_collection',
					'field'    => 'slug',
					'terms'    => $slug,
				),
			)
		);
	}

	$provider = isset( $_GET['hvh_provider'] ) ? sanitize_text_field( wp_unslash( $_GET['hvh_provider'] ) ) : '';
	if ( '' !== $provider ) {
		$query->set(
			'meta_query',
			array(
				array(
					'key'   => 'hvh_provider',
					'value' => $provider,
				),
			)
		);
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}
add_action( 'pre_get_posts', 'hvh_video_apply_collection_filter' );

/**
 * Add a "filter by client" dropdown to the Help Videos list. Choosing a client
 * scopes the list to that client's custom videos (its direct assignments), in
 * their saved order — the view where those videos can be drag-reordered.
 *
 * @param string $post_type Current list-table post type.
 */
function hvh_video_client_filter( $post_type ) {
	if ( 'hvh_video' !== $post_type ) {
		return;
	}

	$clients = get_posts(
		array(
			'post_type'   => 'hvh_client',
			'post_status' => 'publish',
			'numberposts' => -1,
			'orderby'     => 'title',
			'order'       => 'ASC',
		)
	);
	if ( empty( $clients ) ) {
		return;
	}

	$selected = isset( $_GET['hvh_client'] ) ? absint( wp_unslash( $_GET['hvh_client'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.

	echo '<label class="screen-reader-text" for="hvh_client">' . esc_html__( 'Filter by client (custom videos)', 'help-video-hub' ) . '</label>';
	echo '<select name="hvh_client" id="hvh_client">';
	echo '<option value="">' . esc_html__( 'All clients', 'help-video-hub' ) . '</option>';
	foreach ( $clients as $client ) {
		$name = '' !== $client->post_title ? $client->post_title : __( '(no name)', 'help-video-hub' );
		printf(
			'<option value="%1$d" %2$s>%3$s</option>',
			(int) $client->ID,
			selected( $selected, $client->ID, false ),
			esc_html( $name )
		);
	}
	echo '</select>';
}
add_action( 'restrict_manage_posts', 'hvh_video_client_filter' );

/**
 * Scope the Help Videos list to a selected client's custom videos, in the
 * client's saved order (hvh_assigned_videos). This is the reorder view for
 * per-client custom ordering, so it deliberately shows only direct assignments
 * — not collection-inherited videos, whose order is managed globally.
 *
 * @param WP_Query $query The list-table query.
 */
function hvh_video_apply_client_filter( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() ) {
		return;
	}
	if ( 'hvh_video' !== $query->get( 'post_type' ) ) {
		return;
	}

	$client_id = isset( $_GET['hvh_client'] ) ? absint( wp_unslash( $_GET['hvh_client'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
	if ( ! $client_id ) {
		return;
	}

	$extras = get_post_meta( $client_id, 'hvh_assigned_videos', true );
	$extras = is_array( $extras ) ? array_values( array_filter( array_map( 'absint', $extras ) ) ) : array();

	// No custom videos → show an empty list (0 is never a real post ID).
	$query->set( 'post__in', empty( $extras ) ? array( 0 ) : $extras );
	$query->set( 'orderby', 'post__in' );
}
add_action( 'pre_get_posts', 'hvh_video_apply_client_filter' );

/**
 * Build a video-ID → assigned-clients map for the current request.
 *
 * Walks every client once (the agency's client list is small) and records both
 * its direct video assignments and the videos it inherits from its subscribed
 * collections. Cached statically so rendering N rows costs one build, not N.
 *
 * @return array<int,array<int,string>> video_id => [ client_id => client_title ].
 */
function hvh_video_client_map() {
	static $map = null;
	if ( null !== $map ) {
		return $map;
	}
	$map = array();

	$clients = get_posts(
		array(
			'post_type'   => 'hvh_client',
			'post_status' => hvh_client_post_statuses(),
			'numberposts' => -1,
			'orderby'     => 'title',
			'order'       => 'ASC',
		)
	);

	foreach ( $clients as $client ) {
		$video_ids = array();

		// Direct "Extra Videos" assignments.
		$extras = get_post_meta( $client->ID, 'hvh_assigned_videos', true );
		if ( is_array( $extras ) ) {
			$video_ids = array_map( 'absint', $extras );
		}

		// Videos inherited from subscribed collections. Uses the shared resolver
		// so this stays in lockstep with the count column and the feed: 'publish'
		// only (a draft video isn't attributed to a client the count excludes),
		// and videos the client switched off within a collection are dropped so
		// the column doesn't list a client that excluded the video.
		$collections = get_post_meta( $client->ID, 'hvh_assigned_collections', true );
		$collections = is_array( $collections ) ? array_map( 'absint', $collections ) : array();
		if ( ! empty( $collections ) ) {
			$excluded         = hvh_get_client_excluded_video_ids( $client->ID );
			$from_collections = hvh_get_collection_video_ids( $collections, $excluded );
			$video_ids        = array_merge( $video_ids, $from_collections );
		}

		foreach ( hvh_clean_ids( $video_ids ) as $video_id ) {
			$map[ $video_id ][ $client->ID ] = $client->post_title;
		}
	}

	return $map;
}

<?php
/**
 * Token-gated REST endpoint that serves a single client's assigned videos.
 *
 * The key is checked inside the handler (not in a permission callback) so we can
 * return a clean 401 and reveal nothing about which keys are valid.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the hub's token-gated routes.
 */
function hvh_register_rest_routes() {
	$args = array(
		'methods'             => WP_REST_Server::READABLE,
		// Each handler authenticates via the client key; no WP auth required.
		'permission_callback' => '__return_true',
	);

	register_rest_route( 'hvh/v1', '/videos', array_merge( $args, array( 'callback' => 'hvh_rest_get_videos' ) ) );
	register_rest_route( 'hvh/v1', '/status', array_merge( $args, array( 'callback' => 'hvh_rest_get_status' ) ) );
}
add_action( 'rest_api_init', 'hvh_register_rest_routes' );

/**
 * Stop caches from storing or sharing the hub's responses.
 *
 * why: these are GET requests told apart only by the X-HVH-Key header, and
 * WordPress sends no-cache headers on REST responses only for logged-in users.
 * A page cache or CDN that caches by URL could otherwise hand one client's
 * videos to another client, or to a caller with no key at all.
 *
 * @param WP_HTTP_Response $response Response about to be sent.
 * @param WP_REST_Server   $server   REST server.
 * @param WP_REST_Request  $request  Request that produced it.
 * @return WP_HTTP_Response
 */
function hvh_rest_no_cache_headers( $response, $server, $request ) {
	if ( 0 !== strpos( $request->get_route(), '/hvh/v1/' ) || ! $response instanceof WP_HTTP_Response ) {
		return $response;
	}

	$response->header( 'Cache-Control', 'no-store, private' );
	$response->header( 'Vary', 'X-HVH-Key' );

	return $response;
}
add_filter( 'rest_post_dispatch', 'hvh_rest_no_cache_headers', 10, 3 );

/**
 * Authenticate a request by its client key, enforce optional domain binding,
 * and record the calling domain.
 *
 * The key is checked here (not in a permission callback) so we return a clean
 * 401 that reveals nothing about which keys are valid. A per-IP throttle on
 * failed key attempts guards against brute force (429) without ever blocking a
 * valid key, and a valid key from a domain the client hasn't been bound to is
 * rejected (403).
 *
 * @param WP_REST_Request $request Incoming request.
 * @return WP_Post|WP_Error The matched client, or a 401/403/429 error.
 */
function hvh_authenticate_request( WP_REST_Request $request ) {
	// The header is the only production path. A ?key= fallback is allowed only
	// on local installs for testing — in production a query-string key would
	// leak into access logs, proxies, and Referer headers.
	$key = $request->get_header( 'X-HVH-Key' );
	if ( empty( $key ) && 'local' === wp_get_environment_type() ) {
		$key = $request->get_param( 'key' );
	}
	$key = sanitize_text_field( (string) $key );

	$client = '' === $key ? null : hvh_find_client_by_key( $key );

	if ( ! $client ) {
		// why: the throttle applies only to requests without a valid key. Checked
		// before the key, it would let anyone sharing an IP with the companions
		// (a CDN or proxy in front of the hub) lock every client out with a
		// handful of bad requests.
		$ip = hvh_get_request_ip();
		if ( hvh_auth_is_throttled( $ip ) ) {
			return new WP_Error( 'hvh_rate_limited', __( 'Too many attempts. Try again later.', 'help-video-hub' ), array( 'status' => 429 ) );
		}
		hvh_auth_note_failure( $ip );

		if ( '' === $key ) {
			return new WP_Error( 'hvh_no_key', __( 'Missing API key.', 'help-video-hub' ), array( 'status' => 401 ) );
		}
		return new WP_Error( 'hvh_invalid_key', __( 'Invalid API key.', 'help-video-hub' ), array( 'status' => 401 ) );
	}

	// The key is valid. If this client is bound to specific domains, the
	// self-reported site must be one of them. A mismatch is a misconfigured (or
	// misused) client, not a brute-force attempt, so it is not throttled.
	$site = $request->get_header( 'X-HVH-Site' );
	if ( ! hvh_client_domain_is_allowed( $client->ID, $site ) ) {
		return new WP_Error( 'hvh_domain_not_allowed', __( 'This key is not authorized for this domain.', 'help-video-hub' ), array( 'status' => 403 ) );
	}

	hvh_record_client_domain( $client->ID, $site );

	return $client;
}

/**
 * Handle the videos request: authenticate by key, return that client's videos
 * as a flat list pre-ordered into display sections.
 *
 * Each row carries a `group` — the collection it's shown under, or "Additional
 * Videos" for a direct assignment. A video in several of the client's
 * collections appears once per collection, so the companion can render a section
 * per group by walking the list in order.
 *
 * ORDERING CONTRACT (load-bearing — do not break):
 * Rows are emitted in FINAL DISPLAY ORDER and the consumer MUST render them in
 * that exact order. The order is: collection sections alphabetical by name →
 * within each, videos by menu_order then title → then the "Additional Videos"
 * section in the CLIENT'S CUSTOM order (the saved post__in order from v0.6.0).
 * The `menu_order` field on each row is informational only. A consumer MUST NOT
 * re-sort the feed by `menu_order`: doing so would corrupt the Additional Videos
 * group, whose intended order is the per-client custom order, NOT menu_order.
 *
 * @param WP_REST_Request $request Incoming request.
 * @return WP_REST_Response|WP_Error
 */
function hvh_rest_get_videos( WP_REST_Request $request ) {
	$client = hvh_authenticate_request( $request );
	if ( is_wp_error( $client ) ) {
		return $client;
	}

	$groups = hvh_resolve_client_video_groups( $client->ID );

	// Prime post + meta caches for every referenced video in one pass, so the
	// per-video get_post()/get_post_meta() calls below hit cache instead of
	// running a query each (the feed's N+1). A video shown in several groups is
	// primed once.
	$prime_ids = array();
	foreach ( $groups as $group ) {
		foreach ( $group['video_ids'] as $video_id ) {
			$prime_ids[] = (int) $video_id;
		}
	}
	$prime_ids = hvh_clean_ids( $prime_ids );
	if ( ! empty( $prime_ids ) ) {
		_prime_post_caches( $prime_ids, false, true );
	}

	// Emit rows in the exact order $groups was built (see the ORDERING CONTRACT
	// above): alphabetical collection sections, each internally menu_order-then-
	// title, followed by Additional Videos in the client's custom post__in order.
	// This flat list IS the display order — we deliberately do not sort it here,
	// and consumers must not re-sort it (menu_order would corrupt the extras).
	$videos = array();
	foreach ( $groups as $group ) {
		foreach ( $group['video_ids'] as $video_id ) {
			$post = get_post( $video_id );
			if ( ! $post || 'hvh_video' !== $post->post_type || 'publish' !== $post->post_status ) {
				continue;
			}

			$videos[] = array(
				'id'          => (int) $post->ID,
				'title'       => get_the_title( $post ),
				'description' => (string) get_post_meta( $post->ID, 'hvh_description', true ),
				'embed_url'   => hvh_get_video_embed_src( $post->ID ),
				'thumbnail'   => (string) get_post_meta( $post->ID, 'hvh_oembed_thumbnail', true ),
				'duration'    => (int) get_post_meta( $post->ID, 'hvh_oembed_duration', true ),
				'group'       => $group['label'],
				// Informational only. The feed is already in display order; do NOT
				// re-sort by this. Extras carry a per-client custom order that is
				// unrelated to menu_order (see the ORDERING CONTRACT above).
				'menu_order'  => (int) $post->menu_order,
			);
		}
	}

	return rest_ensure_response( $videos );
}

/**
 * Normalize a raw value into a clean list of positive integer IDs.
 *
 * The array_values( array_unique( array_filter( array_map( 'absint', … ) ) ) )
 * idiom appeared a dozen times across the hub for turning meta/POST values into
 * de-duplicated post-ID lists; this is the single source of truth for it.
 *
 * @param mixed $raw Scalar or array of ID-ish values.
 * @return int[] De-duplicated positive IDs, reindexed from zero.
 */
function hvh_clean_ids( $raw ) {
	return array_values( array_unique( array_filter( array_map( 'absint', (array) $raw ) ) ) );
}

/**
 * Published videos belonging to a set of collections, minus per-client
 * exclusions, in the order the companion shows them (admin-set menu_order,
 * then title).
 *
 * The "videos from these collections − exclusions" rule was implemented
 * independently in the REST feed, the admin columns, and the client screens,
 * which risked the four copies drifting apart. This is the single source of
 * truth for it; callers keep their own grouping/mapping around it.
 *
 * @param int[] $term_ids Collection (hvh_collection) term IDs. Empty → no videos.
 * @param int[] $excluded Video IDs to drop from the result (optional).
 * @return int[] Published hvh_video IDs, menu_order then title, minus exclusions.
 */
function hvh_get_collection_video_ids( array $term_ids, array $excluded = array() ) {
	$term_ids = hvh_clean_ids( $term_ids );
	if ( empty( $term_ids ) ) {
		return array();
	}

	$ids = get_posts(
		array(
			'post_type'   => 'hvh_video',
			'post_status' => 'publish',
			'numberposts' => -1,
			'fields'      => 'ids',
			'orderby'     => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'tax_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'hvh_collection',
					'field'    => 'term_id',
					'terms'    => $term_ids,
				),
			),
		)
	);
	$ids = array_map( 'absint', $ids );

	$excluded = array_map( 'absint', $excluded );
	if ( ! empty( $excluded ) ) {
		$ids = array_values( array_diff( $ids, $excluded ) );
	}

	return $ids;
}

/**
 * Resolve the de-duplicated set of video IDs a client should receive:
 * every video in its subscribed collections, plus its per-client extras.
 *
 * @param int $client_id Client post ID.
 * @return int[] Unique video post IDs.
 */
function hvh_resolve_client_video_ids( $client_id ) {
	$collection_ids = get_post_meta( $client_id, 'hvh_assigned_collections', true );
	$collection_ids = is_array( $collection_ids ) ? array_map( 'absint', $collection_ids ) : array();

	// Per-client exclusions flip individual collection videos OFF for this
	// client — the "minus exclusions" half of the delta model. They apply only
	// to the collection-derived set; an explicit extra below always wins.
	$excluded         = hvh_get_client_excluded_video_ids( $client_id );
	$from_collections = hvh_get_collection_video_ids( $collection_ids, $excluded );

	$extras = get_post_meta( $client_id, 'hvh_assigned_videos', true );
	$extras = is_array( $extras ) ? array_map( 'absint', $extras ) : array();

	$ids = array_merge( $from_collections, $extras );

	return hvh_clean_ids( $ids );
}

/**
 * Resolve a client's videos grouped into display sections.
 *
 * One section per subscribed collection (alphabetical), holding that
 * collection's published videos in the admin-set order — a video in several of
 * the client's collections appears in each, by design. A final "Additional Videos"
 * section holds videos assigned directly to the client that aren't already shown
 * through a collection, in the client's saved custom order. Per-client
 * exclusions drop a video from its collection section; a direct assignment
 * still surfaces it under Additional Videos.
 *
 * @param int $client_id Client post ID.
 * @return array<int,array{label:string,video_ids:int[]}> Ordered display groups.
 */
function hvh_resolve_client_video_groups( $client_id ) {
	$collection_ids = get_post_meta( $client_id, 'hvh_assigned_collections', true );
	$collection_ids = is_array( $collection_ids ) ? array_map( 'absint', $collection_ids ) : array();
	$excluded       = hvh_get_client_excluded_video_ids( $client_id );

	// Collection sections first, tracking which videos they cover; then any direct
	// assignments not already covered fall into a final "Additional Videos" group.
	$shown_via_coll = array();
	$groups         = hvh_build_collection_groups( $collection_ids, $excluded, $shown_via_coll );

	$extras_group = hvh_build_extras_group( $client_id, $shown_via_coll );
	if ( ! empty( $extras_group ) ) {
		$groups[] = $extras_group;
	}

	return $groups;
}

/**
 * Build the per-collection display groups: one section per subscribed collection
 * (alphabetical by name), each holding that collection's published videos in
 * admin order minus the client's exclusions. Records every video placed in a
 * section in $shown_via_coll so the extras builder can skip duplicates.
 *
 * @param int[] $collection_ids Subscribed collection term IDs.
 * @param int[] $excluded       Per-client excluded video IDs.
 * @param array $shown_via_coll Filled by reference: video_id => true for each
 *                              video shown through a collection.
 * @return array<int,array{label:string,video_ids:int[]}> Ordered collection groups.
 */
function hvh_build_collection_groups( array $collection_ids, array $excluded, array &$shown_via_coll ) {
	// The subscribed collections as terms, ordered for stable section headings.
	$terms = array();
	foreach ( hvh_clean_ids( $collection_ids ) as $term_id ) {
		$term = get_term( $term_id, 'hvh_collection' );
		if ( $term && ! is_wp_error( $term ) ) {
			$terms[] = $term;
		}
	}
	usort( $terms, 'hvh_sort_terms_by_name' );

	$groups = array();
	foreach ( $terms as $term ) {
		// Shared rule: this collection's published videos (menu_order, then title)
		// minus the client's exclusions.
		$ids = hvh_get_collection_video_ids( array( $term->term_id ), $excluded );
		if ( empty( $ids ) ) {
			continue;
		}
		foreach ( $ids as $id ) {
			$shown_via_coll[ $id ] = true;
		}
		$groups[] = array(
			'label'     => $term->name,
			'video_ids' => $ids,
		);
	}

	return $groups;
}

/**
 * Build the final "Additional Videos" group: a client's directly-assigned videos
 * that aren't already shown through a collection, in the client's saved custom
 * order. Returns an empty array when there are no such extras.
 *
 * @param int   $client_id      Client post ID.
 * @param array $shown_via_coll video_id => true for videos already in a section.
 * @return array{label:string,video_ids:int[]}|array<never,never> The group, or [].
 */
function hvh_build_extras_group( $client_id, array $shown_via_coll ) {
	// Direct assignments not already shown via a collection → "Additional Videos".
	$extras = get_post_meta( $client_id, 'hvh_assigned_videos', true );
	$extras = is_array( $extras ) ? array_map( 'absint', $extras ) : array();
	$extras = array_values(
		array_filter(
			$extras,
			static function ( $id ) use ( $shown_via_coll ) {
				return $id && ! isset( $shown_via_coll[ $id ] );
			}
		)
	);

	if ( empty( $extras ) ) {
		return array();
	}

	$custom = get_posts(
		array(
			'post_type'   => 'hvh_video',
			'post_status' => 'publish',
			'numberposts' => -1,
			'fields'      => 'ids',
			'post__in'    => $extras,
			'orderby'     => 'post__in', // The client's saved custom order.
		)
	);
	$custom = array_map( 'absint', $custom );
	if ( empty( $custom ) ) {
		return array();
	}

	return array(
		'label'     => __( 'Additional Videos', 'help-video-hub' ),
		'video_ids' => $custom,
	);
}

/**
 * The videos a client has explicitly switched OFF within its subscribed
 * collections. Stored as a small meta array of video IDs.
 *
 * Exclusions only suppress collection-inherited videos; a video assigned
 * directly as an extra is unaffected. Absent meta means no exclusions, so
 * behaviour is unchanged for clients that have never set one.
 *
 * @param int $client_id Client post ID.
 * @return int[] Normalized, de-duplicated excluded video IDs.
 */
function hvh_get_client_excluded_video_ids( $client_id ) {
	return hvh_clean_ids( get_post_meta( $client_id, 'hvh_excluded_videos', true ) );
}

/**
 * Sort taxonomy terms alphabetically by name (usort comparator).
 *
 * @param WP_Term $a First term.
 * @param WP_Term $b Second term.
 * @return int
 */
function hvh_sort_terms_by_name( $a, $b ) {
	return strcasecmp( $a->name, $b->name );
}

/**
 * Handle the status request: confirm the key and report who it belongs to.
 *
 * Lets the companion verify it holds the right key without the hub ever
 * re-revealing the key itself.
 *
 * @param WP_REST_Request $request Incoming request.
 * @return WP_REST_Response|WP_Error
 */
function hvh_rest_get_status( WP_REST_Request $request ) {
	$client = hvh_authenticate_request( $request );
	if ( is_wp_error( $client ) ) {
		return $client;
	}

	return rest_ensure_response(
		array(
			'client'      => get_the_title( $client ),
			'key_hint'    => (string) get_post_meta( $client->ID, 'hvh_api_key_hint', true ),
			'video_count' => count( hvh_resolve_client_video_ids( $client->ID ) ),
		)
	);
}

<?php
/**
 * Meta boxes for Help Videos and Clients, plus per-client API key generation.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register meta boxes for both post types.
 */
function hvh_add_meta_boxes() {
	add_meta_box(
		'hvh_video_details',
		__( 'Video Details', 'help-video-hub' ),
		'hvh_render_video_meta_box',
		'hvh_video',
		'normal',
		'high'
	);

	add_meta_box(
		'hvh_video_clients',
		__( 'Assigned Clients', 'help-video-hub' ),
		'hvh_render_video_clients_meta_box',
		'hvh_video',
		'normal',
		'default'
	);

	// The client's key, collections, and extras live on the dedicated Manage
	// page (includes/client-page.php) — the native client editor keeps only its
	// name field, so there is a single source of truth for assignment.
}
add_action( 'add_meta_boxes', 'hvh_add_meta_boxes' );

/**
 * Enqueue the Assigned Clients picker's assets, only on the video editor.
 *
 * @param string $hook Current admin page hook.
 */
function hvh_video_clients_assets( $hook ) {
	if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || 'hvh_video' !== $screen->post_type ) {
		return;
	}

	wp_enqueue_style( 'hvh-admin-base', HVH_URL . 'assets/admin-base.css', array(), HVH_VERSION );
	// Shared search-and-chips adder, loaded first so admin-video-clients.js can call it.
	wp_enqueue_script( 'hvh-adder', HVH_URL . 'assets/hvh-adder.js', array(), HVH_VERSION, true );
	wp_enqueue_script( 'hvh-admin-video-clients', HVH_URL . 'assets/admin-video-clients.js', array( 'wp-a11y', 'hvh-adder' ), HVH_VERSION, true );

	wp_localize_script(
		'hvh-admin-video-clients',
		'hvhVideoClients',
		array(
			'remove'  => __( 'Remove %s', 'help-video-hub' ),
			'added'   => __( '%s added.', 'help-video-hub' ),
			'removed' => __( '%s removed.', 'help-video-hub' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'hvh_video_clients_assets' );

/**
 * Render the video details fields: provider, embed URL, description.
 *
 * @param WP_Post $post Current video post.
 */
function hvh_render_video_meta_box( $post ) {
	wp_nonce_field( 'hvh_save_video', 'hvh_video_nonce' );

	$provider    = get_post_meta( $post->ID, 'hvh_provider', true );
	$embed_url   = get_post_meta( $post->ID, 'hvh_embed_url', true );
	$description = get_post_meta( $post->ID, 'hvh_description', true );

	$thumb    = (string) get_post_meta( $post->ID, 'hvh_oembed_thumbnail', true );
	$duration = (int) get_post_meta( $post->ID, 'hvh_oembed_duration', true );

	// Default the field so it is never empty.
	if ( empty( $provider ) ) {
		$provider = 'loom';
	}
	?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row">
				<label for="hvh_provider"><?php esc_html_e( 'Provider', 'help-video-hub' ); ?></label>
			</th>
			<td>
				<select name="hvh_provider" id="hvh_provider">
					<?php foreach ( hvh_supported_providers() as $hvh_slug => $hvh_label ) : ?>
						<option value="<?php echo esc_attr( $hvh_slug ); ?>" <?php selected( $provider, $hvh_slug ); ?>><?php echo esc_html( $hvh_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="hvh_embed_url"><?php esc_html_e( 'Video URL', 'help-video-hub' ); ?></label>
			</th>
			<td>
				<input type="url" class="large-text code" name="hvh_embed_url" id="hvh_embed_url" value="<?php echo esc_url( $embed_url ); ?>" placeholder="https://www.loom.com/share/… or https://youtu.be/…" aria-describedby="hvh_embed_url_hint" />
				<p class="description" id="hvh_embed_url_hint"><?php esc_html_e( 'Paste a Loom, YouTube, Vimeo, Bunny Stream, or WordPress.tv link. On save the hub resolves it to a clean embed and thumbnail — YouTube embeds use the cookieless youtube-nocookie.com host. (Bunny Stream embeds directly and won’t fetch a thumbnail.) A direct embed URL also works.', 'help-video-hub' ); ?></p>
				<?php if ( '' !== $thumb ) : ?>
					<p class="hvh-embed-preview">
						<img class="hvh-embed-preview__thumb" src="<?php echo esc_url( $thumb ); ?>" alt="" width="160" />
						<span class="description hvh-embed-preview__meta">
							<?php
							if ( $duration > 0 ) {
								printf(
									/* translators: %s: video length, e.g. "3:20". */
									esc_html__( 'Resolved · %s', 'help-video-hub' ),
									esc_html( human_readable_duration( gmdate( 'H:i:s', $duration ) ) )
								);
							} else {
								esc_html_e( 'Resolved', 'help-video-hub' );
							}
							?>
						</span>
					</p>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row">
				<label for="hvh_description"><?php esc_html_e( 'Description', 'help-video-hub' ); ?></label>
			</th>
			<td>
				<textarea class="large-text" rows="4" name="hvh_description" id="hvh_description"><?php echo esc_textarea( $description ); ?></textarea>
			</td>
		</tr>
	</table>
	<?php
}

/**
 * Save the video meta. Pairs a nonce check with a capability check.
 *
 * @param int $post_id Video post ID.
 */
function hvh_save_video_meta( $post_id ) {
	if ( ! isset( $_POST['hvh_video_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hvh_video_nonce'] ) ), 'hvh_save_video' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	// esc_url_raw allows only safe schemes — strips javascript: and friends.
	$embed_url = isset( $_POST['hvh_embed_url'] ) ? esc_url_raw( wp_unslash( $_POST['hvh_embed_url'] ) ) : '';
	update_post_meta( $post_id, 'hvh_embed_url', $embed_url );

	// Provider: the dropdown is only a hint — the URL wins. Auto-correct to the
	// provider the URL actually belongs to; flag an error when it isn't supported.
	$selected = isset( $_POST['hvh_provider'] ) ? sanitize_text_field( wp_unslash( $_POST['hvh_provider'] ) ) : 'loom';
	if ( ! in_array( $selected, array_keys( hvh_supported_providers() ), true ) ) {
		$selected = 'loom';
	}

	delete_transient( 'hvh_video_url_error_' . $post_id );
	$detected = hvh_detect_provider_from_url( $embed_url );

	if ( '' === $embed_url ) {
		$provider = $selected; // No URL yet — keep the choice.
	} elseif ( '' !== $detected ) {
		$provider = $detected; // Auto-correct to match the URL.
	} else {
		$provider = $selected; // Unknown host — keep the choice, but flag it.
		set_transient(
			'hvh_video_url_error_' . $post_id,
			__( 'That video URL isn’t a supported provider (Loom, YouTube, Vimeo, Bunny Stream, or WordPress.tv), so it won’t resolve to an embed. Use one of those.', 'help-video-hub' ),
			MINUTE_IN_SECONDS
		);
	}
	update_post_meta( $post_id, 'hvh_provider', $provider );

	$description = isset( $_POST['hvh_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['hvh_description'] ) ) : '';
	update_post_meta( $post_id, 'hvh_description', $description );
}
add_action( 'save_post_hvh_video', 'hvh_save_video_meta' );

/**
 * Detect which provider a video URL belongs to.
 *
 * @param string $url Video URL.
 * @return string One of 'loom', 'youtube', 'vimeo', 'bunny', 'wptv', or '' when
 *                the host isn't a supported one.
 */
function hvh_detect_provider_from_url( $url ) {
	$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
	if ( '' === $host ) {
		return '';
	}
	if ( preg_match( '#(^|\.)loom\.com$#', $host ) ) {
		return 'loom';
	}
	if ( 'youtu.be' === $host || preg_match( '#(^|\.)youtube(-nocookie)?\.com$#', $host ) ) {
		return 'youtube';
	}
	if ( preg_match( '#(^|\.)vimeo\.com$#', $host ) ) {
		return 'vimeo';
	}
	if ( preg_match( '#(^|\.)mediadelivery\.net$#', $host ) ) {
		return 'bunny';
	}
	if ( preg_match( '#(^|\.)wordpress\.tv$#', $host ) ) {
		return 'wptv';
	}
	return '';
}

/**
 * Show the "unsupported URL" notice once, after a save flagged it.
 */
function hvh_video_url_error_notice() {
	$screen = get_current_screen();
	if ( ! $screen || 'hvh_video' !== $screen->post_type || 'post' !== $screen->base ) {
		return;
	}

	$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only, keyed to this post.
	if ( ! $post_id ) {
		return;
	}

	$error = get_transient( 'hvh_video_url_error_' . $post_id );
	if ( false !== $error && '' !== $error ) {
		delete_transient( 'hvh_video_url_error_' . $post_id );
		printf( '<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html( (string) $error ) );
	}
}
add_action( 'admin_notices', 'hvh_video_url_error_notice' );

/**
 * The clients that have this video as a direct assignment (its
 * hvh_assigned_videos), regardless of any collection coverage.
 *
 * @param int $video_id Video post ID.
 * @return int[] Client post IDs.
 */
function hvh_clients_directly_assigned_video( $video_id ) {
	$video_id = absint( $video_id );

	$clients = hvh_get_client_ids();

	$assigned = array();
	foreach ( $clients as $client_id ) {
		$ids = get_post_meta( $client_id, 'hvh_assigned_videos', true );
		$ids = is_array( $ids ) ? array_map( 'absint', $ids ) : array();
		if ( in_array( $video_id, $ids, true ) ) {
			$assigned[] = (int) $client_id;
		}
	}

	return $assigned;
}

/**
 * Render the reverse-assignment field: pick which clients get this video.
 *
 * This edits the same relationship as the client screen's "Additional videos"
 * picker — the per-client hvh_assigned_videos meta — just from the video side,
 * so there is a single source of truth.
 *
 * A search-and-chips picker (enhanced by JS) replaces a checkbox-per-client
 * list, which doesn't scale past a handful of clients. Without JS it falls back
 * to a native multi-select. Clients already covered through a subscribed
 * collection are noted below for context — they don't need adding.
 *
 * @param WP_Post $post Current video post.
 */
function hvh_render_video_clients_meta_box( $post ) {
	wp_nonce_field( 'hvh_save_video_clients', 'hvh_video_clients_nonce' );

	// Only ID + title are read from this list (assignments/coverage are resolved
	// separately), so skip the pagination count and the meta/term cache priming.
	$clients = get_posts(
		array(
			'post_type'              => 'hvh_client',
			'post_status'            => hvh_client_post_statuses(),
			'numberposts'            => -1,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);

	if ( ! $clients ) {
		echo '<p class="description">' . esc_html__( 'No clients yet. Add a client first, then assign this video to it here.', 'help-video-hub' ) . '</p>';
		return;
	}

	$assigned_ids   = hvh_clients_directly_assigned_video( $post->ID );
	$via_collection = hvh_clients_receiving_video_via_collection( $post->ID );

	$client_title = static function ( $client ) {
		return '' !== $client->post_title ? $client->post_title : __( '(no title)', 'help-video-hub' );
	};

	// Split into currently-assigned (real checkboxes — the robust control that
	// works, and preserves data, even if this screen's JS never runs) and the
	// rest (offered for adding through the search picker).
	$assigned   = array();
	$candidates = array();
	foreach ( $clients as $client ) {
		if ( in_array( (int) $client->ID, $assigned_ids, true ) ) {
			$assigned[] = $client;
		} else {
			$candidates[] = $client;
		}
	}
	?>
	<p class="description" id="hvh-client-adder-hint"><?php esc_html_e( 'Choose the clients that should get this video directly. Clients already covered by a collection don’t need adding.', 'help-video-hub' ); ?></p>

	<fieldset>
		<legend class="screen-reader-text"><?php esc_html_e( 'Clients assigned this video', 'help-video-hub' ); ?></legend>

		<?php if ( ! empty( $assigned ) ) : ?>
			<ul class="hvh-assigned-clients">
				<?php foreach ( $assigned as $client ) : ?>
					<li>
						<label>
							<input type="checkbox" name="hvh_video_clients[]" value="<?php echo esc_attr( (string) $client->ID ); ?>" checked />
							<?php echo esc_html( $client_title( $client ) ); ?>
						</label>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="description"><?php esc_html_e( 'Uncheck a client to remove this video from it.', 'help-video-hub' ); ?></p>
		<?php endif; ?>

		<?php if ( ! empty( $candidates ) ) : ?>
			<div class="hvh-adder" data-hvh-client-adder hidden>
				<label for="hvh-client-adder-search" class="screen-reader-text"><?php esc_html_e( 'Search clients to add', 'help-video-hub' ); ?></label>
				<input type="text" id="hvh-client-adder-search" class="regular-text" list="hvh-client-adder-list" placeholder="<?php esc_attr_e( 'Add a client…', 'help-video-hub' ); ?>" autocomplete="off" aria-describedby="hvh-client-adder-hint" data-hvh-adder-search />
				<datalist id="hvh-client-adder-list">
					<?php foreach ( $candidates as $client ) : ?>
						<option value="<?php echo esc_attr( $client_title( $client ) ); ?>" data-id="<?php echo esc_attr( (string) $client->ID ); ?>"></option>
					<?php endforeach; ?>
				</datalist>
				<button type="button" class="button" data-hvh-adder-add><?php esc_html_e( 'Add', 'help-video-hub' ); ?></button>
				<ul class="hvh-adder__chosen" data-hvh-adder-chosen></ul>
			</div>

			<noscript>
				<label for="hvh_video_clients_add"><?php esc_html_e( 'Add clients', 'help-video-hub' ); ?></label><br />
				<select name="hvh_video_clients[]" id="hvh_video_clients_add" multiple size="<?php echo esc_attr( (string) min( count( $candidates ), 10 ) ); ?>" class="widefat">
					<?php foreach ( $candidates as $client ) : ?>
						<option value="<?php echo esc_attr( (string) $client->ID ); ?>"><?php echo esc_html( $client_title( $client ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</noscript>
		<?php endif; ?>
	</fieldset>

	<?php if ( ! empty( $via_collection ) ) : ?>
		<p class="description">
			<?php
			printf(
				/* translators: %s: comma-separated client names. */
				esc_html__( 'Also received through a collection by: %s', 'help-video-hub' ),
				esc_html( implode( ', ', array_map( 'strval', $via_collection ) ) )
			);
			?>
		</p>
	<?php endif; ?>
	<?php
}

/**
 * Clients that receive a given video through a collection they subscribe to.
 *
 * @param int $video_id Video post ID.
 * @return array<int,string> client_id => client_title.
 */
function hvh_clients_receiving_video_via_collection( $video_id ) {
	$terms = wp_get_object_terms( $video_id, 'hvh_collection', array( 'fields' => 'ids' ) );
	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		return array();
	}
	$terms = array_map( 'absint', $terms );

	$video_id = absint( $video_id );

	// Walk clients through the shared helper, which primes every client's meta in
	// one query, so the per-client reads below hit cache instead of running a
	// get_post_meta() query each (fan-out N+1). Titles come from the primed cache.
	$result = array();
	foreach ( hvh_get_client_ids() as $client_id ) {
		$subscribed = get_post_meta( $client_id, 'hvh_assigned_collections', true );
		$subscribed = is_array( $subscribed ) ? array_map( 'absint', $subscribed ) : array();
		if ( ! array_intersect( $terms, $subscribed ) ) {
			continue;
		}
		// A video the client has switched off is no longer received via the
		// collection, so don't mark it as covered.
		if ( in_array( $video_id, hvh_get_client_excluded_video_ids( $client_id ), true ) ) {
			continue;
		}
		$result[ $client_id ] = get_the_title( $client_id );
	}

	return $result;
}

/**
 * Reconcile this video's direct client assignments from the video screen.
 *
 * For every client, add or remove this video from its hvh_assigned_videos to
 * match the checkboxes. Writing to the client meta keeps a single source of
 * truth shared with the client screen's "Extra Videos" picker.
 *
 * @param int $post_id Video post ID.
 */
function hvh_save_video_clients( $post_id ) {
	if ( ! isset( $_POST['hvh_video_clients_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hvh_video_clients_nonce'] ) ), 'hvh_save_video_clients' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	// Selected clients. An absent key means every box was unchecked.
	$selected = array();
	if ( isset( $_POST['hvh_video_clients'] ) && is_array( $_POST['hvh_video_clients'] ) ) {
		$selected = array_map( 'absint', wp_unslash( $_POST['hvh_video_clients'] ) );
		$selected = array_values( array_filter( $selected ) );
	}

	$video_id = (int) $post_id;

	// One query for the client IDs, with their meta primed once, so the per-client
	// read below doesn't run a get_post_meta() query each (fan-out N+1).
	$clients = hvh_get_client_ids();

	foreach ( $clients as $client_id ) {
		if ( ! current_user_can( 'edit_post', $client_id ) ) {
			continue;
		}

		$assigned = get_post_meta( $client_id, 'hvh_assigned_videos', true );
		$assigned = is_array( $assigned ) ? array_map( 'absint', $assigned ) : array();

		$has  = in_array( $video_id, $assigned, true );
		$want = in_array( (int) $client_id, $selected, true );

		if ( $want && ! $has ) {
			$assigned[] = $video_id;
			update_post_meta( $client_id, 'hvh_assigned_videos', hvh_clean_ids( $assigned ) );
		} elseif ( ! $want && $has ) {
			update_post_meta( $client_id, 'hvh_assigned_videos', array_values( array_diff( $assigned, array( $video_id ) ) ) );
		}
	}
}
add_action( 'save_post_hvh_video', 'hvh_save_video_clients' );

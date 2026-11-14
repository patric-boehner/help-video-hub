<?php
/**
 * The single-client management screen.
 *
 * One bespoke page per client — the product's core curation surface. It shows
 * the client's key fingerprint, the domains its key has been seen from, the
 * collections it subscribes to (each expandable to per-video toggles that drive
 * the exclusion delta), and its per-client custom videos. Records never "live"
 * here; this page only references the shared library.
 *
 * Accessed at admin.php?page=hvh-client&client=ID. Registered (in admin-menu.php)
 * as a hidden submenu under Clients — reachable by link, not shown in the menu —
 * so the custom Clients list stays the "All clients" home.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue this screen's assets only when it loads. The menu registration lives
 * in includes/admin-menu.php (the page is hidden, reached by link).
 */
function hvh_client_page_load() {
	add_action( 'admin_enqueue_scripts', 'hvh_client_page_assets' );
}

/**
 * Register the page's stylesheet and progressive-enhancement script.
 */
function hvh_client_page_assets() {
	wp_enqueue_style( 'hvh-admin-base', HVH_URL . 'assets/admin-base.css', array(), HVH_VERSION );
	wp_enqueue_style( 'hvh-admin-client', HVH_URL . 'assets/admin-client.css', array( 'hvh-admin-base' ), HVH_VERSION );
	// Shared search-and-chips adder, loaded first so admin-client.js can call it.
	wp_enqueue_script( 'hvh-adder', HVH_URL . 'assets/hvh-adder.js', array(), HVH_VERSION, true );
	wp_enqueue_script( 'hvh-admin-client', HVH_URL . 'assets/admin-client.js', array( 'hvh-adder' ), HVH_VERSION, true );

	// UI strings the script would otherwise hardcode: the key-reveal toggle, the
	// copied-confirmation, and the adder's chip "remove" label ('%s' = video title).
	wp_localize_script(
		'hvh-admin-client',
		'hvhClient',
		array(
			'showKey' => __( 'Show key', 'help-video-hub' ),
			'hideKey' => __( 'Hide key', 'help-video-hub' ),
			'copied'  => __( 'Copied', 'help-video-hub' ),
			'remove'  => __( 'Remove %s', 'help-video-hub' ),
		)
	);
}

/**
 * Make the management page the primary edit surface for a client.
 *
 * The native edit screen still owns creating a client and editing its name, but
 * the Manage page owns assignment — so the "Edit" link (and post-title link)
 * point here, with a separate "Edit name" action for the native screen.
 *
 * @param string $link    The native edit URL.
 * @param int    $post_id Post being linked.
 * @return string
 */
function hvh_redirect_client_edit_link( $link, $post_id ) {
	if ( $post_id && 'hvh_client' === get_post_type( $post_id ) ) {
		return hvh_client_page_url( $post_id );
	}
	return $link;
}
add_filter( 'get_edit_post_link', 'hvh_redirect_client_edit_link', 10, 2 );

/**
 * The admin URL of the management page for a given client.
 *
 * @param int $client_id Client post ID.
 * @return string
 */
function hvh_client_page_url( $client_id ) {
	return add_query_arg(
		array(
			'page'   => 'hvh-client',
			'client' => (int) $client_id,
		),
		admin_url( 'admin.php' )
	);
}

/**
 * Provider badge markup for a video, or an em-dash placeholder when the video
 * has no recognised provider. Centralises the badge/placeholder ternary that the
 * video tables on this page and the Add Client page all repeat.
 *
 * @param int $post_id Video post ID.
 * @return string Escaped, ready-to-echo HTML.
 */
function hvh_provider_badge_html( $post_id ) {
	$label = hvh_provider_label( (string) get_post_meta( $post_id, 'hvh_provider', true ) );
	if ( '' === $label ) {
		return '<span aria-hidden="true">&mdash;</span>';
	}
	return '<span class="hvh-badge">' . esc_html( $label ) . '</span>';
}

/**
 * Render the management page for the requested client.
 */
function hvh_render_client_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage clients.', 'help-video-hub' ) );
	}

	$client_id = isset( $_GET['client'] ) ? absint( wp_unslash( $_GET['client'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view selection.
	$client    = $client_id ? get_post( $client_id ) : null;

	$all_clients_url = hvh_clients_page_url();

	if ( ! $client || 'hvh_client' !== $client->post_type ) {
		echo '<div class="wrap"><h1>' . esc_html__( 'Manage Client', 'help-video-hub' ) . '</h1>';
		echo '<div class="notice notice-error"><p>' . esc_html__( 'That client could not be found.', 'help-video-hub' ) . '</p></div>';
		echo '<p><a href="' . esc_url( $all_clients_url ) . '">' . esc_html__( '&larr; All clients', 'help-video-hub' ) . '</a></p></div>';
		return;
	}

	$name = '' !== $client->post_title ? $client->post_title : __( '(no name)', 'help-video-hub' );
	?>
	<div class="wrap hvh-client">
		<h1><?php esc_html_e( 'Edit Client', 'help-video-hub' ); ?></h1>
		<hr class="wp-header-end" />

		<?php hvh_client_page_notice(); ?>

		<div class="hvh-rename">
			<label for="hvh-client-name"><strong><?php esc_html_e( 'Client name', 'help-video-hub' ); ?></strong></label><br />
			<input type="text" id="hvh-client-name" name="hvh_client_name" form="hvh-client-form" class="regular-text" value="<?php echo esc_attr( $client->post_title ); ?>" required />
		</div>

		<p class="hvh-client__intro">
			<?php
			printf(
				/* translators: %s: client name. */
				esc_html__( 'Choose which videos %s sees. Most arrive through collections; add custom videos below.', 'help-video-hub' ),
				esc_html( $name )
			);
			?>
		</p>

		<?php hvh_render_client_access_card( $client ); ?>

		<form id="hvh-client-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hvh-client__form">
			<input type="hidden" name="action" value="hvh_save_client_assignment" />
			<input type="hidden" name="client" value="<?php echo esc_attr( (string) $client->ID ); ?>" />
			<?php wp_nonce_field( 'hvh_save_client_assignment', 'hvh_client_assignment_nonce' ); ?>

			<?php
			hvh_render_client_collections_card( $client );
			hvh_render_client_custom_card( $client );
			?>

			<p class="submit">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'help-video-hub' ); ?></button>
			</p>
		</form>

		<?php hvh_render_client_tally( $client ); ?>
	</div>
	<?php
}

/**
 * Show a success notice after a save, then leave the URL clean for reloads.
 */
function hvh_client_page_notice() {
	if ( ! isset( $_GET['hvh_updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag.
		return;
	}
	echo '<div class="notice notice-success is-dismissible"><p>'
		. esc_html__( 'Changes saved.', 'help-video-hub' )
		. '</p></div>';
}

/**
 * Render the access card: key fingerprint (or one-time reveal), regenerate
 * control, and the domains the key has been seen from.
 *
 * The full key is never re-shown: the hub stores only a hash, so this surfaces
 * the fingerprint and offers regeneration (which is also how access is revoked).
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_access_card( $client ) {
	?>
	<div class="postbox">
	<div class="inside hvh-access">
		<?php
		hvh_render_client_key_block( $client );
		hvh_render_client_domains_seen( $client );
		hvh_render_client_domain_binding( $client );
		?>
	</div>
	</div>
	<?php
}

/**
 * Access card — key block: the one-time reveal right after generation, else the
 * fingerprint + regenerate control, else a prompt to save the record to mint one.
 *
 * The full key is never re-shown (the hub stores only a hash). The plaintext is
 * shown a single time from a short-lived, per-user transient that we clear as we
 * read it.
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_key_block( $client ) {
	$hint    = (string) get_post_meta( $client->ID, 'hvh_api_key_hint', true );
	$has_key = '' !== (string) get_post_meta( $client->ID, 'hvh_api_key_hash', true );

	$once_key = 'hvh_api_key_once_' . $client->ID . '_' . get_current_user_id();
	$once     = (string) get_transient( $once_key );
	if ( '' !== $once ) {
		delete_transient( $once_key );
	}
	?>
		<div class="hvh-access__key">
			<?php if ( '' !== $once ) : ?>
				<div class="notice notice-warning inline hvh-access__reveal-notice">
					<p><strong><?php esc_html_e( 'Copy this key now — it will not be shown again.', 'help-video-hub' ); ?></strong></p>
				</div>
				<div class="hvh-access__reveal-field">
					<input type="password" class="code hvh-access__key-input" value="<?php echo esc_attr( $once ); ?>" readonly autocomplete="off" spellcheck="false" aria-label="<?php esc_attr_e( 'API key', 'help-video-hub' ); ?>" data-hvh-key />
					<button type="button" class="button hvh-key-toggle wp-hide-pw" data-hvh-key-toggle aria-pressed="false" aria-label="<?php esc_attr_e( 'Show key', 'help-video-hub' ); ?>">
						<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
					</button>
					<button type="button" class="button hvh-key-copy" data-hvh-key-copy><?php esc_html_e( 'Copy', 'help-video-hub' ); ?></button>
					<span class="hvh-key-copied" data-hvh-key-copied role="status" aria-live="polite" data-hvh-copied-text="<?php esc_attr_e( 'Copied', 'help-video-hub' ); ?>"></span>
				</div>
			<?php elseif ( $has_key ) : ?>
				<div class="hvh-access__keyrow">
					<span class="hvh-access__fingerprint code" aria-label="<?php esc_attr_e( 'API key fingerprint', 'help-video-hub' ); ?>">
						<?php echo esc_html( '••••••••••••' . $hint ); ?>
					</span>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hvh-access__regen">
						<input type="hidden" name="action" value="hvh_regenerate_key" />
						<input type="hidden" name="client" value="<?php echo esc_attr( (string) $client->ID ); ?>" />
						<?php wp_nonce_field( 'hvh_regenerate_key', 'hvh_regen_nonce' ); ?>
						<button type="submit" class="button" data-hvh-regen data-hvh-confirm="<?php esc_attr_e( 'Regenerate this key? The current key stops working immediately.', 'help-video-hub' ); ?>"><?php esc_html_e( 'Regenerate key', 'help-video-hub' ); ?></button>
					</form>
				</div>
				<span class="description hvh-access__regen-hint"><?php esc_html_e( 'Issues a new key and immediately invalidates the current one — this is also how you revoke access.', 'help-video-hub' ); ?></span>
			<?php else : ?>
				<span class="description"><?php esc_html_e( 'No key yet — save the client record once to generate one.', 'help-video-hub' ); ?></span>
			<?php endif; ?>
		</div>
	<?php
}

/**
 * Access card — the domains the client's key has been seen connecting from,
 * most-recent first.
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_domains_seen( $client ) {
	$seen = get_post_meta( $client->ID, 'hvh_seen_domains', true );
	$seen = is_array( $seen ) ? $seen : array();
	arsort( $seen );
	?>
		<div class="hvh-access__domains">
			<?php if ( empty( $seen ) ) : ?>
				<p class="description"><?php esc_html_e( 'No domains seen yet — they appear once a companion connects.', 'help-video-hub' ); ?></p>
			<?php else : ?>
				<p class="hvh-access__domains-label">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: number of distinct domains. */
							_n( '%d domain seen', '%d domains seen', count( $seen ), 'help-video-hub' ),
							count( $seen )
						)
					);
					?>
					<span class="description">
						<?php
						printf(
							/* translators: %s: human-readable time difference, e.g. "6 days". */
							esc_html__( '· last active %s ago', 'help-video-hub' ),
							esc_html( human_time_diff( (int) reset( $seen ), time() ) )
						);
						?>
					</span>
				</p>
				<ul class="hvh-access__domains-list">
					<?php foreach ( array_keys( $seen ) as $host ) : ?>
						<li class="hvh-access__domain-chip"><?php echo esc_html( (string) $host ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	<?php
}

/**
 * Access card — the domain-binding form. An empty list leaves the key usable
 * from any site; the "Use domains seen above" shortcut appears only when there
 * are seen domains to copy from.
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_domain_binding( $client ) {
	$seen = get_post_meta( $client->ID, 'hvh_seen_domains', true );
	$seen = is_array( $seen ) ? $seen : array();

	$allowed = hvh_get_client_allowed_domains( $client->ID );
	?>
		<div class="hvh-access__binding">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hvh-access__bindform">
				<input type="hidden" name="action" value="hvh_save_client_domains" />
				<input type="hidden" name="client" value="<?php echo esc_attr( (string) $client->ID ); ?>" />
				<?php wp_nonce_field( 'hvh_save_client_domains', 'hvh_domains_nonce' ); ?>

				<label for="hvh-allowed-domains" class="hvh-access__binding-label"><strong><?php esc_html_e( 'Restrict to domains', 'help-video-hub' ); ?></strong></label>
				<p class="description hvh-access__binding-hint">
					<?php esc_html_e( 'One domain per line. Leave blank to allow this key on any site (the default). List every environment that should work — e.g. live, staging, and local.', 'help-video-hub' ); ?>
				</p>
				<textarea id="hvh-allowed-domains" name="hvh_allowed_domains" rows="3" class="large-text code" spellcheck="false" autocomplete="off" placeholder="<?php esc_attr_e( 'example.com', 'help-video-hub' ); ?>"><?php echo esc_textarea( implode( "\n", $allowed ) ); ?></textarea>

				<div class="hvh-access__bind-actions">
					<button type="submit" class="button"><?php esc_html_e( 'Save domains', 'help-video-hub' ); ?></button>
					<?php if ( ! empty( $seen ) ) : ?>
						<button type="button" class="button-link hvh-access__usedomains" data-hvh-usedomains hidden><?php esc_html_e( 'Use domains seen above', 'help-video-hub' ); ?></button>
					<?php endif; ?>
				</div>
			</form>
		</div>
	<?php
}

/**
 * Render the collections card: every collection as a switch that expands to its
 * member videos, each with a per-video switch. Unchecking a member excludes it
 * for this client; the collection's full member list rides along as a hidden
 * field so the save can compute the exclusion delta without JavaScript.
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_collections_card( $client ) {
	$subscribed = get_post_meta( $client->ID, 'hvh_assigned_collections', true );
	$subscribed = is_array( $subscribed ) ? array_map( 'absint', $subscribed ) : array();
	$excluded   = hvh_get_client_excluded_video_ids( $client->ID );

	$collections = get_terms(
		array(
			'taxonomy'   => 'hvh_collection',
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);
	if ( is_wp_error( $collections ) ) {
		$collections = array();
	}
	?>
	<div class="postbox">
		<div class="postbox-header"><h2 class="inside"><?php esc_html_e( 'Collections', 'help-video-hub' ); ?></h2></div>
		<div class="inside">
			<p class="description"><?php esc_html_e( 'Turn a set on, then fine-tune individual videos.', 'help-video-hub' ); ?></p>

			<?php if ( empty( $collections ) ) : ?>
				<p class="description"><?php esc_html_e( 'No collections yet. Create one under Help Videos → Collections, tag videos into it, then come back to subscribe this client.', 'help-video-hub' ); ?></p>
			<?php else : ?>
				<?php $auto_open = count( $collections ) <= 1; ?>
				<?php foreach ( $collections as $collection ) : ?>
					<?php hvh_render_collection_row( $collection, $subscribed, $excluded, $auto_open ); ?>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * Render one collection row: a subscribe checkbox on the left plus a disclosure
 * of its member videos (each with a show checkbox on the left).
 *
 * @param WP_Term $collection The collection term.
 * @param int[]   $subscribed Collection IDs this client subscribes to.
 * @param int[]   $excluded   Video IDs this client has switched off.
 * @param bool    $auto_open  Whether to expand the disclosure by default.
 */
function hvh_render_collection_row( $collection, $subscribed, $excluded, $auto_open = true ) {
	$is_on  = in_array( (int) $collection->term_id, $subscribed, true );
	$videos = hvh_get_collection_videos( $collection->term_id );
	$count  = count( $videos );

	// Member IDs ride along so the save can compute (members − checked) exclusions.
	$member_ids = wp_list_pluck( $videos, 'ID' );

	$shown = 0;
	foreach ( $member_ids as $vid ) {
		if ( ! in_array( (int) $vid, $excluded, true ) ) {
			$shown++;
		}
	}
	?>
	<details class="hvh-collection" <?php echo ( $is_on && $auto_open ) ? 'open' : ''; ?> data-collection="<?php echo esc_attr( (string) $collection->term_id ); ?>">
		<summary class="hvh-collection__summary">
			<span class="hvh-collection__subscribe">
				<input type="checkbox" class="hvh-collection__toggle" name="hvh_collections[]" value="<?php echo esc_attr( (string) $collection->term_id ); ?>" <?php checked( $is_on ); ?> aria-label="<?php echo esc_attr( sprintf( /* translators: %s: collection name. */ __( 'Subscribe to %s', 'help-video-hub' ), $collection->name ) ); ?>" />
			</span>
			<span class="hvh-collection__meta">
				<span class="hvh-collection__name"><?php echo esc_html( $collection->name ); ?></span>
				<span class="hvh-collection__count description">
					<?php
					if ( $is_on && $count > 0 ) {
						printf(
							/* translators: 1: shown count, 2: total count. */
							esc_html__( '%1$d of %2$d shown', 'help-video-hub' ),
							(int) $shown,
							(int) $count
						);
					} else {
						printf(
							/* translators: %d: number of videos in the collection. */
							esc_html( _n( '%d video', '%d videos', $count, 'help-video-hub' ) ),
							(int) $count
						);
					}
					?>
				</span>
			</span>
			<span class="hvh-collection__caret dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
		</summary>

		<input type="hidden" name="hvh_collection_members[<?php echo esc_attr( (string) $collection->term_id ); ?>]" value="<?php echo esc_attr( implode( ',', array_map( 'absint', $member_ids ) ) ); ?>" />

		<?php if ( empty( $videos ) ) : ?>
			<p class="description hvh-collection__empty"><?php esc_html_e( 'No videos in this collection yet.', 'help-video-hub' ); ?></p>
		<?php else : ?>
			<table class="wp-list-table widefat fixed striped hvh-videolist">
				<caption class="screen-reader-text"><?php echo esc_html( $collection->name ); ?></caption>
				<thead>
					<tr>
						<td class="check-column"></td>
						<th scope="col" class="column-primary"><?php esc_html_e( 'Video', 'help-video-hub' ); ?></th>
						<th scope="col" class="hvh-col-provider"><?php esc_html_e( 'Provider', 'help-video-hub' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $videos as $video ) : ?>
						<?php
						$vid_on = ! in_array( (int) $video->ID, $excluded, true );
						?>
						<tr class="hvh-videolist__row<?php echo $vid_on ? '' : ' is-off'; ?>">
							<th scope="row" class="check-column">
								<input type="checkbox" class="hvh-video-toggle" name="hvh_video_on[]" value="<?php echo esc_attr( (string) $video->ID ); ?>" <?php checked( $vid_on ); ?> aria-label="<?php echo esc_attr( sprintf( /* translators: %s: video title. */ __( 'Show %s', 'help-video-hub' ), $video->post_title ) ); ?>" />
							</th>
							<td class="column-primary" data-colname="<?php esc_attr_e( 'Video', 'help-video-hub' ); ?>"><span class="hvh-videolist__title"><?php echo esc_html( $video->post_title ); ?></span></td>
							<td class="hvh-col-provider" data-colname="<?php esc_attr_e( 'Provider', 'help-video-hub' ); ?>"><?php echo hvh_provider_badge_html( $video->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns pre-escaped markup. ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</details>
	<?php
}

/**
 * Render the shared "Add from library" picker: a datalist-backed search with a
 * <noscript> multi-select fallback. Shared by the client Manage page and the Add
 * Client page so the markup lives in one place; the caller supplies the eligible
 * library videos and its own surrounding card.
 *
 * @param WP_Post[] $candidates Library videos not already assigned to the client.
 */
function hvh_render_library_adder( $candidates ) {
	?>
			<div class="hvh-custom__add">
				<span class="hvh-custom__addlabel"><strong><?php esc_html_e( 'Add from library', 'help-video-hub' ); ?></strong></span>

				<div class="hvh-adder" data-hvh-adder hidden>
					<label for="hvh-adder-search" class="screen-reader-text"><?php esc_html_e( 'Search the library', 'help-video-hub' ); ?></label>
					<input type="text" id="hvh-adder-search" class="regular-text" list="hvh-adder-list" placeholder="<?php esc_attr_e( 'Type to search…', 'help-video-hub' ); ?>" autocomplete="off" data-hvh-adder-search />
					<datalist id="hvh-adder-list">
						<?php foreach ( $candidates as $candidate ) : ?>
							<option value="<?php echo esc_attr( $candidate->post_title ); ?>" data-id="<?php echo esc_attr( (string) $candidate->ID ); ?>"></option>
						<?php endforeach; ?>
					</datalist>
					<button type="button" class="button" data-hvh-adder-add><?php esc_html_e( 'Add', 'help-video-hub' ); ?></button>
					<ul class="hvh-adder__chosen" data-hvh-adder-chosen></ul>
				</div>

				<noscript>
					<label for="hvh_extras_add"><?php esc_html_e( 'Add from library', 'help-video-hub' ); ?></label><br />
					<select name="hvh_extras_add[]" id="hvh_extras_add" multiple size="<?php echo esc_attr( (string) min( count( $candidates ), 8 ) ); ?>" class="large-text">
						<?php foreach ( $candidates as $candidate ) : ?>
							<option value="<?php echo esc_attr( (string) $candidate->ID ); ?>"><?php echo esc_html( $candidate->post_title ); ?></option>
						<?php endforeach; ?>
					</select>
				</noscript>
			</div>
<?php
}

/**
 * Render the per-client custom videos card: the extras layered on top of
 * collections, plus an "add from library" picker.
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_custom_card( $client ) {
	$extras = get_post_meta( $client->ID, 'hvh_assigned_videos', true );
	$extras = is_array( $extras ) ? array_map( 'absint', $extras ) : array();

	$extra_posts = array();
	foreach ( $extras as $vid ) {
		$post = get_post( $vid );
		if ( $post && 'hvh_video' === $post->post_type ) {
			$extra_posts[] = $post;
		}
	}

	// Library videos not already an extra — candidates for "add from library".
	// The adder reads only ID + title, so skip the count and cache priming.
	$candidates = get_posts(
		array(
			'post_type'              => 'hvh_video',
			'post_status'            => 'publish',
			'numberposts'            => -1,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'exclude'                => $extras,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	?>
	<div class="postbox">
		<div class="postbox-header"><h2 class="inside">
			<?php
			printf(
				/* translators: %s: client name. */
				esc_html__( 'Additional for %s', 'help-video-hub' ),
				esc_html( $client->post_title )
			);
			?>
		</h2></div>
		<div class="inside">
			<span class="description">
				<?php
				printf(
					/* translators: %d: number of custom videos. */
					esc_html( _n( '%d video', '%d videos', count( $extra_posts ), 'help-video-hub' ) ),
					count( $extra_posts )
				);
				?>
			</span>

		<?php if ( empty( $extra_posts ) ) : ?>
			<p class="description hvh-custom__empty"><?php esc_html_e( 'No additional videos yet. Add one from the library below.', 'help-video-hub' ); ?></p>
		<?php else : ?>
			<table class="wp-list-table widefat fixed striped hvh-videolist hvh-videolist--custom">
				<caption class="screen-reader-text"><?php esc_html_e( 'Additional videos', 'help-video-hub' ); ?></caption>
				<thead>
					<tr>
						<td class="check-column"></td>
						<th scope="col" class="column-primary"><?php esc_html_e( 'Video', 'help-video-hub' ); ?></th>
						<th scope="col" class="hvh-col-provider"><?php esc_html_e( 'Provider', 'help-video-hub' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $extra_posts as $video ) : ?>
						<tr class="hvh-videolist__row hvh-videolist__row--custom">
							<th scope="row" class="check-column">
								<input type="checkbox" name="hvh_extras[]" value="<?php echo esc_attr( (string) $video->ID ); ?>" checked aria-label="<?php echo esc_attr( sprintf( /* translators: %s: video title. */ __( 'Keep %s', 'help-video-hub' ), $video->post_title ) ); ?>" />
							</th>
							<td class="column-primary" data-colname="<?php esc_attr_e( 'Video', 'help-video-hub' ); ?>"><span class="hvh-videolist__title"><?php echo esc_html( $video->post_title ); ?></span></td>
							<td class="hvh-col-provider" data-colname="<?php esc_attr_e( 'Provider', 'help-video-hub' ); ?>"><?php echo hvh_provider_badge_html( $video->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns pre-escaped markup. ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description hvh-custom__hint"><?php esc_html_e( 'Unchecking a video removes it from this client.', 'help-video-hub' ); ?></p>
		<?php endif; ?>

		<?php if ( ! empty( $candidates ) ) : ?>
<?php hvh_render_library_adder( $candidates ); ?>
		<?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * Render the resolved-count tally: total served and how it breaks down.
 *
 * Reflects saved state (not unsaved toggles); admin-client.js keeps a live
 * version in sync as switches change.
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_tally( $client ) {
	$total  = count( hvh_resolve_client_video_ids( $client->ID ) );
	$extras = get_post_meta( $client->ID, 'hvh_assigned_videos', true );
	$extras = is_array( $extras ) ? count( array_filter( array_map( 'absint', $extras ) ) ) : 0;
	$from_c = max( 0, $total - $extras );
	?>
	<p class="hvh-client__tally" data-hvh-tally>
		<strong>
			<?php
			printf(
				/* translators: 1: client name, 2: total video count (wrapped in a span). */
				esc_html__( '%1$s sees %2$s videos', 'help-video-hub' ),
				esc_html( $client->post_title ),
				'<span data-hvh-total>' . (int) $total . '</span>'
			);
			?>
		</strong>
		<?php
		printf(
			/* translators: 1: count from collections (span), 2: custom count (span). */
			' — ' . esc_html__( '%1$s from collections + %2$s custom', 'help-video-hub' ),
			'<span data-hvh-from>' . (int) $from_c . '</span>',
			'<span data-hvh-custom>' . (int) $extras . '</span>'
		);
		?>
	</p>
	<?php
}

/**
 * Published videos in a collection, ordered the way the companion shows them
 * (admin-set order, then title).
 *
 * @param int $term_id Collection term ID.
 * @return WP_Post[]
 */
function hvh_get_collection_videos( $term_id ) {
	// Resolve the members through the shared rule (menu_order, then title; no
	// exclusions — this UI shows every member and marks excluded ones "off"),
	// then hydrate to full posts (with meta primed) since the row template reads
	// each video's title and provider.
	$ids = hvh_get_collection_video_ids( array( (int) $term_id ) );
	if ( empty( $ids ) ) {
		return array();
	}

	return get_posts(
		array(
			'post_type'   => 'hvh_video',
			'post_status' => 'publish',
			'numberposts' => -1,
			'post__in'    => $ids,
			'orderby'     => 'post__in', // Preserve the resolver's order.
		)
	);
}

/**
 * Save handler for the client management form.
 *
 * Writes the three deltas — subscribed collections, per-video exclusions, and
 * custom extras — plus an optional key regeneration, then redirects back.
 */
function hvh_handle_client_page_save() {
	$client_id = isset( $_POST['client'] ) ? absint( wp_unslash( $_POST['client'] ) ) : 0;

	if ( ! isset( $_POST['hvh_client_assignment_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hvh_client_assignment_nonce'] ) ), 'hvh_save_client_assignment' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'help-video-hub' ) );
	}
	if ( ! $client_id || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $client_id ) ) {
		wp_die( esc_html__( 'You do not have permission to manage this client.', 'help-video-hub' ) );
	}

	// Client name — the always-visible field at the top saves with everything else.
	$name = isset( $_POST['hvh_client_name'] ) ? sanitize_text_field( wp_unslash( $_POST['hvh_client_name'] ) ) : '';
	if ( '' !== $name && $name !== get_post_field( 'post_title', $client_id ) ) {
		wp_update_post(
			array(
				'ID'         => $client_id,
				'post_title' => $name,
			)
		);
	}

	// Subscribed collections.
	$collections = array();
	if ( isset( $_POST['hvh_collections'] ) && is_array( $_POST['hvh_collections'] ) ) {
		$collections = array_values( array_filter( array_map( 'absint', wp_unslash( $_POST['hvh_collections'] ) ) ) );
	}
	update_post_meta( $client_id, 'hvh_assigned_collections', $collections );

	// Exclusions = (members of subscribed collections) − (videos left switched on).
	update_post_meta( $client_id, 'hvh_excluded_videos', hvh_compute_excluded_from_post( $collections ) );

	// Custom extras: kept rows plus any newly added from the library.
	update_post_meta( $client_id, 'hvh_assigned_videos', hvh_compute_extras_from_post() );

	wp_safe_redirect( add_query_arg( 'hvh_updated', '1', hvh_client_page_url( $client_id ) ) );
	exit;
}
add_action( 'admin_post_hvh_save_client_assignment', 'hvh_handle_client_page_save' );

/**
 * Regenerate a client's key from the access card's "Regenerate key" button.
 *
 * Issues a new key (invalidating the current one) and redirects back, where the
 * one-time reveal shows the fresh key. Also the revoke path.
 */
function hvh_handle_regenerate_key() {
	$client_id = isset( $_POST['client'] ) ? absint( wp_unslash( $_POST['client'] ) ) : 0;

	if ( ! isset( $_POST['hvh_regen_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hvh_regen_nonce'] ) ), 'hvh_regenerate_key' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'help-video-hub' ) );
	}
	if ( ! $client_id || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $client_id ) ) {
		wp_die( esc_html__( 'You do not have permission to manage this client.', 'help-video-hub' ) );
	}

	hvh_generate_client_key( $client_id );

	wp_safe_redirect( add_query_arg( 'hvh_updated', '1', hvh_client_page_url( $client_id ) ) );
	exit;
}
add_action( 'admin_post_hvh_regenerate_key', 'hvh_handle_regenerate_key' );

/**
 * Save a client's allowed-domains binding from the access card.
 *
 * An empty list leaves the key unbound (works from any domain). Values are
 * normalized to bare hosts, so the field tolerates full URLs, "www." prefixes,
 * and mixed case.
 */
function hvh_handle_client_domains_save() {
	$client_id = isset( $_POST['client'] ) ? absint( wp_unslash( $_POST['client'] ) ) : 0;

	if ( ! isset( $_POST['hvh_domains_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hvh_domains_nonce'] ) ), 'hvh_save_client_domains' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'help-video-hub' ) );
	}
	if ( ! $client_id || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $client_id ) ) {
		wp_die( esc_html__( 'You do not have permission to manage this client.', 'help-video-hub' ) );
	}

	$raw     = isset( $_POST['hvh_allowed_domains'] ) ? wp_unslash( $_POST['hvh_allowed_domains'] ) : '';
	$allowed = hvh_parse_allowed_domains_input( $raw );

	if ( empty( $allowed ) ) {
		delete_post_meta( $client_id, 'hvh_allowed_domains' );
	} else {
		update_post_meta( $client_id, 'hvh_allowed_domains', $allowed );
	}

	wp_safe_redirect( add_query_arg( 'hvh_updated', '1', hvh_client_page_url( $client_id ) ) );
	exit;
}
add_action( 'admin_post_hvh_save_client_domains', 'hvh_handle_client_domains_save' );

/**
 * Compute the exclusion set from a submitted form.
 *
 * For each subscribed collection, any member video NOT left switched on is an
 * exclusion. Only members of currently-subscribed collections are considered,
 * so unsubscribing a collection clears its videos' exclusions automatically.
 *
 * @param int[] $collections Subscribed collection IDs from this submission.
 * @return int[] Excluded video IDs.
 */
function hvh_compute_excluded_from_post( $collections ) {
	$on = array();
	if ( isset( $_POST['hvh_video_on'] ) && is_array( $_POST['hvh_video_on'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by caller.
		$on = array_map( 'absint', wp_unslash( $_POST['hvh_video_on'] ) );
	}

	$members_by_collection = array();
	if ( isset( $_POST['hvh_collection_members'] ) && is_array( $_POST['hvh_collection_members'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by caller.
		$members_by_collection = wp_unslash( $_POST['hvh_collection_members'] );
	}

	$excluded = array();
	foreach ( $collections as $term_id ) {
		if ( ! isset( $members_by_collection[ $term_id ] ) ) {
			continue;
		}
		$members  = array_map( 'absint', explode( ',', (string) $members_by_collection[ $term_id ] ) );
		$members  = array_filter( $members );
		$excluded = array_merge( $excluded, array_diff( $members, $on ) );
	}

	return hvh_clean_ids( $excluded );
}

/**
 * Compute the custom-extras set from a submitted form: kept rows plus additions.
 *
 * @return int[] Extra video IDs.
 */
function hvh_compute_extras_from_post() {
	$kept = array();
	if ( isset( $_POST['hvh_extras'] ) && is_array( $_POST['hvh_extras'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by caller.
		$kept = array_map( 'absint', wp_unslash( $_POST['hvh_extras'] ) );
	}

	$added = array();
	if ( isset( $_POST['hvh_extras_add'] ) && is_array( $_POST['hvh_extras_add'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by caller.
		$added = array_map( 'absint', wp_unslash( $_POST['hvh_extras_add'] ) );
	}

	return hvh_clean_ids( array_merge( $kept, $added ) );
}

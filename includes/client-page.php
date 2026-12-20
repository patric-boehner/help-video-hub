<?php
/**
 * The single-client screen, for adding and editing a client.
 *
 * One bespoke page per client — the product's core curation surface. It shows
 * the client's key fingerprint, the domains its key has been seen from, the
 * collections it subscribes to (each expandable to per-video toggles that drive
 * the exclusion delta), and its per-client custom videos. Records never "live"
 * here; this page only references the shared library.
 *
 * Accessed at admin.php?page=hvh-client&client=ID, or without a client ID to add
 * one: like core's "Add New Post", the same screen starts empty and the first
 * Save creates the client (and its key). Registered (in admin-menu.php)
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
			'showKey'    => __( 'Show key', 'help-video-hub' ),
			'hideKey'    => __( 'Hide key', 'help-video-hub' ),
			'copied'     => __( 'Copied', 'help-video-hub' ),
			'remove'     => __( 'Remove %s', 'help-video-hub' ),
			'removeText' => __( 'Remove', 'help-video-hub' ),
			'undo'       => __( 'Undo', 'help-video-hub' ),
			'undoRemove' => __( 'Undo removing %s', 'help-video-hub' ),
		)
	);
}

/**
 * Make this page the edit surface for a client, so the "Edit" link (and the
 * post-title link) in the Clients list point here.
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
 * The admin URL of the Add Client screen: this page with no client yet.
 *
 * @return string
 */
function hvh_add_client_page_url() {
	return add_query_arg( 'page', 'hvh-client', admin_url( 'admin.php' ) );
}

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
 * A video's running time as compact "3:20" markup to sit after its title,
 * or nothing when the host doesn't report one (YouTube and Bunny Stream don't).
 *
 * @param int $post_id Video post ID.
 * @return string Escaped, ready-to-echo HTML (may be empty).
 */
function hvh_runtime_html( $post_id ) {
	$seconds = (int) get_post_meta( $post_id, 'hvh_oembed_duration', true );
	if ( $seconds <= 0 ) {
		return '';
	}
	$hours   = intdiv( $seconds, HOUR_IN_SECONDS );
	$minutes = intdiv( $seconds % HOUR_IN_SECONDS, MINUTE_IN_SECONDS );
	$secs    = $seconds % MINUTE_IN_SECONDS;
	$compact = $hours > 0 ? sprintf( '%d:%02d:%02d', $hours, $minutes, $secs ) : sprintf( '%d:%02d', $minutes, $secs );

	// The compact form for the eye; the spoken form for screen readers.
	return '<span class="hvh-videolist__runtime"><span aria-hidden="true">' . esc_html( $compact ) . '</span>'
		. '<span class="screen-reader-text">' . esc_html( hvh_spoken_duration( $seconds ) ) . '</span></span>';
}

/**
 * A length in words for screen readers, e.g. "10 minutes, 37 seconds". Built
 * here rather than with core's human_readable_duration(), which reads out
 * zero parts ("0 hours, 10 minutes…", "1 hour, 0 minutes, 0 seconds").
 *
 * @param int $seconds Length in seconds.
 * @return string
 */
function hvh_spoken_duration( $seconds ) {
	$hours   = intdiv( $seconds, HOUR_IN_SECONDS );
	$minutes = intdiv( $seconds % HOUR_IN_SECONDS, MINUTE_IN_SECONDS );
	$secs    = $seconds % MINUTE_IN_SECONDS;

	$parts = array();
	if ( $hours ) {
		/* translators: %d: number of hours. */
		$parts[] = sprintf( _n( '%d hour', '%d hours', $hours, 'help-video-hub' ), $hours );
	}
	if ( $minutes ) {
		/* translators: %d: number of minutes. */
		$parts[] = sprintf( _n( '%d minute', '%d minutes', $minutes, 'help-video-hub' ), $minutes );
	}
	if ( $secs || empty( $parts ) ) {
		/* translators: %d: number of seconds. */
		$parts[] = sprintf( _n( '%d second', '%d seconds', $secs, 'help-video-hub' ), $secs );
	}
	return implode( ', ', $parts );
}

/**
 * Render the management page for the requested client.
 */
function hvh_render_client_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage clients.', 'help-video-hub' ) );
	}

	$client_id = isset( $_GET['client'] ) ? absint( wp_unslash( $_GET['client'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view selection.
	$is_new    = 0 === $client_id;

	// A new client is an unsaved stand-in (ID 0): every meta read comes back
	// empty, so the same boxes render blank. Nothing is stored until Save.
	$client = $is_new
		? new WP_Post( (object) array( 'ID' => 0, 'post_type' => 'hvh_client', 'post_title' => '' ) )
		: get_post( $client_id );

	$all_clients_url = hvh_clients_page_url();

	if ( ! $client || 'hvh_client' !== $client->post_type ) {
		echo '<div class="wrap"><h1>' . esc_html__( 'Manage Client', 'help-video-hub' ) . '</h1>';
		echo '<div class="notice notice-error"><p>' . esc_html__( 'That client could not be found.', 'help-video-hub' ) . '</p></div>';
		echo '<p><a href="' . esc_url( $all_clients_url ) . '">' . esc_html__( '&larr; All clients', 'help-video-hub' ) . '</a></p></div>';
		return;
	}

	// The post editor's own two-column layout (#poststuff / columns-2), styled by
	// core: what the client sees in the main column, the save button, summary and
	// rarely-touched access settings in the sidebar. One form saves it all; only
	// "Regenerate key" posts its own form (rendered after, since forms can't nest).
	?>
	<div class="wrap hvh-client">
		<h1><?php echo esc_html( $is_new ? __( 'Add Client', 'help-video-hub' ) : __( 'Edit Client', 'help-video-hub' ) ); ?></h1>
		<hr class="wp-header-end" />

		<?php
		hvh_render_client_key_notice( $client );
		hvh_client_page_notice();
		?>

		<form id="hvh-client-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hvh-client__form">
			<input type="hidden" name="action" value="hvh_save_client_assignment" />
			<input type="hidden" name="client" value="<?php echo esc_attr( (string) $client->ID ); ?>" />
			<?php wp_nonce_field( 'hvh_save_client_assignment', 'hvh_client_assignment_nonce' ); ?>

			<div id="poststuff">
				<div id="post-body" class="metabox-holder columns-2">
					<div id="post-body-content">
						<?php hvh_render_client_name_field( $client ); ?>
					</div>

					<div id="postbox-container-1" class="postbox-container">
						<?php
						hvh_render_client_save_box( $client );
						hvh_render_client_access_card( $client );
						hvh_render_client_sites_box( $client );
						?>
					</div>

					<div id="postbox-container-2" class="postbox-container">
						<?php
						hvh_render_client_collections_card( $client );
						hvh_render_client_custom_card( $client );
						?>
					</div>
				</div>
				<br class="clear" />
			</div>
		</form>

		<?php
		if ( ! $is_new ) {
			hvh_render_client_regen_form( $client );
		}
		?>
	</div>
	<?php
}

/**
 * The client name, in the post editor's title field style.
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_name_field( $client ) {
	?>
	<div id="titlediv">
		<div id="titlewrap">
			<label class="screen-reader-text" for="title"><?php esc_html_e( 'Client name', 'help-video-hub' ); ?></label>
			<?php // A new client starts here, as a new post starts at its title. ?>
			<input type="text" id="title" name="hvh_client_name" size="30" value="<?php echo esc_attr( $client->post_title ); ?>" placeholder="<?php esc_attr_e( 'Client name', 'help-video-hub' ); ?>" spellcheck="true" autocomplete="off" required <?php echo $client->ID ? '' : 'autofocus'; ?> />
		</div>
	</div>
	<?php
}

/**
 * Sidebar "Save" box, modelled on core's Publish box: what the client will see,
 * when its site last connected, Move to Trash, and the one Save button for the
 * whole page.
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_save_box( $client ) {
	?>
	<?php // .submitbox is the class core's red "Move to Trash" link styles hang off. ?>
	<div class="postbox hvh-savebox submitbox">
		<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Save', 'help-video-hub' ); ?></h2></div>
		<div class="inside">
			<?php hvh_render_client_tally( $client ); ?>
			<?php hvh_render_client_status( $client ); ?>
		</div>
		<div id="major-publishing-actions">
			<?php if ( $client->ID ) : ?>
				<div id="delete-action">
					<a class="submitdelete deletion" href="<?php echo esc_url( hvh_trash_client_url( $client->ID ) ); ?>"><?php esc_html_e( 'Move to Trash', 'help-video-hub' ); ?></a>
				</div>
			<?php endif; ?>
			<div id="publishing-action">
				<button type="submit" class="button button-primary button-large"><?php echo esc_html( $client->ID ? __( 'Save changes', 'help-video-hub' ) : __( 'Create client', 'help-video-hub' ) ); ?></button>
			</div>
			<div class="clear"></div>
		</div>
	</div>
	<?php
}

/**
 * Save box status: when the client's site last checked in. Flagged, with what
 * to check, once it has gone quiet (see client-attention.php).
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_status( $client ) {
	if ( ! $client->ID ) {
		echo '<p class="hvh-savebox__status">' . esc_html__( 'Saving creates the client and its access key.', 'help-video-hub' ) . '</p>';
		return;
	}

	$last_active = (int) get_post_meta( $client->ID, 'hvh_last_active', true );
	$status      = $last_active > 0
		/* translators: %s: human-readable time difference, e.g. "6 days". */
		? sprintf( __( 'Last connected %s ago', 'help-video-hub' ), human_time_diff( $last_active, time() ) )
		: __( 'Not connected yet', 'help-video-hub' );

	if ( ! hvh_client_needs_attention( $client ) ) {
		echo '<p class="hvh-savebox__status">' . esc_html( $status ) . '</p>';
		return;
	}
	?>
	<div class="hvh-savebox__status hvh-savebox__status--attention">
		<p>
			<?php echo hvh_admin_icon( 'caution', 'warning', 'hvh-savebox__status-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core SVG from wp_get_icon(), or a span escaped in hvh_admin_icon(). ?>
			<strong><?php echo esc_html( $status ); ?></strong>
		</p>
		<p><?php esc_html_e( 'Check the companion is active on the client’s site and using this key.', 'help-video-hub' ); ?></p>
	</div>
	<?php
}

/**
 * The standalone form behind "Regenerate key". It lives outside the main form
 * (forms can't nest); the button in the Access box points at it via form="".
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_regen_form( $client ) {
	?>
	<form id="hvh-regen-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
		<input type="hidden" name="action" value="hvh_regenerate_key" />
		<input type="hidden" name="client" value="<?php echo esc_attr( (string) $client->ID ); ?>" />
		<?php wp_nonce_field( 'hvh_regenerate_key', 'hvh_regen_nonce' ); ?>
	</form>
	<?php
}

/**
 * Strip this page's display-only flags from the address bar once shown (core
 * rewrites the URL with history.replaceState), so a reload doesn't repeat them.
 *
 * @param string[] $args Query args core removes.
 * @return string[]
 */
function hvh_client_removable_query_args( $args ) {
	return array_merge( $args, array( 'hvh_updated', 'hvh_created', 'hvh_error' ) );
}
add_filter( 'removable_query_args', 'hvh_client_removable_query_args' );

/**
 * Show the outcome of a save (?hvh_updated) or a failed create (?hvh_error).
 * The flags are cleaned from the URL afterwards so a reload doesn't repeat them.
 */
function hvh_client_page_notice() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only flags.
	if ( isset( $_GET['hvh_updated'] ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>'
			. esc_html__( 'Changes saved.', 'help-video-hub' )
			. '</p></div>';
	}
	if ( isset( $_GET['hvh_error'] ) ) {
		$message = 'noname' === sanitize_key( wp_unslash( $_GET['hvh_error'] ) )
			? __( 'Give the client a name to create it.', 'help-video-hub' )
			: __( 'The client couldn’t be created. Please try again.', 'help-video-hub' );
		echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}

/**
 * Sidebar "Access key" box: key fingerprint (or one-time reveal) and the
 * regenerate control.
 *
 * The full key is never re-shown: the hub stores only a hash, so this surfaces
 * the fingerprint and offers regeneration (which is also how access is revoked).
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_access_card( $client ) {
	?>
	<div class="postbox">
		<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Access key', 'help-video-hub' ); ?></h2></div>
		<div class="inside hvh-access">
			<?php hvh_render_client_key_block( $client ); ?>
		</div>
	</div>
	<?php
}

/**
 * Sidebar "Sites" box: where the key has connected from, with the optional
 * domain restriction folded away (it's the exception, not the default).
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_sites_box( $client ) {
	?>
	<div class="postbox">
		<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Sites', 'help-video-hub' ); ?></h2></div>
		<div class="inside hvh-access">
			<?php
			hvh_render_client_domains_seen( $client );
			hvh_render_client_domain_binding( $client );
			?>
		</div>
	</div>
	<?php
}

/**
 * Show a just-issued key once, prominently, at the top of the page: after the
 * client is created (?hvh_created) or its key regenerated. Copying it into the
 * companion is the next step, so it leads the page rather than sitting in the
 * sidebar.
 *
 * The hub stores only a hash, so the plaintext comes from a short-lived,
 * per-user transient that is deleted as it's read.
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_key_notice( $client ) {
	$once_key = 'hvh_api_key_once_' . $client->ID . '_' . get_current_user_id();
	$once     = (string) get_transient( $once_key );
	if ( '' === $once ) {
		return;
	}
	delete_transient( $once_key );

	$created = isset( $_GET['hvh_created'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag.
	$heading = $created
		/* translators: %s: client name. */
		? sprintf( __( '%s is set up. Copy its access key now; it won’t be shown again.', 'help-video-hub' ), $client->post_title )
		/* translators: %s: client name. */
		: sprintf( __( 'New access key for %s. Copy it now; it won’t be shown again. The old key has stopped working.', 'help-video-hub' ), $client->post_title );
	?>
	<div class="notice notice-warning hvh-keynotice">
		<p><strong><?php echo esc_html( $heading ); ?></strong></p>
		<div class="hvh-access__reveal-field">
			<input type="password" class="code hvh-access__key-input" value="<?php echo esc_attr( $once ); ?>" readonly autocomplete="off" spellcheck="false" aria-label="<?php esc_attr_e( 'Access key', 'help-video-hub' ); ?>" aria-describedby="hvh-keynotice-hint" data-hvh-key />
			<button type="button" class="button hvh-key-toggle wp-hide-pw" data-hvh-key-toggle aria-pressed="false" aria-label="<?php esc_attr_e( 'Show key', 'help-video-hub' ); ?>">
				<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
			</button>
			<button type="button" class="button button-primary hvh-key-copy" data-hvh-key-copy><?php esc_html_e( 'Copy key', 'help-video-hub' ); ?></button>
			<span class="hvh-key-copied" data-hvh-key-copied role="status" aria-live="polite" data-hvh-copied-text="<?php esc_attr_e( 'Copied', 'help-video-hub' ); ?>"></span>
		</div>
		<p id="hvh-keynotice-hint"><?php esc_html_e( 'Paste it into Settings → Help Videos on the client’s site.', 'help-video-hub' ); ?></p>
	</div>
	<?php
}

/**
 * Access card — key block: the key's fingerprint and the regenerate control,
 * or a prompt when no key exists yet. A just-issued key is shown in full by
 * hvh_render_client_key_notice() instead.
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_key_block( $client ) {
	$hint    = (string) get_post_meta( $client->ID, 'hvh_api_key_hint', true );
	$has_key = '' !== (string) get_post_meta( $client->ID, 'hvh_api_key_hash', true );
	?>
		<div class="hvh-access__key">
			<?php if ( $has_key ) : ?>
				<span class="hvh-access__fingerprint code">
					<span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %s: last four characters of the key. */ __( 'Access key ending in %s', 'help-video-hub' ), $hint ) ); ?></span>
					<span aria-hidden="true"><?php echo esc_html( '••••' . $hint ); ?></span>
				</span>
				<?php // Submits #hvh-regen-form (outside the main form), not the page's Save. ?>
				<button type="submit" form="hvh-regen-form" class="button" data-hvh-regen data-hvh-confirm="<?php esc_attr_e( 'Regenerate this key? The current key stops working immediately.', 'help-video-hub' ); ?>"><?php esc_html_e( 'Regenerate', 'help-video-hub' ); ?></button>
				<span class="description"><?php esc_html_e( 'A new key stops the old one working. It’s also how you revoke access.', 'help-video-hub' ); ?></span>
			<?php else : ?>
				<span class="description"><?php esc_html_e( 'Created when you save. You’ll copy it from the top of this page.', 'help-video-hub' ); ?></span>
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
				<p class="hvh-access__domains-label"><?php esc_html_e( 'Connected from', 'help-video-hub' ); ?></p>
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
 * Sites box — the optional domain restriction. An empty list leaves the key
 * usable from any site, so when it's empty the field waits behind a button
 * (admin-client.js; without JS the field simply shows). Saved with the page's
 * main Save; the "Use the sites above" shortcut appears only when there are some.
 *
 * @param WP_Post $client Client post.
 */
function hvh_render_client_domain_binding( $client ) {
	$seen = get_post_meta( $client->ID, 'hvh_seen_domains', true );
	$seen = is_array( $seen ) ? $seen : array();

	$allowed = hvh_get_client_allowed_domains( $client->ID );
	?>
		<div class="hvh-access__binding">
			<?php if ( empty( $allowed ) ) : ?>
				<button type="button" class="button" data-hvh-binding-open hidden><?php esc_html_e( 'Limit to specific sites', 'help-video-hub' ); ?></button>
			<?php endif; ?>

			<div data-hvh-binding-field>
				<label for="hvh-allowed-domains" class="hvh-access__binding-label"><?php esc_html_e( 'Allowed sites', 'help-video-hub' ); ?></label>
				<p class="description hvh-access__binding-hint" id="hvh-allowed-domains-hint">
					<?php esc_html_e( 'One domain per line, including staging and local. Leave empty to allow any site.', 'help-video-hub' ); ?>
				</p>
				<textarea id="hvh-allowed-domains" name="hvh_allowed_domains" rows="3" class="large-text code" spellcheck="false" autocomplete="off" aria-describedby="hvh-allowed-domains-hint" placeholder="<?php esc_attr_e( 'example.com', 'help-video-hub' ); ?>"><?php echo esc_textarea( implode( "\n", $allowed ) ); ?></textarea>

				<?php if ( ! empty( $seen ) ) : ?>
					<p class="hvh-access__bind-actions">
						<button type="button" class="button-link hvh-access__usedomains" data-hvh-usedomains hidden><?php esc_html_e( 'Use the sites above', 'help-video-hub' ); ?></button>
					</p>
				<?php endif; ?>
			</div>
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
		<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Collections', 'help-video-hub' ); ?></h2></div>
		<div class="inside">
			<p class="description"><?php esc_html_e( 'Turn a collection on to include all of its videos. Open one to switch off individual videos.', 'help-video-hub' ); ?></p>

			<?php if ( empty( $collections ) ) : ?>
				<p class="description"><?php esc_html_e( 'No collections yet. Create one under Help Videos → Collections, tag videos into it, then come back to subscribe this client.', 'help-video-hub' ); ?></p>
			<?php else : ?>
				<?php foreach ( $collections as $collection ) : ?>
					<?php hvh_render_collection_row( $collection, $subscribed, $excluded ); ?>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * Render one collection row: a subscribe checkbox on the left plus a disclosure
 * of its member videos (each with a show checkbox on the left). Rows start
 * closed: the "X of Y shown" count says enough until you want to fine-tune.
 *
 * @param WP_Term $collection The collection term.
 * @param int[]   $subscribed Collection IDs this client subscribes to.
 * @param int[]   $excluded   Video IDs this client has switched off.
 */
function hvh_render_collection_row( $collection, $subscribed, $excluded ) {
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
	<details class="hvh-collection" data-collection="<?php echo esc_attr( (string) $collection->term_id ); ?>">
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
			<?php echo hvh_admin_icon( 'chevron-right', 'arrow-right-alt2', 'hvh-collection__caret' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core SVG from wp_get_icon(), or a span escaped in hvh_admin_icon(). ?>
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
							<td class="column-primary" data-colname="<?php esc_attr_e( 'Video', 'help-video-hub' ); ?>"><span class="hvh-videolist__title"><?php echo esc_html( $video->post_title ); ?></span><?php echo hvh_runtime_html( $video->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns pre-escaped markup. ?></td>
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
 * <noscript> multi-select fallback. The caller supplies the eligible library
 * videos and its own surrounding card.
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
		<div class="postbox-header"><h2 class="hndle">
			<?php
			if ( '' === $client->post_title ) {
				esc_html_e( 'Just for this client', 'help-video-hub' );
			} else {
				printf(
					/* translators: %s: client name. */
					esc_html__( 'Just for %s', 'help-video-hub' ),
					esc_html( $client->post_title )
				);
			}
			?>
		</h2></div>
		<div class="inside">
			<p class="description"><?php esc_html_e( 'Videos this client gets on top of its collections, such as Looms made for them.', 'help-video-hub' ); ?></p>

		<?php if ( empty( $extra_posts ) ) : ?>
			<p class="description hvh-custom__empty"><?php esc_html_e( 'None yet. Add one from the library below.', 'help-video-hub' ); ?></p>
		<?php else : ?>
			<table class="wp-list-table widefat fixed striped hvh-videolist hvh-videolist--custom">
				<caption class="screen-reader-text"><?php esc_html_e( 'Videos just for this client', 'help-video-hub' ); ?></caption>
				<thead>
					<tr>
						<th scope="col" class="column-primary"><?php esc_html_e( 'Video', 'help-video-hub' ); ?></th>
						<td class="hvh-col-action"></td>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $extra_posts as $video ) : ?>
						<?php hvh_render_custom_video_row( $video ); ?>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( ! empty( $candidates ) ) : ?>
<?php hvh_render_library_adder( $candidates ); ?>
		<?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * One row of the client's own videos. The hidden field keeps the video; Remove
 * (JS) disables it until Save, and can be undone. Without JS a checkbox in
 * <noscript> marks it for removal instead.
 *
 * @param WP_Post $video Video post.
 */
function hvh_render_custom_video_row( $video ) {
	$title = $video->post_title;
	?>
	<tr class="hvh-videolist__row hvh-videolist__row--custom">
		<td class="column-primary" data-colname="<?php esc_attr_e( 'Video', 'help-video-hub' ); ?>">
			<input type="hidden" name="hvh_extras[]" value="<?php echo esc_attr( (string) $video->ID ); ?>" data-hvh-keep />
			<span class="hvh-videolist__title"><?php echo esc_html( $title ); ?></span><?php echo hvh_runtime_html( $video->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns pre-escaped markup. ?>
		</td>
		<td class="hvh-col-action">
			<button type="button" class="button-link hvh-custom__remove" data-hvh-remove hidden
				data-title="<?php echo esc_attr( $title ); ?>"
				aria-label="<?php echo esc_attr( sprintf( /* translators: %s: video title. */ __( 'Remove %s', 'help-video-hub' ), $title ) ); ?>"><?php esc_html_e( 'Remove', 'help-video-hub' ); ?></button>
			<noscript>
				<label><input type="checkbox" name="hvh_extras_remove[]" value="<?php echo esc_attr( (string) $video->ID ); ?>" /> <?php esc_html_e( 'Remove', 'help-video-hub' ); ?></label>
			</noscript>
		</td>
	</tr>
	<?php
}

/**
 * Render the resolved-count tally (in the Save box): total served and how it
 * breaks down.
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
		<strong class="hvh-client__tally-total">
			<?php
			printf(
				/* translators: %s: total video count (wrapped in a span). */
				esc_html__( 'Sees %s videos', 'help-video-hub' ),
				'<span data-hvh-total>' . (int) $total . '</span>'
			);
			?>
		</strong>
		<span class="description">
			<?php
			printf(
				/* translators: 1: count from collections (span), 2: client-only count (span). */
				esc_html__( '%1$s from collections, %2$s just for this client', 'help-video-hub' ),
				'<span data-hvh-from>' . (int) $from_c . '</span>',
				'<span data-hvh-custom>' . (int) $extras . '</span>'
			);
			?>
		</span>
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
 * Save handler for the client form.
 *
 * Creates the client first when the form came from Add Client (no ID yet), then
 * writes the name, the three deltas (subscribed collections, per-video
 * exclusions, client-only extras) and the optional domain restriction, and
 * redirects back. Key regeneration has its own handler.
 */
function hvh_handle_client_page_save() {
	$client_id = isset( $_POST['client'] ) ? absint( wp_unslash( $_POST['client'] ) ) : 0;
	$is_new    = 0 === $client_id;

	if ( ! isset( $_POST['hvh_client_assignment_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hvh_client_assignment_nonce'] ) ), 'hvh_save_client_assignment' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'help-video-hub' ) );
	}
	if ( ! current_user_can( 'manage_options' ) || ( ! $is_new && ! current_user_can( 'edit_post', $client_id ) ) ) {
		wp_die( esc_html__( 'You do not have permission to manage this client.', 'help-video-hub' ) );
	}
	// An admin can edit any post, so the ID must also be a client: otherwise a
	// crafted request could retitle another post and write client meta onto it.
	if ( ! $is_new && 'hvh_client' !== get_post_type( $client_id ) ) {
		wp_die( esc_html__( 'That client could not be found.', 'help-video-hub' ) );
	}

	// Client name — the always-visible field at the top saves with everything else.
	$name = isset( $_POST['hvh_client_name'] ) ? sanitize_text_field( wp_unslash( $_POST['hvh_client_name'] ) ) : '';
	if ( $is_new ) {
		$client_id = hvh_create_client_from_post( $name );
	} elseif ( '' !== $name && $name !== get_post_field( 'post_title', $client_id ) ) {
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

	hvh_save_client_domains_from_post( $client_id );

	// A new client lands on its own edit screen with the key notice; the flag only
	// changes that notice's wording.
	$flag = $is_new ? 'hvh_created' : 'hvh_updated';
	wp_safe_redirect( add_query_arg( $flag, '1', hvh_client_page_url( $client_id ) ) );
	exit;
}
add_action( 'admin_post_hvh_save_client_assignment', 'hvh_handle_client_page_save' );

/**
 * Insert a new client from the Add Client form, or send the user back with an
 * error. Inserting fires the save hook in keys.php, which issues its key.
 *
 * @param string $name Sanitized client name.
 * @return int The new client's ID (never returns on failure).
 */
function hvh_create_client_from_post( $name ) {
	if ( '' === $name ) {
		wp_safe_redirect( add_query_arg( 'hvh_error', 'noname', hvh_add_client_page_url() ) );
		exit;
	}

	$client_id = wp_insert_post(
		array(
			'post_type'   => 'hvh_client',
			'post_title'  => $name,
			'post_status' => 'publish',
		),
		true
	);

	if ( is_wp_error( $client_id ) || ! $client_id ) {
		wp_safe_redirect( add_query_arg( 'hvh_error', 'create', hvh_add_client_page_url() ) );
		exit;
	}

	return (int) $client_id;
}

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
	if ( ! $client_id || 'hvh_client' !== get_post_type( $client_id )
		|| ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $client_id ) ) {
		wp_die( esc_html__( 'You do not have permission to manage this client.', 'help-video-hub' ) );
	}

	hvh_generate_client_key( $client_id );

	// The new key is shown by hvh_render_client_key_notice(); no "saved" notice.
	wp_safe_redirect( hvh_client_page_url( $client_id ) );
	exit;
}
add_action( 'admin_post_hvh_regenerate_key', 'hvh_handle_regenerate_key' );

/**
 * The nonced link behind "Move to Trash" in the Save box.
 *
 * @param int $client_id Client post ID.
 * @return string
 */
function hvh_trash_client_url( $client_id ) {
	$url = add_query_arg(
		array(
			'action' => 'hvh_trash_client',
			'client' => (int) $client_id,
		),
		admin_url( 'admin-post.php' )
	);
	return wp_nonce_url( $url, 'hvh_trash_client_' . (int) $client_id );
}

/**
 * Move a client to the Trash from its edit screen, then show the Clients list
 * with core's "moved to the Trash. Undo" notice. A trashed client's key stops
 * working at once (the key lookup only matches published clients).
 */
function hvh_handle_trash_client() {
	$client_id = isset( $_GET['client'] ) ? absint( wp_unslash( $_GET['client'] ) ) : 0;

	check_admin_referer( 'hvh_trash_client_' . $client_id );
	if ( ! $client_id || 'hvh_client' !== get_post_type( $client_id )
		|| ! current_user_can( 'manage_options' ) || ! current_user_can( 'delete_post', $client_id ) ) {
		wp_die( esc_html__( 'You do not have permission to delete this client.', 'help-video-hub' ) );
	}

	if ( ! wp_trash_post( $client_id ) ) {
		wp_die( esc_html__( 'The client couldn’t be moved to the Trash. Please try again.', 'help-video-hub' ) );
	}

	wp_safe_redirect(
		add_query_arg(
			array(
				'trashed' => 1,
				'ids'     => $client_id,
			),
			hvh_clients_page_url()
		)
	);
	exit;
}
add_action( 'admin_post_hvh_trash_client', 'hvh_handle_trash_client' );

/**
 * Restore a client from the Trash as it was (published), not as a draft (core's
 * default since 5.6), so Undo brings its key back to life too.
 *
 * @param string $new_status      Status core would restore to.
 * @param int    $post_id         Post being restored.
 * @param string $previous_status Status before it was trashed.
 * @return string
 */
function hvh_untrash_client_status( $new_status, $post_id, $previous_status ) {
	if ( 'hvh_client' === get_post_type( $post_id ) ) {
		return wp_untrash_post_set_previous_status( $new_status, $post_id, $previous_status );
	}
	return $new_status;
}
add_filter( 'wp_untrash_post_status', 'hvh_untrash_client_status', 10, 3 );

/**
 * Save a client's allowed-domains restriction from the main form.
 *
 * An empty list leaves the key unbound (works from any domain). Values are
 * normalized to bare hosts, so the field tolerates full URLs, "www." prefixes,
 * and mixed case. Untouched when the field wasn't submitted.
 *
 * @param int $client_id Client post ID (nonce and capability checked by caller).
 */
function hvh_save_client_domains_from_post( $client_id ) {
	if ( ! isset( $_POST['hvh_allowed_domains'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by caller.
		return;
	}

	$raw     = wp_unslash( $_POST['hvh_allowed_domains'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified by caller; hvh_parse_allowed_domains_input() sanitizes.
	$allowed = hvh_parse_allowed_domains_input( $raw );

	if ( empty( $allowed ) ) {
		delete_post_meta( $client_id, 'hvh_allowed_domains' );
	} else {
		update_post_meta( $client_id, 'hvh_allowed_domains', $allowed );
	}
}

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
 * Compute the custom-extras set from a submitted form: kept rows, minus any
 * marked for removal without JS, plus additions.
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

	$removed = array();
	if ( isset( $_POST['hvh_extras_remove'] ) && is_array( $_POST['hvh_extras_remove'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by caller.
		$removed = array_map( 'absint', wp_unslash( $_POST['hvh_extras_remove'] ) );
	}

	return hvh_clean_ids( array_merge( array_diff( $kept, $removed ), $added ) );
}

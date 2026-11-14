<?php
/**
 * The "Add Client" page — a custom create screen.
 *
 * Mirrors the Manage page's shape: a name field, collection checkboxes, and a
 * custom-videos picker. On save it creates the client (the key is generated
 * automatically by the save hook in keys.php) and sends you to the Manage page,
 * where the one-time key is revealed and per-video fine-tuning lives.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin URL of the Add Client page.
 *
 * @return string
 */
function hvh_add_client_page_url() {
	return add_query_arg( 'page', 'hvh-add-client', admin_url( 'admin.php' ) );
}

/**
 * Reuse the Manage page's stylesheet and script (cards + checkboxes match).
 */
function hvh_add_client_page_load() {
	add_action( 'admin_enqueue_scripts', 'hvh_client_page_assets' );
}

/**
 * Render the Add Client page.
 */
function hvh_render_add_client_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to add clients.', 'help-video-hub' ) );
	}

	$collections = get_terms(
		array(
			'taxonomy'   => 'hvh_collection',
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);
	$collections = is_wp_error( $collections ) ? array() : $collections;
	?>
	<div class="wrap hvh-client hvh-add-client">
		<h1><?php esc_html_e( 'Add Client', 'help-video-hub' ); ?></h1>
		<p class="hvh-client__intro"><?php esc_html_e( 'Create the client, then turn on the collections and videos they should see.', 'help-video-hub' ); ?></p>

		<div class="notice notice-info inline">
			<p><?php esc_html_e( 'An API key is generated automatically when you save. You’ll copy it into the companion plugin on the client’s site to connect them.', 'help-video-hub' ); ?></p>
		</div>

		<form id="hvh-client-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hvh-client__form">
			<input type="hidden" name="action" value="hvh_create_client" />
			<?php wp_nonce_field( 'hvh_create_client', 'hvh_create_client_nonce' ); ?>

			<div class="postbox hvh-addclient__name">
				<div class="inside">
					<label class="hvh-addclient__label" for="hvh-client-name"><strong><?php esc_html_e( 'Client name', 'help-video-hub' ); ?></strong></label>
					<input type="text" id="hvh-client-name" name="hvh_client_name" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Robin Mohr Consulting', 'help-video-hub' ); ?>" required />
					<p class="description"><?php esc_html_e( 'Just for your reference in the hub.', 'help-video-hub' ); ?></p>
				</div>
			</div>

			<div class="postbox">
				<div class="postbox-header"><h2 class="inside"><?php esc_html_e( 'Collections', 'help-video-hub' ); ?></h2></div>
				<div class="inside">
					<p class="description"><?php esc_html_e( 'Turn on what this client should see.', 'help-video-hub' ); ?></p>

					<?php if ( empty( $collections ) ) : ?>
						<p class="description"><?php esc_html_e( 'No collections yet. Create one under Help Videos → Collections first.', 'help-video-hub' ); ?></p>
					<?php else : ?>
						<?php foreach ( $collections as $collection ) : ?>
							<?php hvh_render_add_client_collection_row( $collection ); ?>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</div>

			<?php hvh_render_add_client_custom( $collections ); ?>

			<p class="submit">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Create client', 'help-video-hub' ); ?></button>
			</p>
		</form>
	</div>
	<?php
}

/**
 * Render one collection row on the Add screen: a subscribe checkbox (default
 * off) that expands to a read-only preview of the collection's videos.
 *
 * @param WP_Term $collection The collection.
 */
function hvh_render_add_client_collection_row( $collection ) {
	$videos = hvh_get_collection_videos( $collection->term_id );
	$count  = count( $videos );
	?>
	<details class="hvh-collection" data-collection="<?php echo esc_attr( (string) $collection->term_id ); ?>">
		<summary class="hvh-collection__summary">
			<span class="hvh-collection__subscribe">
				<input type="checkbox" class="hvh-collection__toggle" name="hvh_collections[]" value="<?php echo esc_attr( (string) $collection->term_id ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: collection name. */ __( 'Subscribe to %s', 'help-video-hub' ), $collection->name ) ); ?>" />
			</span>
			<span class="hvh-collection__meta">
				<span class="hvh-collection__name"><?php echo esc_html( $collection->name ); ?></span>
				<span class="hvh-collection__count description">
					<?php
					printf(
						/* translators: %d: number of videos in the collection. */
						esc_html( _n( '%d video', '%d videos', $count, 'help-video-hub' ) ),
						(int) $count
					);
					?>
				</span>
			</span>
			<span class="hvh-collection__caret dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
		</summary>

		<?php if ( ! empty( $videos ) ) : ?>
			<table class="wp-list-table widefat fixed striped hvh-videolist">
				<caption class="screen-reader-text"><?php echo esc_html( $collection->name ); ?></caption>
				<thead>
					<tr>
						<th scope="col" class="column-primary"><?php esc_html_e( 'Video', 'help-video-hub' ); ?></th>
						<th scope="col" class="hvh-col-provider"><?php esc_html_e( 'Provider', 'help-video-hub' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $videos as $video ) : ?>
						<tr class="hvh-videolist__row">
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
 * Render the custom-videos card on the Add screen (add-from-library only;
 * the create-a-new-video flow is shared with the Manage page and deferred).
 *
 * @param WP_Term[] $collections Unused; kept for parity/future filtering.
 */
function hvh_render_add_client_custom( $collections ) {
	// The adder reads only ID + title, so skip the count and cache priming.
	$candidates = get_posts(
		array(
			'post_type'              => 'hvh_video',
			'post_status'            => 'publish',
			'numberposts'            => -1,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	?>
	<div class="postbox">
		<div class="postbox-header"><h2 class="inside"><?php esc_html_e( 'Additional videos', 'help-video-hub' ); ?></h2></div>
		<div class="inside">
			<p class="description"><?php esc_html_e( 'Add this client’s own walkthroughs (e.g. their Looms) on top of the collections above.', 'help-video-hub' ); ?></p>

			<?php if ( empty( $candidates ) ) : ?>
				<p class="description"><?php esc_html_e( 'No videos in the library yet to add.', 'help-video-hub' ); ?></p>
			<?php else : ?>
<?php hvh_render_library_adder( $candidates ); ?>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * Create the client from the Add form, then redirect to its Manage page.
 */
function hvh_handle_create_client() {
	if ( ! isset( $_POST['hvh_create_client_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hvh_create_client_nonce'] ) ), 'hvh_create_client' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'help-video-hub' ) );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to add clients.', 'help-video-hub' ) );
	}

	$name = isset( $_POST['hvh_client_name'] ) ? sanitize_text_field( wp_unslash( $_POST['hvh_client_name'] ) ) : '';
	if ( '' === $name ) {
		wp_safe_redirect( add_query_arg( 'hvh_error', 'noname', hvh_add_client_page_url() ) );
		exit;
	}

	// Insert the client; the save hook in keys.php generates its key.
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

	// Subscribed collections.
	$collections = array();
	if ( isset( $_POST['hvh_collections'] ) && is_array( $_POST['hvh_collections'] ) ) {
		$collections = array_values( array_filter( array_map( 'absint', wp_unslash( $_POST['hvh_collections'] ) ) ) );
	}
	update_post_meta( $client_id, 'hvh_assigned_collections', $collections );

	// Custom extras from the library.
	$extras = array();
	if ( isset( $_POST['hvh_extras_add'] ) && is_array( $_POST['hvh_extras_add'] ) ) {
		$extras = array_values( array_filter( array_map( 'absint', wp_unslash( $_POST['hvh_extras_add'] ) ) ) );
	}
	update_post_meta( $client_id, 'hvh_assigned_videos', $extras );

	// Land on the Manage page, where the one-time key is revealed.
	wp_safe_redirect( hvh_client_page_url( $client_id ) );
	exit;
}
add_action( 'admin_post_hvh_create_client', 'hvh_handle_create_client' );

<?php
/**
 * The "Collections" page — a near-core, two-column manager.
 *
 * Mirrors WordPress's native term screen layout (add form on the left, list on
 * the right) using core's own `col-container` markup, so it's styled by core CSS
 * with no custom stylesheet. The left form is ours (a clean name-only "Add
 * Collection"); the right is a standard list of collections with each one's video
 * count, how many clients subscribe, and links to manage its videos or edit it.
 *
 * Renaming and deleting a collection use the native term screen; adding a video
 * to a collection happens on the video's own edit screen. Ordering is the video's
 * Order field, applied on the All Videos list.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin URL of the Collections page.
 *
 * @return string
 */
function hvh_collections_page_url() {
	return add_query_arg( 'page', 'hvh-collections', admin_url( 'admin.php' ) );
}

/**
 * The native edit screen for one collection (rename / delete).
 *
 * @param int $term_id Collection term ID.
 * @return string
 */
function hvh_collection_edit_url( $term_id ) {
	return add_query_arg(
		array(
			'taxonomy'  => 'hvh_collection',
			'tag_ID'    => (int) $term_id,
			'post_type' => 'hvh_video',
		),
		admin_url( 'term.php' )
	);
}

/**
 * The All Videos list filtered to one collection (its "manage videos" view).
 *
 * @param string $slug Collection slug.
 * @return string
 */
function hvh_collection_videos_url( $slug ) {
	return add_query_arg(
		array(
			'post_type'      => 'hvh_video',
			'hvh_collection' => $slug,
		),
		admin_url( 'edit.php' )
	);
}

/**
 * Render the Collections manager.
 */
function hvh_render_collections_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage collections.', 'help-video-hub' ) );
	}

	require_once HVH_PATH . 'includes/class-collections-list-table.php';
	$table = new HVH_Collections_List_Table();
	$table->prepare_items();
	?>
	<div class="wrap">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Collections', 'help-video-hub' ); ?></h1>
		<hr class="wp-header-end" />

		<?php hvh_collections_notice(); ?>

		<p class="description">
			<?php esc_html_e( 'Group videos into reusable sets. Assign a collection to a client and they receive everything in it — manage the collection once and every subscribed client updates. Add a video to a collection on the video’s own edit screen.', 'help-video-hub' ); ?>
		</p>

		<div id="col-container" class="wp-clearfix">
			<div id="col-left">
				<div class="col-wrap">
					<div class="form-wrap">
						<h2><?php esc_html_e( 'Add New Collection', 'help-video-hub' ); ?></h2>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="form-wrap">
							<input type="hidden" name="action" value="hvh_add_collection" />
							<?php wp_nonce_field( 'hvh_add_collection', 'hvh_collection_nonce' ); ?>
							<div class="form-field form-required">
								<label for="hvh-collection-name"><?php esc_html_e( 'Name', 'help-video-hub' ); ?></label>
								<input type="text" id="hvh-collection-name" name="hvh_collection_name" value="" size="40" required />
								<p><?php esc_html_e( 'The name shown to clients as a section heading.', 'help-video-hub' ); ?></p>
							</div>
							<div class="form-field">
								<label for="hvh-collection-description"><?php esc_html_e( 'Description', 'help-video-hub' ); ?></label>
								<textarea id="hvh-collection-description" name="hvh_collection_description" rows="4" cols="40"></textarea>
								<p><?php esc_html_e( 'An internal note about what this collection is for. Not shown to clients.', 'help-video-hub' ); ?></p>
							</div>
							<?php submit_button( __( 'Add New Collection', 'help-video-hub' ) ); ?>
						</form>
					</div>
				</div>
			</div>

			<div id="col-right">
				<div class="col-wrap">
					<form method="get">
						<input type="hidden" name="page" value="hvh-collections" />
						<?php
						$table->search_box( esc_html__( 'Search Collections', 'help-video-hub' ), 'hvh-collection-search' );
						$table->display();
						?>
					</form>
				</div>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Build the collection rows for the list table: each collection with its video
 * count, subscriber count, and the data its cells need.
 *
 * @return array[] Row arrays keyed by term_id, name, slug, description, videos, clients.
 */
function hvh_collections_table_items() {
	$terms = get_terms(
		array(
			'taxonomy'   => 'hvh_collection',
			'hide_empty' => false,
		)
	);
	if ( is_wp_error( $terms ) ) {
		return array();
	}

	$subscribers = hvh_collection_subscriber_counts();

	$items = array();
	foreach ( $terms as $term ) {
		$items[] = array(
			'term_id'     => (int) $term->term_id,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'description' => (string) $term->description,
			'videos'      => (int) $term->count,
			'clients'     => isset( $subscribers[ $term->term_id ] ) ? (int) $subscribers[ $term->term_id ] : 0,
		);
	}

	return $items;
}

/**
 * Sort collection rows by a column and direction (name alphabetical; the count
 * columns numeric).
 *
 * @param array[] $items   Row arrays.
 * @param string  $orderby Column key: name|videos|clients.
 * @param string  $order   asc|desc.
 * @return array[]
 */
function hvh_sort_collection_items( $items, $orderby, $order ) {
	$orderby = in_array( $orderby, array( 'name', 'videos', 'clients' ), true ) ? $orderby : 'name';

	usort(
		$items,
		static function ( $a, $b ) use ( $orderby ) {
			if ( 'name' === $orderby ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
			return (int) $a[ $orderby ] <=> (int) $b[ $orderby ];
		}
	);

	return ( 'desc' === $order ) ? array_reverse( $items ) : $items;
}

/**
 * Show a success/error notice after an add attempt.
 */
function hvh_collections_notice() {
	$flag = isset( $_GET['hvh_done'] ) ? sanitize_key( wp_unslash( $_GET['hvh_done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( '' === $flag ) {
		return;
	}

	$notices = array(
		'created' => array( 'success', __( 'Collection created.', 'help-video-hub' ) ),
		'exists'  => array( 'error', __( 'A collection with that name already exists.', 'help-video-hub' ) ),
		'error'   => array( 'error', __( 'Could not create the collection. Please try again.', 'help-video-hub' ) ),
		'noname'  => array( 'error', __( 'Please enter a name for the collection.', 'help-video-hub' ) ),
	);
	if ( isset( $notices[ $flag ] ) ) {
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $notices[ $flag ][0] ),
			esc_html( $notices[ $flag ][1] )
		);
	}
}

/**
 * Create a new collection term from the Add Collection form.
 */
function hvh_handle_add_collection() {
	if ( ! isset( $_POST['hvh_collection_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hvh_collection_nonce'] ) ), 'hvh_add_collection' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'help-video-hub' ) );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to manage collections.', 'help-video-hub' ) );
	}

	$name        = isset( $_POST['hvh_collection_name'] ) ? sanitize_text_field( wp_unslash( $_POST['hvh_collection_name'] ) ) : '';
	$description = isset( $_POST['hvh_collection_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['hvh_collection_description'] ) ) : '';

	if ( '' === $name ) {
		$done = 'noname';
	} else {
		$result = wp_insert_term( $name, 'hvh_collection', array( 'description' => $description ) );
		if ( ! is_wp_error( $result ) ) {
			$done = 'created';
		} elseif ( 'term_exists' === $result->get_error_code() ) {
			// Only a true duplicate gets the "already exists" message; any other
			// insert failure (e.g. invalid term, DB error) gets a generic notice
			// instead of misreporting it as a name clash.
			$done = 'exists';
		} else {
			$done = 'error';
		}
	}

	wp_safe_redirect( add_query_arg( 'hvh_done', $done, hvh_collections_page_url() ) );
	exit;
}
add_action( 'admin_post_hvh_add_collection', 'hvh_handle_add_collection' );

/**
 * Count how many clients subscribe to each collection.
 *
 * Walks every client once (the agency's client list is small) and tallies their
 * subscribed collections, so the overview can show each collection's reach.
 *
 * @return array<int,int> term_id => subscriber count.
 */
function hvh_collection_subscriber_counts() {
	$counts  = array();
	$clients = hvh_get_client_ids();

	foreach ( $clients as $client_id ) {
		$ids = get_post_meta( $client_id, 'hvh_assigned_collections', true );
		if ( ! is_array( $ids ) ) {
			continue;
		}
		foreach ( array_map( 'absint', $ids ) as $term_id ) {
			if ( $term_id ) {
				$counts[ $term_id ] = isset( $counts[ $term_id ] ) ? $counts[ $term_id ] + 1 : 1;
			}
		}
	}

	return $counts;
}

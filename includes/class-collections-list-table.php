<?php
/**
 * The Collections list table (right column of the Collections screen).
 *
 * A WP_List_Table so the Collections list is a real WordPress list table like the
 * Videos and Clients screens — with sortable columns and search — rather than a
 * hand-rolled lookalike. This is the one deliberate exception to the plugin's
 * "procedural, no classes" rule: WP_List_Table is a core construct designed to be
 * extended, so extending it is "use the native thing," and it is loaded lazily
 * (only when the Collections page renders) so it never runs on front-end/REST.
 *
 * Row data and helpers stay procedural in page-collections.php; this class only
 * wires columns, sorting, search, and row rendering.
 *
 * @package HelpVideoHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists the video collections with per-collection reach.
 */
class HVH_Collections_List_Table extends WP_List_Table {

	/**
	 * Configure the table as non-AJAX with singular/plural labels.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'collection',
				'plural'   => 'collections',
				'ajax'     => false,
				'screen'   => get_current_screen(),
			)
		);
	}

	/**
	 * The columns shown.
	 *
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'name'    => __( 'Collection', 'help-video-hub' ),
			'videos'  => __( 'Videos', 'help-video-hub' ),
			'clients' => __( 'Clients subscribed', 'help-video-hub' ),
		);
	}

	/**
	 * Which columns are sortable, and the default sort.
	 *
	 * @return array<string,array{0:string,1:bool}>
	 */
	public function get_sortable_columns() {
		return array(
			'name'    => array( 'name', true ),
			'videos'  => array( 'videos', false ),
			'clients' => array( 'clients', false ),
		);
	}

	/**
	 * Name is the primary column (carries the row actions and responsive toggle).
	 *
	 * @return string
	 */
	protected function get_primary_column_name() {
		return 'name';
	}

	/**
	 * Empty-state message.
	 */
	public function no_items() {
		esc_html_e( 'No collections yet. Add one on the left.', 'help-video-hub' );
	}

	/**
	 * Build, search, sort, and paginate the rows.
	 */
	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'name' );

		$items = hvh_collections_table_items();

		// Search over name + internal description. Read-only GET; no nonce.
		$search = isset( $_REQUEST['s'] ) ? strtolower( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $search ) {
			$items = array_values(
				array_filter(
					$items,
					static function ( $item ) use ( $search ) {
						return false !== strpos( strtolower( $item['name'] . ' ' . $item['description'] ), $search );
					}
				)
			);
		}

		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'name'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order   = ( isset( $_GET['order'] ) && 'desc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ) ? 'desc' : 'asc'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$items   = hvh_sort_collection_items( $items, $orderby, $order );

		$per_page = 20;
		$current  = $this->get_pagenum();
		$total    = count( $items );

		$this->items = array_slice( $items, ( $current - 1 ) * $per_page, $per_page );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * The primary "Collection" cell: title link, internal description, row actions.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	public function column_name( $item ) {
		$videos_url = hvh_collection_videos_url( $item['slug'] );
		$edit_url   = hvh_collection_edit_url( $item['term_id'] );

		$out = sprintf(
			'<strong><a class="row-title" href="%s">%s</a></strong>',
			esc_url( $videos_url ),
			esc_html( $item['name'] )
		);
		if ( '' !== $item['description'] ) {
			$out .= '<p class="description">' . esc_html( $item['description'] ) . '</p>';
		}

		$actions = array(
			'videos' => sprintf( '<a href="%s">%s</a>', esc_url( $videos_url ), esc_html__( 'Manage videos', 'help-video-hub' ) ),
			'edit'   => sprintf( '<a href="%s">%s</a>', esc_url( $edit_url ), esc_html__( 'Edit collection', 'help-video-hub' ) ),
		);

		return $out . $this->row_actions( $actions );
	}

	/**
	 * The "Videos" cell: the count, linking to that collection's video list.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	public function column_videos( $item ) {
		return sprintf(
			'<a href="%s">%d</a>',
			esc_url( hvh_collection_videos_url( $item['slug'] ) ),
			(int) $item['videos']
		);
	}

	/**
	 * The "Clients subscribed" cell.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	public function column_clients( $item ) {
		return esc_html( number_format_i18n( (int) $item['clients'] ) );
	}

	/**
	 * Fallback for any column without its own method.
	 *
	 * @param array  $item        Row data.
	 * @param string $column_name Column key.
	 * @return string
	 */
	public function column_default( $item, $column_name ) {
		return '';
	}
}

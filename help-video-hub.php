<?php
/**
 * Plugin Name:       Help Videos Manager
 * Description:       Organize training videos into collections and choose which ones each client sees, then deliver them to your clients' sites automatically.
 * Version:           0.7.3
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Patrick Boehner
 * License:           GPL-2.0-or-later
 * Text Domain:       help-video-hub
 * Update URI:        false
 *
 * @package HelpVideoHub
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HVH_VERSION', '0.7.3' );
define( 'HVH_PATH', plugin_dir_path( __FILE__ ) );
define( 'HVH_URL', plugin_dir_url( __FILE__ ) );

require_once HVH_PATH . 'includes/cpt.php';
require_once HVH_PATH . 'includes/taxonomies.php';
require_once HVH_PATH . 'includes/oembed.php';
require_once HVH_PATH . 'includes/keys.php';
require_once HVH_PATH . 'includes/domains.php';
require_once HVH_PATH . 'includes/rate-limit.php';
require_once HVH_PATH . 'includes/meta-boxes.php';
require_once HVH_PATH . 'includes/admin-columns.php';
require_once HVH_PATH . 'includes/video-reorder.php';
require_once HVH_PATH . 'includes/client-columns.php';
require_once HVH_PATH . 'includes/client-attention.php';
require_once HVH_PATH . 'includes/page-collections.php';
require_once HVH_PATH . 'includes/page-add-client.php';
require_once HVH_PATH . 'includes/client-page.php';
require_once HVH_PATH . 'includes/admin-menu.php';
require_once HVH_PATH . 'includes/rest.php';
require_once HVH_PATH . 'includes/reachability.php';

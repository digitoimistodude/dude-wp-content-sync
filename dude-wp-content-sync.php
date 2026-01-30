<?php
/**
 * Plugin Name: Dude WP Content Sync
 * Plugin URI: https://www.dude.fi
 * Description: Syncs content from mainsite to multisite.
 * Version: 0.1.0
 * Author: Digitoimisto Dude Oy
 * Author URI: https://github.com/digitoimistodude/dude-geoip-redirect
 * Text Domain: dude-wp-content-sync
 * Domain Path: /languages
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

// Plugin constants
define( 'DUDE_CONTENT_SYNC_VERSION', '0.1.0' );
define( 'DUDE_CONTENT_SYNC_PATH', plugin_dir_path( __FILE__ ) );
define( 'DUDE_CONTENT_SYNC_URL', plugin_dir_url( __FILE__ ) );

// Initialize
add_action( 'plugins_loaded', __NAMESPACE__ . '\init' );

/**
 * Initialize the plugin
 */
function init() {
  // Core.
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/query.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/endpoint.php';

  // Sync.
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/sync/posts.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/sync/sync-back.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/sync/auto-sync.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/sync/post-meta.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/acf-fields.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/sync/taxonomies.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/sync/thumbnail.php';

  // Admin.
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/admin/columns.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/admin/notice.php';

  // Run early so it never reaches theme rendering.
  add_action( 'init', __NAMESPACE__ . '\maybe_output_sync', 20 );

  // Auto sync.
  add_action( 'init', __NAMESPACE__ . '\register_auto_sync_hooks' );
}

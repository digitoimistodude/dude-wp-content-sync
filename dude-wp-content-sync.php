<?php
/**
 * Plugin Name: Dude WP Content Sync
 * Plugin URI: https://www.dude.fi
 * Description: Syncs content from mainsite to multisite.
 * Version: 1.6.2
 * Author: Digitoimisto Dude Oy
 * Author URI: https://github.com/digitoimistodude/dude-wp-content-sync
 * Text Domain: dude-wp-content-sync
 * Domain Path: /languages
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

// Plugin constants
define( 'DUDE_CONTENT_SYNC_VERSION', '1.6.2' );
define( 'DUDE_CONTENT_SYNC_PATH', plugin_dir_path( __FILE__ ) );
define( 'DUDE_CONTENT_SYNC_URL', plugin_dir_url( __FILE__ ) );

// Check for new releases, so WordPress can show and install updates.
require DUDE_CONTENT_SYNC_PATH . 'plugin-update-checker/plugin-update-checker.php';
PucFactory::buildUpdateChecker( 'https://githubupdates.dude.fi/plugins/digitoimistodude/dude-wp-content-sync', __FILE__, 'dude-wp-content-sync' );

// Initialize
add_action( 'plugins_loaded', __NAMESPACE__ . '\init' );

/**
 * Initialize the plugin
 */
function init() {
  // Core.
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/query.php';

  // Sync.
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/sync/taxonomies.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/sync/post-meta.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/sync/hash.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/sync/block-references.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/sync/single-post.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/sync/posts.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/sync/sync-back.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/sync/auto-sync.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/sync/acf-filters.php';

  // SEO.
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/seo.php';

  // Admin.
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/admin/columns.php';
  require_once DUDE_CONTENT_SYNC_PATH . 'inc/admin/notice.php';

  // WP-CLI.
  if ( defined( 'WP_CLI' ) && WP_CLI ) {
    require_once DUDE_CONTENT_SYNC_PATH . 'inc/cli.php';
  }

  // Auto sync.
  add_action( 'init', __NAMESPACE__ . '\register_auto_sync_hooks' );
}

<?php
/**
 * Admin columns for content sync status.
 *
 * Works on both main site and multisite with different meta keys:
 * - Main site: _excluded_on_multisite (synced back from multisite)
 * - Multisite: exclude_from_sync (ACF field)
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Get the correct meta key based on current site.
 *
 * @return string Meta key for sync exclusion.
 */
function get_sync_meta_key() {
  if ( is_multisite() && get_current_blog_id() === 1 ) {
    return '_excluded_on_multisite';
  }
  return 'exclude_from_sync';
}

/**
 * Register admin columns and filter links.
 */
add_action( 'admin_init', __NAMESPACE__ . '\register_sync_admin_columns' );
function register_sync_admin_columns() {
  $post_types = get_post_types( [ 'public' => true ], 'names' );
  // Exclude attachments.
  $post_types = array_diff( $post_types, [ 'attachment' ] );

  foreach ( $post_types as $post_type ) {
    // Add column.
    add_filter( "manage_{$post_type}_posts_columns", __NAMESPACE__ . '\add_sync_column' );
    add_action( "manage_{$post_type}_posts_custom_column", __NAMESPACE__ . '\render_sync_column', 10, 2 );

    // Add filter links.
    add_filter( "views_edit-{$post_type}", __NAMESPACE__ . '\add_sync_filter_links' );
  }

  // Filter query based on GET parameter.
  add_action( 'pre_get_posts', __NAMESPACE__ . '\filter_by_sync_status' );
}

/**
 * Add the column header before the date column.
 *
 * @param array $columns Existing columns.
 * @return array Modified columns.
 */
function add_sync_column( $columns ) {
  $new_columns = [];

  foreach ( $columns as $key => $value ) {
    if ( 'date' === $key ) {
      $new_columns['sync_status'] = 'Sync';
    }
    $new_columns[ $key ] = $value;
  }

  // If date column doesn't exist, append at end.
  if ( ! isset( $new_columns['sync_status'] ) ) {
    $new_columns['sync_status'] = 'Sync';
  }

  return $new_columns;
}

/**
 * Render the column content.
 *
 * @param string $column Column name.
 * @param int    $post_id Post ID.
 */
function render_sync_column( $column, $post_id ) {
  if ( 'sync_status' !== $column ) {
    return;
  }

  $meta_key = get_sync_meta_key();
  $is_excluded = get_post_meta( $post_id, $meta_key, true );

  if ( $is_excluded ) {
    echo '<span style="color: #d63638;">Excluded</span>';
  } else {
    echo '<span style="color: #00a32a;">Synced</span>';
  }
}

/**
 * Add filter links above the post list.
 *
 * @param array $views Existing views.
 * @return array Modified views.
 */
function add_sync_filter_links( $views ) {
  $post_type = get_current_screen()->post_type ?? 'post';

  $synced_url = add_query_arg( [ 'sync_filter' => 'synced', 'post_type' => $post_type ], admin_url( 'edit.php' ) );
  $excluded_url = add_query_arg( [ 'sync_filter' => 'excluded', 'post_type' => $post_type ], admin_url( 'edit.php' ) );

  $current_filter = $_GET['sync_filter'] ?? ''; // phpcs:ignore

  ob_start();
  ?>
  <a href="<?php echo esc_url( $synced_url ); ?>" class="<?php echo 'synced' === $current_filter ? 'current' : ''; ?>">
    <?php esc_html_e( 'Synced', 'dude-wp-content-sync' ); ?>
  </a>
  <?php
  $views['sync_synced'] = ob_get_clean();

  ob_start();
  ?>
  <a href="<?php echo esc_url( $excluded_url ); ?>" class="<?php echo 'excluded' === $current_filter ? 'current' : ''; ?>">
    <?php esc_html_e( 'Excluded', 'dude-wp-content-sync' ); ?>
  </a>
  <?php
  $views['sync_excluded'] = ob_get_clean();

  return $views;
}

/**
 * Filter posts based on sync status GET parameter.
 *
 * @param WP_Query $query The query object.
 */
function filter_by_sync_status( $query ) {
  if ( ! is_admin() || ! $query->is_main_query() ) {
    return;
  }

  if ( ! isset( $_GET['sync_filter'] ) ) {
    return;
  }

  $meta_key = get_sync_meta_key();

  if ( 'excluded' === $_GET['sync_filter'] ) {
    $query->set( 'meta_query', [
      [
        'key'     => $meta_key,
        'value'   => '1',
        'compare' => '=',
      ],
    ] );
  } elseif ( 'synced' === $_GET['sync_filter'] ) {
    $query->set( 'meta_query', [
      'relation' => 'OR',
      [
        'key'     => $meta_key,
        'compare' => 'NOT EXISTS',
      ],
      [
        'key'     => $meta_key,
        'value'   => '0',
        'compare' => '=',
      ],
    ] );
  }
}

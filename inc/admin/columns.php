<?php
/**
 * Admin columns for content sync status.
 *
 * Shows "Modified" indicator when a post has been locally edited on multisite.
 * - On subsites: checks if current content differs from last synced version
 * - On main site: checks if _modified_on_multisite meta is set
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Register admin columns.
 */
add_action( 'admin_init', __NAMESPACE__ . '\register_sync_admin_columns' );
function register_sync_admin_columns() {
  if ( ! is_multisite() ) {
    return;
  }

  $post_types = get_post_types( [ 'public' => true ], 'names' );
  $post_types = array_diff( $post_types, [ 'attachment' ] );

  foreach ( $post_types as $post_type ) {
    add_filter( "manage_{$post_type}_posts_columns", __NAMESPACE__ . '\add_sync_column' );
    add_action( "manage_{$post_type}_posts_custom_column", __NAMESPACE__ . '\render_sync_column', 10, 2 );
  }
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
      $new_columns['sync_status'] = 'Modified status';
    }
    $new_columns[ $key ] = $value;
  }

  // If date column doesn't exist, append at end.
  if ( ! isset( $new_columns['sync_status'] ) ) {
    $new_columns['sync_status'] = 'Modified status';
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

  $is_modified = false;

  if ( get_current_blog_id() === 1 ) {
    // On main site, check the modified meta.
    $is_modified = get_post_meta( $post_id, '_modified_on_multisite', true );
  } else {
    // On subsite, check actual content hash.
    $is_modified = is_post_locally_modified( $post_id );
  }

  if ( $is_modified ) {
    echo '<span style="color: #dba617;">Modified</span>';
  }
}

<?php
/**
 * Auto-sync posts on save.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

use WP_Post;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Register auto-sync hooks (main site only)
 */
function register_auto_sync_hooks() {
  if ( ! is_multisite() || 1 !== get_current_blog_id() ) {
    return;
  }

  add_action( 'wp_after_insert_post', __NAMESPACE__ . '\maybe_auto_sync_post', 10, 2 );
}

/**
 * Auto-sync post to multisite on save.
 *
 * @param int     $post_id      Post ID.
 * @param WP_Post $post         Post object.
 */
function maybe_auto_sync_post( $post_id, $post ) {
  // Only auto sync from main site.
  if ( 1 !== get_current_blog_id() ) {
    return;
  }

  // Prevent infinite loops during sync operations.
  if ( defined( 'DOING_CONTENT_SYNC' ) && DOING_CONTENT_SYNC ) {
    return;
  }

  // Skip autosaves and revisions.
  if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
    return;
  }

  // Check if post type is syncable.
  $syncable = get_syncable_post_types();
  if ( ! in_array( $post->post_type, $syncable, true ) ) {
    return;
  }

  // Check if post is excluded from sync.
  if ( get_post_meta( $post_id, '_excluded_on_multisite', true ) ) {
    return;
  }

  define( 'DOING_CONTENT_SYNC', true );

  // Disable Relevanssi indexing during sync to prevent block rendering errors.
  // Block rendering requires theme functions that aren't loaded during sync.
  add_filter( 'relevanssi_do_not_index', '__return_true' );

  switch_to_blog( 2 );
  sync_single_post( $post, $post->post_type );
  restore_current_blog();

  remove_filter( 'relevanssi_do_not_index', '__return_true' );
}

<?php
/**
 * Auto-sync posts on save.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Register auto-sync hooks (main site only).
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
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post object.
 */
function maybe_auto_sync_post( $post_id, $post ) {
  // Only auto sync from main site.
  if ( get_current_blog_id() !== 1 ) {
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

  // Check if the post's post type is syncable.
  $syncable = get_syncable_post_types();
  if ( ! in_array( $post->post_type, $syncable, true ) ) {
    return;
  }

  define( 'DOING_CONTENT_SYNC', true );

  // Attach meta, terms, and thumbnail to post object before switching blogs.
  attach_sync_data( $post );

  // Disable Relevanssi indexing during sync.
  add_filter( 'relevanssi_do_not_index', '__return_true' );

  // Prevent block rendering during sync. Some plugins (e.g. Rank Math) call
  // apply_filters('the_content') which triggers do_blocks(). This can cause
  // errors if block dependencies aren't available. We only need to copy the
  // raw block markup, not render it.
  add_filter( 'pre_render_block', '__return_empty_string' );

  /**
   * Filter the target blog ID for auto-sync.
   *
   * @param int     $blog_id Target blog ID. Default 2.
   * @param WP_Post $post    Post being synced.
   */
  $target_blog_id = apply_filters( 'dude_content_sync_target_blog', 2, $post );

  switch_to_blog( $target_blog_id );
  $result = sync_single_post( $post, $post->post_type );
  restore_current_blog();

  // Mark source post as synced on main site and clear modified status.
  if ( in_array( $result, [ 'created', 'updated' ], true ) ) {
    update_post_meta( $post_id, '_synced_to_multisite', 1 );
    delete_post_meta( $post_id, '_modified_on_multisite' );
  }

  remove_filter( 'relevanssi_do_not_index', '__return_true' );
  remove_filter( 'pre_render_block', '__return_empty_string' );
}

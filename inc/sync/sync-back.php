<?php
/**
 * Sync modification status back to main site.
 *
 * When a post is locally modified on a subsite, this updates the
 * corresponding post on the main site so the status can be displayed there.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Sync modification status back to main site when post is saved.
 */
add_action( 'save_post', __NAMESPACE__ . '\sync_modification_status_to_main_site', 20 );
function sync_modification_status_to_main_site( $post_id ) {
  // Only run on subsites, not on main site.
  if ( ! is_multisite() || get_current_blog_id() === 1 ) {
    return;
  }

  // Don't run during content sync.
  if ( defined( 'DOING_CONTENT_SYNC' ) && DOING_CONTENT_SYNC ) {
    return;
  }

  // Bail if autosave or revision.
  if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
    return;
  }

  $post = get_post( $post_id );
  if ( ! $post || 'publish' !== $post->post_status ) {
    return;
  }

  // Only sync for public post types.
  $post_types = get_post_types( [ 'public' => true ], 'names' );
  $post_types = array_diff( $post_types, [ 'attachment' ] );
  if ( ! in_array( $post->post_type, $post_types, true ) ) {
    return;
  }

  // Check if post is locally modified.
  $is_modified = is_post_locally_modified( $post_id );

  // Get the source post ID from main site (stored during sync).
  $source_post_id = get_post_meta( $post_id, '_sync_source_post_id', true );

  if ( ! $source_post_id ) {
    return;
  }

  // Switch to main site and update the corresponding post.
  switch_to_blog( 1 );

  if ( get_post( $source_post_id ) ) {
    if ( $is_modified ) {
      update_post_meta( $source_post_id, '_modified_on_multisite', true );
    } else {
      delete_post_meta( $source_post_id, '_modified_on_multisite' );
    }
  }

  restore_current_blog();
}

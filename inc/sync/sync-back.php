<?php
/**
 * Sync exclusion status back to main site.
 *
 * When a post is marked as excluded on a multisite,
 * this updates the corresponding post on the main site
 * so the exclusion status can be displayed there too.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Sync exclusion status back to main site when saved.
 */
add_action( 'acf/save_post', __NAMESPACE__ . '\sync_exclusion_to_main_site', 20 );
function sync_exclusion_to_main_site( $post_id ) {
  // Only run on multisite, not on main site.
  if ( ! is_multisite() || get_current_blog_id() === 1 ) {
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

  $is_excluded = get_field( 'exclude_from_sync', $post_id );

  // Switch to main site and update the corresponding post.
  switch_to_blog( 1 );

  // Find the post by slug on main site.
  $main_post = get_page_by_path( $post->post_name, OBJECT, $post->post_type );

  if ( $main_post ) {
    if ( $is_excluded ) {
      update_post_meta( $main_post->ID, '_excluded_on_multisite', true );
    } else {
      delete_post_meta( $main_post->ID, '_excluded_on_multisite' );
    }
  }

  restore_current_blog();
}

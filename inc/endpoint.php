<?php
/**
 * Manual syncing function for post types.
 *
 * Display posts as JSON. Works with URL parameter, for example:
 * https://site.com/?content-sync=all
 * https://site.com/?content-sync=post
 *
 * See what post types are syncable:
 * https://site.com/?content-sync=list
 *
 * Manual syncing for posts per post type:
 * https://site.com/?content-sync=post&sync=1
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

function maybe_output_sync() {
  if ( empty( $_GET['content-sync'] ) ) {
    return;
  }

  if ( ! current_user_can( 'manage_options' ) ) {
    wp_die( 'Forbidden', 403 );
  }

  // Read the mode and normalize to lowercase.
  $mode = sanitize_key( wp_unslash( $_GET['content-sync'] ) );
  error_log( $mode );

  // Check if sync is requested.
  $should_sync = isset( $_GET['sync'] ) && '1' === $_GET['sync'];

  // Return list of available post types.
  if ( 'list' === $mode ) {
    wp_send_json( array_values( get_syncable_post_types() ) );
  }

  // ?content-sync=1 means "all".
  if ( '1' === $mode || 'all' === $mode ) {
    if ( $should_sync ) {
      wp_send_json( [ 'error' => 'Syncing all posts not yet implemented' ], 400 );
    }
    wp_send_json( get_all_posts() );
  }

  // Otherwise, treat mode as the post type slug.
  $post_types = get_syncable_post_types();
  if ( ! in_array( $mode, $post_types, true ) ) {
    wp_send_json(
      [ 'error' => 'Invalid post type', 'allowed' => array_values( $post_types ) ],
      400
    );
  }

  // If sync requested, perform sync instead of returning data.
  if ( $should_sync ) {
    $target_blog = isset( $_GET['blog_id'] ) ? absint( $_GET['blog_id'] ) : 2; // phpcs:ignore
    $result = sync_post_type_to_multisite( $mode, $target_blog );
    wp_send_json( $result );
  }

  wp_send_json( query_post_type( $mode ) );
}

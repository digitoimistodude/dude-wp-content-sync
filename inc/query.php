<?php
/**
 * Query functions
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Get all posts from all public post types.
 *
 * @return array Array of posts grouped by post type
 */
function get_all_posts() {
  $post_types = get_syncable_post_types();
  $all_posts = [];

  foreach ( $post_types as $post_type ) {
    $posts = query_post_type( $post_type );

    if ( ! empty( $posts ) ) {
      $all_posts[ $post_type ] = [
        'count' => count( $posts ),
        'posts' => $posts,
      ];
    }
  }

  return $all_posts;
}

/**
 * Query posts for a specific post type
 *
 * @param string $post_type Post type to query.
 * @return array Array of WP_Post objects.
 */
function query_post_type( $post_type ) {
  $args = [
    'post_type'      => $post_type,
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'orderby'        => 'date',
    'order'          => 'DESC',
    'fields'         => 'all',
  ];

  $query = new \WP_Query( $args );

  return $query->posts;
}

/**
 * Get list of post types that should be synced.
 *
 * @return array Array of post type slugs.
 */
function get_syncable_post_types() {
  // Get all public post types except attachments.
  $post_types = get_post_types([
    'public' => true,
  ], 'names' );

  // Remove post types that should not be synced.
  $post_types = array_diff( $post_types, [ 'attachment', 'rank_math_locations' ] );

  // Patterns (synced and unsynced) aren't public, but pages use them.
  $post_types[] = 'wp_block';

  // Filter to allow customization.
  return apply_filters( 'dude_content_sync_post_types', $post_types );
}

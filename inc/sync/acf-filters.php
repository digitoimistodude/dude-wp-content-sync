<?php
/**
 * ACF field filters for multisite sync.
 *
 * Problem: ACF post_object and relationship fields store post IDs from the main site.
 * When synced to subsites, those IDs are wrong (don't exist or point to different posts).
 *
 * Solution: When ACF loads these fields on subsites, map main site IDs to local IDs
 * using the _sync_source_post_id meta that the sync creates.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

// Hook into ACF's value loading for post_object and relationship fields.
add_filter( 'acf/load_value/type=post_object', __NAMESPACE__ . '\map_synced_post_id', 10, 3 );
add_filter( 'acf/load_value/type=relationship', __NAMESPACE__ . '\map_synced_post_id', 10, 3 );

/**
 * Map main site post IDs to local subsite post IDs.
 *
 * When ACF loads a post_object or relationship field value on a subsite,
 * this converts the stored main site post ID to the corresponding local post ID.
 *
 * @param mixed $value    The field value.
 * @param int   $post_id  The post ID.
 * @param array $field    The ACF field array.
 * @return mixed The mapped value with local post IDs.
 */
function map_synced_post_id( $value, $post_id, $field ) {
  // Only run on subsites only if there's a value.
  if ( ! is_multisite() || get_current_blog_id() === 1 || ! $value ) {
    return $value;
  }

  // Handle arrays, relationship fields can have multiple posts.
  if ( is_array( $value ) ) {
    return array_filter( array_map( __NAMESPACE__ . '\get_local_post_id', $value ) );
  }

  // Handle single values.
  return get_local_post_id( $value ) ?: $value;
}

/**
 * Find the local post ID that corresponds to a main site post ID.
 *
 * Looks up posts with _sync_source_post_id matching the given ID.
 * Falls back to checking if the ID exists locally (for non-synced content).
 *
 * @param int $source_id The source site post ID.
 * @return int|null Local post ID or null if not found.
 */
function get_local_post_id( $source_id ) {
  if ( ! $source_id ) {
    return null;
  }

  // Search across all post types.
  $post_types = get_post_types( [], 'names' );

  // Find local post with matching source ID.
  $local = get_posts( [
    'post_type'   => array_values( $post_types ),
    'post_status' => 'any',
    'meta_key'    => '_sync_source_post_id',
    'meta_value'  => $source_id,
    'fields'      => 'ids',
    'numberposts' => 1,
  ] );

  if ( $local ) {
    return (int) $local[0];
  }

  // Fallback: If post wasn't synced but exists locally with this ID (e.g., created directly on subsite).
  if ( get_post( $source_id ) ) {
    return (int) $source_id;
  }

  return null;
}

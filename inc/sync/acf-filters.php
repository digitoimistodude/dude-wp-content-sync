<?php
/**
 * ACF field filters for multisite sync.
 *
 * Problem: ACF post_object, relationship, and taxonomy fields store IDs from the main site.
 * When synced to subsites, those IDs are wrong (don't exist or point to different content).
 *
 * Solution: When ACF loads these fields on subsites, map main site IDs to local IDs
 * using the _sync_source_post_id meta (for posts) or slug lookup (for terms).
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

// Hook into ACF's value loading for post_object, relationship, and taxonomy fields.
add_filter( 'acf/load_value/type=post_object', __NAMESPACE__ . '\map_synced_post_id', 10, 3 );
add_filter( 'acf/load_value/type=relationship', __NAMESPACE__ . '\map_synced_post_id', 10, 3 );
add_filter( 'acf/load_value/type=taxonomy', __NAMESPACE__ . '\map_synced_term_id', 10, 3 );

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

/**
 * Map main site term IDs to local subsite term IDs.
 *
 * When ACF loads a taxonomy field value on a subsite,
 * this converts the stored main site term ID to the corresponding
 * local term ID by looking up the term slug.
 *
 * @param mixed $value    The field value (term ID or array of term IDs).
 * @param int   $post_id  The post ID.
 * @param array $field    The ACF field array.
 * @return mixed The mapped value with local term IDs.
 */
function map_synced_term_id( $value, $post_id, $field ) {
  // Only run on subsites and if there's a value.
  if ( ! is_multisite() || get_current_blog_id() === 1 || ! $value ) {
    return $value;
  }

  $taxonomy = $field['taxonomy'] ?? '';
  if ( ! $taxonomy ) {
    return $value;
  }

  if ( is_array( $value ) ) {
    return array_filter( array_map( function ( $term_id ) use ( $taxonomy ) {
      return get_local_term_id( $term_id, $taxonomy );
    }, $value ) );
  }

  return get_local_term_id( $value, $taxonomy ) ?: $value;
}

/**
 * Find the local term ID that corresponds to a main site term ID.
 *
 * Switches to blog 1 to get the source term's slug, then finds
 * the matching term on the current subsite by slug.
 *
 * @param int    $source_term_id The source site term ID.
 * @param string $taxonomy       The taxonomy name.
 * @return int|null Local term ID or null if not found.
 */
function get_local_term_id( $source_term_id, $taxonomy ) {
  if ( ! $source_term_id ) {
    return null;
  }

  // Check if this ID already matches a valid local term.
  $local_term = get_term( $source_term_id, $taxonomy );
  if ( $local_term && ! is_wp_error( $local_term ) ) {
    // Get the source term slug to verify it's the same term.
    switch_to_blog( 1 );
    $source_term = get_term( $source_term_id, $taxonomy );
    restore_current_blog();

    // If slugs match, the ID is already correct.
    if ( $source_term && ! is_wp_error( $source_term ) && $local_term->slug === $source_term->slug ) {
      return (int) $source_term_id;
    }
  }

  // Look up the source term slug from blog 1.
  switch_to_blog( 1 );
  $source_term = get_term( $source_term_id, $taxonomy );
  restore_current_blog();

  if ( ! $source_term || is_wp_error( $source_term ) ) {
    return null;
  }

  // Find local term by slug.
  $local_term = get_term_by( 'slug', $source_term->slug, $taxonomy );
  if ( $local_term ) {
    return (int) $local_term->term_id;
  }

  return null;
}

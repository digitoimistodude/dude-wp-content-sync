<?php
/**
 * Content hash functions for sync comparison.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Generate a hash of the syncable post data including meta, terms, and thumbnail.
 *
 * @param WP_Post $post          Post object.
 * @param array   $meta          Optional meta array to include in hash.
 * @param array   $terms         Optional terms array to include in hash.
 * @param string  $thumbnail_url Optional thumbnail URL to include in hash.
 * @return string MD5 hash of post content, meta, terms, and thumbnail.
 */
function generate_post_hash( $post, $meta = null, $terms = null, $thumbnail_url = null ) {
  $hash_data = [
    $post->post_author,
    $post->post_title,
    $post->post_content,
    $post->post_excerpt,
    $post->post_status,
    $post->post_name,
    $post->post_date_gmt,
    $post->post_parent,
  ];

  // Include meta in hash if provided.
  if ( is_array( $meta ) && ! empty( $meta ) ) {
    // Keys that change frequently or are site-specific - exclude from hash.
    $exclude_exact = [
      '_edit_lock',
      '_edit_last',
      '_wp_old_slug',
      '_wp_old_date',
      '_content_sync_hash',
      '_content_sync_source_hash',
      '_pingme',
      '_encloseme',
      '_synced_to_multisite',
      '_modified_on_multisite',
      'footnotes',
    ];

    // Prefixes for plugin-specific meta that shouldn't affect the hash.
    $exclude_prefixes = [
      '_relevanssi_',
      'rank_math_',
      '_yoast_',
      '_aioseop_',
    ];

    $meta_for_hash = [];
    foreach ( $meta as $key => $value ) {
      // Skip exact matches.
      if ( in_array( $key, $exclude_exact, true ) ) {
        continue;
      }

      // Skip prefix matches, but keep rank_math_primary_* keys
      // since primary term changes should trigger a re-sync.
      $skip = false;
      foreach ( $exclude_prefixes as $prefix ) {
        if ( str_starts_with( $key, $prefix ) && ! str_starts_with( $key, 'rank_math_primary_' ) ) {
          $skip = true;
          break;
        }
      }

      if ( ! $skip ) {
        $meta_for_hash[ $key ] = $value;
      }
    }

    $hash_data['meta'] = $meta_for_hash;
  }

  // Include terms in hash if provided.
  if ( is_array( $terms ) && ! empty( $terms ) ) {
    $hash_data['terms'] = $terms;
  }

  // Always include thumbnail in hash even if empty to detect removal.
  $hash_data['thumbnail'] = $thumbnail_url;

  return md5( wp_json_encode( $hash_data ) );
}

/**
 * Get the content hash for a post.
 *
 * @param int|WP_Post $post Post ID or post object.
 * @return string|false Hash string or false if post doesn't exist.
 */
function get_post_content_hash( $post ) {
  $post = get_post( $post );
  if ( ! $post ) {
    return false;
  }

  $meta = get_post_meta( $post->ID );
  $terms = get_post_taxonomies_data( $post->ID );
  $thumbnail = get_the_post_thumbnail_url( $post->ID, 'full' );

  return generate_post_hash( $post, $meta, $terms, $thumbnail );
}

/**
 * Check if a post has been locally modified on a subsite.
 *
 * Compares the current post content hash against the stored sync hash.
 * If they differ, the post was edited locally after being synced.
 *
 * @param int $post_id Post ID.
 * @return bool True if post was modified locally, false otherwise.
 */
function is_post_locally_modified( $post_id ) {
  // Bail if post doesn't exist.
  if ( ! get_post( $post_id ) ) {
    return false;
  }

  $stored_hash = get_post_meta( $post_id, '_content_sync_hash', true );

  // No stored hash means never synced, not considered modified.
  if ( ! $stored_hash ) {
    return false;
  }

  $current_hash = get_post_content_hash( $post_id );

  // Compare the hashes to see if content has changed.
  return $current_hash !== $stored_hash;
}

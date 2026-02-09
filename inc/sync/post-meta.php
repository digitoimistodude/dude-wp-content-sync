<?php
/**
 * Post meta sync functions.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Get Rank Math primary term slugs from source meta.
 *
 * Must be called before switching blogs so term lookups
 * resolve against the source site.
 *
 * @param array $meta Source post meta array.
 * @return array Associative array of meta_key => ['taxonomy' => ..., 'slug' => ...].
 */
function get_rank_math_primary_term_slugs( $meta ) {
  $primary_terms = [];

  foreach ( $meta as $key => $values ) {
    if ( ! str_starts_with( $key, 'rank_math_primary_' ) ) {
      continue;
    }

    // Extract the taxonomy name and get the term ID
    $taxonomy = str_replace( 'rank_math_primary_', '', $key );
    $term_id = absint( $values[0] ?? 0 );

    if ( ! $term_id ) {
      continue;
    }

    // Lookup what term ID is on the source site
    $term = get_term( $term_id, $taxonomy );
    if ( $term && ! is_wp_error( $term ) ) {
      $primary_terms[ $key ] = [
        'taxonomy' => $taxonomy,
        'slug'     => $term->slug,
      ];
    }
  }

  return $primary_terms;
}

/**
 * Remap Rank Math primary term meta to target site term IDs.
 *
 * @param array $primary_terms Primary term data from get_rank_math_primary_term_slugs().
 * @param int   $target_post_id Target post ID.
 */
function remap_rank_math_primary_terms( $primary_terms, $target_post_id ) {
  if ( empty( $primary_terms ) ) {
    return;
  }

  foreach ( $primary_terms as $meta_key => $term_data ) {
    // Lookup the term by slug on the target site
    $target_term = get_term_by( 'slug', $term_data['slug'], $term_data['taxonomy'] );

    if ( $target_term && ! is_wp_error( $target_term ) ) {
      update_post_meta( $target_post_id, $meta_key, $target_term->term_id );
    }
  }
}

/**
 * Sync post meta from source to target post.
 *
 * @param array $source_meta Source post meta array.
 * @param int   $target_post_id Target post ID.
 */
function sync_post_meta( $source_meta, $target_post_id ) {
  if ( ! is_array( $source_meta ) || empty( $source_meta ) ) {
    return;
  }

  // Meta keys to exclude from syncing.
  $exclude_meta = [
    '_edit_lock',
    '_edit_last',
    '_wp_old_slug',
    '_content_sync_hash',
    '_pingme',
    '_encloseme',
  ];

  foreach ( $source_meta as $key => $values ) {
    // Skip excluded meta keys.
    if ( in_array( $key, $exclude_meta, true ) ) {
      continue;
    }

    // Ensure values is an array.
    if ( ! is_array( $values ) ) {
      $values = [ $values ];
    }

    // Delete existing meta first.
    delete_post_meta( $target_post_id, $key );

    // Add each value.
    foreach ( $values as $value ) {
      add_post_meta( $target_post_id, $key, maybe_unserialize( $value ) );
    }
  }
}

<?php
/**
 * Taxonomy sync functions.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Get all taxonomy terms for a post.
 *
 * @param int $post_id Post ID.
 * @return array Associative array of taxonomy => terms data.
 */
function get_post_taxonomies_data( $post_id ) {
  $post_type = get_post_type( $post_id );
  $taxonomies = get_object_taxonomies( $post_type, 'names' );
  $terms_data = [];

  foreach ( $taxonomies as $taxonomy ) {
    $terms = wp_get_object_terms( $post_id, $taxonomy );

    if ( is_wp_error( $terms ) ) {
      continue;
    }

    $terms_data[ $taxonomy ] = [];

    foreach ( $terms as $term ) {
      // get_term() can return null or WP_Error if parent was deleted.
      $parent_slug = null;
      if ( $term->parent ) {
        $parent_term = get_term( $term->parent, $taxonomy );
        if ( $parent_term && ! is_wp_error( $parent_term ) ) {
          $parent_slug = $parent_term->slug;
        }
      }

      $terms_data[ $taxonomy ][] = [
        'name'   => $term->name,
        'slug'   => $term->slug,
        'parent' => $parent_slug,
      ];
    }
  }

  return $terms_data;
}

/**
 * Sync taxonomies from source to target post.
 *
 * @param array $source_terms Source terms data array.
 * @param int   $target_post_id Target post ID.
 */
function sync_post_taxonomies( $source_terms, $target_post_id ) {
  if ( ! is_array( $source_terms ) || empty( $source_terms ) ) {
    return;
  }

  foreach ( $source_terms as $taxonomy => $terms ) {
    // Check if taxonomy exists on target site.
    if ( ! taxonomy_exists( $taxonomy ) ) {
      continue;
    }

    $term_ids = [];

    foreach ( $terms as $term_data ) {
      $term_id = get_or_create_term( $term_data, $taxonomy );

      if ( $term_id ) {
        $term_ids[] = $term_id;
      }
    }

    // Assign terms to post (replaces existing terms for this taxonomy).
    if ( ! empty( $term_ids ) ) {
      wp_set_object_terms( $target_post_id, $term_ids, $taxonomy );
    } else {
      // Remove all terms if source has none.
      wp_set_object_terms( $target_post_id, [], $taxonomy );
    }
  }
}

/**
 * Get existing term or create new one.
 *
 * @param array  $term_data Term data with name, slug, parent.
 * @param string $taxonomy  Taxonomy name.
 * @return int|null Term ID or null on failure.
 */
function get_or_create_term( $term_data, $taxonomy ) {
  // Check if term exists by slug.
  $existing = get_term_by( 'slug', $term_data['slug'], $taxonomy );

  if ( $existing ) {
    return $existing->term_id;
  }

  // Handle hierarchical taxonomies by looking up parent term and getting its ID.
  $parent_id = 0;
  if ( ! empty( $term_data['parent'] ) ) {
    $parent_term = get_term_by( 'slug', $term_data['parent'], $taxonomy );

    if ( $parent_term ) {
      $parent_id = $parent_term->term_id;
    }
  }

  // Create the term.
  $new_term = wp_insert_term( $term_data['name'], $taxonomy, [
    'slug'   => $term_data['slug'],
    'parent' => $parent_id,
  ] );

  if ( is_wp_error( $new_term ) ) {
    return null;
  }

  return $new_term['term_id'];
}

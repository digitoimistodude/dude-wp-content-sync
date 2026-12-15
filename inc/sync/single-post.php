<?php
/**
 * Single post sync functions.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Attach sync data (meta, terms, thumbnail) to a post object.
 *
 * This data is attached before switching blogs so it can be
 * accessed after the blog switch during sync operations.
 *
 * @param WP_Post $post Post object to attach data to.
 */
function attach_sync_data( $post ) {
  $post->synced_meta = get_post_meta( $post->ID );
  $post->synced_terms = get_post_taxonomies_data( $post->ID );
  $post->synced_thumbnail_url = get_the_post_thumbnail_url( $post->ID, 'full' );
  $post->synced_primary_term_slugs = get_rank_math_primary_term_slugs( $post->synced_meta );
  $post->synced_block_references = get_block_references( $post->post_content );
}

/**
 * Filter the content that is saved to the subsite's copy.
 *
 * @param string  $content     Post content with block IDs mapped to the subsite.
 * @param WP_Post $source_post Source post on the main site.
 * @return string Content for the subsite.
 */
function filter_synced_content( $content, $source_post ) {
  /**
   * Filter the synced post content, for example to point main site links to the subsite.
   *
   * Runs on the subsite. Must return the same result every time for the same content.
   *
   * @param string  $content     Post content.
   * @param WP_Post $source_post Source post on the main site.
   */
  return apply_filters( 'dude_content_sync_post_content', $content, $source_post );
}

/**
 * Sync a single post to the current blog context.
 *
 * @param WP_Post $source_post Source post object (with synced_meta property).
 * @param string  $post_type Post type.
 * @return string|WP_Error 'created', 'updated', 'skipped' or WP_Error on failure
 */
function sync_single_post( $source_post, $post_type ) {
  // Check if post already exists by slug.
  $existing = get_page_by_path( $source_post->post_name, OBJECT, $post_type );

  // Fallback: check by source post ID mapping.
  // Handles slug changes and nested pages.
  if ( ! $existing ) {
    $existing_query = new \WP_Query( [
      'post_type'      => $post_type,
      'post_status'    => 'any',
      'meta_key'       => '_sync_source_post_id',
      'meta_value'     => $source_post->ID,
      'posts_per_page' => 1,
    ] );

    if ( ! empty( $existing_query->posts ) ) {
      $existing = $existing_query->posts[0];
    }
  }

  // Get source meta, terms, and thumbnail.
  $source_meta = $source_post->synced_meta ?? [];
  $source_terms = $source_post->synced_terms ?? [];
  $source_thumbnail = $source_post->synced_thumbnail_url ?? '';

  // Generate hash of source post.
  $source_hash = generate_post_hash( $source_post, $source_meta, $source_terms, $source_thumbnail );

  // If post exists, check if we should skip.
  if ( $existing ) {
    $stored_target_hash = get_post_meta( $existing->ID, '_content_sync_hash', true );
    $stored_source_hash = get_post_meta( $existing->ID, '_content_sync_source_hash', true );

    if ( $stored_target_hash && $stored_source_hash ) {
      // Check if source has changed.
      if ( $source_hash === $stored_source_hash && ! has_outdated_block_ids( $source_post, $existing ) ) {
        // Source unchanged - no need to sync.
        return 'skipped';
      }

      // Check if target was locally modified.
      $target_current_hash = get_post_content_hash( $existing );

      if ( $target_current_hash !== $stored_target_hash ) {
        // Target was locally modified, skip sync.
        return 'skipped';
      }
    }
  }

  // Map the parent post ID from the source site to the target
  // site so child pages maintain their hierarcy.
  $target_parent_id = 0;
  $source_parent_id = $source_post->post_parent;

  // The post has a parent, find the target site corresponding post
  if ( $source_parent_id > 0 ) {
    $parent_query = new \WP_Query( [
      'post_type'      => $post_type,
      'post_status'    => 'any',
      'meta_key'       => '_sync_source_post_id',
      'meta_value'     => $source_parent_id,
      'posts_per_page' => 1,
      'fields'         => 'ids',
    ] );

    if ( ! empty( $parent_query->posts ) ) {
      $target_parent_id = $parent_query->posts[0];
    }
  }

  // wp_insert_post/wp_update_post run wp_unslash() on data, which strips
  // backslashes from JSON unicode escapes in ACF block content (e.g. \u003c becomes u003c).
  // Use wp_slash() to preserve them.
  $post_data = [
    'post_author'    => $source_post->post_author,
    'post_title'     => $source_post->post_title,
    'post_content'   => wp_slash( filter_synced_content( remap_block_ids( $source_post->post_content, $source_post->synced_block_references ?? [] ), $source_post ) ),
    'post_excerpt'   => $source_post->post_excerpt,
    'post_status'    => $source_post->post_status,
    'post_type'      => $post_type,
    'post_name'      => $source_post->post_name,
    'post_date'      => $source_post->post_date,
    'post_date_gmt'  => $source_post->post_date_gmt,
    'post_parent'    => $target_parent_id,
    'comment_status' => $source_post->comment_status,
    'ping_status'    => $source_post->ping_status,
  ];

  if ( $existing ) {
    // Update if post exists.
    $post_data['ID'] = $existing->ID;
    $post_id = wp_update_post( $post_data, true );

    if ( is_wp_error( $post_id ) ) {
      return $post_id;
    }

    $action = 'updated';
  } else {
    // Create new post.
    $post_id = wp_insert_post( $post_data, true );

    if ( is_wp_error( $post_id ) ) {
      return $post_id;
    }

    $action = 'created';
  }

  // Sync post meta.
  sync_post_meta( $source_meta, $post_id );

  // Sync taxonomies.
  sync_post_taxonomies( $source_terms, $post_id );

  // Remap Rank Math primary terms to target site term IDs.
  $source_primary_terms = $source_post->synced_primary_term_slugs ?? [];
  remap_rank_math_primary_terms( $source_primary_terms, $post_id );

  // Handle thumbnail removal. If source has no thumbnail, clear it on target.
  if ( empty( $source_meta['_thumbnail_id'] ) ) {
    delete_post_meta( $post_id, '_thumbnail_id' );
  }

  // Store source post ID. Used to find existing posts and map relationships.
  update_post_meta( $post_id, '_sync_source_post_id', $source_post->ID );

  // Store source parent ID persistently on child posts.
  // Used to re-link children when a parent is deleted and re-created on the subsite.
  if ( $source_parent_id > 0 ) {
    update_post_meta( $post_id, '_sync_source_parent_id', $source_parent_id );
  } else {
    delete_post_meta( $post_id, '_sync_source_parent_id' );
  }

  // Re-link children whose parent was deleted and re-created, or
  // children that were synced before their parent existed.
  $orphaned_children = new \WP_Query( [
    'post_type'      => $post_type,
    'post_status'    => 'any',
    'meta_key'       => '_sync_source_parent_id',
    'meta_value'     => $source_post->ID,
    'posts_per_page' => -1,
    'fields'         => 'ids',
  ] );

  if ( ! empty( $orphaned_children->posts ) ) {
    foreach ( $orphaned_children->posts as $child_id ) {
      // Set the correct parent now that it exists.
      wp_update_post( [
        'ID'          => $child_id,
        'post_parent' => $post_id,
      ] );

      // Regenerate child's hash since post_parent changed.
      // This prevents the child from being flagged as "locally modified".
      $child_hash = get_post_content_hash( $child_id );
      update_post_meta( $child_id, '_content_sync_hash', $child_hash );
    }
  }

  // Store source hash (to detect if main site content changes).
  update_post_meta( $post_id, '_content_sync_source_hash', $source_hash );

  // Generate and store hash of the target post after sync.
  // This allows accurate detection of local modifications later.
  $synced_hash = get_post_content_hash( $post_id );
  update_post_meta( $post_id, '_content_sync_hash', $synced_hash );

  return $action;
}

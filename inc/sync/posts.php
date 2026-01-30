<?php
/**
 * Sync functions for multisite
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Sync posts of a specific post type to a multisite
 *
 * @param string $post_type Post type to sync.
 * @param int    $target_blog_id Target blog ID (default 2).
 * @return array Sync results with counts and errors.
 */
function sync_post_type_to_multisite( $post_type, $target_blog_id = 2 ) {
  if ( ! defined( 'DOING_CONTENT_SYNC' ) ) {
    define( 'DOING_CONTENT_SYNC', true );
  }

  if ( ! is_multisite() ) {
    return [
      'success' => false,
      'error'   => 'Multisite is not enabled',
    ];
  }

  if ( ! get_blog_details( $target_blog_id ) ) {
    return [
      'success' => false,
      'error'   => sprintf( 'Blog ID %d does not exist', $target_blog_id ),
    ];
  }

  // Get posts from current site (main site).
  $posts = query_post_type( $post_type );
  if ( empty( $posts ) ) {
    return [
      'success'   => true,
      'post_type' => $post_type,
      'count'     => 0,
      'synced'    => 0,
      'updated'   => 0,
      'skipped'   => 0,
      'errors'    => [],
    ];
  }

  // Disable Relevanssi indexing during sync to prevent block rendering errors.
  // Block rendering requires theme functions that aren't loaded during sync.
  add_filter( 'relevanssi_do_not_index', '__return_true' );

  // Fetch meta, terms, and thumbnail for each post before switching blogs.
  foreach ( $posts as $post ) {
    $post->synced_meta = get_post_meta( $post->ID );
    $post->synced_terms = get_post_taxonomies_data( $post->ID );
    $post->synced_thumbnail_url = get_the_post_thumbnail_url( $post->ID, 'full' );
  }

  // Switch to target blog.
  switch_to_blog( $target_blog_id );

  $synced   = 0;
  $updated  = 0;
  $skipped  = 0;
  $errors   = [];
  $synced_posts = [];

  foreach ( $posts as $post ) {
    $result = sync_single_post( $post, $post_type );

    if ( is_wp_error( $result ) ) {
      $errors[] = [
        'post_id' => $post->ID,
        'title'   => $post->post_title,
        'error'   => $result->get_error_message(),
      ];
      $skipped++;
    } elseif ( 'created' === $result ) {
      $synced++;
      $synced_posts[] = $post;
    } elseif ( 'updated' === $result ) {
      $updated++;
      $synced_posts[] = $post;
    } else {
      $skipped++;
    }
  }

  // Switch back to main site.
  restore_current_blog();

  // Mark source posts as synced on main site.
  foreach ( $synced_posts as $post ) {
    update_post_meta( $post->ID, '_synced_to_multisite', 1 );
  }

  // Re-enable Relevanssi indexing.
  remove_filter( 'relevanssi_do_not_index', '__return_true' );

  return [
    'success'   => true,
    'post_type' => $post_type,
    'count'     => count( $posts ),
    'synced'    => $synced,
    'updated'   => $updated,
    'skipped'   => $skipped,
    'errors'    => $errors,
  ];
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
    $post->post_title,
    $post->post_content,
    $post->post_excerpt,
    $post->post_status,
    $post->post_name,
    $post->post_date_gmt,
  ];

  // Include meta in hash if provided.
  if ( is_array( $meta ) && ! empty( $meta ) ) {
    // Keys that change frequently taht should be excluded from hash.
    $exclude_from_hash = [
      '_edit_lock',
      '_edit_last',
      '_wp_old_slug',
      '_content_sync_hash',
      '_pingme',
      '_encloseme',
    ];

    // Remove meta keys that shouldn't affect the hash.
    $meta_for_hash = array_diff_key( $meta, array_flip( $exclude_from_hash ) );
    $hash_data['meta'] = $meta_for_hash;
  }

  // Include terms in hash if provided.
  if ( is_array( $terms ) && ! empty( $terms ) ) {
    $hash_data['terms'] = $terms;
  }

  // Include thumbnail URL in hash if provided.
  if ( ! empty( $thumbnail_url ) ) {
    $hash_data['thumbnail'] = $thumbnail_url;
  }

  return md5( wp_json_encode( $hash_data ) );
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

  // Check if target post is excluded from sync.
  if ( $existing && get_post_meta( $existing->ID, 'exclude_from_sync', true ) ) {
    return 'skipped';
  }

  // Get source meta, terms, and thumbnail.
  $source_meta = $source_post->synced_meta ?? [];
  $source_terms = $source_post->synced_terms ?? [];
  $source_thumbnail = $source_post->synced_thumbnail_url ?? '';

  // Generate hash of source post including meta, terms, and thumbnail.
  $source_hash = generate_post_hash( $source_post, $source_meta, $source_terms, $source_thumbnail );

  // If post exists, check if it has changed.
  if ( $existing ) {
    $stored_hash = get_post_meta( $existing->ID, '_content_sync_hash', true );

    // Skip if content and meta haven't changed.
    if ( $stored_hash === $source_hash ) {
      return 'skipped';
    }
  }

  $post_data = [
    'post_title'     => $source_post->post_title,
    'post_content'   => $source_post->post_content,
    'post_excerpt'   => $source_post->post_excerpt,
    'post_status'    => $source_post->post_status,
    'post_type'      => $post_type,
    'post_name'      => $source_post->post_name,
    'post_date'      => $source_post->post_date,
    'post_date_gmt'  => $source_post->post_date_gmt,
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

  // Sync featured image URL.
  if ( $source_thumbnail ) {
    update_post_meta( $post_id, '_synced_thumbnail_url', $source_thumbnail );
  } else {
    delete_post_meta( $post_id, '_synced_thumbnail_url' );
  }

  // Store the hash for future comparison.
  update_post_meta( $post_id, '_content_sync_hash', $source_hash );

  return $action;
}

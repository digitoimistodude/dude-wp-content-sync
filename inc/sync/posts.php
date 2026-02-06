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
 * @param string        $post_type      Post type to sync.
 * @param int           $target_blog_id Target blog ID (default 2).
 * @param callable|null $progress       Optional callback called after each post: fn($current, $total, $post, $result).
 * @return array Sync results with counts and errors.
 */
function sync_post_type_to_multisite( $post_type, $target_blog_id = 2, $progress = null ) {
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

  // Disable Relevanssi indexing during sync.
  add_filter( 'relevanssi_do_not_index', '__return_true' );

  // Prevent block rendering during sync. Some plugins (e.g. Rank Math) call
  // apply_filters('the_content') which triggers do_blocks(). In WP-CLI context,
  // theme functions that ACF blocks depend on aren't fully loaded, causing fatal errors.
  // We only need to copy the raw block markup, not render it.
  add_filter( 'pre_render_block', '__return_empty_string' );

  // Sort posts by hierarchy (parents first) for hierarchical post types.
  // Posts with no parent (post_parent = 0) come first, then children.
  if ( is_post_type_hierarchical( $post_type ) ) {
    usort( $posts, function ( $a, $b ) {
      // Top-level posts (no parent) come first.
      if ( $a->post_parent === 0 && $b->post_parent !== 0 ) {
        return -1;
      }
      if ( $b->post_parent === 0 && $a->post_parent !== 0 ) {
        return 1;
      }
      // If a is parent of b, a comes first.
      if ( $b->post_parent === $a->ID ) {
        return -1;
      }
      // If b is parent of a, b comes first.
      if ( $a->post_parent === $b->ID ) {
        return 1;
      }
      // Otherwise maintain original order.
      return 0;
    } );
  }

  // Fetch meta, terms, and thumbnail for each post before switching blogs.
  foreach ( $posts as $post ) {
    attach_sync_data( $post );
  }

  // Switch to target blog.
  switch_to_blog( $target_blog_id );

  $synced   = 0;
  $updated  = 0;
  $skipped  = 0;
  $errors   = [];
  $synced_posts = [];
  $total    = count( $posts );
  $current  = 0;

  foreach ( $posts as $post ) {
    $current++;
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

    // Call progress callback if provided.
    if ( $progress ) {
      $progress( $current, $total, $post, $result );
    }
  }

  // Switch back to main site.
  restore_current_blog();

  // Mark source posts as synced on main site and clear modified status.
  foreach ( $synced_posts as $post ) {
    update_post_meta( $post->ID, '_synced_to_multisite', 1 );
    delete_post_meta( $post->ID, '_modified_on_multisite' );
  }

  // Re-enable Relevanssi indexing and block rendering.
  remove_filter( 'relevanssi_do_not_index', '__return_true' );
  remove_filter( 'pre_render_block', '__return_empty_string' );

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

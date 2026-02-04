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

  // Sort posts by hierarchy (parents first) for hierarchical post types.
  if ( is_post_type_hierarchical( $post_type ) ) {
    usort( $posts, function ( $a, $b ) {
      return $a->post_parent - $b->post_parent;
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

  // Mark source posts as synced on main site and clear modified status.
  foreach ( $synced_posts as $post ) {
    update_post_meta( $post->ID, '_synced_to_multisite', 1 );
    delete_post_meta( $post->ID, '_modified_on_multisite' );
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

      // Skip prefix matches.
      $skip = false;
      foreach ( $exclude_prefixes as $prefix ) {
        if ( str_starts_with( $key, $prefix ) ) {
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
      if ( $source_hash === $stored_source_hash ) {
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
    'post_title'     => $source_post->post_title,
    'post_content'   => wp_slash( $source_post->post_content ),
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

  // Handle thumbnail removal. If source has no thumbnail, clear it on target.
  if ( empty( $source_meta['_thumbnail_id'] ) ) {
    delete_post_meta( $post_id, '_thumbnail_id' );
  }

  // Store source post ID. Used to find existing posts and map relationships.
  update_post_meta( $post_id, '_sync_source_post_id', $source_post->ID );

  // Handle "orphaned" children: posts synced before their parent exists.
  if ( $source_parent_id > 0 && 0 === $target_parent_id ) {
    // Post needs a parent, but parent doesn't exist on target yet.
    // Store source parent ID as temporary "waiting for parent" marker.
    // Will be resolved when parent gets synced (see orphaned children query below).
    update_post_meta( $post_id, '_sync_source_parent_id', $source_parent_id );
  } else {
    // Parent found or post has no parent, clear the old orphan marker.
    delete_post_meta( $post_id, '_sync_source_parent_id' );
  }

  // Update any orphaned children that were waiting for this post as their parent.
  // Edge case: If children synced before their parent, they have a temporary
  // _sync_source_parent_id marker. Now that parent exists, link them properly.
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

      // Clear the "waiting for parent" marker.
      delete_post_meta( $child_id, '_sync_source_parent_id' );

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

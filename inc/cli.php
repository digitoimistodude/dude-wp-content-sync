<?php
/**
 * WP-CLI commands for content sync.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * List all syncable post types.
 *
 * ## EXAMPLES
 *
 * wp content-sync list-types
 */
function cli_list_types( $args, $assoc_args ) {
  $post_types = get_syncable_post_types();

  if ( empty( $post_types ) ) {
    \WP_CLI::warning( 'No syncable post types found.' );
    return;
  }

  $rows = [];
  foreach ( $post_types as $post_type ) {
    $posts = query_post_type( $post_type );
    $rows[] = [
      'post_type' => $post_type,
      'count'     => count( $posts ),
    ];
  }

  \WP_CLI\Utils\format_items( 'table', $rows, [ 'post_type', 'count' ] );
}

/**
 * Run content sync to a subsite.
 *
 * ## OPTIONS
 *
 * [--post_type=<type>]
 * : Sync a specific post type. If omitted, syncs all syncable post types.
 *
 * [--blog_id=<id>]
 * : Target blog ID. Default 2.
 * ---
 * default: 2
 * ---
 *
 * ## EXAMPLES
 *
 * wp content-sync run
 * wp content-sync run --post_type=post
 * wp content-sync run --post_type=page --blog_id=3
 */
function cli_run( $args, $assoc_args ) {
  $target_blog = (int) ( $assoc_args['blog_id'] ?? 2 );
  $syncable = get_syncable_post_types();

  if ( ! empty( $assoc_args['post_type'] ) ) {
    $post_type = $assoc_args['post_type'];

    if ( ! in_array( $post_type, $syncable, true ) ) {
      \WP_CLI::error( sprintf( 'Post type "%s" is not syncable. Run `wp content-sync list-types` to see available types.', $post_type ) );
    }

    $post_types = [ $post_type ];
  } else {
    $post_types = array_values( $syncable );
  }

  \WP_CLI::log( sprintf( 'Syncing to blog %d...', $target_blog ) );

  $total_synced  = 0;
  $total_updated = 0;
  $total_skipped = 0;
  $total_errors  = 0;

  foreach ( $post_types as $post_type ) {
    \WP_CLI::log( sprintf( "\nSyncing %s...", $post_type ) );

    $result = sync_post_type_to_multisite( $post_type, $target_blog, function ( $current, $total, $post, $status ) {
      $status_text = is_wp_error( $status ) ? 'error' : $status;
      \WP_CLI::log( sprintf( '  [%d/%d] %s - %s', $current, $total, $post->post_title, $status_text ) );
    } );

    if ( ! $result['success'] ) {
      \WP_CLI::warning( sprintf( 'Failed: %s', $result['error'] ) );
      continue;
    }

    \WP_CLI::log( sprintf(
      '  %d posts: %d created, %d updated, %d skipped',
      $result['count'],
      $result['synced'],
      $result['updated'],
      $result['skipped']
    ) );

    if ( ! empty( $result['errors'] ) ) {
      foreach ( $result['errors'] as $error ) {
        \WP_CLI::warning( sprintf( '  Error on "%s" (ID %d): %s', $error['title'], $error['post_id'], $error['error'] ) );
      }
    }

    $total_synced  += $result['synced'];
    $total_updated += $result['updated'];
    $total_skipped += $result['skipped'];
    $total_errors  += count( $result['errors'] );
  }

  \WP_CLI::log( '' );
  \WP_CLI::success( sprintf(
    'Done. %d created, %d updated, %d skipped, %d errors.',
    $total_synced,
    $total_updated,
    $total_skipped,
    $total_errors
  ) );
}

/**
 * Re-baseline sync hashes on a subsite.
 *
 * Recalculates both source and target hashes for all synced posts using the
 * current hash algorithm. Use this after changes to the hash algorithm to
 * prevent false "locally modified" flags.
 *
 * Posts that were genuinely modified on the target (flagged with
 * _modified_on_multisite on the source) are skipped to preserve
 * their sync protection.
 *
 * ## OPTIONS
 *
 * [--blog_id=<id>]
 * : Target blog ID. Default 2.
 * ---
 * default: 2
 * ---
 *
 * ## EXAMPLES
 *
 * wp content-sync rehash
 * wp content-sync rehash --blog_id=3
 */
function cli_rehash( $args, $assoc_args ) {
  $target_blog = (int) ( $assoc_args['blog_id'] ?? 2 );

  if ( ! is_multisite() ) {
    \WP_CLI::error( 'Multisite is not enabled.' );
  }

  if ( ! get_blog_details( $target_blog ) ) {
    \WP_CLI::error( sprintf( 'Blog ID %d does not exist.', $target_blog ) );
  }

  $syncable = get_syncable_post_types();

  if ( empty( $syncable ) ) {
    \WP_CLI::warning( 'No syncable post types found.' );
    return;
  }

  // Calculate source hashes and collect modified flags on the main site
  // before switching blogs. Source hashes will replace _content_sync_source_hash
  // on target posts so the sync can correctly detect future source changes.
  \WP_CLI::log( 'Calculating source post hashes...' );
  $source_hashes = [];
  $modified_source_ids = [];

  foreach ( $syncable as $post_type ) {
    $posts = query_post_type( $post_type );

    foreach ( $posts as $post ) {
      attach_sync_data( $post );
      $source_hashes[ $post->ID ] = generate_post_hash(
        $post,
        $post->synced_meta ?? [],
        $post->synced_terms ?? [],
        $post->synced_thumbnail_url ?? ''
      );

      // Track which source posts are flagged as genuinely modified on the target.
      // These posts should keep their stale hashes to maintain sync protection.
      if ( get_post_meta( $post->ID, '_modified_on_multisite', true ) ) {
        $modified_source_ids[] = $post->ID;
      }
    }
  }

  // Switch to target to rehash synced posts
  switch_to_blog( $target_blog );

  $synced_posts = new \WP_Query( [
    'post_type'      => array_values( $syncable ),
    'post_status'    => 'any',
    'meta_key'       => '_sync_source_post_id',
    'posts_per_page' => -1,
  ] );

  if ( empty( $synced_posts->posts ) ) {
    restore_current_blog();
    \WP_CLI::warning( 'No synced posts found on target blog.' );
    return;
  }

  $total = count( $synced_posts->posts );
  $rehashed = 0;
  $skipped_modified = 0;

  foreach ( $synced_posts->posts as $post ) {
    $source_id = (int) get_post_meta( $post->ID, '_sync_source_post_id', true );

    // Skip posts that were genuinely modified on the target.
    // Keeping their stale hashes ensures is_post_locally_modified() returns true,
    // which prevents the sync from overwriting local edits.
    if ( in_array( $source_id, $modified_source_ids, true ) ) {
      $skipped_modified++;
      \WP_CLI::log( sprintf( '  [%d/%d] %s - skipped (modified)', $rehashed + $skipped_modified, $total, $post->post_title ) );
      continue;
    }

    // Recalculate target hash from the post's current content.
    // This re-baselines the "locally modified" detection.
    $target_hash = get_post_content_hash( $post );
    update_post_meta( $post->ID, '_content_sync_hash', $target_hash );

    // Update source hash if the source post still exists on the main site.
    // Orphaned posts (source deleted) keep their old source hash.
    if ( isset( $source_hashes[ $source_id ] ) ) {
      update_post_meta( $post->ID, '_content_sync_source_hash', $source_hashes[ $source_id ] );
    }

    $rehashed++;
    \WP_CLI::log( sprintf( '  [%d/%d] %s', $rehashed + $skipped_modified, $total, $post->post_title ) );
  }

  restore_current_blog();

  \WP_CLI::success( sprintf(
    'Rehashed %d posts on blog %d. Skipped %d genuinely modified posts.',
    $rehashed,
    $target_blog,
    $skipped_modified
  ) );
}

\WP_CLI::add_command( 'content-sync list-types', __NAMESPACE__ . '\cli_list_types' );
\WP_CLI::add_command( 'content-sync run', __NAMESPACE__ . '\cli_run' );
\WP_CLI::add_command( 'content-sync rehash', __NAMESPACE__ . '\cli_rehash' );

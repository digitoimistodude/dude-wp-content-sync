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

\WP_CLI::add_command( 'content-sync list-types', __NAMESPACE__ . '\cli_list_types' );
\WP_CLI::add_command( 'content-sync run', __NAMESPACE__ . '\cli_run' );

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
    '_thumbnail_id', // Handled separately via URL sync.
    '_synced_thumbnail_url', // Managed by thumbnail sync.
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

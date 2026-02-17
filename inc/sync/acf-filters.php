<?php
/**
 * ACF field filters for multisite sync.
 *
 * Handles two separate problems with synced content on subsites:
 *
 * 1. ACF relational fields (post_object, relationship, taxonomy) store blog 1 IDs.
 *    Those IDs don't exist or point to wrong content on subsites.
 *    Fix: Map blog 1 IDs → local IDs on load using _sync_source_post_id or slug lookup.
 *
 * 2. ACF image fields in blocks get wiped when editing posts on subsites.
 *    Editor can't resolve blog 1 attachment IDs locally, so it saves empty values.
 *    The images themselves load fine (multisite-lazyload.php handles that), but the IDs
 *    in the block JSON get overwritten with "" on every save.
 *    Fix: Intercept saves and restore image IDs that were wiped.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

// Hook into ACF's value loading for post_object, relationship, and taxonomy fields.
add_filter( 'acf/load_value/type=post_object', __NAMESPACE__ . '\map_synced_post_id', 10, 3 );
add_filter( 'acf/load_value/type=relationship', __NAMESPACE__ . '\map_synced_post_id', 10, 3 );
add_filter( 'acf/load_value/type=taxonomy', __NAMESPACE__ . '\map_synced_term_id', 10, 3 );

// The editor can't find blog 1 attachments on subsites, so it saves "" for image fields.
// This intercepts the save and restores the original image IDs before they reach the database.
add_filter( 'wp_insert_post_data', __NAMESPACE__ . '\preserve_block_image_ids', 10, 2 );

/**
 * Map main site post IDs to local subsite post IDs.
 *
 * When ACF loads a post_object or relationship field value on a subsite,
 * this converts the stored main site post ID to the corresponding local post ID.
 *
 * @param mixed $value    The field value.
 * @param int   $post_id  The post ID.
 * @param array $field    The ACF field array.
 * @return mixed The mapped value with local post IDs.
 */
function map_synced_post_id( $value, $post_id, $field ) {
  // Only run on subsites only if there's a value.
  if ( ! is_multisite() || get_current_blog_id() === 1 || ! $value ) {
    return $value;
  }

  // Handle arrays, relationship fields can have multiple posts.
  if ( is_array( $value ) ) {
    return array_filter( array_map( __NAMESPACE__ . '\get_local_post_id', $value ) );
  }

  // Handle single values.
  return get_local_post_id( $value ) ?: $value;
}

/**
 * Find the local post ID that corresponds to a main site post ID.
 *
 * Looks up posts with _sync_source_post_id matching the given ID.
 * Falls back to checking if the ID exists locally (for non-synced content).
 *
 * @param int $source_id The source site post ID.
 * @return int|null Local post ID or null if not found.
 */
function get_local_post_id( $source_id ) {
  if ( ! $source_id ) {
    return null;
  }

  // Search across all post types.
  $post_types = get_post_types( [], 'names' );

  // Find local post with matching source ID.
  $local = get_posts( [
    'post_type'   => array_values( $post_types ),
    'post_status' => 'any',
    'meta_key'    => '_sync_source_post_id',
    'meta_value'  => $source_id,
    'fields'      => 'ids',
    'numberposts' => 1,
  ] );

  if ( $local ) {
    return (int) $local[0];
  }

  // Fallback: If post wasn't synced but exists locally with this ID (e.g., created directly on subsite).
  if ( get_post( $source_id ) ) {
    return (int) $source_id;
  }

  return null;
}

/**
 * Map main site term IDs to local subsite term IDs.
 *
 * When ACF loads a taxonomy field value on a subsite,
 * this converts the stored main site term ID to the corresponding
 * local term ID by looking up the term slug.
 *
 * @param mixed $value    The field value (term ID or array of term IDs).
 * @param int   $post_id  The post ID.
 * @param array $field    The ACF field array.
 * @return mixed The mapped value with local term IDs.
 */
function map_synced_term_id( $value, $post_id, $field ) {
  // Only run on subsites and if there's a value.
  if ( ! is_multisite() || get_current_blog_id() === 1 || ! $value ) {
    return $value;
  }

  $taxonomy = $field['taxonomy'] ?? '';
  if ( ! $taxonomy ) {
    return $value;
  }

  if ( is_array( $value ) ) {
    return array_filter( array_map( function ( $term_id ) use ( $taxonomy ) {
      return get_local_term_id( $term_id, $taxonomy );
    }, $value ) );
  }

  return get_local_term_id( $value, $taxonomy ) ?: $value;
}

/**
 * Find the local term ID that corresponds to a main site term ID.
 *
 * Switches to blog 1 to get the source term's slug, then finds
 * the matching term on the current subsite by slug.
 *
 * @param int    $source_term_id The source site term ID.
 * @param string $taxonomy       The taxonomy name.
 * @return int|null Local term ID or null if not found.
 */
function get_local_term_id( $source_term_id, $taxonomy ) {
  if ( ! $source_term_id ) {
    return null;
  }

  // Get source term slug from blog 1.
  switch_to_blog( 1 );
  $source_term = get_term( $source_term_id, $taxonomy );
  restore_current_blog();

  if ( ! $source_term || is_wp_error( $source_term ) ) {
    return null;
  }

  // Check if local term with same ID has matching slug.
  $local_term = get_term( $source_term_id, $taxonomy );
  if ( $local_term && ! is_wp_error( $local_term ) && $local_term->slug === $source_term->slug ) {
    return (int) $source_term_id;
  }

  // Find local term by slug.
  $local_term = get_term_by( 'slug', $source_term->slug, $taxonomy );
  if ( $local_term ) {
    return (int) $local_term->term_id;
  }

  return null;
}

/**
 * Prevent image IDs from being wiped when saving posts on subsites.
 *
 * Images only exist as attachments on blog 1. When the block editor saves
 * on a subsite, it can't find those attachments locally and blanks out the
 * image fields. This compares the saved post_content with what's in the
 * database and puts back any image IDs that were cleared.
 *
 * Note: this means images can't be removed via the editor on subsites.
 * To remove an image, edit the post on the main site and re-sync.
 *
 * @param array $data    Slashed post data.
 * @param array $postarr Raw post data including the ID.
 * @return array Post data with image IDs preserved.
 */
// function preserve_block_image_ids( $data, $postarr ) {
//   if ( ! is_multisite() || get_current_blog_id() === 1 ) {
//     return $data;
//   }

//   // Only process updates, not new posts.
//   if ( empty( $postarr['ID'] ) ) {
//     return $data;
//   }

//   // Skip during content sync to avoid interfering with sync operations.
//   if ( defined( 'DOING_CONTENT_SYNC' ) && DOING_CONTENT_SYNC ) {
//     return $data;
//   }

//   $existing_post = get_post( $postarr['ID'] );
//   if ( ! $existing_post ) {
//     return $data;
//   }

//   // wp_insert_post_data receives slashed data, unslash for parsing
//   $new_content = wp_unslash( $data['post_content'] );
//   $old_content = $existing_post->post_content;

//   $restored_content = restore_wiped_image_ids( $old_content, $new_content );

//   // If content was changed.
//   if ( $restored_content !== $new_content ) {
//     // Re-slash to match the expected format.
//     $data['post_content'] = wp_slash( $restored_content );
//   }

//   return $data;
// }

// /**
//  * Go through each block, find image fields that were blanked out,
//  * and put the old IDs back if they're valid blog 1 attachments.
//  *
//  * Blocks are matched by their ACF block ID when possible. On the first
//  * editor open after a sync, ACF doesn't recognize the mainsite block IDs
//  * and generates new ones - so the IDs in the DB won't match the editor.
//  * In that case we fall back to matching by block type and position
//  * (e.g. 2nd "acf/image-content" in both). Once saved, the new IDs are
//  * in the DB and will match on future saves.
//  *
//  * @param string $old_content Post content from the database.
//  * @param string $new_content Post content from the editor save.
//  * @return string Content with image IDs restored where needed.
//  */
// function restore_wiped_image_ids( $old_content, $new_content ) {
//   $old_blocks = parse_blocks( $old_content );
//   $new_blocks = parse_blocks( $new_content );

//   // Build a lookup of old blocks by their ACF block ID, so we can
//   // quickly find the old version of a block when comparing.
//   $old_blocks_by_id = [];
//   foreach ( $old_blocks as $block ) {
//     $block_id = $block['attrs']['id'] ?? '';
//     if ( $block_id ) {
//       $old_blocks_by_id[ $block_id ] = $block;
//     }
//   }

//   // Also group old blocks by type (e.g. "acf/image-content") so we can
//   // fall back to matching by position when ACF has regenerated block IDs.
//   $old_blocks_by_name = [];
//   foreach ( $old_blocks as $block ) {
//     $name = $block['blockName'] ?? '';
//     if ( $name ) {
//       $old_blocks_by_name[ $name ][] = $block;
//     }
//   }

//   $name_counters = [];
//   $modified = false;

//   foreach ( $new_blocks as $block_index => $new_block ) {
//     $block_name = $new_block['blockName'] ?? '';
//     if ( empty( $block_name ) ) {
//       continue;
//     }

//     // Find the same block in the old content. Try by block ID first
//     // (handles reordering), fall back to position (handles regenerated IDs after sync).
//     $block_id = $new_block['attrs']['id'] ?? '';
//     $old_block = null;

//     if ( $block_id && isset( $old_blocks_by_id[ $block_id ] ) ) {
//       $old_block = $old_blocks_by_id[ $block_id ];
//     }

//     // No ID match - count how many of this block type we've seen so far
//     // and use that to pick the matching old block by order.
//     // E.g. if this is the 2nd acf/image-content we've looped over,
//     // match it to the 2nd acf/image-content in the old content.
//     if ( ! $old_block && isset( $old_blocks_by_name[ $block_name ] ) ) {
//       // Get how many blocks of this type we have already processed
//       $index = $name_counters[ $block_name ] ?? 0;
//       // Increment counter for next block of this type
//       $name_counters[ $block_name ] = $index + 1;

//       // Match by position: 1st new block -> 1st old block etc...
//       if ( isset( $old_blocks_by_name[ $block_name ][ $index ] ) ) {
//         $old_block = $old_blocks_by_name[ $block_name ][ $index ];
//       }
//     }

//     if ( ! $old_block ) {
//       continue;
//     }

//     // Old block's data array with all the data fields.
//     $old_data = $old_block['attrs']['data'] ?? [];

//     if ( empty( $old_data ) || ! isset( $new_block['attrs']['data'] ) ) {
//       continue;
//     }

//     // Go through the old block's fields looking for image IDs that were blanked out.
//     foreach ( $old_data as $key => $old_value ) {
//       // Skip ACF internal keys like _background_image.
//       if ( str_starts_with( $key, '_' ) ) {
//         continue;
//       }

//       // Only look at numeric values (potential attachment IDs).
//       if ( empty( $old_value ) || ! is_numeric( $old_value ) ) {
//         continue;
//       }

//       // Skip if the value is still set in the new content.
//       $new_value = $new_block['attrs']['data'][ $key ] ?? '';
//       if ( '' !== $new_value && null !== $new_value ) {
//         continue;
//       }

//       // Check that this field is actually an image field. First get the ACF field key.
//       $field_key = $old_data[ "_{$key}" ] ?? $new_block['attrs']['data'][ "_{$key}" ] ?? '';
//       if ( ! $field_key ) {
//         continue;
//       }

//       // Now look up the field definition and verify it's an image type.
//       $field = acf_get_field( $field_key );
//       if ( ! $field || 'image' !== $field['type'] ) {
//         continue;
//       }

//       // Make sure the ID is a real attachment on blog 1 before restoring.
//       switch_to_blog( 1 );
//       $attachment = get_post( (int) $old_value );
//       $is_valid = $attachment && 'attachment' === $attachment->post_type;
//       restore_current_blog();

//       if ( $is_valid ) {
//         $new_blocks[ $block_index ]['attrs']['data'][ $key ] = (int) $old_value;
//         $modified = true;
//       }
//     }
//   }

//   if ( $modified ) {
//     return serialize_blocks( $new_blocks );
//   }

//   return $new_content;
// }

<?php
/**
 * Post and term IDs stored in block attributes.
 *
 * Blocks such as core/block (synced patterns) store the ID of another post in their
 * attributes. Those IDs point to main site posts, so they are mapped to the subsite's
 * copies when a post syncs. Referenced posts that haven't been synced yet are synced first.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

/**
 * Block attributes that hold post or term IDs.
 *
 * @return array Block name => [ attribute name => 'post' or 'term' ].
 */
function get_block_id_attributes() {
  /**
   * Filter the block attributes that hold post or term IDs.
   *
   * The attribute value can be a single ID or an array of IDs.
   *
   * @param array $attributes Block name => [ attribute name => 'post' or 'term' ].
   */
  return apply_filters( 'dude_content_sync_block_id_attributes', [
    'core/block' => [
      'ref' => 'post',
    ],
  ] );
}

/**
 * Run a callback on every ID in the block attributes listed in get_block_id_attributes().
 *
 * Only the block comment delimiters of the listed blocks are rewritten, so the rest of
 * the content stays byte-identical.
 *
 * @param string   $content  Post content.
 * @param callable $callback fn( $type, $id ) returning the new ID, or null to keep it.
 * @return string Content with the IDs the callback changed.
 */
function map_block_ids( $content, $callback ) {
  $id_attributes = get_block_id_attributes();

  if ( empty( $id_attributes ) || ! str_contains( $content, '<!-- wp:' ) ) {
    return $content;
  }

  // The block delimiter pattern of WP_Block_Parser, limited to openers with attributes.
  $pattern = '/<!--\s+wp:(?P<namespace>[a-z][a-z0-9_-]*\/)?(?P<name>[a-z][a-z0-9_-]*)\s+(?P<attrs>{(?:(?:[^}]+|}+(?=})|(?!}\s+\/?-->).)*+)?}\s+)(?P<void>\/)?-->/s';

  return preg_replace_callback( $pattern, function ( $match ) use ( $id_attributes, $callback ) {
    $block_name = ( $match['namespace'] ?: 'core/' ) . $match['name'];

    if ( ! isset( $id_attributes[ $block_name ] ) ) {
      return $match[0];
    }

    $attrs = json_decode( $match['attrs'], true );

    if ( ! is_array( $attrs ) ) {
      return $match[0];
    }

    $changed = false;

    foreach ( $id_attributes[ $block_name ] as $attribute => $type ) {
      if ( empty( $attrs[ $attribute ] ) ) {
        continue;
      }

      $ids = (array) $attrs[ $attribute ];
      $mapped = array_map( function ( $id ) use ( $type, $callback, &$changed ) {
        $new_id = is_numeric( $id ) ? $callback( $type, (int) $id ) : null;

        if ( null === $new_id || (int) $new_id === (int) $id ) {
          return $id;
        }

        $changed = true;
        return (int) $new_id;
      }, $ids );

      $attrs[ $attribute ] = is_array( $attrs[ $attribute ] ) ? $mapped : $mapped[0];
    }

    if ( ! $changed ) {
      return $match[0];
    }

    return '<!-- wp:' . $match['namespace'] . $match['name'] . ' ' . serialize_block_attributes( $attrs ) . ' ' . ( empty( $match['void'] ) ? '' : '/' ) . '-->';
  }, $content );
}

/**
 * Collect the posts and terms the content's blocks reference, on the main site.
 *
 * Referenced posts of syncable post types get their sync data attached, so they can
 * be synced on the subsite before the post that uses them.
 *
 * @param string $content Post content.
 * @return array [ 'posts' => [ source ID => WP_Post ], 'terms' => [ source ID => [ taxonomy, slug ] ] ].
 */
function get_block_references( $content ) {
  // Posts already being collected, so patterns that reference each other don't loop.
  static $collecting = [];

  $references = [
    'posts' => [],
    'terms' => [],
  ];

  map_block_ids( $content, function ( $type, $id ) use ( &$references, &$collecting ) {
    if ( 'term' === $type ) {
      $term = get_term( $id );

      if ( $term && ! is_wp_error( $term ) ) {
        $references['terms'][ $id ] = [
          'taxonomy' => $term->taxonomy,
          'slug'     => $term->slug,
        ];
      }

      return null;
    }

    if ( isset( $references['posts'][ $id ] ) || isset( $collecting[ $id ] ) ) {
      return null;
    }

    $post = get_post( $id );

    if ( ! $post || ! in_array( $post->post_type, get_syncable_post_types(), true ) ) {
      return null;
    }

    $collecting[ $id ] = true;
    attach_sync_data( $post );
    unset( $collecting[ $id ] );

    $references['posts'][ $id ] = $post;

    return null;
  } );

  return $references;
}

/**
 * Map the block IDs in the content to the subsite's copies, on the subsite.
 *
 * A referenced post with no copy yet is synced first. IDs with no match on the
 * subsite are left as they are.
 *
 * @param string $content    Post content.
 * @param array  $references References from get_block_references().
 * @return string Content with subsite IDs.
 */
function remap_block_ids( $content, $references ) {
  if ( empty( $references['posts'] ) && empty( $references['terms'] ) ) {
    return $content;
  }

  return map_block_ids( $content, function ( $type, $id ) use ( $references ) {
    if ( 'term' === $type ) {
      $term_data = $references['terms'][ $id ] ?? null;
      $term = $term_data ? get_term_by( 'slug', $term_data['slug'], $term_data['taxonomy'] ) : null;

      return $term ? $term->term_id : null;
    }

    $source_post = $references['posts'][ $id ] ?? null;

    if ( ! $source_post ) {
      return null;
    }

    $local_id = get_synced_post_id( $id, $source_post->post_type );

    if ( ! $local_id ) {
      sync_single_post( $source_post, $source_post->post_type );
      $local_id = get_synced_post_id( $id, $source_post->post_type );
    }

    return $local_id;
  } );
}

/**
 * The subsite's copy of a main site post.
 *
 * @param int    $source_id Main site post ID.
 * @param string $post_type Post type.
 * @return int|null Subsite post ID or null if the post hasn't been synced.
 */
function get_synced_post_id( $source_id, $post_type ) {
  $posts = get_posts( [
    'post_type'      => $post_type,
    'post_status'    => 'any',
    'meta_key'       => '_sync_source_post_id',
    'meta_value'     => $source_id,
    'posts_per_page' => 1,
    'fields'         => 'ids',
  ] );

  return $posts ? (int) $posts[0] : null;
}

/**
 * Whether a synced copy's block IDs differ from the mapped ones, on the subsite.
 *
 * Posts synced before their block IDs were mapped, or before the referenced posts
 * existed on the subsite, still point to main site posts. They need a sync even when
 * the source hasn't changed.
 *
 * @param WP_Post $source_post Source post with sync data attached.
 * @param WP_Post $existing    Subsite copy.
 * @return bool True if the copy should be synced again.
 */
function has_outdated_block_ids( $source_post, $existing ) {
  $references = $source_post->synced_block_references ?? [];

  if ( empty( $references['posts'] ) && empty( $references['terms'] ) ) {
    return false;
  }

  return filter_synced_content( remap_block_ids( $source_post->post_content, $references ), $source_post ) !== $existing->post_content;
}

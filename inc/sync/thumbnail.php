<?php
/**
 * Thumbnail fallback for synced posts.
 *
 * Uses synced thumbnail URL when no local featured image exists.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

add_filter( 'has_post_thumbnail', __NAMESPACE__ . '\maybe_has_synced_thumbnail', 10, 3 );
add_filter( 'post_thumbnail_html', __NAMESPACE__ . '\maybe_use_synced_thumbnail', 10, 5 );

/**
 * Check if a post has a valid local thumbnail.
 *
 * @param int $post_id Post ID.
 * @return bool Whether the post has a valid local thumbnail.
 */
function has_valid_local_thumbnail( $post_id ) {
  $thumbnail_id = get_post_meta( $post_id, '_thumbnail_id', true );

  if ( ! $thumbnail_id ) {
    return false;
  }

  // Check if the attachment actually exists.
  $attachment = get_post( $thumbnail_id );
  return $attachment && 'attachment' === $attachment->post_type;
}

/**
 * Filter has_post_thumbnail to return true if synced thumbnail exists.
 *
 * @param bool             $has_thumbnail True if the post has a thumbnail.
 * @param int|WP_Post|null $post          Post ID or WP_Post object.
 * @param int|string       $thumbnail_id  Thumbnail ID.
 * @return bool Whether the post has a thumbnail.
 */
function maybe_has_synced_thumbnail( $has_thumbnail, $post, $thumbnail_id ) {
  // Only apply on subsites, not main site.
  if ( ! is_multisite() || get_current_blog_id() === 1 ) {
    return $has_thumbnail;
  }

  // Get post ID with fallback to current post.
  if ( is_object( $post ) ) {
    $post_id = $post->ID;
  } elseif ( $post ) {
    $post_id = $post;
  } else {
    $post_id = get_the_ID();
  }

  if ( ! $post_id ) {
    return $has_thumbnail;
  }

  // Check if there's a valid local thumbnail.
  if ( has_valid_local_thumbnail( $post_id ) ) {
    return true;
  }

  // Check for synced thumbnail URL.
  $synced_url = get_post_meta( $post_id, '_synced_thumbnail_url', true );

  return ! empty( $synced_url );
}

/**
 * Filter post thumbnail HTML to use synced URL as fallback.
 *
 * @param string       $html              The post thumbnail HTML.
 * @param int          $post_id           The post ID.
 * @param int          $post_thumbnail_id The post thumbnail ID.
 * @param string|int[] $size              The post thumbnail size.
 * @param string|array $attr              Query string or array of attributes.
 * @return string The post thumbnail HTML.
 */
function maybe_use_synced_thumbnail( $html, $post_id, $post_thumbnail_id, $size, $attr ) {
  // Only apply on subsites, not main site.
  if ( ! is_multisite() || get_current_blog_id() === 1 ) {
    return $html;
  }

  // If there's a valid local thumbnail, use the WordPress-generated HTML.
  if ( has_valid_local_thumbnail( $post_id ) ) {
    return $html;
  }

  // Check for synced thumbnail URL.
  $synced_url = get_post_meta( $post_id, '_synced_thumbnail_url', true );
  if ( ! $synced_url ) {
    return $html;
  }

  // Build the img tag.
  $attr = wp_parse_args( $attr, [ 'class' => '' ] );
  $attr['class'] .= ' synced-thumbnail wp-post-image';

  return sprintf(
    '<img src="%s" class="%s" alt="%s" loading="lazy" />',
    esc_url( $synced_url ),
    esc_attr( trim( $attr['class'] ) ),
    esc_attr( get_the_title( $post_id ) )
  );
}

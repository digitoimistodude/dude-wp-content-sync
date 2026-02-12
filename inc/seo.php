<?php
/**
 * Hreflang tags for synced posts.
 *
 * Outputs hreflang link tags so Google treats main site and subsite
 * posts as regional variants rather than duplicate content.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

add_action( 'wp_head', __NAMESPACE__ . '\output_hreflang_tags' );

/**
 * Output hreflang tags for synced singular posts.
 */
function output_hreflang_tags() {
  if ( ! is_singular() ) {
    return;
  }

  $target_blog_id = apply_filters( 'dude_content_sync_target_blog', 'production' === getenv( 'WP_ENV' ) ? 3 : 2 );

  if ( 1 === get_current_blog_id() ) {
    output_mainsite_hreflang( $target_blog_id );
  } else {
    output_subsite_hreflang();
  }
}

/**
 * On the main site, find the synced subsite post and output hreflang tags.
 *
 * @param int $target_blog_id The subsite blog ID.
 */
function output_mainsite_hreflang( $target_blog_id ) {
  $post_id   = get_the_ID();
  $post_type = get_post_type();
  $main_url  = get_permalink();

  switch_to_blog( $target_blog_id );

  $local = get_posts( [
    'post_type'   => $post_type,
    'post_status' => 'publish',
    'meta_key'    => '_sync_source_post_id',
    'meta_value'  => $post_id,
    'fields'      => 'ids',
    'numberposts' => 1,
  ] );

  $subsite_url = $local ? get_permalink( reset( $local ) ) : null;

  restore_current_blog();

  if ( ! $subsite_url ) {
    return;
  }

  echo_hreflang_tags( $main_url, $subsite_url );
}

/**
 * On a subsite, look up the source post on the main site and output hreflang tags.
 */
function output_subsite_hreflang() {
  $source_id = get_post_meta( get_the_ID(), '_sync_source_post_id', true );

  if ( ! $source_id ) {
    return;
  }

  $subsite_url = get_permalink();

  switch_to_blog( 1 );
  $main_url = get_permalink( (int) $source_id );
  restore_current_blog();

  if ( ! $main_url ) {
    return;
  }

  echo_hreflang_tags( $main_url, $subsite_url );
}

/**
 * Echo the hreflang link tags.
 *
 * Three tags are output on every synced page (both sites output the same set):
 *
 * - x-default → Main site. Default fallback for all unmatched regions.
 *   The main site is the primary audience and safest landing page
 *   for anyone who isn't specifically a US visitor.
 * - en       → Main site. Generic English version. Google matches
 *   English-speaking searchers outside the US here.
 * - en-us    → US subsite. Explicit match for US searchers only.
 *
 * @param string $main_url    Main site URL (x-default + en).
 * @param string $subsite_url Subsite URL (en-us).
 */
function echo_hreflang_tags( $main_url, $subsite_url ) {
  echo '<link rel="alternate" hreflang="x-default" href="' . esc_url( $main_url ) . '" />' . "\n";
  echo '<link rel="alternate" hreflang="en" href="' . esc_url( $main_url ) . '" />' . "\n";
  echo '<link rel="alternate" hreflang="en-us" href="' . esc_url( $subsite_url ) . '" />' . "\n";
}

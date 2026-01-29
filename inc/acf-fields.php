<?php
/**
 * ACF field registration for content sync.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

add_action( 'init', __NAMESPACE__ . '\register_content_sync_field', 20 );

/**
 * Register Content Sync exclusion field for all public post types.
 */
function register_content_sync_field() {
  if ( ! function_exists( 'acf_add_local_field_group' ) ) {
    return;
  }

  // Only show on subsites, not main site.
  if ( ! is_multisite() || 1 === get_current_blog_id() ) {
    return;
  }

  // Build location rules for all public post types.
  $post_types = get_post_types( [ 'public' => true ], 'names' );
  $post_types = array_diff( $post_types, [ 'attachment' ] );

  $location = [];
  foreach ( $post_types as $post_type ) {
    $location[] = [
      [ 'param' => 'post_type', 'operator' => '==', 'value' => $post_type ],
    ];
  }

  acf_add_local_field_group( [
    'key'      => 'group_content_sync_settings',
    'title'    => 'Content Sync',
    'fields'   => [
      [
        'key'           => 'field_exclude_from_sync',
        'label'         => 'Exclude from Sync',
        'name'          => 'exclude_from_sync',
        'type'          => 'true_false',
        'instructions'  => 'Enable to prevent this post from being overwritten by sync.',
        'default_value' => 0,
        'ui'            => 1,
      ],
    ],
    'location' => $location,
    'position' => 'side',
  ] );
}

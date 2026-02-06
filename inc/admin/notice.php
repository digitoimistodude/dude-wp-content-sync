<?php
/**
 * Add admin notice to each post type admin page notifying about sync.
 *
 * @package dude-wp-content-sync
 */

namespace Dude_WP_Content_Sync;

add_action( 'admin_notices', __NAMESPACE__ . '\add_admin_notice_to_post_type' );
function add_admin_notice_to_post_type() {
  // Only add notice on multisite.
  if ( get_current_blog_id() === 1 ) {
    return;
  }

  $screen = get_current_screen();
  if ( ! $screen ) {
    return;
  }

  // Return if we are not on post list screen
  if ( 'edit' !== $screen->base ) {
    return;
  }

  // Check if this post type is syncable.
  $syncable = get_syncable_post_types();
  if ( ! in_array( $screen->post_type, $syncable, true ) ) {
    return;
  }

  ?>

  <div class="notice notice-warning">
    <p>
      <?php esc_html_e( 'This content is synced from the main site. Editing a post on the sub site will automatically exclude it from future syncs. To restore syncing, delete the post on the sub site and resave it on the main site.', 'dude-wp-content-sync' ); ?>
    </p>
  </div>

  <?php
}

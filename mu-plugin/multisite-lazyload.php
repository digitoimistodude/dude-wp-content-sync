<?php
/**
 * Multisite-aware override of native_lazyload_tag from air-helper.
 * Falls back to blog 1 images when attachment doesn't exist locally.
 */

if ( ! function_exists( 'native_lazyload_tag' ) ) {
  function native_lazyload_tag( $image_id = 0, $args = [] ) {

    // On subsites, check if image exists locally
    if ( is_multisite() && get_current_blog_id() !== 1 && $image_id ) {
      $local_attachment = get_post( $image_id );

      // Attachment only exists on blog 1, render the img tag from that context
      // so URLs, srcset and dimensions are resolved correctly.
      if ( ! $local_attachment || 'attachment' !== $local_attachment->post_type ) {
        switch_to_blog( 1 );
        $html = get_native_lazyload_tag( $image_id, $args );

        // wp-smartcrop can't find the attachment in the subsite's postmeta, so its
        // filters never add the focal point attributes. Inject them manually while
        // switched to blog 1 so wp-smartcrop's JS applies the same pixel-based
        // object-position as on the main site.
        if ( get_post_meta( $image_id, '_wpsmartcrop_enabled', true ) ) {
          $focus = get_post_meta( $image_id, '_wpsmartcrop_image_focus', true );
          if ( ! empty( $focus ) && isset( $focus['left'] ) && isset( $focus['top'] ) ) {
            $focus_json = wp_json_encode( [ $focus['left'], $focus['top'] ] );

            // Append to an existing class attribute or add a new one.
            if ( strpos( $html, 'class="' ) !== false ) {
              $html = str_replace( 'class="', 'class="wpsmartcrop-image ', $html );
            } else {
              $html = str_replace( '<img ', '<img class="wpsmartcrop-image" ', $html );
            }

            // Insert the data attribute before the closing tag.
            $pos  = strrpos( $html, '/>' );
            $html = substr_replace( $html, ' data-smartcrop-focus="' . esc_attr( $focus_json ) . '" />', $pos, 2 );
          }
        }

        restore_current_blog();
        echo $html; // phpcs:ignore
        return;
      }
    }

    // Fall back to air-helper's function
    echo get_native_lazyload_tag( $image_id, $args ); // phpcs:ignore
  }
}

/**
 * Filter wp_get_attachment_image to fallback to blog 1 for missing attachments.
 */
add_filter( 'wp_get_attachment_image', function ( $html, $attachment_id, $size, $icon, $attr ) {
  if ( ! is_multisite() || get_current_blog_id() === 1 ) {
    return $html;
  }

  if ( ! empty( $html ) ) {
    return $html;
  }

  // Render from blog 1 context for full srcset, dimensions, etc.
  switch_to_blog( 1 );
  $html = wp_get_attachment_image( $attachment_id, $size, $icon, $attr );
  restore_current_blog();

  return $html;
}, 10, 5 );

/**
 * Fallback to blog 1 for REST API media requests.
 *
 * When ACF block fields reference images from the main site, the editor
 * requests /wp/v2/media/{id} to show the preview. Since attachments don't
 * exist on subsites, this returns a 404 - causing ACF to treat the field
 * as empty and wipe the image ID on save.
 *
 * This filter intercepts those 404s and serves the attachment data from
 * blog 1, so the editor preview works and image IDs are preserved.
 */
add_filter( 'rest_post_dispatch', function ( $response, $server, $request ) {
  // Only editors need the fallback, keep unpublished image data from logged-out visitors.
  if ( ! current_user_can( 'edit_posts' ) ) {
    return $response;
  }

  if ( ! is_multisite() || get_current_blog_id() === 1 ) {
    return $response;
  }

  // Only intercept 404s on single media requests.
  if ( $response->get_status() !== 404 ) {
    return $response;
  }

  $route = $request->get_route();

  // // Only match single media requests like /wp/v2/media/52720, captures the ID.
  if ( ! preg_match( '#^/wp/v2/media/(\d+)$#', $route, $matches ) ) {
    return $response;
  }

  // // Image attachment ID.
  $attachment_id = (int) $matches[1];

  // // Build response from main site data.
  switch_to_blog( 1 );
  $attachment = get_post( $attachment_id );

  // // Bail if no attachment or wrong post type.
  if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
    restore_current_blog();
    return $response;
  }

  $metadata   = wp_get_attachment_metadata( $attachment_id );
  $source_url = wp_get_attachment_url( $attachment_id );
  $alt_text   = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );

  $data = [
    'id'            => $attachment_id,
    'source_url'    => $source_url,
    'alt_text'      => $alt_text ?: '',
    'media_details' => $metadata ?: [],
    'title'         => [ 'rendered' => $attachment->post_title ],
    'caption'       => [ 'rendered' => $attachment->post_excerpt ],
    'mime_type'     => $attachment->post_mime_type,
  ];

  // Build full source_url for each registered size. dirname() returns '.' when
  // the file has no subdirectory (e.g. not in a year/month folder), so we skip
  // it in that case to avoid a './' in the URL.
  if ( ! empty( $metadata['sizes'] ) ) {
    $upload_dir = wp_get_upload_dir();
    $dir = dirname( $metadata['file'] );
    $base_url = trailingslashit( $upload_dir['baseurl'] ) . ( $dir !== '.' ? trailingslashit( $dir ) : '' );
    foreach ( $metadata['sizes'] as $size_name => $size_data ) {
      $data['media_details']['sizes'][ $size_name ]['source_url'] = $base_url . $size_data['file'];
    }
  }

  restore_current_blog();

  return new \WP_REST_Response( $data, 200 );
}, 10, 3 );

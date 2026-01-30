# Dude WP Content Sync

Syncs content from the main site to subsites in a WordPress multisite network.

## Requirements

- WordPress Multisite
- PHP 7.4+

## Features

- Automatic sync when posts are saved on main site
- Manual batch sync via URL endpoints
- Syncs post content, meta, taxonomies, and featured images
- Content hash comparison to skip unchanged posts
- Exclusion mechanism for posts on subsites
- Admin column showing sync status

## Synced data

- Title, content, excerpt
- Post status, slug, dates
- Comment and ping status
- All post meta (ACF fields, custom fields)
- Taxonomies (categories, tags, custom taxonomies)
- Featured image URL (stored as `_synced_thumbnail_url`)

## Usage

### Automatic sync

Posts saved on the main site automatically sync to blog 2. The sync respects:

- Posts excluded via "Exclude from Sync" ACF field on subsite
- Posts excluded via `_excluded_on_multisite` meta on main site

### Manual sync endpoints

Requires `manage_options` capability. Run from the main site.

```
# List syncable post types
?content-sync=list

# View posts of a type
?content-sync=post

# Sync all posts of a type to blog 2
?content-sync=post&sync=1

# Sync to a specific blog
?content-sync=post&sync=1&blog_id=3
```

## Thumbnail handling

Featured images are not copied to subsites. Instead, the main site image URL is stored in `_synced_thumbnail_url` meta.

The plugin filters `has_post_thumbnail()` and `the_post_thumbnail()` on subsites to automatically use the synced URL when no local attachment exists. Themes using standard WordPress thumbnail functions will work without modification.

## Filters

### `dude_content_sync_post_types`

Customize which post types are syncable.

```php
add_filter( 'dude_content_sync_post_types', function( $post_types ) {
  // Remove a post type
  unset( $post_types['product'] );
  return $post_types;
} );
```

## Excluding posts from sync

On subsites, an "Exclude from Sync" ACF field appears on all syncable post types. When enabled, the post will not be overwritten by future syncs.

The exclusion status syncs back to the main site via `_excluded_on_multisite` meta.

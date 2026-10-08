# Dude WP Content Sync

Syncs content from the main site to subsites in a WordPress multisite network.

[More comprehensive documentation on GitBook](https://app.gitbook.com/o/PedExJWZmbCiZe4gDwKC/s/VVikkYgIZ9miBzwYDCYh/~/edit/~/changes/1517/how-tos/install-and-setup-dude-wp-content-sync-plugin)

## Requirements

- WordPress Multisite
- PHP 7.4+

## Features

- Automatic sync when posts are saved on main site
- Manual batch sync via WP-CLI
- Syncs post content, meta, taxonomies, and featured images
- Page hierarchy (parent-child) preserved for hierarchical post types
- ACF post_object, relationship, and taxonomy fields mapped to local IDs on subsites
- Patterns (synced and unsynced) synced, and post and term IDs in block attributes mapped to the subsite's copies
- Rank Math primary term IDs remapped to target site terms
- Content hash comparison to skip unchanged posts
- Locally edited posts on subsites are automatically excluded from future syncs
- Re-baseline hashes via WP-CLI after hash algorithm changes
- Hreflang tags for synced posts (x-default, en, en-us) to prevent duplicate content issues
- Admin column showing sync status

## Synced data

- Title, content, excerpt
- Post status, slug, dates
- Post parent (page hierarchy)
- Comment and ping status
- All post meta (ACF fields, custom fields)
- Taxonomies (categories, tags, custom taxonomies)
- Post and term IDs in block attributes (synced pattern references and blocks registered with `dude_content_sync_block_id_attributes`), mapped to the subsite's copies
- Featured image ID (displayed via mu-plugin fallback)

## Usage

### Automatic sync

Posts saved on the main site automatically sync to blog 2. The sync respects:

- Posts locally modified on the subsite (detected via content hash comparison)

### Manual sync via WP-CLI

WP-CLI avoids HTTP timeout issues when syncing large amounts of content.

```bash
# List syncable post types with post counts
wp content-sync list-types

# Sync all post types to blog 2 (default)
wp content-sync run

# Sync a specific post type
wp content-sync run --post_type=page

# Sync to a specific blog
wp content-sync run --blog_id=3
wp content-sync run --post_type=post --blog_id=3

# Re-baseline hashes after hash algorithm changes
# Skips genuinely modified posts to preserve sync protection
wp content-sync rehash
wp content-sync rehash --blog_id=3

# Bulk-restore image IDs wiped from block data on subsites
wp content-sync fix-images --dry-run
wp content-sync fix-images
wp content-sync fix-images --blog_id=3
```

## Image handling

Images (featured images, ACF image fields) are not copied to subsites. Instead, attachment IDs are synced as-is.

A companion mu-plugin handles image fallback to the main site:
- Overrides `native_lazyload_tag()` for theme image functions
- Filters `wp_get_attachment_image` for core WordPress image functions

Both automatically fetch images from the main site when the attachment doesn't exist locally on the subsite.

### Block image preservation

When editing a post on a subsite, the block editor can't find blog 1 attachments locally and blanks out image fields on save. The plugin intercepts saves and restores any image IDs that were wiped, so the mu-plugin fallback continues to work.

Note: this means images cannot be removed via the editor on subsites. To remove an image, edit the post on the main site and re-sync.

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

### `dude_content_sync_block_id_attributes`

Blocks whose attributes store post or term IDs, such as `core/block` (a synced pattern) with `ref`. When a post syncs, these IDs are mapped to the subsite's copies of the posts and terms. A referenced post that hasn't been synced yet is synced first. Copies synced before their IDs could be mapped are updated on the next sync, even when the source hasn't changed.

The value can be a single ID or an array of IDs. Terms are matched by slug.

```php
add_filter( 'dude_content_sync_block_id_attributes', function( $attributes ) {
  $attributes['acme/featured-post'] = [ 'postId' => 'post' ];
  $attributes['acme/post-list'] = [
    'postIds'  => 'post',
    'category' => 'term',
  ];
  return $attributes;
} );
```

## Excluding posts from sync

Editing a synced post on a subsite automatically excludes it from future syncs. The plugin detects local modifications via content hash comparison and skips those posts during sync.

To restore syncing for a single post, delete it on the subsite and resave (or batch sync) from the main site. The post gets created fresh with new matching hashes.

If all posts show as modified after a hash algorithm change, run `wp content-sync rehash` to re-baseline. This recalculates hashes for all posts while skipping genuinely modified posts (identified by `_modified_on_multisite` on the source).

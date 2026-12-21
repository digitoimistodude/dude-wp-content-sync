# Dude WP Content Sync

One-way content sync from the main site (blog 1) to a subsite in a WordPress multisite network.

## Requirements

- WordPress Multisite, 5.9 or newer
- PHP 7.4+
- [Advanced Custom Fields](https://www.advancedcustomfields.com/), if the content uses ACF fields or blocks
- The companion mu-plugin in `mu-plugin/`, which shows main site images on subsites
- [air-helper](https://github.com/digitoimistodude/air-helper), only if the theme uses its `native_lazyload_tag()` function

## Installation

1. Clone the plugin into your plugins directory:

   ```bash
   cd /path/to/wordpress/content/plugins/
   git clone https://github.com/digitoimistodude/dude-wp-content-sync.git
   ```

2. Network activate it. The main site runs the sync, and the subsites need the plugin for ACF field mapping, image preservation and hreflang tags:

   ```bash
   wp plugin activate dude-wp-content-sync --network
   ```

3. Copy the companion mu-plugin to your mu-plugins directory. WordPress doesn't load it from the plugin's own folder:

   ```bash
   cp dude-wp-content-sync/mu-plugin/multisite-lazyload.php ../mu-plugins/
   ```

4. If your target subsite isn't blog 2, set it with the [`dude_content_sync_target_blog`](#dude_content_sync_target_blog) filter.

5. Check the site-specific parts in [Adapting to your site](#adapting-to-your-site).

6. Run the first sync from the main site:

   ```bash
   wp content-sync list-types
   wp content-sync run
   ```

**Back up the subsite first.** If it already has its own post with the same slug and post type as a main site post, the first sync overwrites it.

## Updates

WordPress shows new versions on the Plugins page and installs them like any other plugin update. The updates come from this repository's releases, through Dude's update server.

An update doesn't touch the companion mu-plugin. When `mu-plugin/multisite-lazyload.php` changes, copy it to your mu-plugins directory again.

If you maintain your own fork, remove the `PucFactory::buildUpdateChecker()` call from `dude-wp-content-sync.php` or point it to your own update server. Otherwise an update replaces your changes with this version.

## Adapting to your site

Some values are set in the code for the site the plugin was built for:

| What | Where | Value |
|---|---|---|
| Main site | Throughout the plugin | Always blog 1 |
| Hreflang languages | `echo_hreflang_tags()` in `inc/seo.php` | `x-default` and `en` for the main site, `en-us` for the subsite |
| Hreflang subsite | `output_hreflang_tags()` in `inc/seo.php` | Blog 3 when `WP_ENV` is `production`, otherwise blog 2, unless filtered |

Links in synced content keep pointing to the main site. To point them to the subsite, use the [`dude_content_sync_post_content`](#dude_content_sync_post_content) filter.

## How it works

1. A post is saved on the main site, or a batch sync is run with WP-CLI.
2. The plugin collects the post's data, meta, terms and block references.
3. It switches to the subsite and looks for an existing copy, first by slug and then by the stored source post ID.
4. It compares content hashes and skips the post if nothing has changed or if the copy has been edited on the subsite.
5. Otherwise it creates or updates the copy and stores new hashes.

Deleting a post on the main site doesn't delete its copy on the subsite.

## Synced data

- Title, content, excerpt, author
- Post status, slug, dates
- Post parent (page hierarchy)
- Comment and ping status
- Post meta (ACF fields, custom fields), except internal keys such as `_edit_lock`
- Taxonomies (categories, tags, custom taxonomies)
- Post and term IDs in block attributes, mapped to the subsite's copies
- Featured image ID

All public post types except attachments and Rank Math locations are synced, plus patterns (`wp_block`, synced and unsynced).

### Taxonomies

Terms are matched by slug. Missing terms are created on the subsite. If a post has no terms in a taxonomy on the main site, they are removed from the copy too. Rank Math primary terms are mapped to the subsite's term IDs.

### Page hierarchy

Batch sync handles top-level pages before their children. If a child is synced before its parent, it is linked to the parent once the parent is synced.

### ACF fields

`post_object`, `relationship` and `taxonomy` fields keep the main site's IDs in the database. On subsites they are mapped to local IDs when ACF loads the value, so the referenced posts must be synced too.

## Usage

### Automatic sync

Saving a post on the main site syncs it to the target blog, blog 2 by default. This applies to every post status, so drafts are synced as drafts. Autosaves and revisions are ignored.

### Manual sync via WP-CLI

Batch sync only includes published posts. Run the commands on the main site.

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

The commands don't use the `dude_content_sync_target_blog` filter. Pass `--blog_id` if your target isn't blog 2.

## Editing posts on a subsite

Editing a synced post on a subsite automatically excludes it from future syncs. The plugin notices that the content hash no longer matches and leaves the post alone.

- A "Modified status" column in the post lists shows "Modified" for these posts, on both the main site and the subsite.
- The subsite's post lists show a notice explaining this to editors.
- Only the modified status is sent back to the main site, never the content.

To restore syncing for a single post, delete it on the subsite and resave it on the main site. A fresh copy is created.

If all posts show as modified after a hash algorithm change, run `wp content-sync rehash`. It recalculates the hashes but skips posts flagged as modified on the main site (`_modified_on_multisite`).

## Image handling

Images (featured images, ACF image fields) are not copied to subsites. Attachment IDs are synced as-is, so the media library stays in one place.

The companion mu-plugin, `mu-plugin/multisite-lazyload.php`, fetches images from blog 1 when the attachment doesn't exist on the subsite. Without it, synced images don't show on subsites. It:

- Overrides `native_lazyload_tag()` from air-helper, including WP SmartCrop focal points
- Filters `wp_get_attachment_image` for core WordPress image functions
- Filters `rest_post_dispatch`, so the block editor can preview images and ACF doesn't treat them as missing

When you update the plugin, copy the file to your mu-plugins directory again if it has changed.

### Block image preservation

When editing a post on a subsite, the block editor can't find blog 1 attachments locally and blanks out ACF image fields on save. The plugin intercepts saves and restores the wiped image IDs. This covers top-level blocks, not blocks nested inside other blocks.

This also means those images can't be removed in the editor on subsites. To remove an image, edit the post on the main site and sync again.

## Hreflang tags

Synced posts get `x-default`, `en` and `en-us` hreflang tags on both sites, so search engines treat the pages as regional versions and not as duplicates.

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

### `dude_content_sync_target_blog`

Change the target blog for automatic sync and hreflang tags. The post is only passed during automatic sync, so give `$post` a default value.

```php
add_filter( 'dude_content_sync_target_blog', function( $blog_id, $post = null ) {
  return 3;
}, 10, 2 );
```

### `dude_content_sync_post_content`

Change the post content before it's saved to the subsite, for example to point links to the subsite. The callback must return the same result every time for the same content.

```php
add_filter( 'dude_content_sync_post_content', function( $content ) {
  return str_replace( 'https://example.com/blog/', 'https://example.com/global/blog/', $content );
} );
```

Add the filter in code that is loaded on the main site, also when you run WP-CLI. If it's in the theme, `wp --skip-themes` skips it.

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

## Meta keys

| Meta key | Stored on | Purpose |
|---|---|---|
| `_content_sync_hash` | Subsite | Hash of the copy after the last sync, used to detect local edits |
| `_content_sync_source_hash` | Subsite | Hash of the main site post at the last sync, used to detect changes |
| `_sync_source_post_id` | Subsite | ID of the post on the main site |
| `_sync_source_parent_id` | Subsite | ID of the parent post on the main site |
| `_synced_to_multisite` | Main site | The post has been synced |
| `_modified_on_multisite` | Main site | The copy has been edited on the subsite |

## Troubleshooting

### A post doesn't sync

- Check that its post type is listed by `wp content-sync list-types`.
- Check whether the copy is marked as "Modified" on the subsite. Edited copies are skipped.
- Check that the target blog exists.

### Terms are missing on the subsite

Check that the taxonomy is registered on the subsite too. Taxonomies that don't exist there are skipped.

### Images don't show on the subsite

- Check that the companion mu-plugin is installed and the main site's uploads are publicly accessible.
- If image IDs have been wiped from blocks, run `wp content-sync fix-images --dry-run`, then `wp content-sync fix-images`.

### An ACF field shows the wrong content

Check that the referenced post has been synced, or that the term exists on the subsite with the same slug.

### Posts show as modified without being edited

Another plugin may be changing post meta on save. Meta from Relevanssi, Rank Math, Yoast and AIOSEO is already left out of the hash, except Rank Math primary terms.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

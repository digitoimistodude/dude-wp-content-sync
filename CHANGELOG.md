# Changelog

### 1.6.2: 2026-12-21
* Add updates through Plugin Update Checker, Ref: DEV-3438

### 1.6.1: 2026-12-21
* Restrict media REST fallback to editors, Ref: UP-1019
* Add release workflow, Ref: DEV-3436

### 1.6.0: 2026-12-15
* Add dude_content_sync_post_content filter, Ref: UP-1017
* Remove hardcoded link rewriting, Ref: UP-1017

### 1.5.1: 2026-12-15
* Add GPL-3.0 license file, Ref: UP-1017
* Replace GitBook link with full docs in README, Ref: UP-1017
* Add companion mu-plugin for image fallback, Ref: UP-1017

## [1.5.0] - 2026-10-08
### Added
- Patterns (`wp_block`, synced and unsynced) are synced to subsites
- Post and term IDs in block attributes are mapped to the subsite's copies on sync, starting with `core/block` (synced pattern references). Referenced posts that haven't been synced yet are synced first
- `dude_content_sync_block_id_attributes` filter for blocks whose attributes store post or term IDs

### Fixed
- Copies whose block IDs still point to main site posts are synced again even when the source hasn't changed, so posts synced before the mapping existed get fixed on the next sync

## [1.4.2] - 2026-03-17
### Fixed
- `rewrite_mainsite_links` now uses `\b` word boundary instead of literal `/` in the negative lookahead, preventing double-rewrite of URLs like `example.com/global` (without trailing slash)
- `rewrite_mainsite_links` now excludes `example.com/media/` paths from rewriting, as media files are served from the root regardless of subsite
- `rewrite_mainsite_links` now uses a negative lookbehind `(?<![a-z])` to prevent rewriting subdomain URLs like `signup.example.com/` or `go.example.com/`

## [1.4.1] - 2026-03-03
### Added
- `rewrite_mainsite_links` function to rewrite post content URLs to use multisite path instead of mainsite path.

## [1.4.0] - 2026-02-17

### Added
- `wp content-sync fix-images` WP-CLI command to bulk-restore image IDs wiped from block data on subsites
  - Compares subsite blocks with blog 1 source and fills in blanked image fields
  - Supports `--dry-run` and `--blog_id` options

### Fixed
- ACF block image IDs no longer get wiped when saving posts on subsites
  - The block editor blanks out image fields it can't resolve locally - this intercepts the save and restores the original IDs
  - Note: images cannot be removed via the editor on subsites - edit on the main site and re-sync instead

## [1.3.0] - 2026-02-12

### Added
- Hreflang tags (`x-default`, `en`, `en-us`) for synced posts to signal regional variants to Google
- Outputs on both main site and subsite singular pages when a sync relationship exists

## [1.2.0] - 2026-02-09

### Added
- Rank Math primary term ID remapping to target site terms during sync
- `rank_math_primary_*` meta keys included in content hash (primary term changes trigger re-sync)
- `wp content-sync rehash` WP-CLI command to re-baseline hashes after hash algorithm changes
  - Skips genuinely modified posts (identified by `_modified_on_multisite`) to preserve sync protection

### Fixed
- Children re-link to parent when parent page is deleted on subsite and re-synced from main site
- `_sync_source_parent_id` now stored persistently on child posts (was temporary orphan-only marker)

## [1.1.0] - 2026-02-06

### Added
- WP-CLI progress output shows each post as it syncs

### Changed
- Refactored sync code into smaller modules (hash.php, single-post.php)
- Improved hierarchical post sorting to properly sync parents before children
- Optimized ACF term ID mapping to use single blog switch instead of two
- Updated admin notice text for clarity

### Fixed
- Post author is now synced to subsites
- Parent term lookup no longer crashes if parent term was deleted
- Hierarchical post sorting now correctly orders by parent-child relationship, not by ID
- Block rendering errors during WP-CLI sync (Rank Math and other plugins calling `the_content`)

### Removed
- URL-based sync endpoints (`?content-sync=...`) replaced by WP-CLI commands

## [1.0.0] - 2026-02-05

### Added
- WP-CLI command `wp content-sync` for batch syncing without timeout issues
- ACF post_object and relationship field ID mapping on subsites
- ACF taxonomy field term ID mapping on subsites (slug-based lookup)
- Runtime translation of main site post IDs to local subsite IDs
- Works with ACF blocks and classic ACF fields

### Changed
- Clarify admin notice text for synced posts on subsites
- Exclude `rank_math_locations` post type from sync

### Fixed
- Sync-back now uses `_sync_source_post_id` instead of slug lookup (fixes nested pages and slug mismatches)

## [0.6.0] - 2026-02-04

### Added
- Page hierarchy syncing: parent-child relationships now maintained across sites
- `_sync_source_post_id` meta field for permanent source-to-target post ID mapping
- Hierarchical post sorting (parents synced before children) for hierarchical post types
- Parent ID mapping system to resolve source parent IDs to target parent IDs
- Orphaned children resolution: children synced before parents are linked automatically
- `_sync_source_parent_id` temporary marker for posts waiting for parent to be synced
- Fallback post lookup by `_sync_source_post_id` (handles slug changes and nested pages)
- `post_parent` field now included in sync data and content hash

## [0.5.0] - 2026-02-03

### Added
- `get_post_content_hash()` helper function for cleaner hash retrieval
- `attach_sync_data()` helper to reduce code duplication
- Dual-hash system: stores both source and target hashes for accurate modification detection
- `_content_sync_source_hash` meta to track main site content state

### Changed
- Moved `is_post_locally_modified()` from columns.php to posts.php (core sync logic)
- Admin column now shows "Modified" status instead of sync status
- Improved hash exclusions: added prefixes for Relevanssi, Rank Math, Yoast, AIOSEOP meta

### Fixed
- ACF block content with JSON unicode escapes (e.g. `\u003c`) no longer gets corrupted during sync
- Clear `_modified_on_multisite` flag after successful sync to main site

## [0.4.0] - 2026-01-30

### Added
- "Not synced" filter link in admin post lists
- `_synced_to_multisite` meta on main site to track synced posts
- Sync status column now shows "Synced", "Not synced", or "Excluded"
- `dude_content_sync_target_blog` filter to customize auto-sync target blog

### Changed
- Simplified image handling: removed thumbnail.php and URL-based fallback
- Featured image IDs now sync directly (was storing URLs)
- Image display handled by companion mu-plugin that fetches from main site
- Sync status column now checks actual sync state instead of assuming synced
- Auto-sync marks source posts as synced on main site

### Fixed
- Unchecking all taxonomy terms now syncs correctly (clears terms on target)
- Removing featured image now syncs correctly (clears thumbnail on target)

### Removed
- `_synced_thumbnail_url` meta field (no longer used)
- `has_post_thumbnail` and `post_thumbnail_html` filters (handled by mu-plugin)
- `inc/sync/thumbnail.php` (functionality moved to mu-plugin)

## [0.3.0] - 2026-01-30
- Admin notice on multisite on post type list screens

## [0.2.0] - 2026-01-29

### Added
- Automatic sync on post save via `wp_after_insert_post` hook
- `DOING_CONTENT_SYNC` constant to prevent recursive sync loops
- Post meta syncing for ACF fields and custom fields
- Meta-aware change detection so meta-only changes trigger sync
- ACF field for sync exclusion on subsites
- Taxonomy sync for categories, tags, and custom taxonomies
- Hierarchical taxonomy and parent term handling
- Thumbnail URL fallback via `_synced_thumbnail_url` meta
- Filters for `has_post_thumbnail` and `post_thumbnail_html` to display synced thumbnails

### Changed
- Refactored sync functions to pass meta via `$post->synced_meta` property

### Fixed
- Auto-sync hook no longer interferes with batch sync operations

## [0.1.0] - 2026-01-28

### Added
- Initial release
- Manual sync via URL endpoints (`?content-sync=post&sync=1`)
- Batch sync for all posts of a specific post type
- Support for all public post types (excluding attachments)
- Content hash comparison to skip unchanged posts
- Admin column showing sync status on post list tables
- Filter links to view synced/not synced posts in admin
- Exclusion mechanism: posts can be excluded from sync via ACF field on subsite
- Exclusion status syncs back to main site automatically
- `dude_content_sync_post_types` filter to customize syncable post types
- Relevanssi compatibility: disables indexing during sync to prevent block rendering errors

### Synced post data
- Title, content, excerpt
- Post status, slug, dates
- Comment and ping status
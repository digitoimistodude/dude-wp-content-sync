# Changelog

## [0.2.0] - 2026-01-29

### Added
- **Automatic sync on post save**: Posts saved on the main site now automatically sync to blog 2
  - Uses `wp_after_insert_post` hook to catch all post and meta changes
  - Includes `DOING_CONTENT_SYNC` constant to prevent recursive sync loops
- **Post meta syncing**: All post meta (ACF fields, custom fields) now syncs alongside post content
  - Meta is fetched before blog switch to ensure correct data
  - Excludes internal WordPress meta keys (`_edit_lock`, `_edit_last`, etc.)
- **Meta-aware change detection**: Content hash now includes meta data
  - Meta-only changes now trigger sync (previously only post content changes did)
- **ACF field for sync exclusion**: Added "Exclude from Sync" toggle
  - Registered via PHP for all public post types
  - Only appears on subsites (blog 2+), not main site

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
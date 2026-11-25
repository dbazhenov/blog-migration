=== Percona Blog Sync ===
Contributors: percona
Requires at least: 6.4
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later

Imports new posts from the percona/blog Hugo feed. Leaves the existing WordPress archive alone.

== Description ==

The plugin reads one JSON document produced by Hugo. It creates and updates posts that carry the `_percona_blog_id` meta field. A WordPress post without that field is never opened. On an imported post, Block updates from git keeps later edits made in WordPress. Until that box is checked, the git feed may replace the post.

Install the folder `percona-blog-sync` into `wp-content/plugins` and activate it. Then open Tools, Percona Blog Sync.

The behavior to implement is specified in `README.md` in the parent of this folder. That document is the handoff for the WordPress plugin. This directory is the reference implementation.

Stage mode is the default: new posts arrive as drafts. Live mode publishes posts whose git date is already in the past, and schedules posts with a future date.

== Frequently Asked Questions ==

= Does this import the old blog? =

No. The feed is the new repository only. Legacy posts stay where they are.

= What do we do when a slug already exists? =

The plugin skips creating that post and writes an error on the settings screen. It will not attach git content to an old WordPress post.

== Changelog ==

= 0.1.0 =
* Prototype import from wordpress.json.

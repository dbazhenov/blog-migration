# WordPress plugin: Percona Blog Sync

This document is for the contractor who installs the plugin on percona.com. The reference implementation is `percona-blog-sync/` next to this file. It can be installed as it is. If the plugin is written again, the behavior must match this text and the reference.

This folder sits next to `repository` and `wordpress` only on the machine where the demo is built. It is not part of the posts git repository. The WordPress stand installs it on EC2. Local WordPress mounts `percona-blog-sync` when the container starts. There is no second copy.

Authors do not need this directory. They write Markdown in `repository/posts` and `repository/authors`.

## Task

After a merge, Hugo in the posts repository builds one file, `wordpress.json`. The plugin downloads that file and creates the WordPress posts that are not there yet.

Markdown builds, git, and `.md` parsing stay in the repository. WordPress does not get Hugo, git, or a Markdown parser. The contractor sets the feed URL and turns publication on. An author page from git becomes a WordPress profile at `/author/<slug>/`, as in `https://www.percona.com/blog/author/pablo-svampa/`.

Readers stay on percona.com/blog. The archive is already there. The plugin does not read it for writing and does not copy it into this repository.

## Which posts the plugin takes

The feed is the channel for new material from the posts repository. It is not an export of the percona.com archive.

The plugin creates a WordPress post only when all of the following are true:

- the item's `status` in the feed is `publish`;
- WordPress does not yet have a post whose `_percona_blog_id` meta equals the feed `id`;
- the slug from the feed is not taken by another post.

The plugin does not open a WordPress post that lacks `_percona_blog_id` for writing. Title, body, status, author, categories, tags, thumbnail, slug, and custom fields stay as they are. `_percona_blog_id` is not written onto such a post, even when the slug matches.

A slug that matches someone else's post is an error for that item. No new post is created. The other post stays as it was. The error shows up in the sync report.

A post the plugin created is recognized only by the `_percona_blog_id` meta. Until that post is locked, the same `id` with new content updates it, both before and after publication. An edit in git reaches the site.

Marketing sets the lock in the WordPress editor, not the author in git. A post that has `_percona_blog_id` shows a **Git updates** box in the sidebar and a **Block updates from git** checkbox. Anyone who can edit that post can see it. After their own edits, marketing checks the box and saves the post. The plugin writes the `_percona_blog_locked` meta. Later runs do not change the title, body, excerpt, date, author, slug, categories, tags, cover, or status. A `draft: true` stub in git does not unpublish a blocked post either.

While the box is clear, the feed writes the git version over the WordPress text again. Publication by itself does not check the box. If marketing edits the post and does not check it, the next run overwrites those edits.

Sync does not set or clear this meta on its own. The save request must include the box nonce. A save from the feed does not send that nonce, so an update from git does not reset marketing's choice.

If the file is removed from git and the `id` disappears from the feed, the WordPress post stays. The plugin does not delete it.

## What the plugin does not do

- It does not call git or the GitHub API, and it does not read `.md`.
- It does not create categories or pages. It does create an author user when no profile with that address exists yet.
- It does not change the permalink structure, and it does not replace the site address with `expected_url`.
- It does not delete posts, attachments, or terms.
- It does not publish a draft that does not exist in WordPress yet. A `draft` stub with no post already created is skipped.
- It does not install a theme. The `wordpress/theme` directory is a local layout prototype. It is not on percona.com.

## Known limits

The feed is one `wordpress.json` file with every post. There is no separate JSON per post. The plugin downloads the whole file.

- More than 500 items: the whole run is rejected and nothing is written to WordPress. 500 is the channel limit, not the size of the archive.
- A body larger than 20 MB: a download error, and the posts of that run are not written.
- Images are outside that limit. The JSON holds only a path, and the plugin downloads the file separately.
- The GitHub build writes the publication date when a post is published for the first time and the build succeeds. WordPress uses that date. A later edit of the file does not change the date. The date the author set in the pull request lasts only until that build.

## What to install

The whole `percona-blog-sync` directory goes into `wp-content/plugins/percona-blog-sync`. It has four files:

| File | Role |
| --- | --- |
| `percona-blog-sync.php` | WordPress hooks, settings, post writes, REST, cron |
| `includes/feed.php` | Feed parsing with no WordPress calls. This file can be checked from the CLI |
| `uninstall.php` | Deletes the settings and the report. Posts and their meta stay |
| `readme.txt` | The plugin card for the plugins screen |

The reference requires WordPress 6.4 and PHP 8.0. After activation, **Tools → Percona Blog Sync** appears in the menu. The screen, saving settings, and a manual run require `manage_options`.

Activation schedules the hourly cron `percona_blog_sync_cron`. Deactivation clears the cron and the lock. Deactivation does not touch posts.

## Where the feed comes from

The production file is published by GitHub Actions to the `feed` branch of the posts repository: `wordpress.json` and the images it references. HTML is not published there. The branch holds one commit. The next build on `main` replaces it. Authors do not commit to `feed`. The build sets `asset_base` to `https://raw.githubusercontent.com/<owner>/<repo>/feed`.

The JSON contract lives in the posts repository: `repository/tools/schema/wordpress-feed.v1.json`. The plugin checks the fields itself and does not have to embed JSON Schema.

The plugin always downloads the URL from its settings itself. Cron, the **Sync now** button, and the external call all work that way. The plugin does not read the request body as a feed. The secret grants the right to ask for a download, not the right to submit posts.

Feed URL for that branch:

`https://raw.githubusercontent.com/<owner>/<repo>/feed/wordpress.json`

`raw.githubusercontent.com` caches a branch address. When the host is that one, the download adds `percona_blog=<time>` so this run gets the file just pushed. The value saved in settings does not change. Image addresses are left as the feed wrote them.

The repository must be public. The plugin does not send a GitHub token. The `feed` branch must allow the Actions token to force-push. A ruleset that blocks every branch stops the publish.

After the branch is published, GitHub Actions can ask WordPress to download the feed immediately, without waiting an hour. In the GitHub repository:

- variable `WORDPRESS_SYNC_URL` = `https://www.percona.com/wp-json/percona-blog/v1/sync`
- secret `WORDPRESS_SYNC_SECRET` matches the secret in the plugin settings

Request: `POST` with an empty body and the header `X-Percona-Blog-Secret`. A non-empty body returns `400` and the text `The sync endpoint does not accept a feed. WordPress downloads the configured Feed URL.` Posts are not changed. The secret is checked before the body.

While the secret in the settings is empty, the route refuses the call. An empty or missing header is also a refusal. The secret is compared with `hash_equals`.

A successful run is HTTP 200. A run with feed or write errors is HTTP 422. The body is the same in both cases. See "Report".

A second run, while the previous one still holds the lock, does not wait. The report error is `Sync is already running.` The lock is a transient of 5 minutes and is cleared in `finally`.

## Settings

Option `percona_blog_sync_settings`. The screen writes it through the Settings API.

| Field | Meaning |
| --- | --- |
| Feed URL | The only address the plugin loads `wordpress.json` from. Example: `https://raw.githubusercontent.com/dbazhenov/percona-test-blog-repo/feed/wordpress.json`. An empty URL: cron does nothing, and a manual run and REST report that the URL is not set |
| Sync secret | Secret for the `X-Percona-Blog-Secret` header. An empty form field keeps the previous secret and does not show it back |
| Import mode | `stage` or `live`. After install it is `stage`, so a check on a copy does not publish posts. On the production site, after review on GitHub, turn on `live`: a merge publishes the post on the next run |
| Default author | ID of an existing user. `0` and a deleted user are rejected |
| Author map | Optional link to a user that already exists: `slug=user-id`. Without a line, a staff member is looked up by the email `first.last@percona.com`, and everyone else by the author address. If the profile does not exist, it is created. A hash at the start of a line is a comment |
| Image hosts | Hosts files may be downloaded from into the media library. One per line. The reference lists `raw.githubusercontent.com` and `www.percona.com`. The host of the Feed URL is allowed as well |
| Copy images into the media library | On by default |
| Create tags that do not exist yet | On by default. This setting does not create categories |
| Show author names from git on the public site | On by default. On the public page it replaces the display name with the `authors[].name` list. The admin still shows the WordPress user |

`stage`. Rehearsal mode. A new post is saved as `draft`. An already created, unlocked plugin post keeps its current WordPress status. A locked post is not rewritten.

`live`. A post that passed review on GitHub and entered the feed with status `publish` is published on the next run. Before that build, the workflow writes the date into the post file: that time is the build time. An already published post keeps its date on the next edit. Live does not rewrite a locked post.

An invalid Feed URL does not replace the previous one. `https` is allowed, and `http` on localhost. `http` is also allowed for a name that resolves only to private addresses, so local Docker can use `http://feed:8000/wordpress.json`. A feed address written as a numeric private or link-local IP is not saved.

## Feed shape

Root:

| Field | Rule |
| --- | --- |
| `version` | The number `1`. Any other value rejects the whole feed |
| `generated` | Build timestamp string. The plugin does not apply it to posts |
| `asset_base` | A public `https` URL with no trailing slash, or an empty string. An empty string means relative images are resolved from the Feed URL directory. `http`, localhost, and a private IP in `asset_base` reject the whole feed. This field also arrives in a POST body, so the plugin does not let the feed point at the WordPress server itself |
| `posts` | An array of at most 500 items |

An item with `status: "draft"` contains only `id` and `status`. There is no body. There are no other fields.

An item with `status: "publish"` contains:

| Field | Rule |
| --- | --- |
| `id` | Stable identifier from the post front matter. It is set once to the original filename and is not changed when the file is renamed. The plugin finds the post by the `_percona_blog_id` meta |
| `slug` | `post_name`. Taken from the filename after the date. The id `2026-11-10-mysql-connection-pool` gives the slug `mysql-connection-pool` |
| `title` | Title. Tags are stripped |
| `date` | Publication date. In the feed that goes to the site, this is the time of the successful build after the merge. The author date from the pull request does not reach that build. A string `strtotime` understands |
| `excerpt` | Short summary. Tags are stripped |
| `html` | Finished article HTML. Hugo writes it from Markdown |
| `tags` | Array of strings |
| `categories` | Array of strings. The names already exist in WordPress |
| `authors` | A non-empty array of objects: `id`, `slug`, `name`, `type` (`staff` or `community`), `bio`, and, when present, `role`, `company`, `github`, `linkedin`, `image`. `bio` is the HTML of the author page and may be empty |
| `image` | Cover path, or an empty string |
| `path` | File path in git. Stored in meta. It does not affect the public address |
| `expected_url` | The address the repository considers correct, for example `https://www.percona.com/blog/<slug>/`. The plugin only stores it in meta |

An unknown `status` rejects the feed description before any post is written. Empty `id`, `slug`, `title`, `date`, or `html` on a publish item is also an error for the whole feed: such a file should not pass the Hugo build. A feed error does not create or update any post in that run.

Download from the Feed URL: timeout 60 seconds, at most 3 redirects, header `Accept: application/json`. A non-200 response, a body larger than 20 MB, or a body that is not JSON is an error, and no posts are written.

Shortened root example:

```json
{
  "version": 1,
  "generated": "2026-11-10T18:00:00-08:00",
  "asset_base": "https://raw.githubusercontent.com/dbazhenov/percona-test-blog-repo/feed",
  "posts": [
    {
      "id": "2026-11-10-mysql-connection-pool",
      "status": "publish",
      "slug": "mysql-connection-pool",
      "title": "MySQL connection pool",
      "date": "2026-11-10T00:00:00-08:00",
      "excerpt": "First paragraph.",
      "html": "<p>First paragraph.</p>",
      "tags": ["mysql"],
      "categories": ["MySQL"],
      "authors": [
        { "id": "andrea-gnemmi", "slug": "andrea-gnemmi", "name": "Andrea Gnemmi", "type": "staff", "bio": "" }
      ],
      "image": "/blog/2026/mysql-connection-pool/cover.jpg",
      "path": "blog/2026/2026-11-10-mysql-connection-pool/index.md",
      "expected_url": "https://www.percona.com/blog/mysql-connection-pool/"
    },
    { "id": "2026-11-11-not-ready", "status": "draft" }
  ]
}
```

## One post

Posts are processed in array order. A failure on one post does not roll back posts already written in that run. The error is added to the report, and the run's `ok` flag becomes false.

For each item with a non-empty `id`:

1. Find a `post` in any status whose `_percona_blog_id` meta equals `id`. This search does not return posts the plugin did not create. If no such post exists and the slug matches a plugin post whose previous `id` is no longer in the feed, continue that post and write the new `id` onto it. Do not take a post that lacks this meta just because the slug matches. If the previous `id` is still in the feed, this is a different post: do not take the slug.
2. Compute the SHA-256 of the item's canonical JSON. Object keys are sorted, array order is kept. Encoding: `JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES`.
3. The plugin's own post has `_percona_blog_locked` equal to `1`: write nothing. Count it as `locked`. Only the checkbox in the WordPress editor sets this meta.
4. `draft`, and there is no post of ours: skip. Nothing is created in WordPress.
5. `draft`, and our post is already `draft`: update only the hash. Do not touch the body.
6. `draft`, and our post is not yet published and is not locked: move it to `draft`.
7. `publish`, the hash matches the meta, and the desired status matches the current one: skip.
8. For each author of the post, the plugin makes sure a WordPress profile exists. The Hugo `id` is already the WordPress address, for example `pablo-svampa`, and the plugin does not rewrite it. `name_surname` and `name.surname` are rejected. Authors are told to write `name-surname`. The report then notes `is not an author id. Use name-surname, not name_surname or name.surname.` If the map contains a live user id, that user is used. Otherwise the plugin looks for a user with the `_percona_blog_author_id` meta. For `type: staff` it then looks for an existing user by email, with hyphens in the id replaced by dots: `pablo-svampa` is `pablo.svampa@percona.com`, and `wayne` is `wayne@percona.com`. The email of a staff member found that way is not changed. It then looks up the same `user_nicename`. If there is no profile, it creates a user with the `author` role, a random password, and the email `blog-author.<id>@users.percona.invalid`. That mailbox does not accept mail. This is how both a staff member who was not found by corporate email and any non-staff author are created. `wp_new_user_notification` is not called, and no registration email is sent. On a new or found profile, the name, role title, company, GitHub, LinkedIn, and portrait are updated. The biography is written only when the author page is not empty, so an empty page does not wipe a profile that already has text. The password, email, and role of an existing user are not changed. The first author becomes the post author. The others get their profiles, but in the WordPress archive the post belongs only to the first: a post has one `post_author`. If there is neither a profile nor a default author, the item is an error and the post is not created.
9. An empty slug on a post that does not exist yet: error. The post is not created.
10. The slug is taken by a post with a different ID: error. No new post is created. Our own post, if it is not locked yet, is updated without changing the slug.
11. Otherwise create or update our post with the fields below. This step does not change the `_percona_blog_locked` meta.

Post fields:

| WordPress field | Source |
| --- | --- |
| `post_type` | `post` |
| `post_title` | `title` |
| `post_content` | `html` after images and the `wp_kses_post` filter |
| `post_excerpt` | `excerpt` |
| `post_status` | stage or live, as above |
| `post_author` | the user that was found |
| `post_date` / `post_date_gmt` | `date` from the feed, at the moment the post first becomes `publish`. A later update does not move this date |
| `post_name` | `slug`, unless step 10 forbids it |

The content is wrapped in a `<!-- wp:html -->` block when that wrapper is not there yet. That keeps Hugo's arbitrary HTML from being cut by the block editor.

Before the write, the post array passes through the `percona_blog_sync_postarr` filter. After the write, including a partial image import, the `percona_blog_sync_after_post` action runs with the post ID, the feed item, and the partial-import flag. The percona.com theme does not have to subscribe to these hooks. They exist so the plugin does not have to be edited for one field.

Categories are set from the feed list and replace the previous set on this post. A name is looked up with `get_term_by( 'name', ..., 'category' )`. A category with an unknown name is left out of the set, and a note is written to the report. No new category is created. Create the category in WordPress first, then add the same name to `repository/tools/data/wp-categories.txt`. The plugin does not read that file.

Tags also replace the previous set. With tag creation turned off, an unknown tag is skipped with a note. With it turned on, WordPress creates the tag.

Cover: the `image` field. If the file was downloaded into the media library, it becomes the post thumbnail.

The hash is written to meta after a successful write. If an image failed to download, the hash is not written: the next run retries the post.

A post the plugin already created, and which is missing from the current feed, is not changed. The report gets a note, at most 20 such ids: `<id> is not in this feed and was left untouched. To unpublish, set draft: true and keep the file.`

## Images

The JSON holds the path to the original file from the post folder, not to a resized copy. Hugo copies the file as it is and does not run it through Resize or Process. A name such as `hero-1-1024x375.jpg` is the filename in git. The `feed` branch publishes that same file next to `wordpress.json`.

The plugin downloads it from that path into the WordPress media library and replaces `src` with the attachment URL. The cover from the `image` field becomes the post thumbnail. Image bytes are not embedded in the post body.

Paths in the HTML may be root-relative (`/blog/.../file.png`), relative, or absolute `https`. A protocol-relative URL (`//host/...`) becomes `https`.

The base for a relative path is `asset_base`, or, when that is empty, the Feed URL directory without the filename. For `https://raw.githubusercontent.com/dbazhenov/percona-test-blog-repo/feed/wordpress.json` the directory is `https://raw.githubusercontent.com/dbazhenov/percona-test-blog-repo/feed`.

A file is downloaded into the media library only when copying is turned on and the host is allowed. An allowed host is a line from Image hosts, or the host of the feed itself. A remote feed requires `https`. A feed on localhost or on a private Docker name allows that same host over `http`. A host from the list is still checked: link-local and private IPs are not downloaded. The local-development exception is a feed that is itself served from localhost.

An image on another `https` host stays a link in the text. It is not downloaded into the media library.

A `src` that cannot be kept as a public `https` URL and cannot be downloaded is removed from the tag. The rest of the article is kept.

An already downloaded URL is stored in the `_percona_blog_media_map` meta: absolute URL to attachment ID. A later run does not download the same URL while the attachment is still there.

A download error does not cancel the post. The text keeps the absolute URL, the report gets a note, and the hash is not saved.

Local Docker often cannot fetch an image from an internal name. On the production feed branch, images arrive over `https` and the plugin puts them in the media library.

## Meta on our post

Every underscored key is hidden from custom fields in the editor.

| Key | Value |
| --- | --- |
| `_percona_blog_id` | `id` from the feed. The only sign that the plugin created this post |
| `_percona_blog_hash` | SHA-256 of the last fully applied item |
| `_percona_blog_authors` | JSON of the `authors` array |
| `_percona_blog_path` | `path` |
| `_percona_blog_expected_url` | `expected_url` |
| `_percona_blog_git_date` | `date` from the feed. It matches the publication date the build wrote into the file |
| `_percona_blog_media_map` | Map of URL to attachment ID |
| `_percona_blog_locked` | `1` when Block updates from git is checked in the WordPress editor. The feed does not set or clear this meta |

Our post is found by `_percona_blog_id` among `post` records in any status. Title and slug are not used to decide "this is our post". The slug is only there so we do not take someone else's address.

## Report

Option `percona_blog_sync_last_run`, not autoloaded. The plugin screen shows the latest report. The option stores the first 50 errors and the first 50 notes.

| Field | Meaning |
| --- | --- |
| `ok` | `true` when the `errors` array is empty |
| `created` | Posts created |
| `updated` | Our posts updated |
| `skipped` | Skips: a draft with no post, the same hash, an empty id |
| `locked` | Our published posts that the feed did not rewrite |
| `unpublished` | Our not-yet-published posts moved to draft because of `draft` in the feed |
| `errors` | Errors. Slug taken by someone else's post, no user, feed not parsed, lock |
| `notes` | Notes that do not stop the other posts: missing category, image not downloaded, id missing from the feed |
| `finished_at` | UTC time in ISO-8601 |

The reference wording for someone else's slug is exact: `Slug "<slug>" already belongs to WordPress post <id>. <source id> was not created.` If our post already exists, the end of the sentence is different: `was not renamed.` The slug does not change, and the body of our post can still be updated.

## Uninstall

`uninstall.php` deletes `percona_blog_sync_settings`, `percona_blog_sync_last_run`, and the lock transient. Posts, meta, attachments, categories, and tags stay. Deleting the plugin does not take posts off the site.

## Acceptance

The contractor checks this on a copy of the site that already has archive posts.

1. An archive post without the `_percona_blog_id` meta matches itself after sync: body, status, slug, author, categories, tags, thumbnail. The `_percona_blog_id` meta is still empty.
2. A feed item whose slug matches an archive post does not create a second post and does not rewrite the archive post. The report has a slug error, and `ok` is false.
3. A new `id` and a free slug in Stage produce a `draft`. In Live the same post becomes `publish`, and `post_date` comes from the feed `date`. A second run does not move that date. `_percona_blog_git_date` stores the same date.
4. A second run with an unchanged feed does not rewrite the post: the skip count grows, and `created` is 0.
5. A change to `html` for the same `id` updates both a draft and a published post, until Block updates from git is checked. With the box checked, the WordPress text stays and `locked` grows in the report. Clearing the box and saving the post lets the git version through again.
6. A `draft` stub for an id that does not exist yet does not create a post. It moves our unlocked post, including a published one, to `draft`. It does not change a locked post.
7. Removing an id from the feed leaves the WordPress post in place.
8. An unknown category name does not create a term. A known name is assigned.
9. An author from the feed gets a profile at `/author/<nicename>/`. A staff member with the email `first.last@percona.com` is linked to the existing user, that email is not changed, and no mail is sent. A non-staff author, and a staff member who was not found, are created with the mailbox `blog-author.<id>@users.percona.invalid`. A second run does not create a second user. The portrait from `image` is copied into the media library and shown as the avatar. An empty author page with no `bio` does not clear the description of a user that already exists.
10. A POST without a secret, and a POST with the wrong secret, do not start a write. A POST with the right secret and an empty body downloads the Feed URL, as the button does. A POST with a body returns `400` and does not change posts.
11. A feed whose `version` is not 1, whose `asset_base` is `http://127.0.0.1`, or which has 501 items, does not change any post.
12. An image from a host that is not on the list stays an external link. An image from the feed branch goes into the media library and becomes the thumbnail when downloading is turned on.
13. A file with a new `id` and the previous slug does not create a second post when that slug already belongs to a plugin post and the old `id` is gone from the feed. The `_percona_blog_id` meta on that post becomes the new `id`. The same slug on an archive post without the meta is still not taken.

Locally the reference is run from the project root, where `plugin`, `repository`, and `wordpress` sit side by side. Build the feed first: `make -C repository/tools build`. Then, from the `wordpress` directory: `docker compose up -d` and `./scripts/wp-smoke.sh`. The script installs the site, activates the plugin, and checks that the archive post `legacy-stays` did not change and that new feed posts arrived as drafts. Feed parsing without WordPress: `php scripts/check-plugin-logic.php` from the `wordpress` directory.

On the production site: Feed URL pointing at the `feed` branch, the secret, the author map, and Live. A post that passed review and landed on main is published on the next plugin run. Leave Stage for a rehearsal on a copy, where new posts must stay drafts.

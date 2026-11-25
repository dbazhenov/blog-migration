# WordPress

Site demo. Search engines are asked not to index it: every response sends `noindex, nofollow`. This folder and the plugin are not part of the posts git repository. They are published separately on EC2. Locally the site runs in Docker. The plugin is mounted from `../plugin/percona-blog-sync` when the container starts. There is no second copy in this folder. The contractor brief is [plugin/README.md](../plugin/README.md). The plugin downloads `wordpress.json` and creates posts that do not exist yet. It does not change a WordPress post that lacks the `_percona_blog_id` meta. On an imported post, marketing checks **Block updates from git**, and the feed no longer overwrites that post.

## Start the site

From this folder:

```bash
docker compose up -d
```

Before the first start, build the feed in the next folder. The `feed` container reads `../repository/tools/public`:

```bash
make -C ../repository/tools build
docker compose up -d
```

Site: http://localhost:8088/

The `theme/percona-look` theme draws the list and the post page the way they look on percona.com/blog: header, dark hero, cards, and article. It turns on by itself when the site is opened. Post images are served by the `feed` container at http://localhost:8099/. This is only a local prototype. The theme is not installed on percona.com.

Import check, including a WordPress install when one does not exist yet:

```bash
./scripts/wp-smoke.sh
```

Login after that check: `admin` / `admin`. New posts arrive as drafts. WordPress does not download an image from an internal Docker address. On a public https feed, images arrive over https and the plugin puts them in the media library.

Stop: `docker compose down`. The database stays. `docker compose down -v` deletes it too.

## Plugin settings

**Tools → Percona Blog Sync.**

- Feed URL for this Docker stand: `http://feed:8000/wordpress.json`. On the demo site the same field is `https://raw.githubusercontent.com/dbazhenov/percona-test-blog-repo/feed/wordpress.json`, the `feed` branch of that repository.
- **Live** publishes a post as soon as it is merged. The GitHub build writes the date into the file the first time the post is published, and WordPress uses it. **Stage** leaves new posts as drafts and is for a rehearsal.
- The default author and `slug=user-id` lines connect an author from git to a WordPress user. The plugin does not create users.
- The secret enables `POST /wp-json/percona-blog/v1/sync` with an empty body. Header: `X-Percona-Blog-Secret`. The request only asks WordPress to download the Feed URL. A body that contains a feed is refused and no posts change.

The plugin writes the slug. WordPress permalinks decide the full path. The `expected_url` field in the feed does not replace the address by itself.

Check feed parsing without WordPress:

```bash
php scripts/check-plugin-logic.php
```

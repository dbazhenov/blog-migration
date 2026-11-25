# Agent notes for this working copy

This folder is the local working copy of the Percona blog prototype. It is two things side by side, not one git history.

Read this file first on a new machine. `repository/AGENTS.md` is a different document: it tells an agent how to turn an author's draft into a pull request. Do not follow that file when the task is the prototype, the theme, the plugin, or deploy.

## The two parts

| Path | What it is | Where it is saved |
| --- | --- | --- |
| `repository/` | Posts, author pages, and Hugo (`tools/`). This is what will become `percona/blog`. | Its own git repo, `git@github.com:dbazhenov/percona-test-blog-repo.git`. Not committed into this backup. |
| `wordpress/` | Docker prototype: theme `percona-look`, mu-plugins, deploy scripts. | This private repo, `git@github.com:dbazhenov/blog-migration.git`. |
| `plugin/percona-blog-sync/` | WordPress plugin. The container mounts this folder. There is no second copy under `wordpress/`. | This private repo. |

`agent-test/` is a local scratch copy of the posts repo used to try agent instructions. It is not part of the backup.

Do not change percona.com. The public prototype is a separate site.

## New laptop

1. Clone this private repo and `cd` into it:

```bash
git clone git@github.com:dbazhenov/blog-migration.git
cd blog-migration
```
2. Clone the posts repo into the empty `repository/` slot:

```bash
git clone git@github.com:dbazhenov/percona-test-blog-repo.git repository
```

3. Install Docker Desktop and Hugo 0.168 (extended is what the local Makefile has been using; GitHub Actions installs 0.168 without extended).
4. Copy these two files by hand. They are not in git:
   - `wordpress/deploy/server.env` (database passwords for the EC2 stand)
   - the SSH key `~/Sites/keys/dbazhenov-pro-16.pem`
5. The Caddyfile for `apps.percona.community` lives outside this folder, in `~/Sites/miniapps/percona-build-lab/deploy/caddy/`. Copy that folder too if this machine should deploy.

## Run the prototype locally

From `repository/`:

```bash
make -C tools build
```

That writes `repository/tools/public`, including `wordpress.json`. Then from `wordpress/`:

```bash
docker compose up -d
```

- Site: http://localhost:8088/
- Feed files (images and `wordpress.json`): http://localhost:8099/
- First-time install and a smoke check: `./scripts/wp-smoke.sh` from `wordpress/`. Login after that is `admin` / `admin`.
- Feed check without WordPress: `make -C repository/tools check`
- Plugin feed parser without WordPress: `php wordpress/scripts/check-plugin-logic.php` (local PHP may lack `icu`; the Docker `cli` service can run it)

`docker compose down` keeps the database. `docker compose down -v` deletes it.

The theme turns itself on. Header label is `wordpress prototype`. The only header links are Blog, Repository, and Contributing. Code blocks are a light box with line numbers and Copy, in the style of the Urvanov highlighter on percona.com. Words inside the block are not syntax-colored: Hugo writes plain `<pre><code>`.

## What the plugin does

It downloads one `wordpress.json` and creates or updates posts that have `_percona_blog_id`. A WordPress post without that meta is never modified. On an imported post, **Block updates from git** stops later feed updates.

Local feed URL: `http://feed:8000/wordpress.json`.

The demo site's feed URL is `https://raw.githubusercontent.com/dbazhenov/percona-test-blog-repo/feed/wordpress.json` (the `feed` branch). Import mode there is live. The plugin does not clone git and does not send a GitHub token, so the feed URL has to be reachable without a login.

GitHub Actions variable `WORDPRESS_SYNC_URL` for this prototype:

`https://apps.percona.community/blog-prototype/wp-json/percona-blog/v1/sync`

The matching secret is `WORDPRESS_SYNC_SECRET`. Actions sends an empty POST with header `X-Percona-Blog-Secret`. WordPress then downloads the Feed URL itself.

## Publish the prototype

Public URL: https://apps.percona.community/blog-prototype/

`https://apps.percona.community/new-wordpress-blog/` redirects there. The directory on the server is still `/opt/miniapps/new-wordpress-blog`. That name is only the folder on disk.

From the working-copy root, when the key and `server.env` are in place:

```bash
bash wordpress/deploy/deploy.sh
```

Host default: `ubuntu@ec2-54-159-105-46.compute-1.amazonaws.com`. The script builds the feed, uploads Caddy from `~/Sites/miniapps/percona-build-lab`, rsyncs this folder, and runs `wordpress/deploy/remote-install.sh`. That script configures the GitHub feed and live mode. Do not run it if the only change is a theme file; copying `wordpress/theme/percona-look/` to the server is enough, because the theme is bind-mounted.

After a change to the prototype, publish it. The user expects the public demo to match the working copy.

## Leave alone

- Do not commit `wordpress/deploy/server.env`, SSH keys, or anything under `~/Sites/keys`.
- Do not put WordPress or the plugin into `percona-test-blog-repo`. Authors' instructions say `tools/` and `.github/` stay untouched.
- Do not write Russian in the prototype UI. Docs for people can be English, matching the rest of this folder.

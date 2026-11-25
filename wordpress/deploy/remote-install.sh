#!/usr/bin/env bash
# Runs on the EC2 server after the containers are up.
set -euo pipefail

cd /opt/miniapps/new-wordpress-blog/wordpress
set -a
. ./deploy/server.env
set +a
COMPOSE=(sudo docker compose --env-file deploy/server.env -f docker-compose.yml -f deploy/compose.server.yml)

echo "Waiting for WordPress files..."
for _ in $(seq 1 60); do
  if "${COMPOSE[@]}" exec -T wordpress test -f /var/www/html/wp-config.php </dev/null; then
    break
  fi
  sleep 2
done

if ! "${COMPOSE[@]}" run --rm cli wp core is-installed; then
  "${COMPOSE[@]}" run --rm cli wp core install \
    --url="https://apps.percona.community/blog-prototype" \
    --title="Percona Blog" \
    --admin_user="$WP_ADMIN_USER" \
    --admin_password="$WP_ADMIN_PASSWORD" \
    --admin_email="$WP_ADMIN_EMAIL" \
    --skip-email
  "${COMPOSE[@]}" run --rm cli wp option update blog_public 0
  "${COMPOSE[@]}" run --rm cli wp rewrite structure '/%postname%/' --hard
fi

"${COMPOSE[@]}" run --rm cli wp plugin activate percona-blog-sync
for name in MySQL MariaDB PostgreSQL MongoDB Valkey; do
  "${COMPOSE[@]}" run --rm cli wp term create category "$name" --porcelain >/dev/null || true
done

"${COMPOSE[@]}" run --rm cli wp eval '
$settings = percona_blog_sync_settings();
$settings["feed_url"] = "https://raw.githubusercontent.com/dbazhenov/percona-test-blog-repo/feed/wordpress.json";
$settings["import_mode"] = "live";
$settings["default_author"] = 1;
$settings["sideload_images"] = 1;
$settings["image_hosts"] = "raw.githubusercontent.com\nwww.percona.com";
update_option(PERCONA_BLOG_SYNC_OPTION, $settings);
if (!wp_next_scheduled("percona_blog_sync_cron")) {
  wp_schedule_event(time() + HOUR_IN_SECONDS, "hourly", "percona_blog_sync_cron");
}
$result = percona_blog_sync_run($settings["feed_url"]);
echo wp_json_encode(["ok" => $result["ok"], "created" => $result["created"], "updated" => $result["updated"], "errors" => $result["errors"], "notes" => array_slice($result["notes"], 0, 8)]);
'
echo
echo "Feed sync is configured."

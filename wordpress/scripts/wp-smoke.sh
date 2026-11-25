#!/bin/sh
set -eu

cd "$(dirname "$0")/.."
repo="$(cd ../repository && pwd)"

if [ ! -f "$repo/public/wordpress.json" ]; then
  echo "Building the Hugo feed in ../repository"
  make -C "$repo" build
fi

docker compose up -d db wordpress feed

echo "Waiting for WordPress..."
i=0
while [ "$i" -lt 60 ]; do
  code="$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:8088/ || true)"
  if [ "$code" = "200" ] || [ "$code" = "302" ]; then
    break
  fi
  i=$((i + 1))
  sleep 2
done

if [ "$code" != "200" ] && [ "$code" != "302" ]; then
  echo "WordPress did not answer on http://127.0.0.1:8088/" >&2
  exit 1
fi

if ! docker compose run --rm cli wp core is-installed; then
  docker compose run --rm cli wp core install \
    --url=http://localhost:8088 \
    --title="Percona Blog prototype" \
    --admin_user=admin \
    --admin_password=admin \
    --admin_email=admin@example.com \
    --skip-email
fi

docker compose run --rm cli wp plugin activate percona-blog-sync
docker compose run --rm cli wp eval-file /tmp/wp-import-check.php

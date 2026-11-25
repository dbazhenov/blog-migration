#!/usr/bin/env bash
# Publish the blog prototype on the shared EC2 mini-apps server.
#   bash wordpress/deploy/deploy.sh
set -euo pipefail

KEY="${KEY:-$HOME/Sites/keys/dbazhenov-pro-16.pem}"
HOST="${HOST:-ubuntu@ec2-54-159-105-46.compute-1.amazonaws.com}"
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
LAB="${LAB:-$HOME/Sites/miniapps/percona-build-lab}"
SSH=(ssh -i "$KEY" -o StrictHostKeyChecking=accept-new)
REMOTE=/opt/miniapps/new-wordpress-blog

chmod 400 "$KEY"
test -f "$ROOT/wordpress/deploy/server.env"

echo "==> Building the feed"
make -C "$ROOT/repository/tools" build

echo "==> Uploading Caddy"
rsync -az --inplace -e "${SSH[*]}" "$LAB/deploy/caddy/" "$HOST:/opt/miniapps/caddy/"
"${SSH[@]}" "$HOST" 'cd /opt/miniapps/caddy && sudo docker compose up -d && sudo docker compose exec -T caddy caddy reload --config /etc/caddy/Caddyfile || true'

echo "==> Uploading the blog"
"${SSH[@]}" "$HOST" "sudo mkdir -p $REMOTE && sudo chown \$USER:\$USER $REMOTE"
rsync -az --delete \
  --exclude '.git' --exclude '.DS_Store' --exclude 'repository/tools/.hugo-cache' \
  --exclude 'repository/tools/resources' \
  -e "${SSH[*]}" "$ROOT/" "$HOST:$REMOTE/"

echo "==> Starting WordPress"
"${SSH[@]}" "$HOST" "cd $REMOTE/wordpress && sudo docker compose --env-file deploy/server.env -f docker-compose.yml -f deploy/compose.server.yml up -d"

echo "==> Installing WordPress if this is the first boot"
"${SSH[@]}" "$HOST" "bash $REMOTE/wordpress/deploy/remote-install.sh"

echo
echo "Done: https://apps.percona.community/blog-prototype/"

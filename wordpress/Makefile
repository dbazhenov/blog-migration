.PHONY: up smoke check

up:
	docker compose up -d

smoke:
	./scripts/wp-smoke.sh

PHP ?= php

check:
	$(PHP) scripts/check-plugin-logic.php
	$(PHP) -l ../plugin/percona-blog-sync/percona-blog-sync.php
	$(PHP) -l ../plugin/percona-blog-sync/includes/feed.php
	$(PHP) -l ../plugin/percona-blog-sync/uninstall.php

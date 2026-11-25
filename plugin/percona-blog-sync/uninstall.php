<?php
/**
 * Uninstall removes settings and the last sync report.
 * Imported posts and their meta stay in WordPress.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('percona_blog_sync_settings');
delete_option('percona_blog_sync_last_run');
delete_transient('percona_blog_sync_lock');

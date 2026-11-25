<?php
/**
 * Plugin Name: Public site prefix
 * Description: Lets the prototype live under a path on apps.percona.community. Inactive on the local Docker site.
 */

if (!defined('ABSPATH')) {
    exit;
}

$percona_prefix = getenv('PERCONA_SITE_PREFIX');
if (!is_string($percona_prefix) || $percona_prefix === '') {
    return;
}

$percona_prefix = '/' . trim($percona_prefix, '/');
if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {
    $_SERVER['HTTPS'] = 'on';
}
if (isset($_SERVER['REQUEST_URI'])) {
    $uri = (string) $_SERVER['REQUEST_URI'];
    if (!str_starts_with($uri, $percona_prefix . '/') && $uri !== $percona_prefix) {
        $_SERVER['REQUEST_URI'] = $percona_prefix . '/' . ltrim($uri, '/');
    }
}

$percona_public = getenv('PERCONA_PUBLIC_URL');
if (is_string($percona_public) && $percona_public !== '') {
    if (!defined('WP_HOME')) {
        define('WP_HOME', rtrim($percona_public, '/'));
    }
    if (!defined('WP_SITEURL')) {
        define('WP_SITEURL', rtrim($percona_public, '/'));
    }
}
if (!defined('FORCE_SSL_ADMIN')) {
    define('FORCE_SSL_ADMIN', true);
}

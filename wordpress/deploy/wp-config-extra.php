<?php
/**
 * Loaded from wp-config.php on the public server, before WordPress decides
 * the site is not installed. Keeps the prototype under /blog-prototype.
 */

if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {
    $_SERVER['HTTPS'] = 'on';
}

$percona_prefix = '/blog-prototype';
if (isset($_SERVER['REQUEST_URI'])) {
    $uri = (string) $_SERVER['REQUEST_URI'];
    if (!str_starts_with($uri, $percona_prefix . '/') && $uri !== $percona_prefix) {
        $_SERVER['REQUEST_URI'] = $percona_prefix . '/' . ltrim($uri, '/');
    }
}

define('WP_HOME', 'https://apps.percona.community/blog-prototype');
define('WP_SITEURL', 'https://apps.percona.community/blog-prototype');
define('FORCE_SSL_ADMIN', true);

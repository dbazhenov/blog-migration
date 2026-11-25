<?php
/**
 * Plugin Name: Percona Look bootstrap
 * Description: Activates the local blog theme and pretty permalinks so the prototype opens looking like percona.com/blog.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('init', 'percona_look_bootstrap', 1);

function percona_look_bootstrap(): void
{
    if (!is_blog_installed()) {
        return;
    }

    $theme = wp_get_theme('percona-look');
    if ($theme->exists() && get_option('stylesheet') !== 'percona-look') {
        switch_theme('percona-look');
        $cli = defined('WP_CLI') && WP_CLI;
        $rest = defined('REST_REQUEST') && REST_REQUEST;
        if (!$cli && !$rest && !wp_doing_ajax() && !wp_doing_cron() && !is_admin() && !headers_sent()) {
            $host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : 'localhost:8088';
            $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
            $scheme = is_ssl() ? 'https://' : 'http://';
            wp_safe_redirect($scheme . $host . $uri);
            exit;
        }
    }

    if (get_option('permalink_structure') !== '/%postname%/') {
        update_option('permalink_structure', '/%postname%/');
        flush_rewrite_rules(false);
    }

    if (get_option('show_on_front') !== 'posts') {
        update_option('show_on_front', 'posts');
    }
}

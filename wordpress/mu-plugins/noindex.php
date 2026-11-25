<?php
/**
 * Plugin Name: Prototype search block
 * Description: Sends noindex, nofollow for every response of this prototype.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_filter('pre_option_blog_public', static function () {
    return '0';
});

add_filter('wp_robots', static function (array $robots): array {
    $robots['noindex'] = true;
    $robots['nofollow'] = true;
    unset($robots['follow']);

    return $robots;
});

add_action('send_headers', static function (): void {
    header('X-Robots-Tag: noindex, nofollow', true);
});

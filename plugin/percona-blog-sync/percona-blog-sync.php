<?php
/**
 * Plugin Name: Percona Blog Sync
 * Description: Imports new Percona Blog posts from the Hugo JSON feed. Does not modify WordPress posts that this plugin did not create.
 * Specification: ../README.md next to this plugin.
 * Version: 0.1.0
 * Author: Percona
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * License: GPL-2.0-or-later
 * Text Domain: percona-blog-sync
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/feed.php';

const PERCONA_BLOG_SYNC_VERSION = '0.1.0';
const PERCONA_BLOG_SYNC_OPTION = 'percona_blog_sync_settings';
const PERCONA_BLOG_SYNC_LAST_RUN = 'percona_blog_sync_last_run';
const PERCONA_BLOG_SYNC_LOCK = 'percona_blog_sync_lock';
const PERCONA_BLOG_META_ID = '_percona_blog_id';
const PERCONA_BLOG_META_HASH = '_percona_blog_hash';
const PERCONA_BLOG_META_AUTHORS = '_percona_blog_authors';
const PERCONA_BLOG_META_PATH = '_percona_blog_path';
const PERCONA_BLOG_META_URL = '_percona_blog_expected_url';
const PERCONA_BLOG_META_GIT_DATE = '_percona_blog_git_date';
const PERCONA_BLOG_META_MEDIA = '_percona_blog_media_map';
const PERCONA_BLOG_META_LOCKED = '_percona_blog_locked';
const PERCONA_BLOG_USER_AUTHOR = '_percona_blog_author_id';
const PERCONA_BLOG_USER_AVATAR = '_percona_blog_avatar_id';
const PERCONA_BLOG_USER_AVATAR_SRC = '_percona_blog_avatar_src';

register_activation_hook(__FILE__, 'percona_blog_sync_activate');
register_deactivation_hook(__FILE__, 'percona_blog_sync_deactivate');
add_action('percona_blog_sync_cron', 'percona_blog_sync_cron');
add_action('admin_menu', 'percona_blog_sync_admin_menu');
add_action('admin_init', 'percona_blog_sync_register_settings');
add_action('admin_post_percona_blog_sync_now', 'percona_blog_sync_handle_manual');
add_action('rest_api_init', 'percona_blog_sync_register_rest');
add_action('add_meta_boxes', 'percona_blog_sync_lock_box', 10, 2);
add_action('save_post', 'percona_blog_sync_save_lock', 10, 2);
add_filter('the_author', 'percona_blog_sync_byline');
add_filter('get_the_author_display_name', 'percona_blog_sync_byline');
add_filter('get_avatar_data', 'percona_blog_sync_avatar_data', 10, 2);

function percona_blog_sync_activate(): void
{
    if (!wp_next_scheduled('percona_blog_sync_cron')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'percona_blog_sync_cron');
    }
}

function percona_blog_sync_deactivate(): void
{
    wp_clear_scheduled_hook('percona_blog_sync_cron');
    delete_transient(PERCONA_BLOG_SYNC_LOCK);
}

function percona_blog_sync_default_settings(): array
{
    return [
        'feed_url' => '',
        'sync_secret' => '',
        'default_author' => 0,
        'author_map' => '',
        'import_mode' => 'stage',
        'sideload_images' => 1,
        'show_byline' => 1,
        'create_tags' => 1,
        'image_hosts' => "raw.githubusercontent.com\nwww.percona.com",
    ];
}

function percona_blog_sync_settings(): array
{
    $stored = get_option(PERCONA_BLOG_SYNC_OPTION, []);
    if (!is_array($stored)) {
        $stored = [];
    }

    return array_merge(percona_blog_sync_default_settings(), $stored);
}

function percona_blog_sync_cron(): void
{
    $settings = percona_blog_sync_settings();
    if ($settings['feed_url'] === '') {
        return;
    }
    percona_blog_sync_run($settings['feed_url']);
}

function percona_blog_sync_register_rest(): void
{
    register_rest_route('percona-blog/v1', '/sync', [
        'methods' => 'POST',
        'callback' => 'percona_blog_sync_rest',
        'permission_callback' => 'percona_blog_sync_rest_permission',
    ]);
}

function percona_blog_sync_rest_permission(WP_REST_Request $request): bool|WP_Error
{
    $secret = trim((string) percona_blog_sync_settings()['sync_secret']);
    $given = trim((string) $request->get_header('x-percona-blog-secret'));
    if ($secret === '') {
        return new WP_Error('percona_blog_secret', 'Sync secret is not set in WordPress.', ['status' => 401]);
    }
    if ($given === '') {
        return new WP_Error('percona_blog_secret', 'The request did not include X-Percona-Blog-Secret.', ['status' => 401]);
    }
    if (!hash_equals($secret, $given)) {
        return new WP_Error(
            'percona_blog_secret',
            sprintf('The secret does not match. WordPress has %d characters, the request sent %d.', strlen($secret), strlen($given)),
            ['status' => 401]
        );
    }

    return true;
}

function percona_blog_sync_rest(WP_REST_Request $request): WP_REST_Response
{
    if (trim((string) $request->get_body()) !== '') {
        return new WP_REST_Response([
            'ok' => false,
            'errors' => ['The sync endpoint does not accept a feed. WordPress downloads the configured Feed URL.'],
        ], 400);
    }

    $result = percona_blog_sync_run(percona_blog_sync_settings()['feed_url']);
    $status = !empty($result['ok']) ? 200 : 422;

    return new WP_REST_Response($result, $status);
}

function percona_blog_sync_handle_manual(): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Sorry, you are not allowed to do that.', 'percona-blog-sync'));
    }
    check_admin_referer('percona_blog_sync_now');
    percona_blog_sync_run(percona_blog_sync_settings()['feed_url']);
    wp_safe_redirect(admin_url('tools.php?page=percona-blog-sync'));
    exit;
}

/**
 * WordPress always downloads the feed from the configured URL.
 * Callers cannot pass post content into this function.
 *
 * @return array<string, mixed>
 */
function percona_blog_sync_run(string $source_url): array
{
    $result = [
        'ok' => false,
        'created' => 0,
        'updated' => 0,
        'skipped' => 0,
        'locked' => 0,
        'unpublished' => 0,
        'errors' => [],
        'notes' => [],
        'finished_at' => gmdate('c'),
    ];

    if (get_transient(PERCONA_BLOG_SYNC_LOCK)) {
        $result['errors'][] = 'Sync is already running.';
        percona_blog_sync_store_result($result);
        return $result;
    }
    set_transient(PERCONA_BLOG_SYNC_LOCK, 1, 5 * MINUTE_IN_SECONDS);

    try {
        if ($source_url === '') {
            $result['errors'][] = 'Set a feed URL before syncing.';
            return $result;
        }
        if (!percona_blog_feed_feed_url_ok($source_url)) {
            $result['errors'][] = 'Feed URL must be https, http on localhost, or http on a private hostname.';
            return $result;
        }
        $pulled = percona_blog_sync_pull($source_url);
        if (is_wp_error($pulled)) {
            $result['errors'][] = $pulled->get_error_message();
            return $result;
        }
        $feed = $pulled;

        $errors = percona_blog_feed_validate($feed);
        if ($errors !== []) {
            $result['errors'] = $errors;
            return $result;
        }

        percona_blog_sync_require_media();
        $seen = [];
        foreach ($feed['posts'] as $post) {
            if (!is_array($post)) {
                continue;
            }
            $source_id = (string) ($post['id'] ?? '');
            if ($source_id === '') {
                continue;
            }
            $seen[$source_id] = true;
            $item = percona_blog_sync_apply_post($post, $feed, $source_url);
            $bucket = $item['bucket'];
            if (isset($result[$bucket])) {
                $result[$bucket]++;
            }
            foreach ($item['errors'] as $error) {
                $result['errors'][] = $error;
            }
            foreach ($item['notes'] as $note) {
                $result['notes'][] = $note;
            }
        }

        $result['notes'] = array_merge($result['notes'], percona_blog_sync_missing_notes($seen));
        $result['ok'] = $result['errors'] === [];
        return $result;
    } finally {
        delete_transient(PERCONA_BLOG_SYNC_LOCK);
        if (!isset($result['finished_at'])) {
            $result['finished_at'] = gmdate('c');
        }
        percona_blog_sync_store_result($result);
    }
}

/**
 * @return array<string, mixed>|WP_Error
 */
function percona_blog_sync_pull(string $url)
{
    $response = wp_remote_get(percona_blog_feed_fetch_url($url, gmdate('YmdHis')), [
        'timeout' => 60,
        'redirection' => 3,
        'headers' => ['Accept' => 'application/json'],
    ]);
    if (is_wp_error($response)) {
        return $response;
    }
    $code = (int) wp_remote_retrieve_response_code($response);
    if ($code !== 200) {
        return new WP_Error('percona_blog_http', 'Feed returned HTTP ' . $code . '.');
    }
    $body = (string) wp_remote_retrieve_body($response);
    if (strlen($body) > 20 * MB_IN_BYTES) {
        return new WP_Error('percona_blog_size', 'Feed is larger than 20 MB.');
    }
    $data = json_decode($body, true);
    if (!is_array($data)) {
        return new WP_Error('percona_blog_json', 'Feed is not JSON.');
    }

    return $data;
}

/**
 * @param array<string, mixed> $post
 * @param array<string, mixed> $feed
 * @param string $source_url
 * @return array{bucket: string, errors: list<string>, notes: list<string>}
 */
function percona_blog_sync_apply_post(array $post, array $feed, string $source_url): array
{
    $empty = ['bucket' => 'skipped', 'errors' => [], 'notes' => []];
    $source_id = (string) $post['id'];
    $existing_id = percona_blog_sync_find_id_by_source($source_id);
    if (!$existing_id) {
        $existing_id = percona_blog_sync_adopt_renamed($source_id, (string) ($post['slug'] ?? ''), $feed, $empty);
    }
    $hash = percona_blog_feed_hash($post);
    $previous = $existing_id ? (string) get_post_meta($existing_id, PERCONA_BLOG_META_HASH, true) : '';
    $settings = percona_blog_sync_settings();
    if (($post['status'] ?? 'publish') !== 'draft') {
        percona_blog_sync_sync_authors($post, $settings, $feed, $source_url, $empty);
    }
    $current_status = $existing_id ? (string) get_post_status($existing_id) : '';
    $stored_lock = $existing_id && (string) get_post_meta($existing_id, PERCONA_BLOG_META_LOCKED, true) === '1';
    if ($existing_id && percona_blog_feed_is_frozen($stored_lock)) {
        $empty['bucket'] = 'locked';
        return $empty;
    }

    if (($post['status'] ?? 'publish') === 'draft') {
        if (!$existing_id) {
            return $empty;
        }
        if (get_post_status($existing_id) === 'draft') {
            update_post_meta($existing_id, PERCONA_BLOG_META_HASH, $hash);
            return $empty;
        }
        $updated = wp_update_post(wp_slash([
            'ID' => $existing_id,
            'post_status' => 'draft',
        ]), true);
        if (is_wp_error($updated)) {
            $empty['errors'][] = $source_id . ': ' . $updated->get_error_message();
            return $empty;
        }
        update_post_meta($existing_id, PERCONA_BLOG_META_HASH, $hash);
        $empty['bucket'] = 'unpublished';
        $empty['notes'][] = $source_id . ' was moved to draft because the git post is draft.';
        return $empty;
    }

    $timestamp = strtotime((string) $post['date']);
    if ($timestamp === false) {
        $empty['errors'][] = $source_id . ' has an unreadable date.';
        return $empty;
    }
    $desired = percona_blog_sync_status($existing_id, (string) $settings['import_mode']);
    if ($previous !== '' && strlen($previous) === strlen($hash) && hash_equals($previous, $hash) && $current_status === $desired) {
        return $empty;
    }

    $author_id = percona_blog_sync_author_id($post, $settings);
    if ($author_id <= 0) {
        $empty['errors'][] = $source_id . ' has no WordPress user. The author profile could not be created, and no default author is set.';
        return $empty;
    }

    $slug = sanitize_title((string) $post['slug']);
    if ($slug === '' && !$existing_id) {
        $empty['errors'][] = $source_id . ' has an empty slug.';
        return $empty;
    }
    $keep_slug = true;
    if ($slug !== '') {
        $conflict = percona_blog_sync_find_id_by_slug($slug);
        if ($conflict && $conflict !== $existing_id) {
            $empty['errors'][] = 'Slug "' . $slug . '" already belongs to WordPress post ' . $conflict . '. ' . $source_id . ' was not ' . ($existing_id ? 'renamed.' : 'created.');
            if (!$existing_id) {
                return $empty;
            }
            $keep_slug = false;
        }
    }

    $status = $desired;
    $asset_base = percona_blog_sync_asset_base($feed, $source_url);
    $html = percona_blog_sync_absolutize_html((string) $post['html'], $asset_base);
    $html = wp_kses_post($html);
    $html = percona_blog_sync_wrap_html($html);

    $postarr = [
        'post_type' => 'post',
        'post_title' => wp_strip_all_tags((string) $post['title']),
        'post_content' => $html,
        'post_excerpt' => wp_strip_all_tags((string) ($post['excerpt'] ?? '')),
        'post_status' => $status,
        'post_author' => $author_id,
    ];
    if ($status === 'publish' && $current_status !== 'publish') {
        $published = gmdate('Y-m-d H:i:s', $timestamp);
        $postarr['post_date'] = get_date_from_gmt($published);
        $postarr['post_date_gmt'] = $published;
        $postarr['edit_date'] = true;
    }
    if ($keep_slug && $slug !== '') {
        $postarr['post_name'] = $slug;
    }
    if ($existing_id) {
        $postarr['ID'] = $existing_id;
    }
    $postarr = apply_filters('percona_blog_sync_postarr', $postarr, $post);

    $post_id = wp_insert_post(wp_slash($postarr), true);
    if (is_wp_error($post_id)) {
        $empty['errors'][] = $source_id . ': ' . $post_id->get_error_message();
        return $empty;
    }
    $post_id = (int) $post_id;

    $context = [
        'post_id' => $post_id,
        'asset_base' => $asset_base,
        'reference_url' => $source_url !== '' ? $source_url : $asset_base,
        'hosts' => percona_blog_feed_parse_hosts((string) $settings['image_hosts']),
        'sideload' => !empty($settings['sideload_images']),
        'map' => percona_blog_sync_media_map($post_id),
        'partial' => false,
        'notes' => [],
    ];
    $rewritten = percona_blog_feed_rewrite_image_srcs(
        (string) $post['html'],
        static function (string $src) use (&$context): ?string {
            return percona_blog_sync_map_image($src, $context);
        }
    );
    $rewritten = percona_blog_sync_wrap_html(wp_kses_post($rewritten));
    if ($rewritten !== $html) {
        wp_update_post(wp_slash([
            'ID' => $post_id,
            'post_content' => $rewritten,
        ]));
    }

    if (!empty($post['image']) && is_string($post['image'])) {
        $absolute = percona_blog_feed_absolute_url($post['image'], $asset_base);
        percona_blog_sync_map_image($post['image'], $context);
        if ($absolute !== '' && isset($context['map'][$absolute])) {
            set_post_thumbnail($post_id, (int) $context['map'][$absolute]);
        }
    }

    percona_blog_sync_assign_terms($post_id, $post, $settings, $empty);
    update_post_meta($post_id, PERCONA_BLOG_META_ID, $source_id);
    update_post_meta($post_id, PERCONA_BLOG_META_PATH, (string) ($post['path'] ?? ''));
    update_post_meta($post_id, PERCONA_BLOG_META_URL, (string) ($post['expected_url'] ?? ''));
    update_post_meta($post_id, PERCONA_BLOG_META_GIT_DATE, (string) ($post['date'] ?? ''));
    update_post_meta($post_id, PERCONA_BLOG_META_AUTHORS, wp_json_encode($post['authors'] ?? []));
    update_post_meta($post_id, PERCONA_BLOG_META_MEDIA, $context['map']);
    if (!$context['partial']) {
        update_post_meta($post_id, PERCONA_BLOG_META_HASH, $hash);
    } else {
        $empty['notes'][] = $source_id . ' imported, but an image failed. The next sync will retry it.';
    }
    $empty['notes'] = array_merge($empty['notes'], $context['notes']);
    $empty['bucket'] = $existing_id ? 'updated' : 'created';

    do_action('percona_blog_sync_after_post', $post_id, $post, $context['partial']);

    return $empty;
}

/**
 * @param array<string, mixed> $post
 * @param array<string, mixed> $settings
 */
/**
 * @param array<string, mixed> $post
 * @param array<string, mixed> $settings
 * @param array<string, mixed> $feed
 * @param array{bucket: string, errors: list<string>, notes: list<string>} $result
 */
function percona_blog_sync_sync_authors(array $post, array $settings, array $feed, string $source_url, array &$result): void
{
    $authors = $post['authors'] ?? [];
    if (!is_array($authors)) {
        return;
    }
    foreach ($authors as $author) {
        if (!is_array($author)) {
            continue;
        }
        percona_blog_sync_ensure_author($author, $settings, $feed, $source_url, $result);
    }
}

/**
 * @param array<string, mixed> $author
 * @param array<string, mixed> $settings
 * @param array<string, mixed> $feed
 * @param array{bucket: string, errors: list<string>, notes: list<string>} $result
 */
function percona_blog_sync_ensure_author(array $author, array $settings, array $feed, string $source_url, array &$result): int
{
    $slug = strtolower(trim((string) ($author['slug'] ?? '')));
    if ($slug === '') {
        return 0;
    }
    $parsed = percona_blog_feed_parse_author_map((string) $settings['author_map']);
    $mapped = 0;
    if (isset($parsed['map'][$slug])) {
        $candidate = get_userdata((int) $parsed['map'][$slug]);
        if ($candidate instanceof WP_User) {
            $mapped = (int) $candidate->ID;
        }
    }
    $nicename = percona_blog_feed_author_nicename($slug);
    if ($mapped === 0 && $nicename === '') {
        $result['notes'][] = $slug . ' is not an author id. Use name-surname, not name_surname or name.surname.';
        return 0;
    }
    $type = (string) ($author['type'] ?? '');

    $user = $mapped > 0 ? get_userdata($mapped) : percona_blog_sync_find_author_user($slug, $nicename, $type);
    if (!$user instanceof WP_User) {
        $email = percona_blog_feed_author_email($nicename);
        if (email_exists($email)) {
            $email = 'blog-author.' . $nicename . '.' . wp_generate_password(6, false) . '@users.percona.invalid';
        }
        if ($type === 'staff') {
            $result['notes'][] = $slug . ' was not found as ' . percona_blog_feed_staff_email($nicename) . '. The new profile uses a mailbox that cannot receive mail.';
        }
        $login = username_exists($nicename) ? 'blog-author-' . $nicename : $nicename;
        $created = wp_insert_user([
            'user_login' => $login,
            'user_nicename' => $nicename,
            'user_email' => $email,
            'user_pass' => wp_generate_password(32),
            'display_name' => (string) ($author['name'] ?? $nicename),
            'nickname' => (string) ($author['name'] ?? $nicename),
            'description' => wp_strip_all_tags((string) ($author['bio'] ?? '')),
            'role' => 'author',
        ]);
        if (is_wp_error($created)) {
            $result['notes'][] = $slug . ' was not created: ' . $created->get_error_message();
            return 0;
        }
        $user = get_userdata((int) $created);
        if (!$user instanceof WP_User) {
            return 0;
        }
        $result['notes'][] = $slug . ' is now WordPress user ' . $user->ID . ' at author/' . $user->user_nicename . '/. No mail was sent.';
    } else {
        $linked = (string) get_user_meta($user->ID, PERCONA_BLOG_USER_AUTHOR, true);
        $staff_email = percona_blog_feed_staff_email($nicename);
        if ($linked === '' && $type === 'staff' && $staff_email !== '' && strcasecmp((string) $user->user_email, $staff_email) === 0) {
            $result['notes'][] = $slug . ' matched the existing user ' . $user->user_email . '. No mail was sent.';
        }
        $profile = [
            'ID' => $user->ID,
            'display_name' => (string) ($author['name'] ?? $user->display_name),
            'nickname' => (string) ($author['name'] ?? $user->display_name),
        ];
        $bio = trim(wp_strip_all_tags((string) ($author['bio'] ?? '')));
        if ($bio !== '') {
            $profile['description'] = $bio;
        }
        wp_update_user($profile);
    }

    update_user_meta($user->ID, PERCONA_BLOG_USER_AUTHOR, $slug);
    update_user_meta($user->ID, '_percona_blog_author_type', (string) ($author['type'] ?? ''));
    update_user_meta($user->ID, '_percona_blog_role', (string) ($author['role'] ?? ''));
    update_user_meta($user->ID, '_percona_blog_company', (string) ($author['company'] ?? ''));
    update_user_meta($user->ID, '_percona_blog_github', (string) ($author['github'] ?? ''));
    update_user_meta($user->ID, '_percona_blog_linkedin', (string) ($author['linkedin'] ?? ''));
    update_user_meta($user->ID, '_percona_blog_bio', (string) ($author['bio'] ?? ''));
    percona_blog_sync_author_avatar($user->ID, $author, $settings, $feed, $source_url, $result);

    return (int) $user->ID;
}

function percona_blog_sync_find_author_user(string $slug, string $nicename, string $type = ''): ?WP_User
{
    $query = new WP_User_Query([
        'meta_key' => PERCONA_BLOG_USER_AUTHOR,
        'meta_value' => $slug,
        'number' => 1,
        'fields' => 'ID',
    ]);
    $found = $query->get_results();
    if (isset($found[0])) {
        $user = get_userdata((int) $found[0]);
        if ($user instanceof WP_User) {
            return $user;
        }
    }
    if ($type === 'staff' && $nicename !== '') {
        $by_email = get_user_by('email', percona_blog_feed_staff_email($nicename));
        if ($by_email instanceof WP_User) {
            return $by_email;
        }
    }
    if ($nicename === '') {
        return null;
    }
    $by_slug = get_user_by('slug', $nicename);

    return $by_slug instanceof WP_User ? $by_slug : null;
}

/**
 * @param array<string, mixed> $author
 * @param array<string, mixed> $settings
 * @param array<string, mixed> $feed
 * @param array{bucket: string, errors: list<string>, notes: list<string>} $result
 */
function percona_blog_sync_author_avatar(int $user_id, array $author, array $settings, array $feed, string $source_url, array &$result): void
{
    $image = trim((string) ($author['image'] ?? ''));
    if ($image === '') {
        return;
    }
    $asset_base = percona_blog_sync_asset_base($feed, $source_url);
    $absolute = percona_blog_feed_absolute_url($image, $asset_base);
    if ($absolute === '') {
        return;
    }
    $reference = $source_url !== '' ? $source_url : $asset_base;
    $hosts = percona_blog_feed_parse_hosts((string) $settings['image_hosts']);
    $allowed = percona_blog_feed_host_allowed($absolute, $hosts, $reference);
    $previous = (string) get_user_meta($user_id, PERCONA_BLOG_USER_AVATAR_SRC, true);
    $attachment_id = (int) get_user_meta($user_id, PERCONA_BLOG_USER_AVATAR, true);
    if ($previous === $absolute && ($attachment_id === 0 || wp_get_attachment_url($attachment_id))) {
        return;
    }
    if (empty($settings['sideload_images']) || !$allowed) {
        if (percona_blog_feed_is_public_https($absolute) || percona_blog_feed_is_loopback_url($absolute)) {
            update_user_meta($user_id, PERCONA_BLOG_USER_AVATAR_SRC, $absolute);
        }
        return;
    }
    $downloaded = media_sideload_image($absolute, 0, (string) ($author['name'] ?? ''), 'id');
    if (is_wp_error($downloaded)) {
        $result['notes'][] = (string) ($author['slug'] ?? 'author') . ' avatar was not copied: ' . $downloaded->get_error_message();
        if (percona_blog_feed_is_public_https($absolute)) {
            update_user_meta($user_id, PERCONA_BLOG_USER_AVATAR_SRC, $absolute);
        }
        return;
    }
    update_user_meta($user_id, PERCONA_BLOG_USER_AVATAR, (int) $downloaded);
    update_user_meta($user_id, PERCONA_BLOG_USER_AVATAR_SRC, $absolute);
}

/**
 * @param mixed $id_or_email
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function percona_blog_sync_avatar_data(array $args, $id_or_email): array
{
    $user = null;
    if ($id_or_email instanceof WP_User) {
        $user = $id_or_email;
    } elseif (is_numeric($id_or_email)) {
        $found = get_user_by('id', (int) $id_or_email);
        $user = $found instanceof WP_User ? $found : null;
    } elseif ($id_or_email instanceof WP_Post) {
        $found = get_user_by('id', (int) $id_or_email->post_author);
        $user = $found instanceof WP_User ? $found : null;
    } elseif ($id_or_email instanceof WP_Comment) {
        if ($id_or_email->user_id) {
            $found = get_user_by('id', (int) $id_or_email->user_id);
            $user = $found instanceof WP_User ? $found : null;
        }
    }
    if (!$user instanceof WP_User) {
        return $args;
    }
    $attachment_id = (int) get_user_meta($user->ID, PERCONA_BLOG_USER_AVATAR, true);
    if ($attachment_id > 0) {
        $local = wp_get_attachment_image_url($attachment_id, 'medium');
        if (is_string($local) && $local !== '') {
            $args['url'] = $local;
            $args['found_avatar'] = true;
            return $args;
        }
    }
    $remote = (string) get_user_meta($user->ID, PERCONA_BLOG_USER_AVATAR_SRC, true);
    if (percona_blog_feed_is_public_https($remote)) {
        $args['url'] = $remote;
        $args['found_avatar'] = true;
    }

    return $args;
}

function percona_blog_sync_author_id(array $post, array $settings): int
{
    $parsed = percona_blog_feed_parse_author_map((string) $settings['author_map']);
    $authors = $post['authors'] ?? [];
    if (is_array($authors)) {
        foreach ($authors as $author) {
            if (!is_array($author)) {
                continue;
            }
            $slug = strtolower(trim((string) ($author['slug'] ?? '')));
            if ($slug === '') {
                continue;
            }
            if (isset($parsed['map'][$slug])) {
                $mapped = get_userdata((int) $parsed['map'][$slug]);
                if ($mapped instanceof WP_User) {
                    return (int) $mapped->ID;
                }
            }
            $nicename = percona_blog_feed_author_nicename($slug);
            $user = percona_blog_sync_find_author_user($slug, $nicename, (string) ($author['type'] ?? ''));
            if ($user instanceof WP_User) {
                return (int) $user->ID;
            }
        }
    }

    $fallback = (int) $settings['default_author'];
    $user = $fallback > 0 ? get_userdata($fallback) : false;

    return $user instanceof WP_User ? (int) $user->ID : 0;
}

function percona_blog_sync_status(int $existing_id, string $mode): string
{
    if ($mode !== 'live') {
        if ($existing_id) {
            $current = get_post_status($existing_id);
            return is_string($current) && $current !== '' ? $current : 'draft';
        }

        return 'draft';
    }

    return 'publish';
}

/**
 * @param array<string, mixed> $feed
 */
function percona_blog_sync_asset_base(array $feed, string $source_url): string
{
    $base = isset($feed['asset_base']) && is_string($feed['asset_base']) ? rtrim($feed['asset_base'], '/') : '';
    if ($base !== '') {
        return $base;
    }
    if ($source_url === '') {
        return '';
    }

    return percona_blog_feed_directory_url($source_url);
}

function percona_blog_sync_absolutize_html(string $html, string $asset_base): string
{
    return percona_blog_feed_rewrite_image_srcs(
        $html,
        static function (string $src) use ($asset_base): ?string {
            $absolute = percona_blog_feed_absolute_url($src, $asset_base);
            if ($absolute === '') {
                return null;
            }
            if (percona_blog_feed_is_public_https($absolute) || percona_blog_feed_is_loopback_url($absolute)) {
                return $absolute;
            }

            return null;
        }
    );
}

function percona_blog_feed_is_loopback_url(string $url): bool
{
    $host = (string) parse_url($url, PHP_URL_HOST);

    return percona_blog_feed_is_loopback_host($host);
}

function percona_blog_sync_wrap_html(string $html): string
{
    if (str_contains($html, '<!-- wp:html -->')) {
        return $html;
    }

    return "<!-- wp:html -->\n" . $html . "\n<!-- /wp:html -->";
}

/**
 * @return array<string, int>
 */
function percona_blog_sync_media_map(int $post_id): array
{
    $stored = get_post_meta($post_id, PERCONA_BLOG_META_MEDIA, true);
    if (!is_array($stored)) {
        return [];
    }
    $map = [];
    foreach ($stored as $url => $attachment_id) {
        if (is_string($url) && (is_int($attachment_id) || ctype_digit((string) $attachment_id))) {
            $map[$url] = (int) $attachment_id;
        }
    }

    return $map;
}

/**
 * @param array<string, mixed> $context
 */
function percona_blog_sync_map_image(string $src, array &$context): ?string
{
    $absolute = percona_blog_feed_absolute_url($src, (string) $context['asset_base']);
    if ($absolute === '') {
        return null;
    }

    $reference = (string) $context['reference_url'];
    $download = !empty($context['sideload']) && percona_blog_feed_host_allowed(
        $absolute,
        $context['hosts'],
        $reference
    );
    $same_feed_host = percona_blog_feed_same_host($absolute, $reference);
    if (!$download) {
        if (percona_blog_feed_is_public_https($absolute) || percona_blog_feed_is_loopback_url($absolute) || $same_feed_host) {
            return $absolute;
        }
        $context['notes'][] = 'Removed an image that is not public https.';
        return null;
    }

    $host = (string) parse_url($absolute, PHP_URL_HOST);
    if (!$same_feed_host && !percona_blog_feed_is_loopback_url($absolute) && !percona_blog_feed_host_resolves_public($host)) {
        $context['partial'] = true;
        $context['notes'][] = 'Image host is not a public address.';
        return percona_blog_feed_is_public_https($absolute) ? $absolute : null;
    }

    if (isset($context['map'][$absolute])) {
        $local = wp_get_attachment_url((int) $context['map'][$absolute]);
        if (is_string($local) && $local !== '') {
            return $local;
        }
    }

    $attachment_id = media_sideload_image($absolute, (int) $context['post_id'], null, 'id');
    if (is_wp_error($attachment_id)) {
        $context['partial'] = true;
        $context['notes'][] = 'Image download failed: ' . $attachment_id->get_error_message();
        return $absolute;
    }

    $context['map'][$absolute] = (int) $attachment_id;
    $local = wp_get_attachment_url((int) $attachment_id);

    return is_string($local) && $local !== '' ? $local : $absolute;
}

/**
 * @param array<string, mixed> $post
 * @param array<string, mixed> $settings
 * @param array{bucket: string, errors: list<string>, notes: list<string>} $result
 */
function percona_blog_sync_assign_terms(int $post_id, array $post, array $settings, array &$result): void
{
    $category_ids = [];
    $categories = is_array($post['categories'] ?? null) ? $post['categories'] : [];
    foreach ($categories as $name) {
        $name = trim((string) $name);
        if ($name === '') {
            continue;
        }
        $term = get_term_by('name', $name, 'category');
        if (!$term instanceof WP_Term) {
            $result['notes'][] = 'Category "' . $name . '" is not in WordPress, so it was skipped.';
            continue;
        }
        $category_ids[] = (int) $term->term_id;
    }
    if ($category_ids !== []) {
        wp_set_post_categories($post_id, $category_ids, false);
    }

    $tags = [];
    $incoming = is_array($post['tags'] ?? null) ? $post['tags'] : [];
    foreach ($incoming as $tag) {
        $tag = trim((string) $tag);
        if ($tag === '') {
            continue;
        }
        if (empty($settings['create_tags']) && !get_term_by('name', $tag, 'post_tag')) {
            $result['notes'][] = 'Tag "' . $tag . '" is not in WordPress, so it was skipped.';
            continue;
        }
        $tags[] = $tag;
    }
    if ($tags !== []) {
        wp_set_post_tags($post_id, $tags, false);
    }
}

/**
 * @param array<string, mixed> $feed
 * @param array{bucket: string, errors: list<string>, notes: list<string>} $result
 */
function percona_blog_sync_adopt_renamed(string $source_id, string $slug, array $feed, array &$result): int
{
    $slug = sanitize_title($slug);
    if ($slug === '') {
        return 0;
    }
    $conflict = percona_blog_sync_find_id_by_slug($slug);
    if (!$conflict) {
        return 0;
    }
    $previous = (string) get_post_meta($conflict, PERCONA_BLOG_META_ID, true);
    $feed_ids = [];
    $posts = $feed['posts'] ?? [];
    if (is_array($posts)) {
        foreach ($posts as $item) {
            if (is_array($item) && isset($item['id']) && is_string($item['id']) && $item['id'] !== '') {
                $feed_ids[$item['id']] = true;
            }
        }
    }
    if (!percona_blog_feed_can_adopt($previous, $feed_ids, $source_id)) {
        return 0;
    }
    update_post_meta($conflict, PERCONA_BLOG_META_ID, $source_id);
    $result['notes'][] = $source_id . ' continues WordPress post ' . $conflict . ', previously ' . $previous . '.';

    return $conflict;
}

function percona_blog_sync_find_id_by_source(string $source_id): int
{
    $query = new WP_Query([
        'post_type' => 'post',
        'post_status' => 'any',
        'posts_per_page' => 1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'suppress_filters' => true,
        'meta_key' => PERCONA_BLOG_META_ID,
        'meta_value' => $source_id,
    ]);

    return isset($query->posts[0]) ? (int) $query->posts[0] : 0;
}

function percona_blog_sync_find_id_by_slug(string $slug): int
{
    $query = new WP_Query([
        'name' => $slug,
        'post_type' => 'post',
        'post_status' => 'any',
        'posts_per_page' => 1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'suppress_filters' => true,
    ]);

    return isset($query->posts[0]) ? (int) $query->posts[0] : 0;
}

/**
 * @param array<string, bool> $seen
 * @return list<string>
 */
function percona_blog_sync_missing_notes(array $seen): array
{
    $query = new WP_Query([
        'post_type' => 'post',
        'post_status' => 'any',
        'posts_per_page' => 500,
        'fields' => 'ids',
        'no_found_rows' => true,
        'suppress_filters' => true,
        'meta_key' => PERCONA_BLOG_META_ID,
    ]);
    $notes = [];
    foreach ($query->posts as $post_id) {
        $source_id = (string) get_post_meta((int) $post_id, PERCONA_BLOG_META_ID, true);
        if ($source_id === '' || isset($seen[$source_id])) {
            continue;
        }
        $notes[] = $source_id . ' is not in this feed and was left untouched. To unpublish, set draft: true and keep the file.';
        if (count($notes) >= 20) {
            break;
        }
    }

    return $notes;
}

function percona_blog_sync_require_media(): void
{
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
}

/**
 * @param array<string, mixed> $result
 */
function percona_blog_sync_store_result(array $result): void
{
    $result['errors'] = array_slice($result['errors'], 0, 50);
    $result['notes'] = array_slice($result['notes'], 0, 50);
    update_option(PERCONA_BLOG_SYNC_LAST_RUN, $result, false);
}

function percona_blog_sync_byline(string $name): string
{
    if (is_admin()) {
        return $name;
    }
    $settings = percona_blog_sync_settings();
    if (empty($settings['show_byline'])) {
        return $name;
    }
    $post_id = get_the_ID();
    if (!$post_id) {
        return $name;
    }
    $raw = get_post_meta($post_id, PERCONA_BLOG_META_AUTHORS, true);
    $authors = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($authors)) {
        return $name;
    }
    $names = [];
    foreach ($authors as $author) {
        if (is_array($author) && !empty($author['name']) && is_string($author['name'])) {
            $names[] = $author['name'];
        }
    }

    return $names !== [] ? implode(', ', $names) : $name;
}

function percona_blog_sync_lock_box(string $post_type, $post): void
{
    if ($post_type !== 'post' || !$post instanceof WP_Post) {
        return;
    }
    if ((string) get_post_meta($post->ID, PERCONA_BLOG_META_ID, true) === '') {
        return;
    }
    add_meta_box(
        'percona-blog-sync-lock',
        __('Git updates', 'percona-blog-sync'),
        'percona_blog_sync_render_lock_box',
        'post',
        'side',
        'high'
    );
}

function percona_blog_sync_render_lock_box(WP_Post $post): void
{
    wp_nonce_field('percona_blog_sync_lock', 'percona_blog_sync_lock_nonce');
    $locked = (string) get_post_meta($post->ID, PERCONA_BLOG_META_LOCKED, true) === '1';
    ?>
    <label>
        <input type="checkbox" name="percona_blog_locked" value="1" <?php checked($locked); ?>>
        <?php echo esc_html__('Block updates from git', 'percona-blog-sync'); ?>
    </label>
    <p class="description"><?php echo esc_html__('Turn this on after editing the post here. The git feed will leave it unchanged until you turn it off and save.', 'percona-blog-sync'); ?></p>
    <?php
}

function percona_blog_sync_save_lock(int $post_id, WP_Post $post): void
{
    if ($post->post_type !== 'post') {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!isset($_POST['percona_blog_sync_lock_nonce'])) {
        return;
    }
    $nonce = sanitize_text_field(wp_unslash((string) $_POST['percona_blog_sync_lock_nonce']));
    if (!wp_verify_nonce($nonce, 'percona_blog_sync_lock')) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }
    if ((string) get_post_meta($post_id, PERCONA_BLOG_META_ID, true) === '') {
        return;
    }
    if (!empty($_POST['percona_blog_locked'])) {
        update_post_meta($post_id, PERCONA_BLOG_META_LOCKED, '1');
        return;
    }
    delete_post_meta($post_id, PERCONA_BLOG_META_LOCKED);
}

function percona_blog_sync_admin_menu(): void
{
    add_management_page(
        __('Percona Blog Sync', 'percona-blog-sync'),
        __('Percona Blog Sync', 'percona-blog-sync'),
        'manage_options',
        'percona-blog-sync',
        'percona_blog_sync_render_page'
    );
}

function percona_blog_sync_register_settings(): void
{
    register_setting('percona_blog_sync', PERCONA_BLOG_SYNC_OPTION, [
        'type' => 'array',
        'sanitize_callback' => 'percona_blog_sync_sanitize_settings',
        'default' => percona_blog_sync_default_settings(),
    ]);
}

/**
 * @param mixed $input
 * @return array<string, mixed>
 */
function percona_blog_sync_sanitize_settings($input): array
{
    $previous = percona_blog_sync_settings();
    $clean = percona_blog_sync_default_settings();
    if (!is_array($input)) {
        return $previous;
    }

    $feed = isset($input['feed_url']) ? esc_url_raw(trim((string) $input['feed_url'])) : '';
    if ($feed !== '' && !percona_blog_feed_feed_url_ok($feed)) {
        add_settings_error(PERCONA_BLOG_SYNC_OPTION, 'feed_url', __('Feed URL must be https, or http on localhost.', 'percona-blog-sync'));
        $feed = (string) $previous['feed_url'];
    }
    $clean['feed_url'] = $feed;

    $secret = isset($input['sync_secret']) ? trim((string) $input['sync_secret']) : '';
    $clean['sync_secret'] = $secret === '' ? (string) $previous['sync_secret'] : $secret;

    $author = isset($input['default_author']) ? absint($input['default_author']) : 0;
    if ($author > 0 && !get_userdata($author)) {
        add_settings_error(PERCONA_BLOG_SYNC_OPTION, 'default_author', __('That default author does not exist.', 'percona-blog-sync'));
        $author = (int) $previous['default_author'];
    }
    $clean['default_author'] = $author;

    $parsed = percona_blog_feed_parse_author_map((string) ($input['author_map'] ?? ''));
    if ($parsed['invalid'] !== []) {
        add_settings_error(
            PERCONA_BLOG_SYNC_OPTION,
            'author_map',
            sprintf(
                /* translators: %s: rejected lines */
                __('Ignored author map lines: %s', 'percona-blog-sync'),
                implode('; ', $parsed['invalid'])
            )
        );
    }
    $lines = [];
    foreach ($parsed['map'] as $slug => $user_id) {
        $lines[] = $slug . '=' . $user_id;
    }
    $clean['author_map'] = implode("\n", $lines);

    $clean['import_mode'] = (isset($input['import_mode']) && $input['import_mode'] === 'live') ? 'live' : 'stage';
    $clean['sideload_images'] = empty($input['sideload_images']) ? 0 : 1;
    $clean['show_byline'] = empty($input['show_byline']) ? 0 : 1;
    $clean['create_tags'] = empty($input['create_tags']) ? 0 : 1;
    $clean['image_hosts'] = implode("\n", percona_blog_feed_parse_hosts((string) ($input['image_hosts'] ?? '')));

    return $clean;
}

function percona_blog_sync_render_page(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }
    $settings = percona_blog_sync_settings();
    $last = get_option(PERCONA_BLOG_SYNC_LAST_RUN, []);
    if (!is_array($last)) {
        $last = [];
    }
    ?>
    <div class="wrap">
        <h1><?php echo esc_html__('Percona Blog Sync', 'percona-blog-sync'); ?></h1>
        <p><?php echo esc_html__('Imports posts created by the percona/blog repository. Posts without the _percona_blog_id field are never modified.', 'percona-blog-sync'); ?></p>
        <?php settings_errors(PERCONA_BLOG_SYNC_OPTION); ?>
        <?php if ($last !== []) : ?>
            <h2><?php echo esc_html__('Last sync', 'percona-blog-sync'); ?></h2>
            <p>
                <?php
                echo esc_html(sprintf(
                    'ok=%s created=%d updated=%d skipped=%d locked=%d unpublished=%d at %s',
                    !empty($last['ok']) ? 'yes' : 'no',
                    (int) ($last['created'] ?? 0),
                    (int) ($last['updated'] ?? 0),
                    (int) ($last['skipped'] ?? 0),
                    (int) ($last['locked'] ?? 0),
                    (int) ($last['unpublished'] ?? 0),
                    (string) ($last['finished_at'] ?? '')
                ));
                ?>
            </p>
            <?php percona_blog_sync_render_lines($last['errors'] ?? [], __('Errors', 'percona-blog-sync')); ?>
            <?php percona_blog_sync_render_lines($last['notes'] ?? [], __('Notes', 'percona-blog-sync')); ?>
        <?php endif; ?>

        <form method="post" action="options.php">
            <?php settings_fields('percona_blog_sync'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="percona-blog-feed-url"><?php echo esc_html__('Feed URL', 'percona-blog-sync'); ?></label></th>
                    <td>
                        <input class="large-text" type="url" id="percona-blog-feed-url" name="<?php echo esc_attr(PERCONA_BLOG_SYNC_OPTION); ?>[feed_url]" value="<?php echo esc_attr((string) $settings['feed_url']); ?>">
                        <p class="description"><?php echo esc_html__('Example: https://raw.githubusercontent.com/dbazhenov/percona-test-blog-repo/feed/wordpress.json', 'percona-blog-sync'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="percona-blog-secret"><?php echo esc_html__('Sync secret', 'percona-blog-sync'); ?></label></th>
                    <td>
                        <input class="regular-text" type="password" id="percona-blog-secret" name="<?php echo esc_attr(PERCONA_BLOG_SYNC_OPTION); ?>[sync_secret]" value="" autocomplete="new-password">
                        <p class="description"><?php echo esc_html__('Leave blank to keep the current secret. GitHub sends it as X-Percona-Blog-Secret to ask WordPress to download the Feed URL. The endpoint does not accept a feed in the request.', 'percona-blog-sync'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="percona-blog-mode"><?php echo esc_html__('Import mode', 'percona-blog-sync'); ?></label></th>
                    <td>
                        <select id="percona-blog-mode" name="<?php echo esc_attr(PERCONA_BLOG_SYNC_OPTION); ?>[import_mode]">
                            <option value="stage" <?php selected($settings['import_mode'], 'stage'); ?>><?php echo esc_html__('Stage: new posts stay drafts', 'percona-blog-sync'); ?></option>
                            <option value="live" <?php selected($settings['import_mode'], 'live'); ?>><?php echo esc_html__('Live: a merged post is published', 'percona-blog-sync'); ?></option>
                        </select>
                        <p class="description"><?php echo esc_html__('Live publishes a post after its GitHub review. The publication date is the one the workflow writes into the post when that build succeeds. A later sync does not move it.', 'percona-blog-sync'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php echo esc_html__('Default author', 'percona-blog-sync'); ?></th>
                    <td>
                        <?php
                        wp_dropdown_users([
                            'name' => PERCONA_BLOG_SYNC_OPTION . '[default_author]',
                            'selected' => (int) $settings['default_author'],
                            'show_option_none' => __('Select a user', 'percona-blog-sync'),
                            'option_none_value' => '0',
                        ]);
                        ?>
                        <p class="description"><?php echo esc_html__('Used only when an author profile could not be created. The plugin otherwise creates the author page itself.', 'percona-blog-sync'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="percona-blog-authors"><?php echo esc_html__('Author map', 'percona-blog-sync'); ?></label></th>
                    <td>
                        <textarea class="large-text code" rows="6" id="percona-blog-authors" name="<?php echo esc_attr(PERCONA_BLOG_SYNC_OPTION); ?>[author_map]"><?php echo esc_textarea((string) $settings['author_map']); ?></textarea>
                        <p class="description"><?php echo esc_html__('Optional. slug=wordpress-user-id uses that existing account instead of creating one. The first author is the post author.', 'percona-blog-sync'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="percona-blog-hosts"><?php echo esc_html__('Image hosts', 'percona-blog-sync'); ?></label></th>
                    <td>
                        <textarea class="large-text code" rows="4" id="percona-blog-hosts" name="<?php echo esc_attr(PERCONA_BLOG_SYNC_OPTION); ?>[image_hosts]"><?php echo esc_textarea((string) $settings['image_hosts']); ?></textarea>
                        <p class="description"><?php echo esc_html__('The plugin downloads images only from these hosts, plus the feed host. Other https images stay as links in the article.', 'percona-blog-sync'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php echo esc_html__('Options', 'percona-blog-sync'); ?></th>
                    <td>
                        <label><input type="checkbox" name="<?php echo esc_attr(PERCONA_BLOG_SYNC_OPTION); ?>[sideload_images]" value="1" <?php checked(!empty($settings['sideload_images'])); ?>> <?php echo esc_html__('Copy images into the media library', 'percona-blog-sync'); ?></label><br>
                        <label><input type="checkbox" name="<?php echo esc_attr(PERCONA_BLOG_SYNC_OPTION); ?>[create_tags]" value="1" <?php checked(!empty($settings['create_tags'])); ?>> <?php echo esc_html__('Create tags that do not exist yet', 'percona-blog-sync'); ?></label><br>
                        <label><input type="checkbox" name="<?php echo esc_attr(PERCONA_BLOG_SYNC_OPTION); ?>[show_byline]" value="1" <?php checked(!empty($settings['show_byline'])); ?>> <?php echo esc_html__('Show author names from git on the public site', 'percona-blog-sync'); ?></label>
                    </td>
                </tr>
            </table>
            <?php submit_button(__('Save settings', 'percona-blog-sync')); ?>
        </form>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('percona_blog_sync_now'); ?>
            <input type="hidden" name="action" value="percona_blog_sync_now">
            <?php submit_button(__('Sync now', 'percona-blog-sync'), 'secondary'); ?>
        </form>
    </div>
    <?php
}

/**
 * @param mixed $lines
 */
function percona_blog_sync_render_lines($lines, string $heading): void
{
    if (!is_array($lines) || $lines === []) {
        return;
    }
    echo '<h3>' . esc_html($heading) . '</h3><ul>';
    foreach ($lines as $line) {
        echo '<li>' . esc_html((string) $line) . '</li>';
    }
    echo '</ul>';
}

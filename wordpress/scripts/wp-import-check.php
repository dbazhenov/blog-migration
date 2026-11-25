<?php
/**
 * One-shot check for the local Docker site. Run inside wp-cli:
 * wp eval-file /tmp/wp-import-check.php
 */

$settings = percona_blog_sync_default_settings();
$settings['feed_url'] = 'http://feed:8000/wordpress.json';
$settings['default_author'] = 1;
$settings['import_mode'] = 'stage';
$settings['sideload_images'] = 1;
update_option(PERCONA_BLOG_SYNC_OPTION, $settings);

if (!term_exists('MySQL', 'category')) {
    wp_insert_term('MySQL', 'category');
}

$legacy = get_page_by_path('legacy-stays', OBJECT, 'post');
if ($legacy instanceof WP_Post) {
    $legacy_id = (int) $legacy->ID;
    wp_update_post([
        'ID' => $legacy_id,
        'post_content' => 'do not touch',
        'post_status' => 'publish',
    ]);
} else {
    $legacy_id = wp_insert_post([
        'post_title' => 'Legacy stays',
        'post_content' => 'do not touch',
        'post_status' => 'publish',
        'post_name' => 'legacy-stays',
        'post_type' => 'post',
    ], true);
}

$fail = false;

function percona_blog_smoke_check(bool $ok, string $message): void
{
    global $fail;
    if ($ok) {
        fwrite(STDOUT, "ok {$message}\n");
        return;
    }
    fwrite(STDERR, "FAIL {$message}\n");
    $fail = true;
}

function percona_blog_smoke_find(string $source_id): ?WP_Post
{
    $query = new WP_Query([
        'post_type' => 'post',
        'post_status' => 'any',
        'posts_per_page' => 1,
        'meta_key' => '_percona_blog_id',
        'meta_value' => $source_id,
    ]);
    $post = $query->posts[0] ?? null;

    return $post instanceof WP_Post ? $post : null;
}

$result = percona_blog_sync_run($settings['feed_url']);
fwrite(STDOUT, wp_json_encode($result, JSON_PRETTY_PRINT) . "\n");

$legacy = get_post($legacy_id);
percona_blog_smoke_check($legacy instanceof WP_Post && $legacy->post_content === 'do not touch', 'legacy content unchanged');
percona_blog_smoke_check((string) get_post_meta((int) $legacy_id, '_percona_blog_id', true) === '', 'legacy post was not claimed');

$mysql = percona_blog_smoke_find('2026-11-10-mysql-connection-pool');
percona_blog_smoke_check($mysql instanceof WP_Post, 'mysql post created');
if ($mysql instanceof WP_Post) {
    percona_blog_smoke_check($mysql->post_name === 'mysql-connection-pool', 'mysql slug is ' . $mysql->post_name);
    percona_blog_smoke_check($mysql->post_status === 'draft', 'new post stays a draft in stage mode, status is ' . $mysql->post_status);
    percona_blog_smoke_check(str_contains($mysql->post_content, 'Threads_connected'), 'code fence reached WordPress');
    $categories = wp_get_post_categories($mysql->ID, ['fields' => 'names']);
    percona_blog_smoke_check(in_array('MySQL', $categories, true), 'MySQL category assigned');
}

$hello = percona_blog_smoke_find('2026-11-10-hello-percona-blog');
percona_blog_smoke_check($hello instanceof WP_Post, 'hello post created');
if ($hello instanceof WP_Post) {
    $kept = str_contains($hello->post_content, 'hello-percona-blog.png') || has_post_thumbnail($hello->ID);
    percona_blog_smoke_check($kept, 'hello image kept or copied into the media library');
}

$stubs = get_posts([
    'post_type' => 'post',
    'post_status' => 'any',
    'meta_key' => '_percona_blog_id',
    'meta_value' => '2026-11-11-draft-not-in-feed',
]);
percona_blog_smoke_check($stubs === [], 'unpublished draft did not create a WordPress post');
percona_blog_smoke_check($result['errors'] === [], 'sync reported no errors');

exit($fail ? 1 : 0);

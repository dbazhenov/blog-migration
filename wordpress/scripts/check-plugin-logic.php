<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/plugin/percona-blog-sync/includes/feed.php';

$failed = 0;

function expect(bool $condition, string $message): void
{
    global $failed;
    if ($condition) {
        return;
    }
    fwrite(STDERR, "FAIL {$message}\n");
    $failed++;
}

expect(
    percona_blog_feed_directory_url('https://percona.github.io/blog/wordpress.json') === 'https://percona.github.io/blog',
    'directory of a project-site feed'
);
expect(
    percona_blog_feed_fetch_url('https://raw.githubusercontent.com/dbazhenov/percona-test-blog-repo/feed/wordpress.json', '20261111220000') === 'https://raw.githubusercontent.com/dbazhenov/percona-test-blog-repo/feed/wordpress.json?percona_blog=20261111220000',
    'raw feed download bypasses the branch cache'
);
expect(
    percona_blog_feed_fetch_url('https://raw.githubusercontent.com/dbazhenov/percona-test-blog-repo/feed/wordpress.json?x=1', '20261111220000') === 'https://raw.githubusercontent.com/dbazhenov/percona-test-blog-repo/feed/wordpress.json?x=1&percona_blog=20261111220000',
    'raw feed download keeps an existing query'
);
expect(
    percona_blog_feed_fetch_url('http://feed:8000/wordpress.json', '20261111220000') === 'http://feed:8000/wordpress.json',
    'local feed download stays unchanged'
);
expect(
    percona_blog_feed_directory_url('http://127.0.0.1:8000/wordpress.json') === 'http://127.0.0.1:8000',
    'directory of a local feed'
);
expect(
    percona_blog_feed_absolute_url('/images/a.png', 'https://percona.github.io/blog') === 'https://percona.github.io/blog/images/a.png',
    'root-relative image joins the asset base'
);
expect(
    percona_blog_feed_absolute_url('images/a.png', 'https://percona.github.io/blog') === 'https://percona.github.io/blog/images/a.png',
    'relative image joins the asset base'
);
expect(
    percona_blog_feed_absolute_url('https://cdn.example/a.png', 'https://percona.github.io/blog') === 'https://cdn.example/a.png',
    'absolute image is unchanged'
);
expect(
    percona_blog_feed_absolute_url('//cdn.example/a.png', 'https://percona.github.io/blog') === 'https://cdn.example/a.png',
    'protocol-relative image becomes https'
);

expect(percona_blog_feed_asset_base_ok('https://percona.github.io/blog'), 'public asset base');
expect(!percona_blog_feed_asset_base_ok('http://127.0.0.1:8000'), 'json asset base cannot be loopback');
expect(!percona_blog_feed_asset_base_ok('https://169.254.169.254/latest'), 'link-local asset base is rejected');
expect(percona_blog_feed_feed_url_ok('http://127.0.0.1:8000/wordpress.json'), 'admin may point the pull URL at localhost');
expect(!percona_blog_feed_feed_url_ok('http://percona.github.io/blog/wordpress.json'), 'remote feed must be https');

$hosts = ['percona.github.io'];
$remote = 'https://percona.github.io/blog/wordpress.json';
$local = 'http://127.0.0.1:8000/wordpress.json';
expect(percona_blog_feed_host_allowed('https://percona.github.io/images/a.png', $hosts, $remote), 'listed https host');
expect(!percona_blog_feed_host_allowed('http://percona.github.io/images/a.png', $hosts, $remote), 'listed host still needs https');
expect(!percona_blog_feed_host_allowed('https://evil.example/a.png', $hosts, $remote), 'unlisted host');
expect(!percona_blog_feed_host_allowed('http://127.0.0.1/a.png', $hosts, $remote), 'loopback blocked for a remote feed');
expect(percona_blog_feed_host_allowed('http://127.0.0.1/a.png', $hosts, $local), 'loopback allowed when the feed itself is local');
expect(percona_blog_feed_host_allowed('http://feed.internal/images/a.png', [], 'http://feed.internal/wordpress.json'), 'image host may match an http feed the admin configured');
expect(!percona_blog_feed_host_allowed('http://evil.example/a.png', [], 'http://feed.internal/wordpress.json'), 'a different http host is not the feed');
expect(percona_blog_feed_same_host('http://feed.internal/images/a.png', 'http://feed.internal/wordpress.json'), 'same host');
expect(!percona_blog_feed_host_allowed('https://169.254.169.254/latest', ['169.254.169.254'], $remote), 'listing a link-local address does not allow it');
expect(percona_blog_feed_is_blocked_ip('10.1.2.3'), 'private ip');
expect(percona_blog_feed_is_blocked_ip('169.254.169.254'), 'link-local ip');
expect(!percona_blog_feed_is_blocked_ip('8.8.8.8'), 'public ip');

$parsed = percona_blog_feed_parse_author_map("alex-example=12\nbad line\n# comment\nSam-Sample: 34\nandrea-gnemmi=7\n");
expect($parsed['map'] === ['alex-example' => 12, 'sam-sample' => 34, 'andrea-gnemmi' => 7], 'author map parses slug and user id');
expect($parsed['invalid'] === ['bad line'], 'author map reports a bad line');
expect(percona_blog_feed_parse_hosts("percona.github.io\nbad host\nwww.percona.com") === ['percona.github.io', 'www.percona.com'], 'image hosts');

$left = ['title' => 'A', 'id' => 'a'];
$right = ['id' => 'a', 'title' => 'A'];
expect(percona_blog_feed_author_nicename('pablo-svampa') === 'pablo-svampa', 'author id is the WordPress nicename');
expect(percona_blog_feed_author_nicename('andrea_gnemmi') === '', 'an underscore is not rewritten into a nicename');
expect(percona_blog_feed_staff_email('pablo-svampa') === 'pablo.svampa@percona.com', 'a staff id becomes a dotted mailbox');
expect(percona_blog_feed_staff_email('wayne') === 'wayne@percona.com', 'a single-name staff id has no extra dot');
expect(percona_blog_feed_staff_email('andrea_gnemmi') === '', 'a staff lookup rejects an id WordPress would not use');
expect(percona_blog_feed_author_email('andrea-gnemmi') === 'blog-author.andrea-gnemmi@users.percona.invalid', 'a community author gets an undeliverable mailbox');
expect(percona_blog_feed_is_frozen(true), 'the WordPress checkbox blocks git');
expect(!percona_blog_feed_is_frozen(false), 'without that checkbox git may update a published post');
expect(percona_blog_feed_can_adopt('old-id', ['new-id' => true], 'new-id'), 'a renamed file keeps the post when the old id left the feed');
expect(!percona_blog_feed_can_adopt('', ['new-id' => true], 'new-id'), 'a legacy post is not adopted by slug');
expect(!percona_blog_feed_can_adopt('still-here', ['still-here' => true, 'new-id' => true], 'new-id'), 'a slug still used by another feed id is not stolen');
expect(percona_blog_feed_hash($left) === percona_blog_feed_hash($right), 'hash ignores key order');
expect(percona_blog_feed_hash($left) !== percona_blog_feed_hash(['id' => 'a', 'title' => 'B']), 'hash changes with content');

$errors = percona_blog_feed_validate([
    'version' => 1,
    'asset_base' => 'https://percona.github.io/blog',
    'posts' => [
        ['id' => 'draft-1', 'status' => 'draft'],
        [
            'id' => 'post-1',
            'status' => 'publish',
            'slug' => 'post-1',
            'title' => 'Post',
            'date' => '2026-11-10T17:00:00Z',
            'html' => '<p>Hi</p>',
        ],
    ],
]);
expect($errors === [], 'a valid feed has no errors: ' . implode('; ', $errors));
expect(percona_blog_feed_validate(['version' => 2, 'posts' => []]) !== [], 'unknown version');
expect(percona_blog_feed_validate([
    'version' => 1,
    'asset_base' => 'http://127.0.0.1',
    'posts' => [],
]) !== [], 'loopback asset base in the feed');
expect(percona_blog_feed_validate([
    'version' => 1,
    'posts' => [['status' => 'publish', 'id' => 'x']],
]) !== [], 'publish post needs its body fields');

$html = '<p>Hi</p><p><img src="/images/a.png" alt="Diagram"></p>';
$rewritten = percona_blog_feed_rewrite_image_srcs(
    $html,
    static function (string $src): string {
        expect($src === '/images/a.png', 'mapper receives the authored src');
        return 'https://cdn.example/a.png';
    }
);
expect(str_contains($rewritten, 'src="https://cdn.example/a.png"'), 'src rewritten');
expect(str_contains($rewritten, 'alt="Diagram"'), 'alt kept');
expect(!str_contains($rewritten, 'percona-blog-root'), 'wrapper is not saved');

$stripped = percona_blog_feed_rewrite_image_srcs(
    '<img src="http://169.254.169.254/latest" alt="nope">',
    static fn (): ?string => null
);
expect(!str_contains($stripped, '169.254.169.254'), 'unsafe src removed');

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}

fwrite(STDOUT, "plugin helpers ok\n");

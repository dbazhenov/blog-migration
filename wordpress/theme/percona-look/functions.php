<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('after_setup_theme', 'percona_look_setup');
add_action('wp_enqueue_scripts', 'percona_look_assets');
add_action('pre_get_posts', 'percona_look_preview_query');
add_filter('posts_where', 'percona_look_preview_statuses', 20, 2);
add_filter('document_title_parts', 'percona_look_document_title');
add_filter('post_link', 'percona_look_post_link', 10, 2);
add_filter('excerpt_length', static function (): int {
    return 32;
});

function percona_look_setup(): void
{
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', ['search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script']);
    add_image_size('percona-card', 840, 441, true);
}

function percona_look_assets(): void
{
    $style = get_stylesheet_directory() . '/style.css';
    wp_enqueue_style('percona-look', get_stylesheet_uri(), [], (string) filemtime($style));
    wp_enqueue_style(
        'percona-look-fonts',
        'https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;700&display=swap',
        [],
        null
    );
    $script = get_template_directory() . '/assets/preview.js';
    wp_enqueue_script('percona-look', get_template_directory_uri() . '/assets/preview.js', [], (string) filemtime($script), true);
    $mermaid = get_template_directory() . '/assets/mermaid.js';
    wp_enqueue_script('percona-mermaid', get_template_directory_uri() . '/assets/mermaid.js', [], (string) filemtime($mermaid), true);
    wp_script_add_data('percona-mermaid', 'type', 'module');
}

function percona_look_post_link(string $permalink, WP_Post $post): string
{
    if ($post->post_name === '' || !in_array($post->post_status, ['draft', 'future', 'pending'], true)) {
        return $permalink;
    }

    return home_url(user_trailingslashit($post->post_name));
}

function percona_look_document_title(array $parts): array
{
    $parts['site'] = 'Percona';
    if (is_home()) {
        $parts['title'] = 'Blog';
    }

    return $parts;
}

function percona_look_has_imported(): bool
{
    static $has = null;
    if ($has !== null) {
        return $has;
    }

    global $wpdb;
    $count = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s",
        '_percona_blog_id'
    ));
    $has = $count > 0;

    return $has;
}

function percona_look_preview_query(WP_Query $query): void
{
    if (is_admin() || !$query->is_main_query()) {
        return;
    }

    $list = $query->is_home() || $query->is_category() || $query->is_tag() || $query->is_search() || $query->is_author() || $query->is_date();
    $single = !$query->is_page() && ($query->is_singular('post') || !empty($query->query_vars['p']) || (!empty($query->query_vars['name']) && empty($query->query_vars['pagename'])));
    if (!$list && !$single) {
        return;
    }

    $query->set('percona_look_preview', 1);
    $query->set('post_status', ['publish', 'draft', 'future']);
    if ($list) {
        $query->set('posts_per_page', 12);
        $query->set('ignore_sticky_posts', true);
        if (percona_look_has_imported()) {
            $meta = [[
                'key' => '_percona_blog_id',
                'compare' => 'EXISTS',
            ]];
            $author = isset($_GET['percona_author']) ? sanitize_text_field(wp_unslash($_GET['percona_author'])) : '';
            if ($author !== '') {
                $meta[] = [
                    'key' => '_percona_blog_authors',
                    'value' => $author,
                    'compare' => 'LIKE',
                ];
            }
            $query->set('meta_query', $meta);
        }
    }
}

function percona_look_preview_statuses(string $where, WP_Query $query): string
{
    if (is_admin() || !$query->get('percona_look_preview')) {
        return $where;
    }

    global $wpdb;
    $posts = $wpdb->posts;

    return str_replace(
        "{$posts}.post_status = 'publish'",
        "{$posts}.post_status IN ('publish','draft','future')",
        $where
    );
}

/**
 * @return list<array<string, mixed>>
 */
function percona_look_feed_posts(): array
{
    static $posts = null;
    if ($posts !== null) {
        return $posts;
    }

    $cached = get_transient('percona_look_feed');
    if (is_array($cached)) {
        $posts = $cached;

        return $posts;
    }

    $response = wp_remote_get('http://feed:8000/wordpress.json', ['timeout' => 4]);
    $decoded = [];
    if (!is_wp_error($response)) {
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if (is_array($body) && isset($body['posts']) && is_array($body['posts'])) {
            foreach ($body['posts'] as $post) {
                if (is_array($post)) {
                    $decoded[] = $post;
                }
            }
        }
    }

    set_transient('percona_look_feed', $decoded, $decoded === [] ? MINUTE_IN_SECONDS : 5 * MINUTE_IN_SECONDS);
    $posts = $decoded;

    return $posts;
}

/**
 * @return array<string, mixed>|null
 */
function percona_look_feed_entry(WP_Post $post): ?array
{
    $source = (string) get_post_meta($post->ID, '_percona_blog_id', true);
    $slug = (string) $post->post_name;
    foreach (percona_look_feed_posts() as $entry) {
        $id = isset($entry['id']) && is_string($entry['id']) ? $entry['id'] : '';
        $entry_slug = isset($entry['slug']) && is_string($entry['slug']) ? $entry['slug'] : '';
        if (($source !== '' && $id === $source) || ($slug !== '' && $entry_slug === $slug)) {
            return $entry;
        }
    }

    return null;
}

function percona_look_asset_base(): string
{
    $base = getenv('PERCONA_ASSET_BASE');
    if (!is_string($base) || $base === '') {
        $base = 'http://localhost:8099';
    }

    return rtrim($base, '/');
}

function percona_look_asset_url(string $src): string
{
    $src = trim($src);
    if ($src === '') {
        return '';
    }
    $base = percona_look_asset_base();
    if (str_starts_with($src, 'http://feed:8000')) {
        return $base . substr($src, strlen('http://feed:8000'));
    }
    if (str_starts_with($src, '/blog/')) {
        return $base . $src;
    }

    return $src;
}

function percona_look_rewrite_assets(string $html): string
{
    $base = percona_look_asset_base();
    $html = str_replace('http://feed:8000', $base, $html);

    return (string) preg_replace('#(src=["\'])/blog/#', '$1' . $base . '/blog/', $html);
}

/**
 * @return list<string>
 */
function percona_look_author_names(WP_Post $post): array
{
    $names = [];
    $raw = get_post_meta($post->ID, '_percona_blog_authors', true);
    $authors = is_string($raw) ? json_decode($raw, true) : null;
    if (is_array($authors)) {
        foreach ($authors as $author) {
            if (is_array($author) && !empty($author['name']) && is_string($author['name'])) {
                $names[] = $author['name'];
            }
        }
    }
    if ($names === []) {
        $entry = percona_look_feed_entry($post);
        if (is_array($entry) && isset($entry['authors']) && is_array($entry['authors'])) {
            foreach ($entry['authors'] as $author) {
                if (is_array($author) && !empty($author['name']) && is_string($author['name'])) {
                    $names[] = $author['name'];
                }
            }
        }
    }
    if ($names === []) {
        $fallback = get_the_author_meta('display_name', (int) $post->post_author);
        if (is_string($fallback) && $fallback !== '') {
            $names[] = $fallback;
        }
    }

    return $names;
}

function percona_look_byline(WP_Post $post): string
{
    return implode(', ', percona_look_author_names($post));
}

function percona_look_author_user(string $slug): ?WP_User
{
    $slug = strtolower(trim($slug));
    if ($slug === '') {
        return null;
    }
    $query = new WP_User_Query([
        'meta_key' => '_percona_blog_author_id',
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
    $by_slug = get_user_by('slug', $slug);

    return $by_slug instanceof WP_User ? $by_slug : null;
}

function percona_look_author_image_url(string $src): string
{
    $src = trim($src);
    if ($src === '') {
        return '';
    }
    if (str_starts_with($src, '/')) {
        return percona_look_asset_base() . $src;
    }

    return percona_look_asset_url($src);
}

function percona_look_author_text(?WP_User $user, string $meta_key, string $fallback): string
{
    if ($user instanceof WP_User) {
        $stored = trim((string) get_user_meta($user->ID, $meta_key, true));
        if ($stored !== '') {
            return $stored;
        }
    }

    return trim($fallback);
}

/**
 * Author cards from the profile the sync plugin stored.
 *
 * @return list<array{name: string, url: string, role: string, company: string, bio: string, linkedin: string, github: string, avatar: string}>
 */
function percona_look_post_authors(WP_Post $post): array
{
    $raw = get_post_meta($post->ID, '_percona_blog_authors', true);
    $authors = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($authors) || $authors === []) {
        $entry = percona_look_feed_entry($post);
        $authors = is_array($entry) && isset($entry['authors']) && is_array($entry['authors']) ? $entry['authors'] : [];
    }

    $cards = [];
    foreach ($authors as $author) {
        if (!is_array($author)) {
            continue;
        }
        $slug = strtolower(trim((string) ($author['slug'] ?? $author['id'] ?? '')));
        $user = percona_look_author_user($slug);
        $name = $user instanceof WP_User ? trim((string) $user->display_name) : '';
        if ($name === '') {
            $name = trim((string) ($author['name'] ?? ''));
        }
        if ($name === '') {
            continue;
        }
        $avatar = '';
        if ($user instanceof WP_User) {
            $attachment_id = (int) get_user_meta($user->ID, '_percona_blog_avatar_id', true);
            if ($attachment_id > 0) {
                $local = wp_get_attachment_image_url($attachment_id, 'medium');
                if (is_string($local) && $local !== '') {
                    $avatar = $local;
                }
            }
            if ($avatar === '') {
                $avatar = percona_look_author_image_url((string) get_user_meta($user->ID, '_percona_blog_avatar_src', true));
            }
        }
        if ($avatar === '') {
            $avatar = percona_look_author_image_url((string) ($author['image'] ?? ''));
        }
        $cards[] = [
            'name' => $name,
            'url' => $user instanceof WP_User ? get_author_posts_url($user->ID) : '',
            'role' => percona_look_author_text($user, '_percona_blog_role', (string) ($author['role'] ?? '')),
            'company' => percona_look_author_text($user, '_percona_blog_company', (string) ($author['company'] ?? '')),
            'bio' => percona_look_author_text($user, '_percona_blog_bio', (string) ($author['bio'] ?? '')),
            'linkedin' => percona_look_author_text($user, '_percona_blog_linkedin', (string) ($author['linkedin'] ?? '')),
            'github' => percona_look_author_text($user, '_percona_blog_github', (string) ($author['github'] ?? '')),
            'avatar' => $avatar,
        ];
    }

    return $cards;
}

/**
 * @return list<string>
 */
function percona_look_categories(WP_Post $post): array
{
    $names = [];
    foreach (get_the_category($post->ID) as $category) {
        if ($category->slug !== 'uncategorized') {
            $names[] = $category->name;
        }
    }
    if ($names === []) {
        $entry = percona_look_feed_entry($post);
        if (is_array($entry) && isset($entry['categories']) && is_array($entry['categories'])) {
            foreach ($entry['categories'] as $name) {
                if (is_string($name) && trim($name) !== '') {
                    $names[] = trim($name);
                }
            }
        }
    }

    return $names;
}

function percona_look_kicker(WP_Post $post): string
{
    $names = percona_look_categories($post);

    return $names[0] ?? 'Blog';
}

function percona_look_cover_src(WP_Post $post): string
{
    $thumb = get_the_post_thumbnail_url($post, 'large');
    if (is_string($thumb) && $thumb !== '') {
        return percona_look_asset_url($thumb);
    }

    $content = (string) $post->post_content;
    if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $content, $match) === 1) {
        return percona_look_asset_url($match[1]);
    }

    $entry = percona_look_feed_entry($post);
    if (is_array($entry) && !empty($entry['image']) && is_string($entry['image'])) {
        return percona_look_asset_url($entry['image']);
    }

    return '';
}

function percona_look_article_html(WP_Post $post): string
{
    $entry = percona_look_feed_entry($post);
    $html = is_array($entry) && !empty($entry['html']) && is_string($entry['html'])
        ? $entry['html']
        : (string) $post->post_content;
    $html = percona_look_rewrite_assets($html);
    $html = (string) preg_replace('/<p>\s*<img\b[^>]*>\s*<\/p>|<img\b[^>]*>/i', '', $html, 1);

    return wp_kses_post($html);
}

/**
 * @return array{authors: list<string>, categories: list<string>}
 */
function percona_look_filter_options(): array
{
    $args = [
        'post_type' => 'post',
        'post_status' => ['publish', 'draft', 'future'],
        'posts_per_page' => 100,
        'suppress_filters' => true,
    ];
    if (percona_look_has_imported()) {
        $args['meta_key'] = '_percona_blog_id';
    }
    $posts = get_posts($args);
    $authors = [];
    $categories = [];
    foreach ($posts as $post) {
        if (!$post instanceof WP_Post) {
            continue;
        }
        foreach (percona_look_author_names($post) as $name) {
            $authors[$name] = $name;
        }
        foreach (percona_look_categories($post) as $name) {
            $categories[$name] = $name;
        }
    }
    natcasesort($authors);
    natcasesort($categories);

    return [
        'authors' => array_values($authors),
        'categories' => array_values($categories),
    ];
}

function percona_look_card_text(WP_Post $post): string
{
    $excerpt = trim(wp_strip_all_tags((string) $post->post_excerpt));
    if ($excerpt === '') {
        $excerpt = wp_trim_words(wp_strip_all_tags((string) $post->post_content), 40, '');
    }

    return $post->post_title . ' ' . $excerpt;
}

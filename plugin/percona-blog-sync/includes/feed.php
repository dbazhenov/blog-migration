<?php
declare(strict_types=1);

/**
 * Pure helpers for the WordPress feed. No WordPress calls, so CI can test them.
 */

function percona_blog_feed_is_list(array $value): bool
{
    if ($value === []) {
        return true;
    }

    return array_keys($value) === range(0, count($value) - 1);
}

function percona_blog_feed_ksort(array &$value): void
{
    foreach ($value as &$item) {
        if (is_array($item)) {
            percona_blog_feed_ksort($item);
        }
    }
    unset($item);

    if (!percona_blog_feed_is_list($value)) {
        ksort($value);
    }
}

function percona_blog_feed_hash(array $post): string
{
    percona_blog_feed_ksort($post);
    $json = json_encode($post, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) {
        return '';
    }

    return hash('sha256', $json);
}

/**
 * The lock is a WordPress checkbox, not a field in git.
 * Publishing a post does not freeze it. Git keeps updating
 * until someone blocks that post in the editor.
 */
function percona_blog_feed_is_frozen(bool $stored_lock): bool
{
    return $stored_lock;
}

function percona_blog_feed_author_nicename(string $slug): string
{
    $slug = strtolower(trim($slug));
    if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) {
        return '';
    }

    return $slug;
}

function percona_blog_feed_author_email(string $nicename): string
{
    return 'blog-author.' . $nicename . '@users.percona.invalid';
}

function percona_blog_feed_staff_email(string $nicename): string
{
    $nicename = percona_blog_feed_author_nicename($nicename);
    if ($nicename === '') {
        return '';
    }

    return str_replace('-', '.', $nicename) . '@percona.com';
}

/**
 * A renamed file keeps the WordPress post when the public slug still
 * belongs to a plugin post whose old id is no longer in the feed.
 * An empty previous id is a legacy post and must not be adopted.
 *
 * @param array<string, bool> $feed_ids
 */
function percona_blog_feed_can_adopt(string $previous_id, array $feed_ids, string $new_id): bool
{
    if ($previous_id === '' || $previous_id === $new_id) {
        return false;
    }

    return !isset($feed_ids[$previous_id]);
}

function percona_blog_feed_is_loopback_host(string $host): bool
{
    $host = strtolower(trim($host, '[]'));

    return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
}

function percona_blog_feed_is_blocked_ip(string $host): bool
{
    if (filter_var($host, FILTER_VALIDATE_IP) === false) {
        return false;
    }

    return filter_var(
        $host,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    ) === false;
}

function percona_blog_feed_directory_url(string $url): string
{
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return '';
    }

    $origin = $parts['scheme'] . '://' . $parts['host'];
    if (!empty($parts['port'])) {
        $origin .= ':' . $parts['port'];
    }

    $path = (string) ($parts['path'] ?? '');
    if ($path !== '' && !str_ends_with($path, '/')) {
        $path = str_replace('\\', '/', dirname($path));
    }
    $path = rtrim($path, '/');
    if ($path === '/' || $path === '.' || $path === '\\') {
        $path = '';
    }

    return $origin . $path;
}

/**
 * raw.githubusercontent.com caches a branch URL. A query on the download
 * asks for this run's file. The Feed URL stored in settings is unchanged.
 * Image URLs stay as the feed wrote them.
 */
function percona_blog_feed_fetch_url(string $url, string $stamp): string
{
    $parts = parse_url($url);
    if (!is_array($parts) || $stamp === '') {
        return $url;
    }
    if (strtolower((string) ($parts['host'] ?? '')) !== 'raw.githubusercontent.com') {
        return $url;
    }

    $separator = str_contains($url, '?') ? '&' : '?';

    return $url . $separator . 'percona_blog=' . rawurlencode($stamp);
}

function percona_blog_feed_absolute_url(string $src, string $base): string
{
    $src = trim($src);
    if ($src === '') {
        return '';
    }
    if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $src) === 1) {
        return $src;
    }
    if (str_starts_with($src, '//')) {
        return 'https:' . $src;
    }

    $base = rtrim(trim($base), '/');
    if ($base === '') {
        return $src;
    }

    $parts = parse_url($base);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return $src;
    }

    $origin = $parts['scheme'] . '://' . $parts['host'];
    if (!empty($parts['port'])) {
        $origin .= ':' . $parts['port'];
    }
    $prefix = '';
    if (!empty($parts['path']) && $parts['path'] !== '/') {
        $prefix = rtrim((string) $parts['path'], '/');
    }
    if (!str_starts_with($src, '/')) {
        $src = '/' . $src;
    }

    return $origin . $prefix . $src;
}

/**
 * asset_base arrives inside the JSON, including on the push endpoint.
 * It must be a public https origin. Loopback is rejected so a feed cannot
 * aim the importer at the WordPress server itself.
 */
function percona_blog_feed_asset_base_ok(string $url): bool
{
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return false;
    }

    $scheme = strtolower((string) $parts['scheme']);
    $host = strtolower((string) $parts['host']);

    return $scheme === 'https'
        && !percona_blog_feed_is_loopback_host($host)
        && !percona_blog_feed_is_blocked_ip($host);
}

/**
 * Feed URL is set by a WordPress admin.
 * https is allowed except for a literal private or link-local IP.
 * http is allowed on localhost, and on a hostname that resolves only to a
 * private or loopback address (a Docker feed, for example).
 */
function percona_blog_feed_feed_url_ok(string $url): bool
{
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return false;
    }

    $scheme = strtolower((string) $parts['scheme']);
    $host = strtolower((string) $parts['host']);
    if (!in_array($scheme, ['http', 'https'], true)) {
        return false;
    }
    if (filter_var($host, FILTER_VALIDATE_IP) !== false && percona_blog_feed_is_blocked_ip($host) && !percona_blog_feed_is_loopback_host($host)) {
        return false;
    }
    if ($scheme === 'https') {
        return true;
    }

    return percona_blog_feed_is_loopback_host($host) || percona_blog_feed_resolves_private($host);
}

function percona_blog_feed_resolves_private(string $host): bool
{
    $host = strtolower(trim($host, '[]'));
    if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
        return percona_blog_feed_is_loopback_host($host);
    }

    $ips = @gethostbynamel($host);
    if (!is_array($ips) || $ips === []) {
        return false;
    }
    foreach ($ips as $ip) {
        if (percona_blog_feed_is_loopback_host((string) $ip)) {
            continue;
        }
        $private = filter_var((string) $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false;
        $reserved = filter_var((string) $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE) === false;
        if (!$private || $reserved) {
            return false;
        }
    }

    return true;
}

function percona_blog_feed_is_public_https(string $url): bool
{
    $parts = parse_url($url);
    if (!is_array($parts)) {
        return false;
    }
    if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
        return false;
    }
    $host = strtolower((string) ($parts['host'] ?? ''));

    return $host !== ''
        && !percona_blog_feed_is_loopback_host($host)
        && !percona_blog_feed_is_blocked_ip($host);
}

/**
 * @param list<string> $allowed_hosts
 */
function percona_blog_feed_host_allowed(string $url, array $allowed_hosts, string $feed_url): bool
{
    $parts = parse_url($url);
    if (!is_array($parts)) {
        return false;
    }

    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower((string) ($parts['host'] ?? ''));
    if ($host === '' || !in_array($scheme, ['http', 'https'], true)) {
        return false;
    }
    if (
        filter_var($host, FILTER_VALIDATE_IP) !== false
        && percona_blog_feed_is_blocked_ip($host)
        && !percona_blog_feed_is_loopback_host($host)
    ) {
        return false;
    }

    $feed_host = strtolower((string) parse_url($feed_url, PHP_URL_HOST));
    $listed = percona_blog_feed_listed_hosts($allowed_hosts);
    $known = $listed;
    if ($feed_host !== '') {
        $known[] = $feed_host;
    }
    if (!in_array($host, $known, true)) {
        return false;
    }
    if (percona_blog_feed_is_loopback_host($host)) {
        if (!percona_blog_feed_is_loopback_host($feed_host) && !in_array($host, $listed, true)) {
            return false;
        }

        return true;
    }

    $feed_scheme = strtolower((string) parse_url($feed_url, PHP_URL_SCHEME));
    if ($feed_host !== '' && $host === $feed_host && $scheme === $feed_scheme) {
        return true;
    }

    return $scheme === 'https';
}

function percona_blog_feed_same_host(string $url, string $base): bool
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    $base_host = strtolower((string) parse_url($base, PHP_URL_HOST));

    return $host !== '' && $host === $base_host;
}

/**
 * @param list<string> $allowed_hosts
 * @return list<string>
 */
function percona_blog_feed_listed_hosts(array $allowed_hosts): array
{
    $listed = [];
    foreach ($allowed_hosts as $candidate) {
        $candidate = strtolower(trim((string) $candidate));
        if ($candidate !== '') {
            $listed[] = $candidate;
        }
    }

    return $listed;
}

function percona_blog_feed_host_resolves_public(string $host): bool
{
    $host = strtolower(trim($host, '[]'));
    if ($host === '') {
        return false;
    }
    if (percona_blog_feed_is_loopback_host($host)) {
        return true;
    }
    if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
        return !percona_blog_feed_is_blocked_ip($host);
    }

    $ips = @gethostbynamel($host);
    if (!is_array($ips) || $ips === []) {
        return false;
    }
    foreach ($ips as $ip) {
        if (percona_blog_feed_is_blocked_ip((string) $ip)) {
            return false;
        }
    }

    return true;
}

/**
 * @return array{map: array<string, int>, invalid: list<string>}
 */
function percona_blog_feed_parse_author_map(string $text): array
{
    $map = [];
    $invalid = [];
    $lines = preg_split('/\R/', $text);
    if (!is_array($lines)) {
        $lines = [];
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (preg_match('/^([a-z0-9-]+)\s*[=:]\s*(\d+)\s*$/i', $line, $matches) !== 1) {
            $invalid[] = $line;
            continue;
        }
        $map[strtolower($matches[1])] = (int) $matches[2];
    }

    return ['map' => $map, 'invalid' => $invalid];
}

/**
 * @return list<string>
 */
function percona_blog_feed_parse_hosts(string $text): array
{
    $hosts = [];
    $lines = preg_split('/\R/', $text);
    if (!is_array($lines)) {
        return [];
    }
    foreach ($lines as $line) {
        $line = strtolower(trim($line));
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (preg_match('/^[a-z0-9.:-]+$/', $line) !== 1) {
            continue;
        }
        $hosts[] = $line;
    }

    return array_values(array_unique($hosts));
}

/**
 * @return list<string>
 */
function percona_blog_feed_validate(array $data): array
{
    $errors = [];
    if (($data['version'] ?? null) !== 1) {
        $errors[] = 'Feed version must be 1.';
    }
    if (isset($data['asset_base']) && $data['asset_base'] !== '') {
        if (!is_string($data['asset_base']) || !percona_blog_feed_asset_base_ok($data['asset_base'])) {
            $errors[] = 'asset_base must be a public https URL.';
        }
    }
    if (!isset($data['posts']) || !is_array($data['posts'])) {
        $errors[] = 'Feed is missing the posts array.';
        return $errors;
    }
    if (count($data['posts']) > 500) {
        $errors[] = 'Feed has more than 500 posts. This sync is for new posts, not the legacy archive.';
    }

    foreach ($data['posts'] as $index => $post) {
        if (!is_array($post)) {
            $errors[] = "Post {$index} is not an object.";
            continue;
        }
        $status = $post['status'] ?? 'publish';
        if ($status === 'draft') {
            if (!isset($post['id']) || !is_string($post['id']) || $post['id'] === '') {
                $errors[] = "Draft stub {$index} is missing id.";
            }
            continue;
        }
        if ($status !== 'publish') {
            $errors[] = "Post {$index} has an unknown status.";
            continue;
        }
        foreach (['id', 'slug', 'title', 'date', 'html'] as $key) {
            if (!isset($post[$key]) || !is_string($post[$key]) || trim($post[$key]) === '') {
                $errors[] = "Post {$index} is missing {$key}.";
            }
        }
        if (isset($post['date']) && is_string($post['date']) && strtotime($post['date']) === false) {
            $errors[] = "Post {$index} has an unreadable date.";
        }
    }

    return $errors;
}

function percona_blog_feed_rewrite_image_srcs(string $html, callable $map_url): string
{
    if ($html === '' || stripos($html, '<img') === false) {
        return $html;
    }

    $previous = libxml_use_internal_errors(true);
    $document = new DOMDocument();
    $loaded = $document->loadHTML(
        '<?xml encoding="utf-8"><div id="percona-blog-root">' . $html . '</div>',
        LIBXML_HTML_NODEFDTD
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded) {
        return $html;
    }

    $xpath = new DOMXPath($document);
    $found = $xpath->query('//*[@id="percona-blog-root"]');
    $root = $found instanceof DOMNodeList ? $found->item(0) : null;
    if (!$root instanceof DOMElement) {
        return $html;
    }

    $images = [];
    foreach ($root->getElementsByTagName('img') as $image) {
        $images[] = $image;
    }
    foreach ($images as $image) {
        $source = $image->getAttribute('src');
        $rewritten = $map_url($source);
        if ($rewritten === null) {
            $image->removeAttribute('src');
            continue;
        }
        if (is_string($rewritten) && $rewritten !== '') {
            $image->setAttribute('src', $rewritten);
        }
    }

    $output = '';
    foreach ($root->childNodes as $child) {
        $output .= $document->saveHTML($child);
    }

    return $output;
}

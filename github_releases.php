<?php
/**
 * WBCE Update-Assistent - GitHub release list (shared by check_version.php and download.php)
 *
 * - Release list cached in WBCE_UPDATER_CACHE_DIR, with ETag (If-None-Match).
 * - Rate limit (403/429): the last list stays usable, the reset time is reported.
 * - Download URL and checksum of a release are looked up here on the server,
 *   never taken from the browser.
 *
 * @category    module
 * @package     wbce_updater
 * @version     1.2.1
 * @author      WBCE Community
 * @copyright   2026 WBCE Community
 * @license     MIT License
 */
defined('WB_PATH') or die("This file can't be accessed directly!");

/**
 * Thrown when GitHub refuses requests because of the rate limit and no
 * earlier list is available.
 */
class WbceUpdaterRateLimitException extends Exception
{
    /** @var int|null Unix time when GitHub accepts requests again */
    public $resetAt;

    public function __construct($resetAt)
    {
        parent::__construct('GitHub rate limit');
        $this->resetAt = $resetAt;
    }
}

/**
 * GET request against the GitHub API.
 *
 * @param string $url
 * @param array  $extraHeaders e.g. ['If-None-Match: "..."']
 * @return array ['status' => int|null, 'headers' => [lowercase name => value], 'body' => string|false]
 */
function wbce_updater_github_get($url, array $extraHeaders = [])
{
    global $wbce_updater_github_token;

    $headers = [
        'User-Agent: WBCE-Updater/1.1',
        'Accept: application/vnd.github+json',
    ];
    // The token is only sent to the API host, never to download hosts.
    if (!empty($wbce_updater_github_token) && parse_url($url, PHP_URL_HOST) === 'api.github.com') {
        $headers[] = 'Authorization: Bearer ' . $wbce_updater_github_token;
    }
    $headers = array_merge($headers, $extraHeaders);

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            // No "Accept-Encoding: gzip": decompressing would need a gz function
            // that the WBCE 1.7 addon scanner (CodeVet) flags as forbidden.
            'header' => implode("\r\n", $headers),
            'timeout' => WBCE_UPDATER_HTTP_TIMEOUT,
            'ignore_errors' => true,
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);

    $result = ['status' => null, 'headers' => [], 'body' => false];

    // Headers from the stream metadata: works on every PHP version
    // ($http_response_header is deprecated since PHP 8.4).
    $stream = @fopen($url, 'rb', false, $context);
    if ($stream === false) {
        return $result;
    }
    $meta = stream_get_meta_data($stream);
    foreach ((array)($meta['wrapper_data'] ?? []) as $line) {
        if (!is_string($line)) {
            continue;
        }
        if (preg_match('/^HTTP\/\d(?:\.\d)?\s+(\d+)/', $line, $m)) {
            // A new status line (after a redirect) starts a new header block
            $result['status']  = (int)$m[1];
            $result['headers'] = [];
        } elseif (strpos($line, ':') !== false) {
            list($name, $value) = explode(':', $line, 2);
            $result['headers'][strtolower(trim($name))] = trim($value);
        }
    }
    $result['body'] = stream_get_contents($stream);
    fclose($stream);

    return $result;
}

/**
 * Keeps only the fields the updater uses (keeps the cache small).
 */
function wbce_updater_slim_release(array $release)
{
    $assets = [];
    foreach ((array)($release['assets'] ?? []) as $asset) {
        if (!is_array($asset)) {
            continue;
        }
        $assets[] = [
            'name'                 => (string)($asset['name'] ?? ''),
            'browser_download_url' => (string)($asset['browser_download_url'] ?? ''),
            'digest'               => isset($asset['digest']) ? (string)$asset['digest'] : null,
        ];
    }
    return [
        'tag_name'     => (string)($release['tag_name'] ?? ''),
        'name'         => (string)($release['name'] ?? ''),
        'draft'        => !empty($release['draft']),
        'prerelease'   => !empty($release['prerelease']),
        'published_at' => (string)($release['published_at'] ?? ''),
        'body'         => (string)($release['body'] ?? ''),
        'html_url'     => (string)($release['html_url'] ?? ''),
        'zipball_url'  => (string)($release['zipball_url'] ?? ''),
        'assets'       => $assets,
    ];
}

function wbce_updater_releases_cache_file()
{
    return WBCE_UPDATER_CACHE_DIR . '/.wbce_releases_cache.json';
}

/**
 * @return array|null ['fetched_at' => int, 'etag' => string, 'releases' => array]
 */
function wbce_updater_read_releases_cache()
{
    $file = wbce_updater_releases_cache_file();
    if (!is_file($file)) {
        return null;
    }
    $data = json_decode((string)@file_get_contents($file), true);
    // Caches from 1.1.2 and older hold the raw GitHub list: ignore them.
    if (!is_array($data) || !isset($data['releases'], $data['fetched_at']) || !is_array($data['releases'])) {
        return null;
    }
    return [
        'fetched_at' => (int)$data['fetched_at'],
        'etag'       => (string)($data['etag'] ?? ''),
        'releases'   => $data['releases'],
    ];
}

function wbce_updater_write_releases_cache(array $releases, $etag, $fetchedAt)
{
    @file_put_contents(
        wbce_updater_releases_cache_file(),
        json_encode(['fetched_at' => (int)$fetchedAt, 'etag' => (string)$etag, 'releases' => array_values($releases)])
    );
}

/**
 * Unix time when GitHub accepts requests again, or null if the response is
 * no rate limit refusal.
 */
function wbce_updater_rate_limit_reset(array $response)
{
    $status  = $response['status'];
    $headers = $response['headers'];
    if ($status !== 403 && $status !== 429) {
        return null;
    }
    if (isset($headers['retry-after']) && ctype_digit($headers['retry-after'])) {
        return time() + (int)$headers['retry-after'];
    }
    if (($headers['x-ratelimit-remaining'] ?? null) === '0' && isset($headers['x-ratelimit-reset']) && ctype_digit($headers['x-ratelimit-reset'])) {
        return (int)$headers['x-ratelimit-reset'];
    }
    // 429 always means "too many requests"; 403 only with the headers above
    return $status === 429 ? time() + 60 : null;
}

/**
 * Release list, from the cache or from GitHub.
 *
 * @param bool $force true = ask GitHub even if the cache is still fresh
 * @return array [
 *   'releases'    => array (slim, see wbce_updater_slim_release()),
 *   'fetched_at'  => int   (when GitHub last confirmed the list),
 *   'from_cache'  => bool  (no request was made),
 *   'stale'       => bool  (GitHub could not be asked, the list may be outdated),
 *   'limit_reset' => int|null (rate limit: GitHub answers again at this time),
 * ]
 * @throws WbceUpdaterRateLimitException|Exception if there is neither an answer nor a cache
 */
function wbce_updater_get_releases($force = false)
{
    $cache = wbce_updater_read_releases_cache();

    if (!$force && $cache !== null && (time() - $cache['fetched_at']) < WBCE_UPDATER_RELEASES_CACHE) {
        return [
            'releases'    => $cache['releases'],
            'fetched_at'  => $cache['fetched_at'],
            'from_cache'  => true,
            'stale'       => false,
            'limit_reset' => null,
        ];
    }

    if (!ini_get('allow_url_fopen')) {
        throw new Exception('allow_url_fopen is disabled on this server');
    }

    $extra = [];
    if ($cache !== null && $cache['etag'] !== '') {
        $extra[] = 'If-None-Match: ' . $cache['etag'];
    }

    $response = null;
    for ($attempt = 1; $attempt <= 2; $attempt++) {
        $response = wbce_updater_github_get(WBCE_UPDATER_GITHUB_API, $extra);
        // Retry only on network errors and 5xx
        if ($response['status'] !== null && $response['status'] < 500) {
            break;
        }
    }
    $status = $response['status'];

    // Unchanged since the last request
    if ($status === 304 && $cache !== null) {
        wbce_updater_write_releases_cache($cache['releases'], $cache['etag'], time());
        return [
            'releases'    => $cache['releases'],
            'fetched_at'  => time(),
            'from_cache'  => false,
            'stale'       => false,
            'limit_reset' => null,
        ];
    }

    if ($status === 200) {
        $list = json_decode((string)$response['body'], true);
        if (is_array($list)) {
            $releases = [];
            foreach ($list as $release) {
                if (is_array($release) && isset($release['tag_name'])) {
                    $releases[] = wbce_updater_slim_release($release);
                }
            }
            $etag = $response['headers']['etag'] ?? '';
            wbce_updater_write_releases_cache($releases, $etag, time());
            return [
                'releases'    => $releases,
                'fetched_at'  => time(),
                'from_cache'  => false,
                'stale'       => false,
                'limit_reset' => null,
            ];
        }
    }

    // No usable answer: fall back to the last list, however old
    $limitReset = wbce_updater_rate_limit_reset($response);
    if ($cache !== null) {
        return [
            'releases'    => $cache['releases'],
            'fetched_at'  => $cache['fetched_at'],
            'from_cache'  => true,
            'stale'       => true,
            'limit_reset' => $limitReset,
        ];
    }
    if ($limitReset !== null) {
        throw new WbceUpdaterRateLimitException($limitReset);
    }
    if ($status !== null && $status >= 400 && $status < 500) {
        throw new Exception('GitHub API returned error ' . $status);
    }
    throw new Exception('GitHub API is currently unavailable. Please try again later.');
}

/**
 * Looks up one release by its tag: first in the cached list, then directly
 * at GitHub (releases/tags/<tag>).
 *
 * @param string $tag
 * @return array|null slim release, or null if GitHub does not know the tag
 */
function wbce_updater_find_release($tag)
{
    $tag = (string)$tag;
    if ($tag === '' || !preg_match('/^[A-Za-z0-9._-]{1,50}$/', $tag)) {
        return null;
    }

    $cache = wbce_updater_read_releases_cache();
    if ($cache !== null) {
        foreach ($cache['releases'] as $release) {
            if (isset($release['tag_name']) && $release['tag_name'] === $tag) {
                return $release;
            }
        }
    }

    $response = wbce_updater_github_get(rtrim(WBCE_UPDATER_GITHUB_API, '/') . '/tags/' . rawurlencode($tag));
    if ($response['status'] !== 200) {
        return null;
    }
    $release = json_decode((string)$response['body'], true);
    if (!is_array($release) || ($release['tag_name'] ?? null) !== $tag) {
        return null;
    }
    return wbce_updater_slim_release($release);
}

/**
 * Download URL and checksum of a release: the update package wbceup.zip,
 * else wbce.zip, else the first ZIP asset, otherwise GitHub's source
 * archive (zipball, no checksum).
 *
 * @return array ['url' => string, 'digest' => string|null] or ['url' => null, ...]
 */
function wbce_updater_release_download(array $release)
{
    $best = null;
    $bestRank = PHP_INT_MAX;
    foreach ((array)($release['assets'] ?? []) as $asset) {
        $name = strtolower((string)($asset['name'] ?? ''));
        if (substr($name, -4) !== '.zip' || empty($asset['browser_download_url'])) {
            continue;
        }
        $rank = $name === 'wbceup.zip' ? 0 : ($name === 'wbce.zip' ? 1 : 2);
        if ($rank < $bestRank) {
            $best = $asset;
            $bestRank = $rank;
        }
    }
    if ($best !== null) {
        return ['url' => $best['browser_download_url'], 'digest' => $best['digest'] ?? null];
    }
    if (!empty($release['zipball_url'])) {
        return ['url' => $release['zipball_url'], 'digest' => null];
    }
    return ['url' => null, 'digest' => null];
}

<?php
/**
 * WBCE Update-Assistent - Version Check
 *
 * Checks the GitHub API for available WBCE updates
 *
 * @category    module
 * @package     wbce_updater
 * @version     1.2.0
 * @author      WBCE Community
 * @copyright   2026 WBCE Community
 * @license     MIT License
 */

// Error handling - don't display errors, capture them
$originalErrorReporting = error_reporting();
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Include WBCE framework - session_start() is called inside config.php
$configFile = dirname(dirname(dirname(__FILE__))) . '/config.php';
if (!file_exists($configFile)) {
    header('Content-Type: application/json');
    exit(json_encode(['error' => 'Configuration file not found']));
}
require $configFile;
require_once WB_PATH . '/framework/class.admin.php';

// Output buffering starts AFTER session_start() to avoid session/cookie interference
// on hosting environments with custom PHP-FPM pool configurations (e.g. all-inkl.com)
ob_start();

// Load central configuration
require_once __DIR__ . '/config_defaults.php';

// Security check: Admin only (without header output for AJAX)
$admin = new admin('Admintools', 'admintools', false, false);

if (!$admin->is_authenticated() || !$admin->isAdmin()) {
    ob_end_clean();
    http_response_code(403);
    header('Content-Type: application/json');
    exit(json_encode(['error' => 'Unauthorized']));
}

if (!empty($wbce_updater_disabled)) {
    ob_end_clean();
    http_response_code(403);
    header('Content-Type: application/json');
    exit(json_encode(['error' => 'Update tool is disabled']));
}

// Clear any output that might have been generated
ob_end_clean();

// Set JSON header early
header('Content-Type: application/json');

require_once __DIR__ . '/github_releases.php';

// "Check again" bypasses the cache (an ETag request is still used)
$force = isset($_POST['force']) && $_POST['force'] === '1';

try {
    $list = wbce_updater_get_releases($force);

    // Filter and prepare available updates
    $available_updates = [];

    foreach ($list['releases'] as $release) {
        if (!is_array($release) || !empty($release['draft']) || !empty($release['prerelease'])) {
            continue;
        }
        // Same rule as download.php (the tag is passed back in the form)
        if (!preg_match('/^[A-Za-z0-9._-]{1,50}$/', $release['tag_name'])) {
            continue;
        }

        $download = wbce_updater_release_download($release);

        $available_updates[] = [
            'tag'          => $release['tag_name'],
            // Extract version from tag_name (e.g., "1.6.5" from "1.6.5" or "v1.6.5")
            'version'      => ltrim($release['tag_name'], 'v'),
            'name'         => $release['name'] !== '' ? $release['name'] : $release['tag_name'],
            'published_at' => $release['published_at'],
            // Display only: download.php looks up URL and checksum itself
            'has_download' => $download['url'] !== null,
            'has_checksum' => !empty($download['digest']),
            'body'         => $release['body'],
            'html_url'     => $release['html_url'],
        ];
    }

    echo json_encode([
        'success'     => true,
        'updates'     => $available_updates,
        'cached'      => $list['from_cache'],
        'cache_age'   => max(0, time() - $list['fetched_at']),
        'fetched_at'  => $list['fetched_at'],
        'stale'       => $list['stale'],
        'limit_reset' => $list['limit_reset'],
    ]);

} catch (WbceUpdaterRateLimitException $e) {
    http_response_code(503);
    echo json_encode([
        'error'       => 'GitHub rate limit',
        'rate_limit'  => true,
        'limit_reset' => $e->resetAt,
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => $e->getMessage()
    ]);
}

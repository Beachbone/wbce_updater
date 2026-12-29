<?php
/**
 * WBCE Updater - Configuration Defaults
 *
 * Central configuration file for module constants and settings
 *
 * @category    module
 * @package     wbce_updater
 * @version     1.0.2
 * @author      WBCE Community
 * @copyright   2026 WBCE Community
 * @license     MIT License
 */

// Prevent direct access
if (!defined('WB_PATH')) {
    exit("Cannot access this file directly");
}

// ============================================================================
// USER CONFIG OVERRIDES  (user_config.php)
// ============================================================================
// user_config.php is NOT included in release ZIPs and therefore survives updates.
// It must be manually copied from user_config.default.php.
//
// It is loaded BEFORE the defaults below, so constants defined there take
// precedence (every default is only set if not defined yet).
$wbce_updater_custom_source_url = '';
$wbce_updater_disabled = false;
$wbce_updater_github_token = '';
if (file_exists(__DIR__ . '/user_config.php')) {
    require_once __DIR__ . '/user_config.php';
}
// ============================================================================
// EXTERNAL SERVICE URLs
// ============================================================================

// GitHub API endpoint for WBCE releases
if (!defined('WBCE_UPDATER_GITHUB_API')) {
    define('WBCE_UPDATER_GITHUB_API', 'https://api.github.com/repos/WBCE/WBCE_CMS/releases');
}

// PHP requirements JSON file URL
if (!defined('WBCE_UPDATER_REQUIREMENTS_URL')) {
    define('WBCE_UPDATER_REQUIREMENTS_URL', 'https://wbce.org/media/wbce_php_requirements.json');
}

// Checksums JSON file URL
if (!defined('WBCE_UPDATER_CHECKSUMS_URL')) {
    define('WBCE_UPDATER_CHECKSUMS_URL', 'https://wbce.org/media/checksums.json');
}

// ============================================================================
// CACHE SETTINGS
// ============================================================================

// Cache lifetime for GitHub releases (6 hours). "Check again" in the tool
// bypasses it. Unauthenticated GitHub requests are limited to 60 per hour
// and IP address, shared by all sites on a server.
if (!defined('WBCE_UPDATER_RELEASES_CACHE')) {
    define('WBCE_UPDATER_RELEASES_CACHE', 21600);
}

// Cache lifetime for PHP requirements (1 hour)
if (!defined('WBCE_UPDATER_REQUIREMENTS_CACHE')) {
    define('WBCE_UPDATER_REQUIREMENTS_CACHE', 3600);
}

// Cache directory (unified location for all cache files)
if (!defined('WBCE_UPDATER_CACHE_DIR')) {
    define('WBCE_UPDATER_CACHE_DIR', WB_PATH . '/temp');
}

// ============================================================================
// SECURITY SETTINGS
// ============================================================================

// Maximum upload file size (100 MB)
if (!defined('WBCE_UPDATER_MAX_UPLOAD_SIZE')) {
    define('WBCE_UPDATER_MAX_UPLOAD_SIZE', 100 * 1024 * 1024);
}

// HTTP request timeout (seconds)
if (!defined('WBCE_UPDATER_HTTP_TIMEOUT')) {
    define('WBCE_UPDATER_HTTP_TIMEOUT', 30);
}

// Checksums of downloaded packages
// If GitHub publishes a checksum for the release asset (digest field), it is
// always verified (looked up on the server, see github_releases.php).
// WBCE releases have assets with a digest since 1.6.11 (wbceup.zip is
// preferred); older releases have none, their source archive (zipball) has
// no checksum. Signatures (.minisig) are not verified yet.
// true = show a warning when there is no checksum.
if (!defined('WBCE_UPDATER_VERIFY_CHECKSUMS')) {
    define('WBCE_UPDATER_VERIFY_CHECKSUMS', false);
}

// ============================================================================
// TEMPLATE PROTECTION
// ============================================================================

// Standard templates/themes shipped with the WBCE core. If one of these is
// currently active, it will not be overwritten on update (see execute_update.php).
if (!defined('WBCE_UPDATER_STANDARD_TEMPLATES')) {
    define('WBCE_UPDATER_STANDARD_TEMPLATES', 'argos_theme_reloaded,wbce_flat_theme,wbcetik,wbcezon,whiteboard,systemplates,theme_fallbacks');
}

// ============================================================================
// DEBUG MODE
// ============================================================================

// Enable detailed error messages (should be false in production)
if (!defined('WBCE_UPDATER_DEBUG')) {
    define('WBCE_UPDATER_DEBUG', false);
}

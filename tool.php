<?php
/**
 * WBCE Update-Assistent - Main Interface
 *
 * Main interface for the WBCE update assistant
 *
 * @category    module
 * @package     wbce_updater
 * @version     1.0.2
 * @author      WBCE Community
 * @copyright   2026 WBCE Community
 * @license     MIT License
 *
 * IMPORTANT: This file is included by the WBCE admin tools framework.
 * The following are already available:
 * - $admin (admin object, header already printed)
 * - $modulePath, $languagePath, $returnUrl, $toolDir, $toolName
 * - config.php, framework classes, language files
 */

defined('WB_PATH') or die("This file can't be accessed directly!");

// Load module language file (framework loads core languages, but not module-specific)
$langFile = (file_exists(__DIR__ . '/languages/' . LANGUAGE . '.php'))
    ? __DIR__ . '/languages/' . LANGUAGE . '.php'
    : __DIR__ . '/languages/EN.php';
require_once $langFile;

// The updater replaces core files: administrators only. A group with just the
// admintools permission must not even see the update forms.
if (!$admin->isAdmin()) {
    echo '<div class="alert-danger" style="padding:20px;">';
    echo '<strong>' . htmlspecialchars($LANG['ADMIN_ONLY']) . '</strong>';
    echo '</div>';
    return;
}

// Get current WBCE version from database
// $database is globally available through the framework
global $database;
if (!isset($database) || !$database) {
    require_once WB_PATH . '/framework/class.database.php';
    $database = new database();
}

// Security: Validate and sanitize TABLE_PREFIX to prevent SQL injection
$safe_table_prefix = preg_replace('/[^a-zA-Z0-9_]/', '', TABLE_PREFIX);

// Fixed literals only, no request data: no escaping needed (escapeString() is
// deprecated in WBCE 1.7)
$result = $database->query("SELECT value FROM " . $safe_table_prefix . "settings WHERE name='wbce_version'");
if ($result && $result->numRows() > 0) {
    $row = $result->fetchRow(MYSQLI_ASSOC);
    $current_version = $row['value'];
} else {
    $current_version = 'Unknown';
}

// Check if Backup Plus is installed
$result = $database->query("SELECT addon_id FROM " . $safe_table_prefix . "addons WHERE directory='backup_plus' AND type='module'");
$backup_plus_installed = ($result && $result->numRows() > 0);

// Load local module config (custom source URL, tool disable flag)
$wbce_updater_custom_source_url = '';
$wbce_updater_disabled = false;
if (file_exists(__DIR__ . '/user_config.php')) {
    require_once __DIR__ . '/user_config.php';
}

// Detect a custom (renamed) admin directory - the update package will be
// automatically remapped to it on download/upload (see repack_helper.php)
$admin_dir_name = trim(str_replace(rtrim(WB_URL, '/'), '', ADMIN_URL), '/');
$admin_dir_is_custom = ($admin_dir_name !== '' && $admin_dir_name !== 'admin' && preg_match('/^[A-Za-z0-9_-]+$/', $admin_dir_name));

// Tool disabled check
if ($wbce_updater_disabled) {
    echo '<div class="alert-warning" style="padding:20px;">';
    echo '<strong>' . htmlspecialchars($LANG['TOOL_DISABLED']) . '</strong><br>';
    echo htmlspecialchars($LANG['TOOL_DISABLED_INFO']);
    echo '</div>';
    return;
}

// ZipArchive is a hard requirement for both update paths.
// allow_url_fopen is only needed for the GitHub/custom-source download - manual upload works without it.
$env_has_zip = class_exists('ZipArchive');
$env_has_url_fopen = (bool) ini_get('allow_url_fopen');

if (!$env_has_zip) {
    echo '<div class="alert-danger" style="padding:20px;">';
    echo '<strong>' . htmlspecialchars($LANG['ENV_ZIP_MISSING_TITLE']) . '</strong><br>';
    echo htmlspecialchars($LANG['ENV_ZIP_MISSING_INFO']);
    echo '</div>';
    return;
}

// Backup detection: scan WB_PATH/backups for recent ZIP files
$backup_found = false;
$backup_found_text = '';
$backups_dir = WB_PATH . '/backups';
if (is_dir($backups_dir)) {
    $zip_files = glob($backups_dir . '/*.zip');
    if (!empty($zip_files)) {
        // Only consider files >= 100 KB (real backups, not stubs)
        $zip_files = array_filter($zip_files, function($f) { return filesize($f) >= 102400; });
        if (!empty($zip_files)) {
            usort($zip_files, function($a, $b) { return filemtime($b) - filemtime($a); });
            $latest = $zip_files[0];
            $age_days = (int) round((time() - filemtime($latest)) / 86400);
            $size_mb  = round(filesize($latest) / 1024 / 1024, 1);
            $age_str  = ($age_days === 0)
                ? $LANG['BACKUP_FOUND_TODAY']
                : sprintf($LANG['BACKUP_FOUND_DAYS_AGO'], $age_days);
            $count    = count($zip_files);
            $prefix   = ($count > 1) ? $LANG['BACKUP_FOUND_MULTIPLE'] : $LANG['BACKUP_FOUND_HINT'];
            $backup_found = true;
            $backup_found_text = $prefix . ' <em>' . htmlspecialchars(basename($latest))
                . ' (' . $size_mb . ' MB, ' . $age_str . ')'
                . ($count > 1 ? ', ' . sprintf($LANG['BACKUP_FOUND_MORE'], $count - 1) . ')' : '') . '</em>';
        }
    }
}

// Maintenance mode stays on after the core update (install/update.php does not
// switch it off) - offer the switch right here (issue #6)
require_once __DIR__ . '/maintenance_helper.php';
$maintenance_on = wbce_updater_maintenance_is_on();
$maintenance_off_result = isset($_GET['maintenance_off']) ? (string)$_GET['maintenance_off'] : '';

// Add custom CSS
?>
<script>
// CRITICAL: Define ADMIN_URL early for WBCE 1.4.3 compatibility
if (typeof ADMIN_URL === 'undefined') {
    window.ADMIN_URL = '<?php echo ADMIN_URL; ?>';
}
</script>
<link rel="stylesheet" href="<?php echo WB_URL; ?>/modules/wbce_updater/css/backend.css">

<div class="wbce-updater-container">
        <h1><?php echo htmlspecialchars($LANG['TOOL_NAME']); ?></h1>
        <p class="version-display"><strong><?php echo htmlspecialchars($LANG['CURRENT_VERSION']); ?>:</strong> <?php echo htmlspecialchars($current_version); ?></p>

        <?php if ($admin_dir_is_custom): ?>
        <div class="alert-info" style="margin: 10px 0 20px; padding: 10px 14px; background: #e7f3ff; border: 1px solid #b8daff; border-radius: 4px; font-size: 13px;">
            ℹ️ <?php echo sprintf(htmlspecialchars($LANG['ADMIN_DIR_CUSTOM_DETECTED']), htmlspecialchars($admin_dir_name)); ?>
        </div>
        <?php endif; ?>

        <?php if ($maintenance_off_result === '1' && !$maintenance_on): ?>
        <div class="alert-success wbup-maint-notice">
            ✅ <?php echo htmlspecialchars($LANG['MAINTENANCE_OFF_DONE']); ?>
        </div>
        <?php elseif ($maintenance_off_result === '0' && $maintenance_on): ?>
        <div class="alert-danger wbup-maint-notice">
            ❌ <?php echo htmlspecialchars($LANG['MAINTENANCE_OFF_FAILED']); ?>
        </div>
        <?php endif; ?>

        <?php if ($maintenance_on): ?>
        <div class="alert-warning wbup-maint-notice">
            <form method="post" action="<?php echo WB_URL; ?>/modules/wbce_updater/maintenance_off.php">
                <?php echo $admin->getFTAN(); ?>
                <p><strong>🔧 <?php echo htmlspecialchars($LANG['MAINTENANCE_STILL_ON']); ?></strong><br>
                <?php echo htmlspecialchars($LANG['MAINTENANCE_STILL_ON_INFO']); ?></p>
                <button type="submit" class="btn-primary"><?php echo htmlspecialchars($LANG['MAINTENANCE_OFF_BUTTON']); ?></button>
            </form>
        </div>
        <?php endif; ?>

        <!-- Backup Warning Section -->
        <div class="backup-section">
            <h3 class="section-title-backup"><?php echo defined('WEBSITE_TITLE') ? WEBSITE_TITLE : 'WBCE CMS'; ?> - <?php echo htmlspecialchars($LANG['BACKUP_SECTION_TITLE']); ?></h3>
            <div class="backup-warning">
                <?php if ($backup_plus_installed): ?>
                    <button type="button" class="btn-backup" onclick="openBackupPlus()">
                        🔄 <?php echo $LANG['BACKUP_BUTTON']; ?>
                    </button>
                <?php else: ?>
                    <div class="alert-warning">
                        <p><strong><?php echo $LANG['BACKUP_PLUS_MISSING']; ?></strong></p>
                        <a href="https://addons.wbce.org/pages/addons.php?do=item&item=159"
                           target="_blank"
                           class="btn-secondary">
                            📦 <?php echo $LANG['INSTALL_BACKUP_PLUS']; ?>
                        </a>
                    </div>
                <?php endif; ?>

                <div class="checkbox-group">
                    <label class="checkbox-label">
                        <input type="checkbox" id="backup_confirmed" onchange="enableUpdateButton()">
                        <span><?php echo $LANG['BACKUP_CONFIRMED']; ?></span>
                    </label>

                    <?php if ($backup_found): ?>
                    <div class="backup-found-hint" style="margin: 4px 0 8px 26px; font-size: 13px; color: #28a745;">
                        ✅ <?php echo $backup_found_text; ?>
                    </div>
                    <?php endif; ?>

                    <label class="checkbox-label">
                        <input type="checkbox" id="enable_maintenance">
                        <span><?php echo $LANG['MAINTENANCE_MODE']; ?></span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Updates Section -->
        <div class="updates-section">
            <h3 class="section-title-gray"><?php echo $LANG['AVAILABLE_UPDATES']; ?></h3>

            <?php if ($env_has_url_fopen): ?>
            <div class="button-row">
                <button type="button" class="btn-primary" onclick="loadAvailableUpdates(true)">
                    🔍 <?php echo $LANG['CHECK_UPDATES']; ?>
                </button>

                <button type="button" class="btn-secondary" onclick="jumpToUpload()">
                    📤 <?php echo $LANG['JUMP_TO_UPLOAD']; ?>
                </button>
            </div>

            <div id="loading" class="loading-indicator" style="display:none;">
                <p><?php echo $LANG['LOADING']; ?>...</p>
            </div>

            <div id="updates-container"></div>
            <?php else: ?>
            <div class="alert-warning" style="padding:15px; background:#fff3cd; border:1px solid #ffc107; border-radius:4px;">
                <p style="margin:0 0 10px 0;"><strong>⚠️ <?php echo htmlspecialchars($LANG['ENV_URL_FOPEN_DISABLED_TITLE']); ?></strong></p>
                <p style="margin:0 0 10px 0;"><?php echo htmlspecialchars($LANG['ENV_URL_FOPEN_DISABLED_INFO']); ?></p>
                <button type="button" class="btn-secondary" onclick="jumpToUpload()">
                    📤 <?php echo $LANG['JUMP_TO_UPLOAD']; ?>
                </button>
            </div>
            <?php endif; ?>
        </div>

        <!-- Manual Upload Section -->
        <div id="manual-upload-section" class="updates-section" style="margin-top: 30px;">
            <h3 class="section-title-gray"><?php echo $LANG['MANUAL_UPLOAD_TITLE']; ?></h3>

            <p style="margin-bottom: 15px; color: #666;">
                <?php echo $LANG['MANUAL_UPLOAD_DESCRIPTION']; ?>
            </p>

            <form id="upload-form" method="post" action="<?php echo WB_URL; ?>/modules/wbce_updater/upload.php" enctype="multipart/form-data" onsubmit="return handleUploadSubmit(event);">
                <?php echo $admin->getFTAN(); ?>

                <div class="upload-controls">
                    <input type="file"
                           name="zip_file"
                           id="zip_file"
                           accept=".zip,application/zip"
                           class="file-input"
                           onchange="enableUploadButton()">

                    <button type="submit"
                            id="upload-button"
                            class="btn-primary"
                            disabled>
                        📤 <?php echo $LANG['UPLOAD_AND_PREPARE']; ?>
                    </button>
                </div>

                <div style="margin-top: 10px;">
                    <label for="upload_target_version" style="font-size: 13px; color: #555;">
                        <?php echo $LANG['TARGET_VERSION']; ?> <span style="color: #999;"><?php echo $LANG['TARGET_VERSION_HINT']; ?></span>
                    </label><br>
                    <input type="text"
                           id="upload_target_version"
                           placeholder="z.B. 1.6.6"
                           pattern="v?\d+\.\d+(\.\d+)?"
                           style="margin-top: 4px; padding: 6px 10px; border: 1px solid #ccc; border-radius: 4px; font-size: 13px; width: 180px;">
                </div>

                <input type="hidden" name="backup_confirmed_upload" id="form_backup_confirmed_upload">
                <input type="hidden" name="enable_maintenance_upload" id="form_enable_maintenance_upload">
                <input type="hidden" name="target_version_upload" id="form_target_version_upload">

                <div class="info-box" style="margin-top: 15px; font-size: 13px;">
                    <p style="margin: 0 0 8px 0;">
                        <strong><?php echo $LANG['UPLOAD_NOTE']; ?></strong>
                    </p>
                    <?php
                    // Get max upload size
                    $upload_max = ini_get('upload_max_filesize');
                    $post_max = ini_get('post_max_size');
                    $max_size = min($upload_max, $post_max);

                    if (!function_exists('parse_size')) {
                        function parse_size($size) {
                            $unit = preg_replace('/[^bkmgtpezy]/i', '', $size);
                            $size = preg_replace('/[^0-9\.]/', '', $size);
                            if ($unit) {
                                return round($size * pow(1024, stripos('bkmgtpezy', $unit[0])));
                            }
                            return round($size);
                        }
                    }

                    $max_bytes = parse_size($max_size);
                    $post_max_bytes = parse_size($post_max);
                    $min_required_bytes = 12 * 1024 * 1024; // 12 MB

                    echo '<p style="margin: 0; color: #666;">';
                    echo $LANG['MAX_UPLOAD_SIZE'] . ': <strong>' . $max_size . '</strong><br>';
                    echo 'post_max_size: <strong>' . $post_max . '</strong>';
                    echo '</p>';

                    if ($max_bytes < $min_required_bytes) {
                        // Show warning if less than 12MB
                        echo '<div class="alert-warning" style="margin: 10px 0; padding: 12px; background: #fff3cd; border: 2px solid #f39c12; border-radius: 4px;">';
                        echo '<p style="margin: 0; color: #856404; font-weight: bold;">⚠️ ' . $LANG['UPLOAD_SIZE_WARNING'] . '</p>';
                        echo '<p style="margin: 5px 0 0 0; color: #856404;">';
                        echo '(' . $LANG['RECOMMENDED'] . ': 12M+)';
                        echo '</p>';
                        echo '</div>';
                    }
                    ?>

                    <script>
                    // Store PHP limits in JavaScript
                    window.phpUploadMaxBytes = <?php echo $max_bytes; ?>;
                    window.phpPostMaxBytes = <?php echo $post_max_bytes; ?>;
                    </script>
                </div>
            </form>
        </div>

        <?php if (!empty($wbce_updater_custom_source_url)): ?>
        <!-- Custom Source Section -->
        <div class="updates-section" style="margin-top: 30px; border-left: 4px solid #f39c12;">
            <h3 class="section-title-gray">⚠️ <?php echo htmlspecialchars($LANG['CUSTOM_SOURCE_TITLE']); ?></h3>
            <div style="background:#fff3cd; border:1px solid #ffc107; border-radius:4px; padding:12px 15px; margin-bottom:15px; font-size:13px;">
                <strong><?php echo htmlspecialchars($LANG['CUSTOM_SOURCE_CONFIGURED']); ?></strong><br>
                <code style="word-break:break-all;"><?php echo htmlspecialchars($wbce_updater_custom_source_url); ?></code>
            </div>
            <?php if ($env_has_url_fopen): ?>
            <button type="button"
                    class="btn-download download-button"
                    onclick="prepareCustomSourceUpdate()"
                    disabled>
                📥 <?php echo htmlspecialchars($LANG['CUSTOM_SOURCE_BUTTON']); ?>
            </button>
            <?php else: ?>
            <p style="color:#856404; font-size:13px; margin:0;">⚠️ <?php echo htmlspecialchars($LANG['ENV_URL_FOPEN_DISABLED_SHORT']); ?></p>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Update Form (hidden) -->
        <form id="update-form" method="post" action="<?php echo WB_URL; ?>/modules/wbce_updater/download.php" style="display:none;">
            <?php echo $admin->getFTAN(); ?>
            <input type="hidden" name="source" id="form_source" value="github">
            <input type="hidden" name="release_tag" id="form_release_tag">
            <input type="hidden" name="backup_confirmed" id="form_backup_confirmed">
            <input type="hidden" name="enable_maintenance" id="form_enable_maintenance">
        </form>

    <script>
        // Current version for comparison
        const currentVersion = '<?php echo $current_version; ?>';

        /**
         * Opens Backup Plus in new window
         */
        function openBackupPlus() {
            const backupWindow = window.open(
                '<?php echo ADMIN_URL; ?>/admintools/tool.php?tool=backup_plus',
                '_blank',
                'width=1000,height=800'
            );

        }

        /**
         * Enable/disable update buttons based on backup confirmation
         */
        function enableUpdateButton() {
            const checkbox = document.getElementById('backup_confirmed');
            const buttons = document.querySelectorAll('.download-button');

            buttons.forEach(button => {
                button.disabled = !checkbox.checked;
            });

            // Upload button is handled separately by enableUploadButton()
            // It only depends on file selection, not checkbox state
        }

        /**
         * Time of a Unix timestamp for messages (with date if not today)
         */
        function formatTimestamp(ts) {
            const d = new Date(ts * 1000);
            const time = d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
            return d.toDateString() === new Date().toDateString()
                ? time
                : d.toLocaleDateString() + ' ' + time;
        }

        /**
         * Load available updates from GitHub
         *
         * @param {boolean} force true = ask GitHub now (button), false = cached list is fine (page load)
         */
        function loadAvailableUpdates(force) {
            const container = document.getElementById('updates-container');
            const loading = document.getElementById('loading');
            const LANG_JS = <?php echo json_encode([
                'error'      => $LANG['ERROR_LOADING_UPDATES'],
                'timeout'    => $LANG['GITHUB_TIMEOUT_HINT'],
                'limit'      => $LANG['GITHUB_RATE_LIMIT'],
                'limitHint'  => $LANG['GITHUB_RATE_LIMIT_HINT'],
                'stale'      => $LANG['CACHED_DATA_INFO'],
                'staleLimit' => $LANG['CACHED_DATA_RATE_LIMIT'],
                'fetchedAt'  => $LANG['LIST_FETCHED_AT'],
                'none'       => $LANG['NO_UPDATES_AVAILABLE'],
            ]); ?>;

            loading.style.display = 'block';
            container.innerHTML = '';

            const body = new URLSearchParams();
            if (force) {
                body.append('force', '1');
            }

            fetch('<?php echo WB_URL; ?>/modules/wbce_updater/check_version.php', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                },
                body: body,
                credentials: 'same-origin'
            })
            .then(response => response.text().then(text => {
                // Error answers are JSON as well; parse them to show the message
                let data = null;
                try {
                    data = JSON.parse(text);
                } catch (e) {
                    console.error('Invalid JSON:', text.substring(0, 500));
                }
                if (data === null || typeof data !== 'object') {
                    throw new Error(response.ok
                        ? (text.trim() === '' ? 'Empty response from server' : 'Invalid JSON response: ' + text.substring(0, 100))
                        : 'Server error (' + response.status + ')');
                }
                return data;
            }))
            .then(data => {
                loading.style.display = 'none';

                if (data.error) {
                    let errorHtml = '<div class="error-box">' + escapeHtml(LANG_JS.error) + ': ';
                    if (data.rate_limit) {
                        errorHtml += escapeHtml(LANG_JS.limit.replace('%s', data.limit_reset ? formatTimestamp(data.limit_reset) : '?'))
                            + '<br><br><em>' + escapeHtml(LANG_JS.limitHint) + '</em>';
                    } else {
                        errorHtml += escapeHtml(data.error);
                        if (data.error.includes('Timeout') || data.error.includes('Gateway')) {
                            errorHtml += '<br><br><em>' + escapeHtml(LANG_JS.timeout) + '</em>';
                        }
                    }
                    container.innerHTML = errorHtml + '</div>';
                    return;
                }

                // Age of the list: notice if GitHub could not be asked
                let cacheInfo = '';
                if (data.stale && data.fetched_at) {
                    const msg = data.limit_reset
                        ? LANG_JS.staleLimit.replace('%1', formatTimestamp(data.fetched_at)).replace('%2', formatTimestamp(data.limit_reset))
                        : LANG_JS.stale.replace('%s', formatTimestamp(data.fetched_at));
                    cacheInfo = '<div class="info-box" style="margin-bottom: 15px;">' + escapeHtml(msg)
                        + (data.limit_reset ? '<br><em>' + escapeHtml(LANG_JS.limitHint) + '</em>' : '')
                        + '</div>';
                } else if (data.fetched_at) {
                    cacheInfo = '<p class="list-fetched-at">' + escapeHtml(LANG_JS.fetchedAt.replace('%s', formatTimestamp(data.fetched_at))) + '</p>';
                }

                if (data.updates && data.updates.length > 0) {
                    container.innerHTML = cacheInfo;
                    displayUpdates(data.updates);
                } else {
                    container.innerHTML = cacheInfo + '<div class="info-box">' + LANG_JS.none + '</div>';
                }
            })
            .catch(error => {
                loading.style.display = 'none';
                container.innerHTML = '<div class="error-box">' + escapeHtml(LANG_JS.error) + ': '
                    + escapeHtml(error.message) + '</div>';
                console.error('Error:', error);
            });
        }

        /**
         * Mark updates according to display rules:
         * - Same minor version: Show all patch updates
         * - Next minor version (+1): Show only highest patch
         * - Higher minor versions (+2 or more): Show only first (lowest) version
         * - Major version changes: Show only first version
         *
         * Returns all updates with 'hidden' property set accordingly
         */
        function markUpdatesVisibility(updates) {
            const current = parseVersion(currentVersion);
            const result = [];

            // Group updates by major.minor
            const grouped = {};
            updates.forEach(update => {
                if (!isNewerVersion(currentVersion, update.version)) {
                    return; // Skip older or same versions
                }

                const v = parseVersion(update.version);
                const key = v.major + '.' + v.minor;

                if (!grouped[key]) {
                    grouped[key] = [];
                }
                grouped[key].push({
                    ...update,
                    parsed: v,
                    hidden: false // Default: visible
                });
            });

            // Sort each group by patch version
            Object.keys(grouped).forEach(key => {
                grouped[key].sort((a, b) => a.parsed.patch - b.parsed.patch);
            });

            // Process each group according to rules
            Object.keys(grouped).forEach(key => {
                const group = grouped[key];
                if (group.length === 0) return;

                const v = group[0].parsed;
                const majorDiff = v.major - current.major;
                const minorDiff = v.minor - current.minor;

                if (majorDiff === 0 && minorDiff === 0) {
                    // Same minor version: Show ALL patch updates
                    group.forEach(update => {
                        update.hidden = false;
                        result.push(update);
                    });
                } else if (majorDiff === 0 && minorDiff === 1) {
                    // Next minor version (+1): Show only HIGHEST patch, hide others
                    const highestIndex = group.length - 1;
                    group.forEach((update, index) => {
                        update.hidden = (index !== highestIndex);
                        result.push(update);
                    });
                } else {
                    // Higher minor (+2 or more) or different major: Show only LOWEST, hide others
                    group.forEach((update, index) => {
                        update.hidden = (index !== 0);
                        result.push(update);
                    });
                }
            });

            // Sort all updates by version (ascending)
            result.sort((a, b) => {
                if (a.parsed.major !== b.parsed.major) return a.parsed.major - b.parsed.major;
                if (a.parsed.minor !== b.parsed.minor) return a.parsed.minor - b.parsed.minor;
                return a.parsed.patch - b.parsed.patch;
            });

            return result;
        }

        /**
         * Parse version string into object
         */
        function parseVersion(versionStr) {
            const parts = versionStr.split('.').map(Number);
            return {
                major: parts[0] || 0,
                minor: parts[1] || 0,
                patch: parts[2] || 0
            };
        }

        /**
         * Toggle visibility of hidden updates
         */
        function toggleHiddenUpdates() {
            const container = document.getElementById('updates-container');
            const hiddenItems = container.querySelectorAll('.update-hidden');
            const toggleBtns = container.querySelectorAll('.toggle-hidden-btn');
            const isCurrentlyHidden = hiddenItems.length > 0 && hiddenItems[0].style.display === 'none';

            hiddenItems.forEach(item => {
                item.style.display = isCurrentlyHidden ? 'block' : 'none';
            });

            toggleBtns.forEach(btn => {
                btn.textContent = isCurrentlyHidden
                    ? '<?php echo $LANG['HIDE_ADDITIONAL_UPDATES']; ?>'
                    : '<?php echo $LANG['SHOW_ADDITIONAL_UPDATES']; ?>';
            });
        }

        /**
         * Display available updates
         */
        function displayUpdates(updates) {
            const container = document.getElementById('updates-container');
            container.innerHTML = '';

            // Mark updates with visibility according to rules
            const allUpdates = markUpdatesVisibility(updates);

            // Count hidden updates
            const hiddenCount = allUpdates.filter(u => u.hidden).length;

            // Separate recommended and other updates
            let recommendedUpdate = null;
            const otherUpdates = [];
            const patchUpdates = [];

            // Calculate risk levels and collect patch updates
            allUpdates.forEach(update => {
                const riskLevel = calculateRiskLevel(currentVersion, update.version);
                update.riskLevel = riskLevel;

                // Collect all visible patch updates
                if (riskLevel === 'patch' && !update.hidden) {
                    patchUpdates.push(update);
                } else {
                    otherUpdates.push(update);
                }
            });

            // Select HIGHEST (last in ascending-sorted array) patch update as recommended
            if (patchUpdates.length > 0) {
                recommendedUpdate = patchUpdates[patchUpdates.length - 1];

                // All other patch updates go to "other updates"
                for (let i = 0; i < patchUpdates.length - 1; i++) {
                    otherUpdates.push(patchUpdates[i]);
                }
            }

            // Display recommended update
            if (recommendedUpdate) {
                const recSection = document.createElement('div');
                recSection.className = 'recommended-section';
                recSection.innerHTML = '<h3 class="section-title-green"><?php echo $LANG['RECOMMENDED_UPDATE']; ?></h3>';
                recSection.appendChild(createUpdateCard(recommendedUpdate, true, false));
                container.appendChild(recSection);
            }

            // Display other updates section
            if (otherUpdates.length > 0) {
                const otherSection = document.createElement('div');
                otherSection.className = 'other-updates-section';
                otherSection.innerHTML = '<h3 class="section-title-gray"><?php echo $LANG['OTHER_UPDATES']; ?></h3>';

                // Add toggle button at the top if there are hidden updates
                if (hiddenCount > 0) {
                    const toggleBtnTop = document.createElement('button');
                    toggleBtnTop.type = 'button';
                    toggleBtnTop.className = 'btn-toggle toggle-hidden-btn';
                    toggleBtnTop.textContent = '<?php echo $LANG['SHOW_ADDITIONAL_UPDATES']; ?>';
                    toggleBtnTop.onclick = toggleHiddenUpdates;
                    otherSection.appendChild(toggleBtnTop);

                    const countInfo = document.createElement('span');
                    countInfo.className = 'hidden-count';
                    countInfo.textContent = ' (' + hiddenCount + ' <?php echo $LANG['HIDDEN_UPDATES']; ?>)';
                    otherSection.appendChild(countInfo);
                }

                otherUpdates.forEach(update => {
                    otherSection.appendChild(createUpdateCard(update, false, update.hidden));
                });

                // Add toggle button at the bottom if there are hidden updates
                if (hiddenCount > 0) {
                    const toggleBtnBottom = document.createElement('button');
                    toggleBtnBottom.type = 'button';
                    toggleBtnBottom.className = 'btn-toggle toggle-hidden-btn';
                    toggleBtnBottom.textContent = '<?php echo $LANG['SHOW_ADDITIONAL_UPDATES']; ?>';
                    toggleBtnBottom.onclick = toggleHiddenUpdates;
                    otherSection.appendChild(toggleBtnBottom);
                }

                container.appendChild(otherSection);
            }

            // Check if no updates were found
            if (!recommendedUpdate && otherUpdates.length === 0) {
                container.innerHTML = '<div class="info-box">' +
                    '<strong>✓ <?php echo $LANG['NO_UPDATES_AVAILABLE']; ?></strong><br>' +
                    '<?php echo $LANG['UP_TO_DATE']; ?>' +
                    '</div>';
            }

            // Enable/disable buttons based on backup checkbox
            enableUpdateButton();
        }

        /**
         * Create update card element
         */
        function createUpdateCard(update, isRecommended, isHidden = false) {
            const div = document.createElement('div');
            div.className = 'update-item risk-' + update.riskLevel + (isHidden ? ' update-hidden' : '');

            // Hide element initially if marked as hidden
            if (isHidden) {
                div.style.display = 'none';
            }

            const riskLabels = {
                'patch': '<?php echo $LANG['RISK_PATCH']; ?>',
                'minor': '<?php echo $LANG['RISK_MINOR']; ?>',
                'major': '<?php echo $LANG['RISK_MAJOR']; ?>'
            };

            const riskIcons = {
                'patch': '✓',
                'minor': '⚠️',
                'major': '🛑'
            };

            div.innerHTML = `
                <div class="update-header">
                    <div class="update-version-title">
                        <h4>${currentVersion} → ${update.version}</h4>
                        <span class="badge badge-${update.riskLevel}">${riskIcons[update.riskLevel]} ${riskLabels[update.riskLevel]}</span>
                    </div>
                </div>
                <div class="update-content">
                    <h5 class="update-name">${escapeHtml(update.name)}</h5>
                    <p class="update-date"><?php echo $LANG['RELEASED']; ?>: ${formatDate(update.published_at)}</p>
                    ${update.body ? '<div class="update-description">' + escapeHtml(update.body.substring(0, 250)) + ' ...</div>' : ''}
                    ${update.html_url ? '<p class="update-link"><a href="' + escapeHtml(update.html_url) + '" target="_blank"><?php echo $LANG['VIEW_DETAILS']; ?></a></p>' : ''}
                </div>
                <div class="update-actions">
                    <button type="button"
                            class="btn-download download-button"
                            onclick="prepareUpdate('${escapeHtml(update.tag)}', '${update.riskLevel}')"
                            disabled>
                        📥 <?php echo $LANG['DOWNLOAD_PREPARE']; ?>
                    </button>
                </div>
            `;

            return div;
        }

        /**
         * Check if target version is newer than current version
         */
        function isNewerVersion(current, target) {
            const c = current.split('.').map(Number);
            const t = target.split('.').map(Number);

            // Ensure we have at least 3 parts (major.minor.patch)
            while (c.length < 3) c.push(0);
            while (t.length < 3) t.push(0);

            // Compare major version
            if (t[0] > c[0]) return true;
            if (t[0] < c[0]) return false;

            // Major is same, compare minor version
            if (t[1] > c[1]) return true;
            if (t[1] < c[1]) return false;

            // Major and minor are same, compare patch version
            if (t[2] > c[2]) return true;

            // Same version or older
            return false;
        }

        /**
         * Calculate risk level based on version comparison
         *
         * Risk levels:
         * - major (red): major version differs OR minor difference > 1
         * - minor (yellow): minor difference == 1
         * - patch (green): only the patch version differs
         */
        function calculateRiskLevel(current, target) {
            const c = current.split('.').map(Number);
            const t = target.split('.').map(Number);

            // Ensure we have at least 3 parts
            while (c.length < 3) c.push(0);
            while (t.length < 3) t.push(0);

            // Major version change (1.x → 2.x) = major risk
            if (c[0] !== t[0]) return 'major';

            // Minor version difference
            const minorDiff = t[1] - c[1];

            // Minor jump > 1 (e.g. 1.5 → 1.7) = major risk (red)
            if (minorDiff > 1) return 'major';

            // Minor jump == 1 (e.g. 1.5 → 1.6) = minor risk (yellow)
            if (minorDiff === 1) return 'minor';

            // Patch version change (1.6.3 → 1.6.5) = patch risk (green)
            return 'patch';
        }

        /**
         * Prepare update by submitting form
         */
        function prepareUpdate(releaseTag, riskLevel) {
            // Extra confirmation for minor and major updates
            if (riskLevel === 'minor') {
                if (!confirm('<?php echo $LANG['CONFIRM_MINOR_UPDATE']; ?>')) {
                    return;
                }
            } else if (riskLevel === 'major') {
                if (!confirm('<?php echo $LANG['CONFIRM_MAJOR_UPDATE']; ?>')) {
                    return;
                }
            }

            // No extra "download now?" dialog (issue #5): downloading changes
            // nothing yet, the next page still asks before anything is unpacked.

            // Fill form and submit
            document.getElementById('form_source').value = 'github';
            document.getElementById('form_release_tag').value = releaseTag;
            document.getElementById('form_backup_confirmed').value =
                document.getElementById('backup_confirmed').checked ? '1' : '0';
            document.getElementById('form_enable_maintenance').value =
                document.getElementById('enable_maintenance').checked ? '1' : '0';

            // Show loading spinner
            showLoadingSpinner();

            document.getElementById('update-form').submit();
        }

        <?php if (!empty($wbce_updater_custom_source_url)): ?>
        /**
         * Download from custom (non-official) update source
         */
        function prepareCustomSourceUpdate() {
            const warningMsg = <?php echo json_encode(sprintf($LANG['CUSTOM_SOURCE_WARNING'], $wbce_updater_custom_source_url)); ?>;
            const confirmMsg = <?php echo json_encode($LANG['CUSTOM_SOURCE_CONFIRM']); ?>;

            if (!confirm(warningMsg)) return;
            if (!confirm(confirmMsg)) return;

            document.getElementById('form_source').value = 'custom';
            document.getElementById('form_release_tag').value = '';
            document.getElementById('form_backup_confirmed').value =
                document.getElementById('backup_confirmed').checked ? '1' : '0';
            document.getElementById('form_enable_maintenance').value =
                document.getElementById('enable_maintenance').checked ? '1' : '0';

            showLoadingSpinner();
            document.getElementById('update-form').submit();
        }
        <?php endif; ?>

        /**
         * Format date string
         */
        function formatDate(dateString) {
            const date = new Date(dateString);
            return date.toLocaleDateString('<?php echo LANGUAGE; ?>', {
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            });
        }

        /**
         * Escape HTML
         */
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        /**
         * Jump to manual upload section
         */
        function jumpToUpload() {
            const uploadSection = document.getElementById('manual-upload-section');
            if (uploadSection) {
                uploadSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        /**
         * Enable upload button when file is selected
         */
        function enableUploadButton() {
            const fileInput = document.getElementById('zip_file');
            const uploadButton = document.getElementById('upload-button');

            // Enable upload button if file is selected (backup check happens on submit)
            if (fileInput.files.length > 0) {
                uploadButton.disabled = false;
            } else {
                uploadButton.disabled = true;
            }
        }

        /**
         * Handle upload form submission
         */
        function handleUploadSubmit(event) {
            const backupCheckbox = document.getElementById('backup_confirmed');
            const fileInput = document.getElementById('zip_file');

            // Check if backup is confirmed
            if (!backupCheckbox.checked) {
                alert('<?php echo $LANG['ERROR_BACKUP_NOT_CONFIRMED']; ?>');
                event.preventDefault();
                return false;
            }

            // Check if file is selected
            if (fileInput.files.length === 0) {
                alert('<?php echo $LANG['ERROR_NO_FILE_UPLOADED']; ?>');
                event.preventDefault();
                return false;
            }

            // Check file size against PHP limits
            const file = fileInput.files[0];
            const fileSize = file.size;

            if (fileSize > window.phpUploadMaxBytes) {
                alert(<?php echo json_encode($LANG['UPLOAD_TOO_LARGE']); ?>
                    .replace('%1', (fileSize / 1024 / 1024).toFixed(2))
                    .replace('%2', (window.phpUploadMaxBytes / 1024 / 1024).toFixed(2)));
                event.preventDefault();
                return false;
            }

            if (fileSize > (window.phpPostMaxBytes - 1048576)) {
                alert(<?php echo json_encode($LANG['UPLOAD_TOO_LARGE_POST']); ?>
                    .replace('%1', (fileSize / 1024 / 1024).toFixed(2))
                    .replace('%2', (window.phpPostMaxBytes / 1024 / 1024).toFixed(2)));
                event.preventDefault();
                return false;
            }

            // Set hidden form fields from checkboxes and inputs
            document.getElementById('form_backup_confirmed_upload').value =
                backupCheckbox.checked ? '1' : '0';
            document.getElementById('form_enable_maintenance_upload').value =
                document.getElementById('enable_maintenance').checked ? '1' : '0';
            const versionInput = document.getElementById('upload_target_version');
            document.getElementById('form_target_version_upload').value =
                versionInput ? versionInput.value.trim() : '';

            // No extra "upload now?" dialog (issue #5): the next page still asks
            // before anything is unpacked.

            // Update spinner overlay text for upload context
            const overlayText = document.querySelector('#loading-overlay .loading-text');
            const overlaySubtext = document.querySelector('#loading-overlay .loading-subtext');
            if (overlayText)    overlayText.textContent = '⏳ <?php echo $LANG['LOADING_UPLOAD']; ?>...';
            if (overlaySubtext) overlaySubtext.textContent = '<?php echo $LANG['UPLOAD_PLEASE_WAIT']; ?>';

            // Show loading spinner
            showLoadingSpinner();

            // Also disable button as visual feedback
            document.getElementById('upload-button').disabled = true;
            document.getElementById('upload-button').textContent = '⏳ <?php echo $LANG['LOADING_UPLOAD']; ?>...';

            return true;
        }

        /**
         * Show loading spinner overlay
         */
        function showLoadingSpinner() {
            const overlay = document.getElementById('loading-overlay');
            if (overlay) {
                overlay.classList.add('active');
            }
        }

        /**
         * Hide loading spinner overlay
         */
        function hideLoadingSpinner() {
            const overlay = document.getElementById('loading-overlay');
            if (overlay) {
                overlay.classList.remove('active');
            }
        }

        // Auto-load updates on page load
        window.addEventListener('DOMContentLoaded', function() {
            loadAvailableUpdates(false);
        });
    </script>

    <!-- Loading Spinner Overlay -->
    <div id="loading-overlay" class="loading-overlay">
        <div class="loading-content">
            <div class="spinner"></div>
            <div class="loading-text"><?php echo $LANG['LOADING_DOWNLOAD']; ?>...</div>
            <div class="loading-subtext">
                <?php echo $LANG['DOWNLOAD_PLEASE_WAIT']; ?>
            </div>
        </div>
    </div>
</div> <!-- end wbce-updater-container -->
<?php
// Footer is printed by the framework - do NOT call $admin->print_footer() here!

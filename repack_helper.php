<?php
/**
 * WBCE Update-Assistent - ZIP Repack Helper
 *
 * Intelligent ZIP repack function for GitHub releases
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
 * Returns a module language string, or the English fallback if the caller
 * has not loaded the language file.
 *
 * @param string $key      Key in $LANG
 * @param string $fallback English text (sprintf format)
 * @param mixed  ...$args  sprintf arguments
 * @return string
 */
function wbce_updater_text($key, $fallback, ...$args) {
    global $LANG;
    $format = (isset($LANG[$key]) && is_string($LANG[$key])) ? $LANG[$key] : $fallback;
    return $args ? vsprintf($format, $args) : $format;
}

/**
 * Automatically finds the WBCE subfolder inside a GitHub ZIP
 *
 * @param ZipArchive $zip Opened ZIP archive
 * @return string|false Path to the WBCE folder, or false
 */
function findWbceFolder($zip) {
    $foundPaths = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        $path = $stat['name'];

        // Look for files that are guaranteed to exist in the wbce/ root and
        // are specific enough not to accidentally match inside a module.
        // Note: don't use 'config.php' - not present in the release ZIP
        // (only config.php.new), but present in modules like ckeditor/filemanager.
        $wbceMarkers = [
            'framework/class.admin.php',
            'framework/class.wb.php',
            'admin/admintools/tool.php',
            'install/index.php',
        ];

        foreach ($wbceMarkers as $marker) {
            if (substr($path, -strlen($marker)) === $marker) {
                // Extract the base path (everything before the marker)
                $basePath = substr($path, 0, strrpos($path, $marker));
                $foundPaths[] = $basePath;
            }
        }
    }

    if (empty($foundPaths)) {
        return false;
    }

    // The most frequently occurring path is most likely the correct one
    $pathCounts = array_count_values($foundPaths);
    arsort($pathCounts);

    return key($pathCounts);
}

/**
 * Alternative: look for a folder with a specific name
 *
 * @param ZipArchive $zip Opened ZIP archive
 * @param string $folderName Name of the folder to look for (e.g. 'wbce')
 * @return string|false Full path to the folder
 */
function findFolderByName($zip, $folderName = 'wbce') {
    $candidates = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        $path = $stat['name'];

        if (preg_match('#/?' . preg_quote($folderName, '#') . '/#', $path)) {
            // Extract the path up to and including the folder we're looking for
            $pos = strpos($path, $folderName . '/');
            if ($pos !== false) {
                $candidate = substr($path, 0, $pos + strlen($folderName) + 1);
                $candidates[] = $candidate;
            }
        }
    }

    if (empty($candidates)) {
        return false;
    }

    // The shortest path is most likely the correct one
    usort($candidates, function($a, $b) {
        return strlen($a) - strlen($b);
    });

    return $candidates[0];
}

/**
 * Repacks a ZIP with automatic path detection
 *
 * @param string $sourceZip Source ZIP file
 * @param string $targetZip Target ZIP file
 * @param string|null $subPath Optional subfolder path (null = auto-detect)
 * @param string $targetFolderName Folder name to look for during auto-detect
 * @return array ['success' => bool, 'message' => string, 'found_path' => string]
 */
function repackZip($sourceZip, $targetZip, $subPath = null, $targetFolderName = 'wbce') {
    $zip = new ZipArchive();
    $newZip = new ZipArchive();
    $result = [
        'success' => false,
        'message' => '',
        'found_path' => ''
    ];

    if ($zip->open($sourceZip) !== TRUE) {
        $result['message'] = wbce_updater_text('REPACK_SOURCE_OPEN_FAILED', 'Could not open the source ZIP: %s', basename($sourceZip));
        return $result;
    }

    if ($subPath === null) {
        // Method 1: look for typical WBCE files
        $detectedPath = findWbceFolder($zip);

        // Method 2 (fallback): look for a folder name
        if ($detectedPath === false) {
            $detectedPath = findFolderByName($zip, $targetFolderName);
        }

        if ($detectedPath === false) {
            $zip->close();
            $result['message'] = wbce_updater_text('REPACK_WBCE_FOLDER_NOT_FOUND', 'The WBCE folder could not be found in the package');
            return $result;
        }

        $subPath = $detectedPath;
        $result['found_path'] = $subPath;
    }

    // Normalize the path (must end with / if not empty)
    $subPath = rtrim($subPath, '/');
    if ($subPath !== '') {
        $subPath .= '/';
    }

    if ($newZip->open($targetZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
        $zip->close();
        $result['message'] = wbce_updater_text('REPACK_TARGET_CREATE_FAILED', 'Could not create the target ZIP: %s', basename($targetZip));
        return $result;
    }

    $filesAdded = 0;
    $errors = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        $fullPath = $stat['name'];

        if ($subPath === '' || strpos($fullPath, $subPath) === 0) {
            // Strip the prefix to get the new relative path
            $relativePath = $subPath === '' ? $fullPath : substr($fullPath, strlen($subPath));

            // Security: Check for path traversal attempts
            if (strpos($relativePath, '..') !== false) {
                $errors[] = wbce_updater_text('REPACK_INVALID_PATH', 'Security warning: invalid path skipped: %s', $relativePath);
                continue;
            }

            // Only add if it's not an empty folder name
            if ($relativePath !== false && $relativePath !== "" && substr($relativePath, -1) !== '/') {
                $content = $zip->getFromIndex($i);

                if ($content === false) {
                    $errors[] = wbce_updater_text('REPACK_READ_FAILED', 'Could not read file: %s', $fullPath);
                    continue;
                }

                if ($newZip->addFromString($relativePath, $content)) {
                    $filesAdded++;
                } else {
                    $errors[] = wbce_updater_text('REPACK_ADD_FAILED', 'Could not add file: %s', $relativePath);
                }
            }
        }
    }

    $newZip->close();
    $zip->close();

    if ($filesAdded === 0) {
        $result['message'] = wbce_updater_text('REPACK_NO_FILES', 'No files found in path: %s', $subPath);
        @unlink($targetZip); // Delete the empty ZIP
        return $result;
    }

    $result['success'] = true;
    $result['message'] = wbce_updater_text('REPACK_DONE', '%d files repacked', $filesAdded)
                         . ($subPath !== '' ? ' (' . $subPath . ')' : '');

    if (!empty($errors)) {
        $result['message'] .= ' ' . wbce_updater_text('REPACK_ERRORS', '(%d errors)', count($errors));
        $result['errors'] = $errors;
    }

    return $result;
}

/**
 * Detects an individually renamed admin directory and renames the
 * "admin/" folder in the already packed update ZIP accordingly.
 *
 * WBCE release packages always contain an "admin/" folder. Without this
 * adjustment, updating with a renamed admin directory would just create a
 * new, unused "admin/" folder and leave the actually active directory unpatched.
 *
 * @param string $zipPath Path to the already packed wbceup.zip (modified in-place)
 * @return array ['renamed' => int, 'admin_dir' => string]
 */
function adjustAdminFolderName($zipPath) {
    $result = ['renamed' => 0, 'admin_dir' => 'admin'];

    if (!defined('WB_URL') || !defined('ADMIN_URL')) {
        return $result;
    }

    // Derive the physical name of the active admin directory from ADMIN_URL
    $adminDirName = trim(str_replace(rtrim(WB_URL, '/'), '', ADMIN_URL), '/');

    // Only act if clearly detected, different from the default, and safe
    // (no path separators, dots, etc.)
    if ($adminDirName === '' || $adminDirName === 'admin' || !preg_match('/^[A-Za-z0-9_-]+$/', $adminDirName)) {
        return $result;
    }

    $result['admin_dir'] = $adminDirName;

    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== TRUE) {
        return $result;
    }

    $oldPrefix = 'admin/';
    $newPrefix = $adminDirName . '/';
    $renamed = 0;

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if ($name !== false && strpos($name, $oldPrefix) === 0) {
            $newName = $newPrefix . substr($name, strlen($oldPrefix));
            if ($zip->renameIndex($i, $newName)) {
                $renamed++;
            }
        }
    }

    $zip->close();
    $result['renamed'] = $renamed;

    return $result;
}

/**
 * Determines which currently active templates/themes are WBCE standard
 * templates and therefore should be protected from being overwritten on update.
 *
 * Extracted into its own pure function (instead of inline in execute_update.php)
 * so it can be unit-tested without a full WBCE bootstrap.
 *
 * @param string|null $activeTemplate Value of DEFAULT_TEMPLATE, or null
 * @param string|null $activeTheme Value of DEFAULT_THEME, or null
 * @param string $standardTemplatesCsv Comma-separated list (WBCE_UPDATER_STANDARD_TEMPLATES)
 * @return array List of folder names to protect (0, 1 or 2 entries)
 */
function getProtectedTemplateFolders($activeTemplate, $activeTheme, $standardTemplatesCsv) {
    $standardTemplates = array_map('trim', explode(',', $standardTemplatesCsv));
    $protected = [];

    if ($activeTemplate !== null && $activeTemplate !== '' && in_array($activeTemplate, $standardTemplates, true)) {
        $protected[] = $activeTemplate;
    }

    if ($activeTheme !== null && $activeTheme !== '' && $activeTheme !== $activeTemplate
        && in_array($activeTheme, $standardTemplates, true)) {
        $protected[] = $activeTheme;
    }

    return $protected;
}

/**
 * Checks whether a ZIP entry name lies inside one of the protected template folders.
 *
 * @param string $filename Entry name in the ZIP (e.g. "templates/wbcetik/index.php")
 * @param array $protectedTemplateFolders Result of getProtectedTemplateFolders()
 * @return bool
 */
function isProtectedTemplateFile($filename, array $protectedTemplateFolders) {
    return getProtectedTemplateFolderOf($filename, $protectedTemplateFolders) !== null;
}

/**
 * Returns the protected template folder a ZIP entry lies in, or null.
 *
 * @param string $filename Entry name in the ZIP
 * @param array $protectedTemplateFolders Result of getProtectedTemplateFolders()
 * @return string|null
 */
function getProtectedTemplateFolderOf($filename, array $protectedTemplateFolders) {
    foreach ($protectedTemplateFolders as $protectedFolder) {
        if (strpos($filename, 'templates/' . $protectedFolder . '/') === 0) {
            return $protectedFolder;
        }
    }
    return null;
}

/**
 * Whether a ZIP entry has the same content as a file on disk. Folders count
 * as equal; a missing file does not. CRLF and LF count as equal (the release
 * packages use LF, older packages partly CRLF).
 *
 * @param ZipArchive $zip   Opened archive
 * @param int        $index Entry index
 * @param string     $path  File on disk
 * @return bool
 */
function zipEntryEqualsFile($zip, $index, $path) {
    $stat = $zip->statIndex($index);
    if ($stat === false) {
        return false;
    }
    if (substr($stat['name'], -1) === '/') {
        return true;
    }
    if (!is_file($path)) {
        return false;
    }
    $content = $zip->getFromIndex($index);
    $onDisk  = file_get_contents($path);
    if ($content === false || $onDisk === false) {
        return false;
    }
    return $content === $onDisk
        || str_replace("\r\n", "\n", $content) === str_replace("\r\n", "\n", $onDisk);
}

/**
 * Reads $module_version / $template_version from the code of an info.php
 * without running it (the package content is not trusted code yet).
 *
 * @return string|null
 */
function readAddonInfoVersion($code, $var) {
    if (preg_match('/\$' . preg_quote($var, '/') . '\s*=\s*([\'"])([^\'"]*)\1/', (string)$code, $m)) {
        $version = trim($m[2]);
        return preg_match('/^\d/', $version) ? $version : null;
    }
    return null;
}

/**
 * Modules and templates in the package that are older than the version
 * installed on this site. They are not unpacked, so a core update does not
 * downgrade an add-on that was updated separately (e.g. the update assistant
 * itself). Compared with the info.php on disk, not with the addons table,
 * which can be outdated after FTP uploads.
 *
 * @param ZipArchive $zip      Opened update package (WBCE files in the root)
 * @param string     $basePath WB_PATH
 * @return array 'modules/dir' => ['dir' => ..., 'installed' => ..., 'package' => ...]
 */
function getNewerInstalledAddons($zip, $basePath) {
    $kept = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if (!preg_match('#^(modules|templates)/([A-Za-z0-9_-][A-Za-z0-9_.-]*)/info\.php$#', (string)$name, $m)) {
            continue;
        }
        $diskFile = rtrim($basePath, '/\\') . '/' . $m[1] . '/' . $m[2] . '/info.php';
        if (!is_file($diskFile)) {
            continue;
        }
        $var       = $m[1] === 'modules' ? 'module_version' : 'template_version';
        $package   = readAddonInfoVersion($zip->getFromIndex($i), $var);
        $installed = readAddonInfoVersion(@file_get_contents($diskFile), $var);
        if ($package !== null && $installed !== null && isAddonVersionNewer($installed, $package)) {
            $kept[$m[1] . '/' . $m[2]] = ['dir' => $m[2], 'installed' => $installed, 'package' => $package];
        }
    }
    return $kept;
}

/**
 * Known originals of the standard templates (data/template_hashes.json,
 * built by dev/make_template_hashes.php from all WBCE releases).
 *
 * @return array 'templates/x/file' => [hash prefix, ...]; empty if missing
 */
function loadTemplateOriginals() {
    $json = @file_get_contents(__DIR__ . '/data/template_hashes.json');
    $data = $json !== false ? json_decode($json, true) : null;
    return (is_array($data) && isset($data['files']) && is_array($data['files'])) ? $data['files'] : [];
}

/**
 * Whether a file on disk is an unchanged original of some WBCE release,
 * so replacing it loses no local customization. Line endings do not count.
 *
 * @param string $filename  Entry name in the ZIP ("templates/x/...")
 * @param string $path      File on disk
 * @param array  $originals Result of loadTemplateOriginals()
 * @return bool
 */
function isOriginalTemplateFile($filename, $path, array $originals) {
    if (empty($originals[$filename]) || !is_file($path)) {
        return false;
    }
    $content = @file_get_contents($path);
    if ($content === false) {
        return false;
    }
    $hash = substr(hash('sha256', str_replace("\r\n", "\n", $content)), 0, 20);
    return in_array($hash, $originals[$filename], true);
}

/**
 * Whether the installed add-on version is newer than the one in the package.
 * Old add-ons use decimal numbers ("0.72" is older than "0.8.1"), which
 * version_compare() reads the other way round. Only true when both readings
 * agree; when in doubt the package version wins.
 */
function isAddonVersionNewer($installed, $package) {
    if (!version_compare($installed, $package, '>')) {
        return false;
    }
    $a = explode('.', $installed);
    $b = explode('.', $package);
    $n = max(count($a), count($b));
    for ($k = 0; $k < $n; $k++) {
        $x = $a[$k] ?? '0';
        $y = $b[$k] ?? '0';
        if (!ctype_digit($x) || !ctype_digit($y)) {
            return true; // suffixes like "1.2.0-beta": version_compare decides
        }
        if ($k > 0) {
            // decimal reading: "72" -> 0.72, "9" -> 0.9
            $len = max(strlen($x), strlen($y));
            $x = str_pad($x, $len, '0');
            $y = str_pad($y, $len, '0');
        }
        if ($x !== $y) {
            return $k === 0 ? (int)$x > (int)$y : strcmp($x, $y) > 0;
        }
    }
    return false;
}

/**
 * Whether a ZIP entry belongs to one of the kept add-ons.
 */
function isKeptAddonFile($filename, array $kept) {
    foreach (array_keys($kept) as $prefix) {
        if (strpos($filename, $prefix . '/') === 0) {
            return true;
        }
    }
    return false;
}

/**
 * WBCE 1.7+: install/update.php deletes the paths in update_remove_list.txt,
 * also inside module folders. Drop the lines for kept add-ons so their files
 * stay untouched. (Up to 1.6 the list is part of update.php itself; it only
 * names files of old core module versions.)
 *
 * @return int Number of removed lines
 */
function filterRemoveListForKeptAddons($listFile, array $kept) {
    if (empty($kept) || !is_file($listFile)) {
        return 0;
    }
    $prefixes = [];
    foreach (array_keys($kept) as $key) {
        list($type, $dir) = explode('/', $key, 2);
        $prefixes[] = ($type === 'modules' ? '[MODULES]/' : '[TEMPLATE]/') . $dir;
    }
    $lines   = preg_split('/\r\n|\n|\r/', (string)file_get_contents($listFile));
    $out     = [];
    $removed = 0;
    foreach ($lines as $line) {
        $path = rtrim(trim($line), '/');
        $hit  = false;
        foreach ($prefixes as $prefix) {
            if ($path === $prefix || strpos($path, $prefix . '/') === 0) {
                $hit = true;
                break;
            }
        }
        if ($hit) {
            $removed++;
            continue;
        }
        $out[] = $line;
    }
    if ($removed > 0) {
        file_put_contents($listFile, implode("\n", $out));
    }
    return $removed;
}
/**
 * Debug function: shows the structure of a ZIP
 *
 * @param string $zipPath Path to the ZIP file
 * @param int $maxDepth Maximum directory depth (0 = top level only)
 * @return array List of entries
 */
function debugZipStructure($zipPath, $maxDepth = 2) {
    $zip = new ZipArchive();
    $structure = [];

    if ($zip->open($zipPath) !== TRUE) {
        return ['error' => 'Could not open the ZIP'];
    }

    for ($i = 0; $i < min($zip->numFiles, 100); $i++) { // Cap at 100 entries for safety
        $stat = $zip->statIndex($i);
        $path = $stat['name'];
        $depth = substr_count($path, '/');

        if ($maxDepth === 0 || $depth <= $maxDepth) {
            $structure[] = [
                'path' => $path,
                'size' => $stat['size'],
                'depth' => $depth
            ];
        }
    }

    $zip->close();
    return $structure;
}

// Example call with auto-detection:
/*
$result = repackZip(
    'github-download.zip',  // source ZIP
    'wbceup.zip',          // target ZIP
    null,                  // auto-detect
    'wbce'                 // look for a 'wbce' folder
);

if ($result['success']) {
    echo $result['message'];
    echo "\nFound path: " . $result['found_path'];
} else {
    echo "Error: " . $result['message'];
}
*/

// Example call with a fixed path (old method):
/*
repackZip(
    'pack.zip',
    'result.zip',
    'WBCE_CMS-1.6.5/wbce/'  // fixed path
);
*/
?>

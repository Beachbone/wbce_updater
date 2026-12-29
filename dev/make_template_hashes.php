<?php
/**
 * WBCE Updater – dev/make_template_hashes.php (not shipped)
 *
 * Builds data/template_hashes.json: every file of the standard templates and
 * themes as shipped in any WBCE release, as SHA256 of the content with LF line
 * endings. The template protection uses it to tell an unchanged original
 * (safe to replace) from a local customization (kept).
 *
 * Source is the WBCE_CMS git clone: release packages are git archives of the
 * tags. Same approach as wbce_watchdog/dev/make_legacy_hashes.php.
 *
 * Usage: php make_template_hashes.php <path to WBCE_CMS clone>
 * Run again after every new release.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
$repo = isset($argv[1]) ? $argv[1] : '';
if (!is_dir($repo . '/.git')) {
    fwrite(STDERR, "Usage: php make_template_hashes.php <WBCE_CMS clone>\n");
    exit(1);
}
chdir($repo);

// Only the templates the protection can apply to (WBCE_UPDATER_STANDARD_TEMPLATES)
$standard = ['argos_theme_reloaded', 'wbce_flat_theme', 'wbcetik', 'wbcezon', 'whiteboard', 'systemplates', 'theme_fallbacks'];

$tags = [];
foreach (explode("\n", trim((string) shell_exec('git tag --list'))) as $t) {
    if (preg_match('/^\d+\.\d+\.\d+$/', $t)) {
        $tags[] = $t;
    }
}
usort($tags, 'version_compare');

// path => [blob => true]
$blobs = [];
foreach ($tags as $t) {
    $ls = (string) shell_exec('git ls-tree -r ' . escapeshellarg($t) . ' wbce/templates');
    foreach (explode("\n", trim($ls)) as $l) {
        if (preg_match('#^\d+ blob ([0-9a-f]+)\twbce/(templates/([^/]+)/.+)$#', $l, $m)
            && in_array($m[3], $standard, true)) {
            $blobs[$m[2]][$m[1]] = true;
        }
    }
}

$p = proc_open('git cat-file --batch', [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes);
$files = [];
$n = 0;
foreach ($blobs as $path => $list) {
    foreach (array_keys($list) as $blob) {
        fwrite($pipes[0], $blob . "\n");
        fflush($pipes[0]);
        $size = (int) explode(' ', trim(fgets($pipes[1])))[2];
        $data = '';
        while (strlen($data) < $size) {
            $data .= fread($pipes[1], $size - strlen($data));
        }
        fgets($pipes[1]);
        // 80 bits are plenty to recognise an original; this is no security check
        $files[$path][substr(hash('sha256', str_replace("\r\n", "\n", $data)), 0, 20)] = true;
    }
}
fclose($pipes[0]);
proc_close($p);

ksort($files);
foreach ($files as $path => $h) {
    $files[$path] = array_keys($h);
    $n += count($h);
}

$out = __DIR__ . '/../data/template_hashes.json';
if (!is_dir(dirname($out))) {
    mkdir(dirname($out));
}
file_put_contents($out, json_encode([
    'format'    => 1,
    'generated' => gmdate('Y-m-d'),
    'releases'  => [reset($tags), end($tags)],
    'files'     => $files,
], JSON_UNESCAPED_SLASHES));
echo count($tags) . ' releases (' . $tags[0] . ' – ' . end($tags) . '), ' . count($files) . ' paths, ' . $n . ' versions, ' . filesize($out) . " bytes\n";

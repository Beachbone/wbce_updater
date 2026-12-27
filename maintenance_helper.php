<?php
/**
 * WBCE Update-Assistent - Maintenance Mode Helper
 *
 * @category    module
 * @package     wbce_updater
 * @version     1.1.2
 * @author      WBCE Community
 * @copyright   2026 WBCE Community
 * @license     MIT License
 */
defined('WB_PATH') or die("This file can't be accessed directly!");

/**
 * Makes the Settings class available on WBCE 1.4 – 1.7.
 *
 * @throws Exception if the class cannot be loaded
 */
function wbce_updater_load_settings(): void {
    // WBCE 1.7+ autoloads Settings and no longer ships class.settings.php
    if (!class_exists('Settings', true) && is_file(WB_PATH . '/framework/class.settings.php')) {
        require_once WB_PATH . '/framework/class.settings.php';
    }
    if (!class_exists('Settings', false)) {
        throw new Exception('Settings class not available');
    }
}

/**
 * Whether a maintenance mode value really locks the frontend.
 *
 * The frontend checks WB_MAINTAINANCE_MODE === true. Up to WBCE 1.6,
 * Settings::Get() returns the raw 'btrueb'/'bfalseb' right after a Set()
 * in the same request and the boolean only on later requests.
 */
function wbce_updater_maintenance_locks($value): bool {
    return $value === true || $value === 'btrueb' || $value === 'true';
}

/**
 * Whether maintenance mode is switched on as the backend shows it (any
 * non-false value, including an old '1' written by updater versions < 1.1.2).
 */
function wbce_updater_maintenance_is_on(): bool {
    try {
        wbce_updater_load_settings();
        $value = Settings::Get('wb_maintainance_mode');
    } catch (Exception $e) {
        return false;
    }
    if (wbce_updater_maintenance_locks($value)) {
        return true;
    }
    return !($value === false || $value === null
        || in_array((string)$value, ['', '0', 'bfalseb', 'false'], true));
}

/**
 * Activates WBCE maintenance mode via the Settings class.
 *
 * The frontend only locks visitors out if the setting is boolean true
 * (WB_MAINTAINANCE_MODE === true), so it is stored as bool, not as '1'.
 *
 * @param  array  $errors  Reference to the caller's error array — warnings are appended here.
 * @param  array  $LANG    Language strings array from the caller.
 * @return array           ['activated' => bool, 'already_active' => bool]
 */
function wbce_updater_enable_maintenance(array &$errors, array $LANG): array {
    $result = ['activated' => false, 'already_active' => false];

    try {
        wbce_updater_load_settings();

        if (wbce_updater_maintenance_locks(Settings::Get('wb_maintainance_mode'))) {
            $result['already_active'] = true;
            $result['activated']      = true;
            return $result;
        }

        $template_paths = [
            WB_PATH . '/templates/systemplates/maintainance.tpl.php',
            WB_PATH . '/templates/' . DEFAULT_TEMPLATE . '/systemplates/maintainance.tpl.php',
        ];

        $template_exists = false;
        foreach ($template_paths as $tpl_path) {
            if (file_exists($tpl_path)) {
                $template_exists = true;
                break;
            }
        }

        if (!$template_exists) {
            $errors[] = $LANG['WARNING_NO_MAINTENANCE_TEMPLATE'];
        }

        Settings::Set('wb_maintainance_mode', true);

        if (wbce_updater_maintenance_locks(Settings::Get('wb_maintainance_mode'))) {
            $result['activated'] = true;
        } else {
            throw new Exception('Maintenance mode setting could not be verified');
        }

    } catch (Exception $e) {
        $errors[] = $LANG['WARNING_MAINTENANCE_FAILED'] . ': ' . $e->getMessage();
    }

    return $result;
}

/**
 * Switches WBCE maintenance mode off.
 *
 * @return bool true if maintenance mode is off afterwards
 */
function wbce_updater_disable_maintenance(): bool {
    try {
        wbce_updater_load_settings();
        Settings::Set('wb_maintainance_mode', false);
        return !wbce_updater_maintenance_is_on();
    } catch (Exception $e) {
        return false;
    }
}

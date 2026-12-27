<?php
/**
 * WBCE Update-Assistent - Switch maintenance mode off
 *
 * Called from the notice in tool.php once the update is finished.
 *
 * @category    module
 * @package     wbce_updater
 * @version     1.1.2
 * @author      WBCE Community
 * @copyright   2026 WBCE Community
 * @license     MIT License
 */

// Include WBCE framework
require '../../config.php';
require_once WB_PATH . '/framework/class.admin.php';

require_once __DIR__ . '/config_defaults.php';
require_once __DIR__ . '/maintenance_helper.php';

$admin = new admin('Admintools', 'admintools', false, false);

$back = ADMIN_URL . '/admintools/tool.php?tool=wbce_updater';

if (!$admin->is_authenticated() || !$admin->isAdmin()) {
    header('Location: ' . ADMIN_URL . '/index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$admin->checkFTAN()) {
    header('Location: ' . $back);
    exit;
}

$ok = wbce_updater_disable_maintenance();

header('Location: ' . $back . '&maintenance_off=' . ($ok ? '1' : '0'));
exit;

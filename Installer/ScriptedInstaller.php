<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;
class ScriptedInstaller extends ScriptedInstallBase
{
    protected function executeInstall()
    {
        global $db;
        if (!defined('IS_ADMIN_FLAG')) define('IS_ADMIN_FLAG', true);
        require_once dirname(__DIR__) . '/admin/includes/classes/JnsOrderArchiveManager.php';
        JnsOrderArchiveManager::ensureSchema();
        zen_deregister_admin_pages(['toolsJnsOrderArchive']);
        zen_register_admin_page('toolsJnsOrderArchive', 'BOX_TOOLS_JNS_ORDER_ARCHIVE', 'FILENAME_JNS_ORDER_ARCHIVE', '', 'tools', 'Y', 25);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES . " (profile_id, page_key) VALUES (1, 'toolsJnsOrderArchive')");
        parent::executeInstall();
    }
    protected function executeUninstall()
    {
        // Keep archive data (which orders are archived + audit) on uninstall.
        zen_deregister_admin_pages(['toolsJnsOrderArchive']);
        parent::executeUninstall();
    }
}

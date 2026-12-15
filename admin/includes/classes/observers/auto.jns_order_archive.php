<?php
/**
 * zenX Order Archive observer: hides archived orders from the admin
 * Orders listing (unless ?show_archived=1 or a specific oID is opened),
 * and adds Order Archive links above the listing.
 * @license GNU General Public License v2.0
 */
class zcObserverJnsOrderArchive extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_ADMIN_ORDERS_SEARCH_PARMS', 'NOTIFY_ADMIN_ORDERS_LISTING_BUTTONS']);
    }

    private function manager()
    {
        $file = dirname(__DIR__) . '/JnsOrderArchiveManager.php';
        if (!file_exists($file)) return false;
        require_once $file;
        return true;
    }

    public function updateNotifyAdminOrdersSearchParms(&$callingClass, $notifier, $keywords, &$search, &$searchDistinct, &$newFields, &$newTable, &$orderBy)
    {
        if (empty($_SESSION['admin_id'])) return;
        if (!empty($_GET['show_archived']) || !empty($_GET['oID'])) return;
        if (!$this->manager()) return;
        JnsOrderArchiveManager::ensureSchema();
        JnsOrderArchiveManager::maybeAutoArchive();
        if (JnsOrderArchiveManager::setting('hide_from_orders', '1') !== '1') return;
        $newTable .= " LEFT JOIN " . DB_PREFIX . "jns_order_archive oa ON oa.orders_id = o.orders_id ";
        // Will the listing query already have a WHERE before ORDER BY?
        $hasWhere = !empty($_GET['cID'])
            || (isset($_GET['statusFilterSelect']) && $_GET['statusFilterSelect'] !== '')
            || trim((string)$search) !== '';
        $orderBy = ($hasWhere ? ' AND ' : ' WHERE ') . 'oa.orders_id IS NULL ' . $orderBy;
    }

    public function updateNotifyAdminOrdersListingButtons(&$callingClass, $notifier, $p1, &$extraListingContent)
    {
        if (empty($_SESSION['admin_id'])) return;
        if (!$this->manager()) return;
        JnsOrderArchiveManager::ensureSchema();
        $counts = JnsOrderArchiveManager::counts();
        $archiveUrl = zen_href_link('jns_order_archive');
        $showUrl = zen_href_link('orders', 'show_archived=1');
        $extraListingContent .= '<div style="margin:6px 0">'
            . '<a class="btn btn-default btn-sm" href="' . $archiveUrl . '">Order Archive (' . (int)$counts['archived'] . ' archived)</a> '
            . '<a class="btn btn-default btn-sm" href="' . $showUrl . '">Show archived in this list</a>'
            . '</div>';
    }
}

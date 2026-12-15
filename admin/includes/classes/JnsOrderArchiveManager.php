<?php
/**
 * zenX Order Archive manager.
 * Archiving never deletes or changes an order: it records the order id in
 * jns_order_archive, and the admin Orders listing hides archived orders
 * (observer on NOTIFY_ADMIN_ORDERS_SEARCH_PARMS). Unarchiving removes the
 * record and the order is back in the list exactly as it was.
 * @license GNU General Public License v2.0
 */
class JnsOrderArchiveManager
{
    private static $schemaReady = false;

    public static function q($sql) { global $db; return $db->Execute($sql); }
    public static function esc($s) { global $db; return $db->prepare_input((string)$s); }
    private static function sqlStr($s) { return "'" . str_replace("'", "''", (string)$s) . "'"; }


    /** On a DB_PREFIX store, adopt an unprefixed table left by a pre-fix build. */
    private static function adoptLegacyTables(array $names): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? DB_PREFIX : '';
        if ($prefix === '') return;
        foreach ($names as $name) {
            $like = str_replace('_', '\\_', $name);
            $prefixed = $db->Execute("SHOW TABLES LIKE '" . str_replace('_', '\\_', $prefix . $name) . "'");
            if (!$prefixed->EOF) continue;
            $legacy = $db->Execute("SHOW TABLES LIKE '" . $like . "'");
            if (!$legacy->EOF) {
                $db->Execute("RENAME TABLE `" . $name . "` TO `" . $prefix . $name . "`");
            }
        }
    }

    public static function ensureSchema()
    {
        if (self::$schemaReady) return;
        self::adoptLegacyTables(['jns_order_archive','jns_order_archive_audit','jns_order_archive_settings']);
        $tables = [
            "CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "jns_order_archive (orders_id INT NOT NULL PRIMARY KEY, archived_at DATETIME NULL, archived_by VARCHAR(100) DEFAULT '', note VARCHAR(255) DEFAULT '', KEY idx_archived_at (archived_at)) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "jns_order_archive_audit (audit_id INT AUTO_INCREMENT PRIMARY KEY, admin_id INT NOT NULL DEFAULT 0, admin_name VARCHAR(100) DEFAULT '', action VARCHAR(50) NOT NULL, detail TEXT, created_at DATETIME NULL, KEY idx_created (created_at)) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "jns_order_archive_settings (setting_key VARCHAR(120) PRIMARY KEY, setting_value TEXT) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4",
        ];
        foreach ($tables as $sql) self::q($sql);
        $seeds = [
            'hide_from_orders' => '1',
            'auto_archive_days' => '0',
            'auto_archive_statuses' => '',
        ];
        foreach ($seeds as $k => $v) {
            self::q("INSERT IGNORE INTO " . DB_PREFIX . "jns_order_archive_settings (setting_key, setting_value) VALUES (" . self::sqlStr($k) . ", " . self::sqlStr($v) . ")");
        }
        self::$schemaReady = true;
    }

    public static function setting($key, $default = '')
    {
        self::ensureSchema();
        $r = self::q("SELECT setting_value FROM " . DB_PREFIX . "jns_order_archive_settings WHERE setting_key = " . self::sqlStr($key) . " LIMIT 1");
        return (!$r->EOF) ? (string)$r->fields['setting_value'] : $default;
    }

    public static function setSetting($key, $value)
    {
        self::ensureSchema();
        self::q("INSERT INTO " . DB_PREFIX . "jns_order_archive_settings (setting_key, setting_value) VALUES (" . self::sqlStr($key) . ", " . self::sqlStr($value) . ") ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    }

    public static function audit($action, $detail = '')
    {
        self::ensureSchema();
        $adminId = (int)($_SESSION['admin_id'] ?? 0);
        $adminName = (string)($_SESSION['admin_name'] ?? '');
        self::q("INSERT INTO " . DB_PREFIX . "jns_order_archive_audit (admin_id, admin_name, action, detail, created_at) VALUES ($adminId, " . self::sqlStr($adminName) . ", " . self::sqlStr($action) . ", " . self::sqlStr($detail) . ", NOW())");
    }

    public static function counts()
    {
        self::ensureSchema();
        $total = self::q("SELECT COUNT(*) AS c FROM " . TABLE_ORDERS);
        $arch = self::q("SELECT COUNT(*) AS c FROM " . DB_PREFIX . "jns_order_archive oa JOIN " . TABLE_ORDERS . " o ON o.orders_id = oa.orders_id");
        $t = $total->EOF ? 0 : (int)$total->fields['c'];
        $a = $arch->EOF ? 0 : (int)$arch->fields['c'];
        return ['total' => $t, 'archived' => $a, 'active' => $t - $a];
    }

    /** Archive the given order ids. Returns number newly archived. */
    public static function archive(array $ids, $by = '', $note = '')
    {
        self::ensureSchema();
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return 0;
        $before = self::counts()['archived'];
        foreach (array_chunk($ids, 500) as $chunk) {
            self::q("INSERT IGNORE INTO " . DB_PREFIX . "jns_order_archive (orders_id, archived_at, archived_by, note)
                     SELECT orders_id, NOW(), " . self::sqlStr($by) . ", " . self::sqlStr($note) . "
                     FROM " . TABLE_ORDERS . " WHERE orders_id IN (" . implode(',', $chunk) . ")");
        }
        $done = self::counts()['archived'] - $before;
        if ($done > 0) self::audit('archive', $done . ' order(s): ' . implode(',', array_slice($ids, 0, 50)) . (count($ids) > 50 ? ',...' : '') . ($note !== '' ? ' — ' . $note : ''));
        return $done;
    }

    /** Unarchive the given order ids. Returns number restored. */
    public static function unarchive(array $ids)
    {
        self::ensureSchema();
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return 0;
        $before = self::counts()['archived'];
        foreach (array_chunk($ids, 500) as $chunk) {
            self::q("DELETE FROM " . DB_PREFIX . "jns_order_archive WHERE orders_id IN (" . implode(',', $chunk) . ")");
        }
        $done = $before - self::counts()['archived'];
        if ($done > 0) self::audit('unarchive', $done . ' order(s): ' . implode(',', array_slice($ids, 0, 50)) . (count($ids) > 50 ? ',...' : ''));
        return $done;
    }

    private static function criteriaWhere(array $statusIds, $beforeDate)
    {
        $where = ["oa.orders_id IS NULL"];
        $statusIds = array_values(array_filter(array_map('intval', $statusIds)));
        if ($statusIds) $where[] = "o.orders_status IN (" . implode(',', $statusIds) . ")";
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$beforeDate)) {
            $where[] = "o.date_purchased < " . self::sqlStr($beforeDate . ' 00:00:00');
        }
        return implode(' AND ', $where);
    }

    /** How many active orders match bulk criteria (statuses + purchased before date). */
    public static function bulkCount(array $statusIds, $beforeDate)
    {
        self::ensureSchema();
        $r = self::q("SELECT COUNT(*) AS c FROM " . TABLE_ORDERS . " o LEFT JOIN " . DB_PREFIX . "jns_order_archive oa ON oa.orders_id = o.orders_id WHERE " . self::criteriaWhere($statusIds, $beforeDate));
        return $r->EOF ? 0 : (int)$r->fields['c'];
    }

    /** Bulk-archive everything matching criteria. Returns number archived. */
    public static function bulkArchive(array $statusIds, $beforeDate, $by = '', $note = 'Bulk archive')
    {
        self::ensureSchema();
        $before = self::counts()['archived'];
        self::q("INSERT IGNORE INTO " . DB_PREFIX . "jns_order_archive (orders_id, archived_at, archived_by, note)
                 SELECT o.orders_id, NOW(), " . self::sqlStr($by) . ", " . self::sqlStr($note) . "
                 FROM " . TABLE_ORDERS . " o LEFT JOIN " . DB_PREFIX . "jns_order_archive oa ON oa.orders_id = o.orders_id
                 WHERE " . self::criteriaWhere($statusIds, $beforeDate));
        $done = self::counts()['archived'] - $before;
        if ($done > 0) self::audit('bulk_archive', $done . ' order(s), statuses [' . implode(',', array_map('intval', $statusIds)) . '], purchased before ' . $beforeDate);
        return $done;
    }

    /**
     * Optional auto-archive: when enabled (days > 0 and statuses chosen),
     * archive matching orders older than that many days. Runs when the
     * Order Archive page or the Orders listing is opened. Default off.
     */
    public static function maybeAutoArchive()
    {
        $days = (int)self::setting('auto_archive_days', '0');
        $statuses = array_filter(array_map('intval', explode(',', self::setting('auto_archive_statuses', ''))));
        if ($days <= 0 || !$statuses) return 0;
        $before = date('Y-m-d', strtotime('-' . $days . ' days'));
        $n = self::bulkCount($statuses, $before);
        if ($n <= 0) return 0;
        return self::bulkArchive($statuses, $before, 'auto-archive', 'Auto-archived: status match, older than ' . $days . ' days');
    }

    /** List orders for the admin page. $archived: true=archive only, false=active only. */
    public static function listOrders($archived, $search = '', $statusId = 0, $limit = 50, $offset = 0)
    {
        self::ensureSchema();
        $where = [$archived ? "oa.orders_id IS NOT NULL" : "oa.orders_id IS NULL"];
        if ((int)$statusId > 0) $where[] = "o.orders_status = " . (int)$statusId;
        $search = trim((string)$search);
        if ($search !== '') {
            if (ctype_digit($search)) {
                $where[] = "o.orders_id = " . (int)$search;
            } else {
                $like = self::sqlStr('%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%');
                $where[] = "(o.customers_name LIKE $like OR o.customers_email_address LIKE $like OR o.delivery_name LIKE $like OR o.billing_name LIKE $like)";
            }
        }
        $whereSql = implode(' AND ', $where);
        $count = self::q("SELECT COUNT(*) AS c FROM " . TABLE_ORDERS . " o LEFT JOIN " . DB_PREFIX . "jns_order_archive oa ON oa.orders_id = o.orders_id WHERE $whereSql");
        $total = $count->EOF ? 0 : (int)$count->fields['c'];
        $lang = (int)($_SESSION['languages_id'] ?? 1);
        $r = self::q("SELECT o.orders_id, o.customers_name, o.customers_email_address, o.date_purchased, o.order_total, o.currency, o.currency_value,
                             s.orders_status_name, oa.archived_at, oa.archived_by, oa.note
                      FROM " . TABLE_ORDERS . " o
                      LEFT JOIN " . DB_PREFIX . "jns_order_archive oa ON oa.orders_id = o.orders_id
                      LEFT JOIN " . TABLE_ORDERS_STATUS . " s ON (o.orders_status = s.orders_status_id AND s.language_id = $lang)
                      WHERE $whereSql
                      ORDER BY o.orders_id DESC
                      LIMIT " . max(1, (int)$limit) . " OFFSET " . max(0, (int)$offset));
        $rows = [];
        while (!$r->EOF) { $rows[] = $r->fields; $r->MoveNext(); }
        return ['rows' => $rows, 'total' => $total];
    }

    public static function statuses()
    {
        $lang = (int)($_SESSION['languages_id'] ?? 1);
        $r = self::q("SELECT orders_status_id, orders_status_name FROM " . TABLE_ORDERS_STATUS . " WHERE language_id = $lang ORDER BY orders_status_id");
        $out = [];
        while (!$r->EOF) { $out[(int)$r->fields['orders_status_id']] = (string)$r->fields['orders_status_name']; $r->MoveNext(); }
        return $out;
    }

    public static function auditLog($limit = 100)
    {
        self::ensureSchema();
        $r = self::q("SELECT * FROM " . DB_PREFIX . "jns_order_archive_audit ORDER BY audit_id DESC LIMIT " . max(1, (int)$limit));
        $rows = [];
        while (!$r->EOF) { $rows[] = $r->fields; $r->MoveNext(); }
        return $rows;
    }
}

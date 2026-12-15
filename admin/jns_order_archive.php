<?php
/** zenX Order Archive — admin. Archive old orders out of the Orders list; nothing is deleted. */
require 'includes/application_top.php';
global $db, $messageStack, $currencies;
require_once dirname(__DIR__) . '/admin/includes/classes/JnsOrderArchiveManager.php';
JnsOrderArchiveManager::ensureSchema();
JnsOrderArchiveManager::maybeAutoArchive();

function oa_e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function oa_url($oaView, $extra = '') { return zen_href_link(FILENAME_JNS_ORDER_ARCHIVE, 'view=' . $oaView . ($extra ? '&' . $extra : '')); }
function oa_token()
{
    global $messageStack;
    if (!isset($_POST['securityToken']) || !hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)$_POST['securityToken'])) {
        $messageStack->add_session('Security token mismatch. Please try again.', 'error');
        zen_redirect(oa_url('active'));
    }
}
$oaView = (string)($_GET['view'] ?? 'active');
if (!in_array($oaView, ['active', 'archived', 'bulk', 'settings', 'audit'], true)) $oaView = 'active';
$oaTokenField = zen_draw_hidden_field('securityToken', $_SESSION['securityToken'] ?? '');
$oaAdminName = (string)($_SESSION['admin_name'] ?? 'admin');
$oaStatuses = JnsOrderArchiveManager::statuses();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    oa_token();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'archive_selected' || $action === 'unarchive_selected') {
        $ids = (array)($_POST['order_ids'] ?? []);
        if ($action === 'archive_selected') {
            $n = JnsOrderArchiveManager::archive($ids, $oaAdminName, trim((string)($_POST['note'] ?? '')));
            $messageStack->add_session($n . ' order(s) archived. They are out of the Orders list; nothing was deleted.', 'success');
            zen_redirect(oa_url('active'));
        }
        $n = JnsOrderArchiveManager::unarchive($ids);
        $messageStack->add_session($n . ' order(s) restored to the Orders list.', 'success');
        zen_redirect(oa_url('archived'));
    }
    if ($action === 'bulk_archive') {
        $statusIds = (array)($_POST['status_ids'] ?? []);
        $before = (string)($_POST['before_date'] ?? '');
        if (!$statusIds || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $before)) {
            $messageStack->add_session('Pick at least one status and a date first.', 'error');
            zen_redirect(oa_url('bulk'));
        }
        $n = JnsOrderArchiveManager::bulkArchive($statusIds, $before, $oaAdminName);
        $messageStack->add_session($n . ' order(s) bulk-archived. Nothing was deleted; unarchive any of them from the Archived tab.', 'success');
        zen_redirect(oa_url('archived'));
    }
    if ($action === 'save_settings') {
        JnsOrderArchiveManager::setSetting('hide_from_orders', !empty($_POST['hide_from_orders']) ? '1' : '0');
        JnsOrderArchiveManager::setSetting('auto_archive_days', (string)max(0, (int)($_POST['auto_archive_days'] ?? 0)));
        $oaAutoStatuses = array_filter(array_map('intval', (array)($_POST['auto_status_ids'] ?? [])));
        JnsOrderArchiveManager::setSetting('auto_archive_statuses', implode(',', $oaAutoStatuses));
        JnsOrderArchiveManager::audit('settings_update', 'hide=' . JnsOrderArchiveManager::setting('hide_from_orders') . ' auto_days=' . JnsOrderArchiveManager::setting('auto_archive_days') . ' auto_statuses=' . JnsOrderArchiveManager::setting('auto_archive_statuses'));
        $messageStack->add_session('Settings saved.', 'success');
        zen_redirect(oa_url('settings'));
    }
}

$oaCounts = JnsOrderArchiveManager::counts();
$oaSearch = trim((string)($_GET['q'] ?? ''));
$oaStatusFilter = (int)($_GET['status'] ?? 0);
$oaPage = max(1, (int)($_GET['page'] ?? 1));
$oaPerPage = 50;
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>.oa-wrap{padding:16px;max-width:1150px}.oa-wrap label{margin:0 12px 10px 0}.oa-wrap input,.oa-wrap select{padding:6px 8px;border:1px solid #ccc;border-radius:6px}.oa-wrap table{width:100%}</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid oa-wrap">
<h1>zenX Order Archive</h1>
<?php echo $messageStack->output(); ?>
<p>
<a class="btn btn-default" href="<?php echo oa_url('active'); ?>">Active Orders (<?php echo (int)$oaCounts['active']; ?>)</a>
<a class="btn btn-default" href="<?php echo oa_url('archived'); ?>">Archived (<?php echo (int)$oaCounts['archived']; ?>)</a>
<a class="btn btn-default" href="<?php echo oa_url('bulk'); ?>">Bulk Archive</a>
<a class="btn btn-default" href="<?php echo oa_url('settings'); ?>">Settings</a>
<a class="btn btn-default" href="<?php echo oa_url('audit'); ?>">Audit Log</a>
</p>
<p>Archiving takes an order out of the admin Orders list. <strong>Nothing is deleted</strong> — the order, its items and its history stay exactly as they are, and you can restore it from the Archived tab at any time. Total orders: <?php echo (int)$oaCounts['total']; ?>.</p>

<?php if ($oaView === 'active' || $oaView === 'archived') {
    $oaArchived = ($oaView === 'archived');
    $oaResult = JnsOrderArchiveManager::listOrders($oaArchived, $oaSearch, $oaStatusFilter, $oaPerPage, ($oaPage - 1) * $oaPerPage);
    $oaPages = max(1, (int)ceil($oaResult['total'] / $oaPerPage));
?>
<h2><?php echo $oaArchived ? 'Archived orders' : 'Active orders'; ?> (<?php echo (int)$oaResult['total']; ?>)</h2>
<form method="get" action="<?php echo zen_href_link(FILENAME_JNS_ORDER_ARCHIVE); ?>">
<input type="hidden" name="cmd" value="jns_order_archive">
<input type="hidden" name="view" value="<?php echo oa_e($oaView); ?>">
<label>Search <input type="text" name="q" value="<?php echo oa_e($oaSearch); ?>" placeholder="Order # or name/email"></label>
<label>Status <select name="status"><option value="0">All statuses</option>
<?php foreach ($oaStatuses as $id => $name) { ?>
<option value="<?php echo (int)$id; ?>"<?php echo $oaStatusFilter === $id ? ' selected' : ''; ?>><?php echo oa_e($name); ?></option>
<?php } ?>
</select></label>
<button type="submit" class="btn btn-default">Search</button>
</form>
<form method="post" action="<?php echo oa_url($oaView); ?>">
<?php echo $oaTokenField; ?>
<input type="hidden" name="action" value="<?php echo $oaArchived ? 'unarchive_selected' : 'archive_selected'; ?>">
<table class="table table-striped">
<thead><tr><th><input type="checkbox" id="oa-check-all"></th><th>Order</th><th>Customer</th><th>Date</th><th>Total</th><th>Status</th><?php if ($oaArchived) { ?><th>Archived</th><?php } ?></tr></thead>
<tbody>
<?php foreach ($oaResult['rows'] as $row) { ?>
<tr>
<td><input type="checkbox" class="oa-check" name="order_ids[]" value="<?php echo (int)$row['orders_id']; ?>"></td>
<td><a href="<?php echo zen_href_link(FILENAME_ORDERS, 'oID=' . (int)$row['orders_id'] . '&action=edit'); ?>">#<?php echo (int)$row['orders_id']; ?></a></td>
<td><?php echo oa_e($row['customers_name']); ?><br><small><?php echo oa_e($row['customers_email_address']); ?></small></td>
<td><?php echo oa_e(substr((string)$row['date_purchased'], 0, 10)); ?></td>
<td><?php echo oa_e(strip_tags($currencies->format($row['order_total'], true, $row['currency'], $row['currency_value']))); ?></td>
<td><?php echo oa_e($row['orders_status_name'] ?? ''); ?></td>
<?php if ($oaArchived) { ?><td><?php echo oa_e(substr((string)$row['archived_at'], 0, 10)); ?> by <?php echo oa_e($row['archived_by']); ?><?php echo $row['note'] !== '' ? '<br><small>' . oa_e($row['note']) . '</small>' : ''; ?></td><?php } ?>
</tr>
<?php } ?>
<?php if (!$oaResult['rows']) { ?><tr><td colspan="7">No orders match.</td></tr><?php } ?>
</tbody>
</table>
<?php if (!$oaArchived) { ?><label>Note (optional) <input type="text" name="note" maxlength="255"></label><?php } ?>
<button type="submit" class="btn btn-primary"><?php echo $oaArchived ? 'Restore selected to Orders list' : 'Archive selected'; ?></button>
</form>
<?php if ($oaPages > 1) { ?>
<p>Page <?php echo $oaPage; ?> of <?php echo $oaPages; ?>
<?php if ($oaPage > 1) { ?><a href="<?php echo oa_url($oaView, 'q=' . urlencode($oaSearch) . '&status=' . $oaStatusFilter . '&page=' . ($oaPage - 1)); ?>">&laquo; Prev</a><?php } ?>
<?php if ($oaPage < $oaPages) { ?><a href="<?php echo oa_url($oaView, 'q=' . urlencode($oaSearch) . '&status=' . $oaStatusFilter . '&page=' . ($oaPage + 1)); ?>">Next &raquo;</a><?php } ?>
</p>
<?php } ?>
<script>document.getElementById('oa-check-all').addEventListener('change',function(){var c=document.querySelectorAll('.oa-check');for(var i=0;i<c.length;i++)c[i].checked=this.checked;});</script>

<?php } elseif ($oaView === 'bulk') {
    $oaBulkStatuses = array_filter(array_map('intval', (array)($_GET['status_ids'] ?? [])));
    $oaBeforeDate = (string)($_GET['before_date'] ?? date('Y-m-d', strtotime('-1 year')));
    $oaPreview = null;
    if (!empty($_GET['preview']) && $oaBulkStatuses && preg_match('/^\d{4}-\d{2}-\d{2}$/', $oaBeforeDate)) {
        $oaPreview = JnsOrderArchiveManager::bulkCount($oaBulkStatuses, $oaBeforeDate);
    }
?>
<h2>Bulk archive</h2>
<p>Archive every active order with the chosen status(es) purchased before the date. Preview first — nothing happens until you confirm.</p>
<form method="get" action="<?php echo zen_href_link(FILENAME_JNS_ORDER_ARCHIVE); ?>">
<input type="hidden" name="cmd" value="jns_order_archive">
<input type="hidden" name="view" value="bulk">
<input type="hidden" name="preview" value="1">
<p><?php foreach ($oaStatuses as $id => $name) { ?>
<label><input type="checkbox" name="status_ids[]" value="<?php echo (int)$id; ?>"<?php echo in_array($id, $oaBulkStatuses, true) ? ' checked' : ''; ?>> <?php echo oa_e($name); ?></label>
<?php } ?></p>
<label>Purchased before <input type="date" name="before_date" value="<?php echo oa_e($oaBeforeDate); ?>"></label>
<button type="submit" class="btn btn-default">Preview count</button>
</form>
<?php if ($oaPreview !== null) { ?>
<p><strong><?php echo (int)$oaPreview; ?> order(s)</strong> match and would be archived.</p>
<?php if ($oaPreview > 0) { ?>
<form method="post" action="<?php echo oa_url('bulk'); ?>">
<?php echo $oaTokenField; ?>
<input type="hidden" name="action" value="bulk_archive">
<input type="hidden" name="before_date" value="<?php echo oa_e($oaBeforeDate); ?>">
<?php foreach ($oaBulkStatuses as $id) { ?><input type="hidden" name="status_ids[]" value="<?php echo (int)$id; ?>"><?php } ?>
<button type="submit" class="btn btn-primary">Archive these <?php echo (int)$oaPreview; ?> order(s)</button>
</form>
<?php } } ?>

<?php } elseif ($oaView === 'settings') {
    $oaHide = JnsOrderArchiveManager::setting('hide_from_orders', '1') === '1';
    $oaAutoDays = (int)JnsOrderArchiveManager::setting('auto_archive_days', '0');
    $oaAutoStatuses = array_filter(array_map('intval', explode(',', JnsOrderArchiveManager::setting('auto_archive_statuses', ''))));
?>
<h2>Settings</h2>
<form method="post" action="<?php echo oa_url('settings'); ?>">
<?php echo $oaTokenField; ?>
<input type="hidden" name="action" value="save_settings">
<p><label><input type="checkbox" name="hide_from_orders" value="1"<?php echo $oaHide ? ' checked' : ''; ?>> Hide archived orders from the admin Orders list</label></p>
<p><label>Auto-archive orders older than <input type="number" name="auto_archive_days" min="0" value="<?php echo $oaAutoDays; ?>" style="width:90px"> days (0 = off)</label></p>
<p>Auto-archive only these statuses:<br>
<?php foreach ($oaStatuses as $id => $name) { ?>
<label><input type="checkbox" name="auto_status_ids[]" value="<?php echo (int)$id; ?>"<?php echo in_array($id, $oaAutoStatuses, true) ? ' checked' : ''; ?>> <?php echo oa_e($name); ?></label>
<?php } ?></p>
<p><small>Auto-archive runs when the Orders list or this page is opened. Example: 365 days + Completed keeps the Orders list to the last year of completed orders. It never deletes anything.</small></p>
<button type="submit" class="btn btn-primary">Save settings</button>
</form>

<?php } elseif ($oaView === 'audit') { ?>
<h2>Audit log</h2>
<table class="table table-striped">
<thead><tr><th>When</th><th>Who</th><th>Action</th><th>Detail</th></tr></thead>
<tbody>
<?php foreach (JnsOrderArchiveManager::auditLog(100) as $row) { ?>
<tr><td><?php echo oa_e($row['created_at']); ?></td><td><?php echo oa_e($row['admin_name']); ?></td><td><?php echo oa_e($row['action']); ?></td><td><?php echo oa_e($row['detail']); ?></td></tr>
<?php } ?>
</tbody>
</table>
<?php } ?>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>

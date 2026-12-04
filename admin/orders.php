<?php
/**
 * Admin Orders Management — Search, Date & Status Filtering, Pagination
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$adminUser = require_admin();
$pdo = db();

$q = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;

$where = ['1=1'];
$params = [];

if ($q !== '') {
    $where[] = '(o.order_number LIKE ? OR o.customer_name LIKE ? OR o.customer_email LIKE ? OR o.customer_phone LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($statusFilter !== '' && in_array($statusFilter, ORDER_STATUSES, true)) {
    $where[] = 'o.status = ?';
    $params[] = $statusFilter;
}
if ($dateFrom !== '') {
    $where[] = 'DATE(o.created_at) >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'DATE(o.created_at) <= ?';
    $params[] = $dateTo;
}

$whereSql = implode(' AND ', $where);
$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM orders o WHERE {$whereSql}");
$cntStmt->execute($params);
$paging = paginate((int)$cntStmt->fetchColumn(), $perPage, $page);

$sql = "SELECT o.*, s.tracking_number,
               (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS items_count
        FROM orders o
        LEFT JOIN shipments s ON s.order_id = o.id
        WHERE {$whereSql}
        ORDER BY o.created_at DESC
        LIMIT {$paging['per_page']} OFFSET {$paging['offset']}";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$adminTitle = 'Manage Orders';
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="admin-card p-4">
    <form method="get" class="row g-2 align-items-end mb-4">
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Search Orders</label>
            <input type="text" name="q" class="form-control form-control-sm" value="<?= e($q) ?>" placeholder="Order #, customer, email...">
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Status</label>
            <select name="status" class="form-select form-select-sm">
                <option value="">All Statuses</option>
                <?php foreach (ORDER_STATUSES as $st): ?>
                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">From Date</label>
            <input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($dateFrom) ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">To Date</label>
            <input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($dateTo) ?>">
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-coffee btn-sm">Filter</button>
            <a href="<?= e(url('admin/orders.php')) ?>" class="btn btn-light btn-sm border">Reset</a>
            <a href="<?= e(url('admin/reports.php?export=orders')) ?>" class="btn btn-outline-secondary btn-sm ms-auto"><i class="bi bi-download me-1"></i>CSV</a>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table align-middle table-hover">
            <thead class="table-light">
                <tr>
                    <th>Order #</th>
                    <th>Customer</th>
                    <th>Date</th>
                    <th class="text-center">Items</th>
                    <th>Status</th>
                    <th>Payment</th>
                    <th class="text-end">Total</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $o): ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('admin/order-detail.php?id=' . (int)$o['id'])) ?>" class="fw-bold text-decoration-none">
                                <?= e($o['order_number']) ?>
                            </a>
                            <?php if ($o['tracking_number']): ?>
                                <div class="text-muted" style="font-size:0.74rem;">Track: <?= e($o['tracking_number']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="small fw-semibold"><?= e($o['customer_name']) ?></div>
                            <div class="text-muted" style="font-size:0.75rem;"><?= e($o['customer_email']) ?></div>
                        </td>
                        <td class="small"><?= date('M j, Y H:i', strtotime($o['created_at'])) ?></td>
                        <td class="text-center small"><?= (int)$o['items_count'] ?></td>
                        <td><span class="badge <?= e(status_badge_class($o['status'])) ?>"><?= e($o['status']) ?></span></td>
                        <td class="small">
                            <span class="text-uppercase"><?= e($o['payment_method']) ?></span>
                            <span class="badge <?= e(status_badge_class($o['payment_status'])) ?>"><?= e(ucfirst($o['payment_status'])) ?></span>
                        </td>
                        <td class="text-end fw-bold small"><?= e(format_price($o['total_amount'])) ?></td>
                        <td class="text-end text-nowrap">
                            <a href="<?= e(url('admin/order-detail.php?id=' . (int)$o['id'])) ?>" class="btn btn-outline-primary btn-sm">Manage</a>
                            <a href="<?= e(url('invoice.php?order=' . urlencode($o['order_number']))) ?>" target="_blank" class="btn btn-outline-secondary btn-sm" title="Print Invoice"><i class="bi bi-printer"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$orders): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No orders match your filter.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($paging['total_pages'] > 1): ?>
        <nav class="mt-3">
            <ul class="pagination pagination-sm justify-content-center mb-0">
                <?php for ($i = 1; $i <= $paging['total_pages']; $i++): ?>
                    <?php $qs = $_GET; $qs['page'] = $i; ?>
                    <li class="page-item <?= $i === $paging['current_page'] ? 'active' : '' ?>">
                        <a class="page-link" href="<?= e(url('admin/orders.php?' . http_build_query($qs))) ?>"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
            </ul>
        </nav>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>


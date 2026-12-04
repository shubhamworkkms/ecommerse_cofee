<?php
/**
 * Admin Inventory Management & Transaction Audit History
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$adminUser = require_admin();
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'adjust_stock') {
        $productId = (int)($_POST['product_id'] ?? 0);
        $delta = (int)($_POST['delta'] ?? 0);
        $txType = ($_POST['tx_type'] ?? 'restock') === 'manual_adjustment' ? 'manual_adjustment' : 'restock';
        $reason = trim($_POST['reason'] ?? '') ?: 'Admin stock update';
        $lowThresh = max(1, (int)($_POST['low_stock_threshold'] ?? 10));

        try {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE inventory SET low_stock_threshold = ? WHERE product_id = ?')->execute([$lowThresh, $productId]);
            if ($delta !== 0) {
                adjust_product_stock($productId, $delta, $txType, $reason, (int)$adminUser['id']);
            }
            $pdo->commit();
            set_flash('success', 'Inventory updated and transaction logged.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('error', $e->getMessage());
        }
        redirect('admin/inventory.php');
    }
}

$filter = $_GET['filter'] ?? '';
$where = '1=1';
if ($filter === 'low') {
    $where = 'i.quantity <= i.low_stock_threshold';
}

$inventory = $pdo->query(
    "SELECT p.id, p.name, p.sku, p.is_active, i.quantity, i.low_stock_threshold, i.updated_at
     FROM inventory i
     INNER JOIN products p ON p.id = i.product_id
     WHERE {$where}
     ORDER BY i.quantity ASC, p.name ASC"
)->fetchAll();

$transactions = $pdo->query(
    "SELECT t.*, p.name AS product_name, p.sku, u.name AS actor_name
     FROM inventory_transactions t
     INNER JOIN products p ON p.id = t.product_id
     LEFT JOIN users u ON u.id = t.user_id
     ORDER BY t.created_at DESC, t.id DESC
     LIMIT 50"
)->fetchAll();

$adminTitle = 'Inventory & Stock History';
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="row g-4">
    <div class="col-lg-7">
        <div class="admin-card p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Stock Levels</h2>
                <div class="d-flex gap-2">
                    <a href="<?= e(url('admin/inventory.php')) ?>" class="btn btn-sm <?= $filter === '' ? 'btn-coffee' : 'btn-outline-secondary' ?>">All</a>
                    <a href="<?= e(url('admin/inventory.php?filter=low')) ?>" class="btn btn-sm <?= $filter === 'low' ? 'btn-danger' : 'btn-outline-danger' ?>">Low Stock Alerts</a>
                    <a href="<?= e(url('admin/reports.php?export=inventory')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download"></i> CSV</a>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Product</th>
                            <th class="text-center">Current Stock</th>
                            <th class="text-center">Alert At</th>
                            <th>Quick Adjust</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($inventory as $inv): ?>
                            <?php $qty = (int)$inv['quantity']; $thresh = (int)$inv['low_stock_threshold']; ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold small"><?= e($inv['name']) ?></div>
                                    <code class="text-muted" style="font-size:0.74rem;"><?= e($inv['sku']) ?></code>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?= $qty <= 0 ? 'bg-danger' : ($qty <= $thresh ? 'bg-warning text-dark' : 'bg-success-subtle text-success') ?>">
                                        <?= $qty ?>
                                    </span>
                                </td>
                                <td class="text-center small"><?= $thresh ?></td>
                                <td>
                                    <form method="post" class="d-flex flex-wrap gap-1 align-items-center">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="adjust_stock">
                                        <input type="hidden" name="product_id" value="<?= (int)$inv['id'] ?>">
                                        <input type="hidden" name="low_stock_threshold" value="<?= $thresh ?>">
                                        <input type="number" name="delta" class="form-control form-control-sm" style="width:68px;" placeholder="+/-" required>
                                        <input type="text" name="reason" class="form-control form-control-sm" style="flex: 1 1 100px; min-width: 90px;" placeholder="Reason">
                                        <button type="submit" class="btn btn-coffee btn-sm">Apply</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3">Recent Inventory Transactions</h2>
            <div class="list-group list-group-flush" style="max-height: 540px; overflow-y: auto;">
                <?php foreach ($transactions as $tx): ?>
                    <div class="list-group-item px-0 small">
                        <div class="d-flex justify-content-between">
                            <strong><?= e($tx['product_name']) ?></strong>
                            <span class="badge <?= (int)$tx['change_amount'] >= 0 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                                <?= (int)$tx['change_amount'] >= 0 ? '+' . (int)$tx['change_amount'] : (int)$tx['change_amount'] ?>
                            </span>
                        </div>
                        <div class="text-muted" style="font-size:0.76rem;">
                            <?= (int)$tx['quantity_before'] ?> &rarr; <?= (int)$tx['quantity_after'] ?>
                            &bull; <?= e(str_replace('_', ' ', $tx['transaction_type'])) ?>
                            <?php if ($tx['reason']): ?> &bull; <?= e($tx['reason']) ?><?php endif; ?>
                        </div>
                        <div class="text-muted" style="font-size:0.72rem;">
                            <?= date('M j, Y H:i', strtotime($tx['created_at'])) ?>
                            <?php if ($tx['actor_name']): ?> by <?= e($tx['actor_name']) ?><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$transactions): ?>
                    <p class="text-muted small mb-0">No inventory transactions recorded yet.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>


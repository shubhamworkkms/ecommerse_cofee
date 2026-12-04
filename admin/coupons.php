<?php
/**
 * Admin Coupon & Discount Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$adminUser = require_admin();
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $desc = trim($_POST['description'] ?? '');
        $type = $_POST['discount_type'] === 'fixed' ? 'fixed' : 'percentage';
        $val = (float)($_POST['discount_value'] ?? 0);
        $minOrder = (float)($_POST['min_order_amount'] ?? 0);
        $maxDisc = $_POST['max_discount_amount'] !== '' ? (float)$_POST['max_discount_amount'] : null;
        $limit = $_POST['usage_limit'] !== '' ? (int)$_POST['usage_limit'] : null;
        $expiresAt = trim($_POST['expires_at'] ?? '') ?: null;
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($code === '' || $val <= 0) {
            set_flash('error', 'Coupon code and positive discount value are required.');
        } else {
            try {
                if ($id > 0) {
                    $pdo->prepare(
                        'UPDATE coupons SET code=?, description=?, discount_type=?, discount_value=?, min_order_amount=?, max_discount_amount=?, usage_limit=?, expires_at=?, is_active=? WHERE id=?'
                    )->execute([$code, $desc ?: null, $type, $val, $minOrder, $maxDisc, $limit, $expiresAt, $isActive, $id]);
                    set_flash('success', 'Coupon updated.');
                } else {
                    $pdo->prepare(
                        'INSERT INTO coupons (code, description, discount_type, discount_value, min_order_amount, max_discount_amount, usage_limit, expires_at, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    )->execute([$code, $desc ?: null, $type, $val, $minOrder, $maxDisc, $limit, $expiresAt, $isActive]);
                    set_flash('success', 'Coupon created.');
                }
            } catch (Throwable $e) {
                set_flash('error', 'Coupon error: ' . $e->getMessage());
            }
        }
        redirect('admin/coupons.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM coupons WHERE id = ?')->execute([$id]);
        set_flash('success', 'Coupon deleted.');
        redirect('admin/coupons.php');
    }
}

$coupons = $pdo->query('SELECT * FROM coupons ORDER BY id DESC')->fetchAll();
$editCoupon = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM coupons WHERE id = ?');
    $stmt->execute([(int)$_GET['edit']]);
    $editCoupon = $stmt->fetch();
}

$adminTitle = 'Manage Coupons';
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3"><?= $editCoupon ? 'Edit Coupon' : 'Create Coupon' ?></h2>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int)($editCoupon['id'] ?? 0) ?>">

                <div class="mb-2">
                    <label class="form-label small fw-semibold">Code *</label>
                    <input type="text" name="code" class="form-control form-control-sm text-uppercase" value="<?= e($editCoupon['code'] ?? '') ?>" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Description</label>
                    <input type="text" name="description" class="form-control form-control-sm" value="<?= e($editCoupon['description'] ?? '') ?>">
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Type</label>
                        <select name="discount_type" class="form-select form-select-sm">
                            <option value="percentage" <?= ($editCoupon['discount_type'] ?? '') === 'percentage' ? 'selected' : '' ?>>Percentage (%)</option>
                            <option value="fixed" <?= ($editCoupon['discount_type'] ?? '') === 'fixed' ? 'selected' : '' ?>>Fixed Amount</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Value *</label>
                        <input type="number" step="0.01" min="0.01" name="discount_value" class="form-control form-control-sm" value="<?= e((string)($editCoupon['discount_value'] ?? '')) ?>" required>
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Min Order</label>
                        <input type="number" step="0.01" min="0" name="min_order_amount" class="form-control form-control-sm" value="<?= e((string)($editCoupon['min_order_amount'] ?? '0')) ?>">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Max Discount</label>
                        <input type="number" step="0.01" min="0" name="max_discount_amount" class="form-control form-control-sm" value="<?= e((string)($editCoupon['max_discount_amount'] ?? '')) ?>">
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Usage Limit</label>
                        <input type="number" min="1" name="usage_limit" class="form-control form-control-sm" value="<?= e((string)($editCoupon['usage_limit'] ?? '')) ?>">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Expires At</label>
                        <input type="datetime-local" name="expires_at" class="form-control form-control-sm" value="<?= !empty($editCoupon['expires_at']) ? date('Y-m-d\TH:i', strtotime($editCoupon['expires_at'])) : '' ?>">
                    </div>
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" name="is_active" id="coupActive" <?= ($editCoupon['is_active'] ?? 1) ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="coupActive">Active</label>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-coffee btn-sm flex-grow-1"><?= $editCoupon ? 'Update Coupon' : 'Create Coupon' ?></button>
                    <?php if ($editCoupon): ?>
                        <a href="<?= e(url('admin/coupons.php')) ?>" class="btn btn-light btn-sm border">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3">Active &amp; Past Coupons (<?= count($coupons) ?>)</h2>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Code</th>
                            <th>Discount</th>
                            <th>Min Order</th>
                            <th class="text-center">Used</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($coupons as $c): ?>
                            <tr>
                                <td>
                                    <strong class="small"><?= e($c['code']) ?></strong>
                                    <div class="text-muted" style="font-size:0.74rem;"><?= e($c['description']) ?></div>
                                </td>
                                <td class="small">
                                    <?= $c['discount_type'] === 'percentage' ? (float)$c['discount_value'] . '%' : format_price($c['discount_value']) ?>
                                </td>
                                <td class="small"><?= e(format_price($c['min_order_amount'])) ?></td>
                                <td class="text-center small"><?= (int)$c['used_count'] ?><?= $c['usage_limit'] ? ' / ' . (int)$c['usage_limit'] : '' ?></td>
                                <td><span class="badge <?= (int)$c['is_active'] === 1 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?>"><?= (int)$c['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                                <td class="text-end text-nowrap">
                                    <a href="<?= e(url('admin/coupons.php?edit=' . (int)$c['id'])) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-pencil"></i></a>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Delete this coupon?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$coupons): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No coupons configured.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>


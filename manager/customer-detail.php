<?php
/**
 * Manager View / Edit Customer Profile, Hold/Deactivate & Order History
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$managerUser = require_manager();
$pdo = db();

$userId = (int)($_GET['id'] ?? ($_POST['user_id'] ?? 0));
$stmt = $pdo->prepare(
    'SELECT u.*, c.notes, c.total_spent, c.orders_count
     FROM users u
     LEFT JOIN customers c ON c.user_id = u.id
     WHERE u.id = ? AND u.role_id = 2 LIMIT 1'
);
$stmt->execute([$userId]);
$cust = $stmt->fetch();

if (!$cust) {
    set_flash('error', 'Customer not found.');
    redirect('manager/customers.php');
}

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? 'save';
    if ($action === 'delete_customer') {
        $pdo->prepare('DELETE FROM users WHERE id = ? AND role_id = 2')->execute([$userId]);
        set_flash('success', 'Customer account deleted permanently.');
        redirect('manager/customers.php');
    }

    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $isHeld = isset($_POST['is_held']) ? 1 : 0;
    $holdReason = $isHeld ? (trim($_POST['hold_reason'] ?? '') ?: 'Held by Manager') : null;

    if (strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('error', 'Valid name and email are required.');
    } else {
        $pdo->prepare('UPDATE users SET name=?, email=?, phone=?, is_active=?, is_held=?, hold_reason=? WHERE id=? AND role_id=2')
            ->execute([$name, $email, $phone ?: null, $isActive, $isHeld, $holdReason, $userId]);
        $pdo->prepare(
            'INSERT INTO customers (user_id, full_name, email, phone, notes) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE full_name=VALUES(full_name), email=VALUES(email), phone=VALUES(phone), notes=VALUES(notes)'
        )->execute([$userId, $name, $email, $phone ?: null, $notes ?: null]);
        set_flash('success', 'Customer details updated by Manager.');
    }
    redirect('manager/customer-detail.php?id=' . $userId);
}

$orders = $pdo->prepare('SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC');
$orders->execute([$userId]);
$orderHistory = $orders->fetchAll();

$managerTitle = 'Customer: ' . $cust['name'];
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="mb-3 d-flex justify-content-between">
    <a href="<?= e(url('manager/customers.php')) ?>" class="btn btn-outline-secondary btn-sm">&larr; Back to Customers</a>
    <form method="post" onsubmit="return confirm('Permanently delete this customer account?');">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete_customer">
        <input type="hidden" name="user_id" value="<?= $userId ?>">
        <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>Delete Customer</button>
    </form>
</div>
<div class="row g-4">
    <div class="col-lg-5">
        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3">Edit Customer Account</h2>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="user_id" value="<?= $userId ?>">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Full Name</label>
                    <input type="text" name="name" class="form-control form-control-sm" value="<?= e($cust['name']) ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Email</label>
                    <input type="email" name="email" class="form-control form-control-sm" value="<?= e($cust['email']) ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Phone</label>
                    <input type="text" name="phone" class="form-control form-control-sm" value="<?= e($cust['phone']) ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Manager Notes</label>
                    <textarea name="notes" class="form-control form-control-sm" rows="3"><?= e($cust['notes'] ?? '') ?></textarea>
                </div>
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" name="is_active" id="mcActive" <?= (int)$cust['is_active'] === 1 ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="mcActive">Account Active</label>
                </div>
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" name="is_held" id="mcHeld" <?= (int)($cust['is_held'] ?? 0) === 1 ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="mcHeld">Account On Hold</label>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Hold Reason</label>
                    <input type="text" name="hold_reason" class="form-control form-control-sm" value="<?= e($cust['hold_reason'] ?? '') ?>">
                </div>
                <button type="submit" class="btn btn-coffee btn-sm">Save Customer</button>
            </form>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3">Order History (<?= count($orderHistory) ?>)</h2>
            <?php if ($orderHistory): ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Order #</th><th>Date</th><th>Status</th><th class="text-end">Total</th></tr></thead>
                        <tbody>
                            <?php foreach ($orderHistory as $oh): ?>
                                <tr>
                                    <td class="fw-semibold small"><?= e($oh['order_number']) ?></td>
                                    <td class="small"><?= date('M j, Y', strtotime($oh['created_at'])) ?></td>
                                    <td><span class="badge <?= e(status_badge_class($oh['status'])) ?>"><?= e($oh['status']) ?></span></td>
                                    <td class="text-end fw-bold small"><?= e(format_price($oh['total_amount'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-0">No orders placed yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>

<?php
/**
 * Admin Customer Profile, Edit Contact Info & Hold Controls (No Deactivate or Delete)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$adminUser = require_admin();
$pdo = db();

$userId = (int)($_GET['id'] ?? ($_POST['user_id'] ?? 0));
$stmt = $pdo->prepare(
    'SELECT u.*, c.date_of_birth, c.notes, c.loyalty_points, c.total_spent, c.orders_count
     FROM users u
     LEFT JOIN customers c ON c.user_id = u.id
     WHERE u.id = ? AND u.role_id = 2 LIMIT 1'
);
$stmt->execute([$userId]);
$cust = $stmt->fetch();

if (!$cust) {
    set_flash('error', 'Customer not found.');
    redirect('admin/customers.php');
}

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? 'save_info';

    if ($action === 'hold_customer') {
        $reason = trim($_POST['hold_reason'] ?? '') ?: 'Held by Admin due to account issue';
        $pdo->prepare('UPDATE users SET is_held = 1, hold_reason = ?, held_at = NOW(), held_by = ? WHERE id = ? AND role_id = 2')
            ->execute([$reason, $adminUser['id'], $userId]);
        notify_managers('Customer Account Held by Admin', "Admin {$adminUser['name']} held {$cust['name']} ({$cust['email']}). Reason: {$reason}", 'warning', 'manager/customer-detail.php?id=' . $userId);
        set_flash('warning', 'Customer account placed On Hold.');
    } elseif ($action === 'release_hold') {
        $pdo->prepare('UPDATE users SET is_held = 0, hold_reason = NULL, held_at = NULL, held_by = NULL WHERE id = ? AND role_id = 2')
            ->execute([$userId]);
        set_flash('success', 'Customer account hold released.');
    } else {
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phone = trim($_POST['phone'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        if (strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_flash('error', 'Valid name and email are required.');
        } else {
            // Admin CANNOT change is_active or delete customer accounts
            $pdo->prepare('UPDATE users SET name=?, email=?, phone=? WHERE id=? AND role_id=2')->execute([$name, $email, $phone ?: null, $userId]);
            $pdo->prepare(
                'INSERT INTO customers (user_id, full_name, email, phone, notes) VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE full_name=VALUES(full_name), email=VALUES(email), phone=VALUES(phone), notes=VALUES(notes)'
            )->execute([$userId, $name, $email, $phone ?: null, $notes ?: null]);
            set_flash('success', 'Customer details updated.');
        }
    }
    redirect('admin/customer-detail.php?id=' . $userId);
}

$orders = $pdo->prepare('SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC');
$orders->execute([$userId]);
$orderHistory = $orders->fetchAll();

$addrs = $pdo->prepare('SELECT * FROM addresses WHERE user_id = ?');
$addrs->execute([$userId]);
$addresses = $addrs->fetchAll();

$isHeld = (int)($cust['is_held'] ?? 0) === 1;
$isActive = (int)$cust['is_active'] === 1;

$adminTitle = 'Customer: ' . $cust['name'];
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="mb-3">
    <a href="<?= e(url('admin/customers.php')) ?>" class="btn btn-outline-secondary btn-sm">&larr; Back to Customers</a>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="admin-card p-4 mb-4">
            <h2 class="h6 fw-bold mb-3">Account Hold Control</h2>
            <div class="mb-3 small">
                Current Status:
                <?php if (!$isActive): ?>
                    <span class="badge bg-danger">Deactivated by Manager</span>
                <?php elseif ($isHeld): ?>
                    <span class="badge bg-warning text-dark">On Hold</span>
                    <div class="text-muted mt-1">Reason: <?= e($cust['hold_reason'] ?: '—') ?></div>
                <?php else: ?>
                    <span class="badge bg-success-subtle text-success">Active</span>
                <?php endif; ?>
            </div>

            <?php if ($isHeld): ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="release_hold">
                    <input type="hidden" name="user_id" value="<?= $userId ?>">
                    <button type="submit" class="btn btn-success btn-sm w-100">Release Customer Hold</button>
                </form>
            <?php else: ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="hold_customer">
                    <input type="hidden" name="user_id" value="<?= $userId ?>">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Hold Reason</label>
                        <input type="text" name="hold_reason" class="form-control form-control-sm" required placeholder="Reason for holding customer ID...">
                    </div>
                    <button type="submit" class="btn btn-warning text-dark fw-semibold btn-sm w-100">Place ID On Hold</button>
                </form>
            <?php endif; ?>
        </div>

        <div class="admin-card p-4 mb-4">
            <h2 class="h6 fw-bold mb-3">Edit Customer Information</h2>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_info">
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
                    <label class="form-label small fw-semibold">Admin Notes</label>
                    <textarea name="notes" class="form-control form-control-sm" rows="3"><?= e($cust['notes'] ?? '') ?></textarea>
                </div>
                <button type="submit" class="btn btn-coffee btn-sm">Save Changes</button>
            </form>
        </div>

        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3">Saved Addresses (<?= count($addresses) ?>)</h2>
            <?php foreach ($addresses as $a): ?>
                <div class="border rounded p-2 mb-2 small">
                    <strong><?= e($a['label']) ?>:</strong> <?= e($a['address_line1']) ?>, <?= e($a['city']) ?>, <?= e($a['state']) ?> <?= e($a['postal_code']) ?>
                </div>
            <?php endforeach; ?>
            <?php if (!$addresses): ?>
                <p class="text-muted small mb-0">No saved addresses.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3">Customer Order History (<?= count($orderHistory) ?>)</h2>
            <?php if ($orderHistory): ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Order #</th>
                                <th>Date</th>
                                <th>Status</th>
                                <th>Payment</th>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orderHistory as $oh): ?>
                                <tr>
                                    <td><a href="<?= e(url('admin/order-detail.php?id=' . (int)$oh['id'])) ?>" class="fw-semibold text-decoration-none"><?= e($oh['order_number']) ?></a></td>
                                    <td class="small"><?= date('M j, Y', strtotime($oh['created_at'])) ?></td>
                                    <td><span class="badge <?= e(status_badge_class($oh['status'])) ?>"><?= e($oh['status']) ?></span></td>
                                    <td><span class="badge <?= e(status_badge_class($oh['payment_status'])) ?>"><?= e(ucfirst($oh['payment_status'])) ?></span></td>
                                    <td class="text-end fw-bold small"><?= e(format_price($oh['total_amount'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-0">This customer has not placed any orders yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>

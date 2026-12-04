<?php
/**
 * Admin Customers List — Search & Hold Customer ID Only (Cannot Deactivate or Delete)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$adminUser = require_admin();
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $uid = (int)($_POST['user_id'] ?? 0);

    if (in_array($action, ['toggle_status', 'deactivate', 'delete'], true)) {
        set_flash('error', 'Admins cannot deactivate or delete customer accounts. Use Hold ID instead.');
        redirect('admin/customers.php');
    }

    if ($action === 'hold_customer' && $uid > 0) {
        $reason = trim($_POST['hold_reason'] ?? '') ?: 'Held by Admin due to account issue';
        $stmt = $pdo->prepare('SELECT id, name, email FROM users WHERE id = ? AND role_id = 2 LIMIT 1');
        $stmt->execute([$uid]);
        $target = $stmt->fetch();
        if ($target) {
            $pdo->prepare('UPDATE users SET is_held = 1, hold_reason = ?, held_at = NOW(), held_by = ? WHERE id = ? AND role_id = 2')
                ->execute([$reason, $adminUser['id'], $uid]);
            create_notification(
                $uid,
                'Account Placed On Hold',
                "Your account has been placed on hold by Admin. Reason: {$reason}",
                'warning',
                'account.php?tab=complaints'
            );
            notify_managers(
                'Customer Account Held by Admin',
                "Admin {$adminUser['name']} placed {$target['name']} ({$target['email']}) on Hold. Reason: {$reason}",
                'warning',
                'manager/customer-detail.php?id=' . $uid
            );
            set_flash('warning', "Customer {$target['name']} placed On Hold.");
        }
        redirect('admin/customers.php');
    }

    if ($action === 'release_hold' && $uid > 0) {
        $pdo->prepare('UPDATE users SET is_held = 0, hold_reason = NULL, held_at = NULL, held_by = NULL WHERE id = ? AND role_id = 2')
            ->execute([$uid]);
        create_notification($uid, 'Account Hold Released', 'Your customer account hold has been lifted.', 'success', 'account.php');
        set_flash('success', 'Customer hold released.');
        redirect('admin/customers.php');
    }
}

$q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;

$where = "r.name = 'customer'";
$params = [];
if ($q !== '') {
    $where .= ' AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}

$cnt = $pdo->prepare("SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE {$where}");
$cnt->execute($params);
$paging = paginate((int)$cnt->fetchColumn(), $perPage, $page);

$sql = "SELECT u.*, COALESCE(c.orders_count, 0) AS orders_count, COALESCE(c.total_spent, 0) AS total_spent
        FROM users u
        INNER JOIN roles r ON r.id = u.role_id
        LEFT JOIN customers c ON c.user_id = u.id
        WHERE {$where}
        ORDER BY u.is_held DESC, u.created_at DESC
        LIMIT {$paging['per_page']} OFFSET {$paging['offset']}";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();

$adminTitle = 'Manage Customers (Hold Only)';
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="admin-card p-4">
    <div class="alert alert-info py-2 px-3 small mb-3">
        <i class="bi bi-info-circle me-1"></i>
        <strong>Admin Policy:</strong> If an issue arises with a customer, you can place their account <strong>On Hold</strong>. Only the Store Manager can deactivate or delete customer accounts.
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <form method="get" class="d-flex flex-wrap gap-2 flex-grow-1">
            <input type="text" name="q" class="form-control form-control-sm" style="flex: 1 1 200px; max-width: 300px;" value="<?= e($q) ?>" placeholder="Search name, email, phone...">
            <button type="submit" class="btn btn-coffee btn-sm">Search</button>
            <a href="<?= e(url('admin/customers.php')) ?>" class="btn btn-light btn-sm border">Reset</a>
        </form>
        <a href="<?= e(url('admin/reports.php?export=customers')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download me-1"></i>Export CSV</a>
    </div>

    <div class="table-responsive">
        <table class="table align-middle table-hover">
            <thead class="table-light">
                <tr>
                    <th>Customer</th>
                    <th>Phone</th>
                    <th class="text-center">Orders</th>
                    <th class="text-end">Total Spent</th>
                    <th class="text-center">Status</th>
                    <th>Joined</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($customers as $c): ?>
                    <?php
                    $isActive = (int)$c['is_active'] === 1;
                    $isHeld = (int)($c['is_held'] ?? 0) === 1;
                    ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('admin/customer-detail.php?id=' . (int)$c['id'])) ?>" class="fw-semibold text-decoration-none small"><?= e($c['name']) ?></a>
                            <div class="text-muted" style="font-size:0.75rem;"><?= e($c['email']) ?></div>
                            <?php if ($isHeld && !empty($c['hold_reason'])): ?>
                                <div class="text-warning-emphasis" style="font-size:0.72rem;">Hold Reason: <?= e($c['hold_reason']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="small"><?= e($c['phone'] ?: '—') ?></td>
                        <td class="text-center small"><?= (int)$c['orders_count'] ?></td>
                        <td class="text-end fw-semibold small"><?= e(format_price($c['total_spent'])) ?></td>
                        <td class="text-center">
                            <?php if (!$isActive): ?>
                                <span class="badge bg-danger-subtle text-danger">Deactivated (Manager)</span>
                            <?php elseif ($isHeld): ?>
                                <span class="badge bg-warning text-dark">On Hold</span>
                            <?php else: ?>
                                <span class="badge bg-success-subtle text-success">Active</span>
                            <?php endif; ?>
                        </td>
                        <td class="small"><?= date('M j, Y', strtotime($c['created_at'])) ?></td>
                        <td class="text-end text-nowrap">
                            <a href="<?= e(url('admin/customer-detail.php?id=' . (int)$c['id'])) ?>" class="btn btn-outline-primary btn-sm">Profile &amp; Orders</a>
                            <?php if ($isHeld): ?>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="release_hold">
                                    <input type="hidden" name="user_id" value="<?= (int)$c['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-success">Release Hold</button>
                                </form>
                            <?php else: ?>
                                <button type="button"
                                        class="btn btn-sm btn-outline-warning text-dark js-hold-cust-btn"
                                        data-user-id="<?= (int)$c['id'] ?>"
                                        data-user-name="<?= e($c['name']) ?>">
                                    Hold ID
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$customers): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No customers found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Hold Customer Modal -->
<div class="modal fade" id="holdCustomerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="hold_customer">
            <input type="hidden" name="user_id" id="holdCustId">
            <div class="modal-header">
                <h5 class="modal-title">Place Customer On Hold: <span id="holdCustName"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Holding pauses new orders for this customer and alerts the Store Manager for review.</p>
                <label class="form-label small fw-semibold">Reason for Hold *</label>
                <input type="text" name="hold_reason" class="form-control form-control-sm" required placeholder="e.g. Payment dispute, suspicious return claim">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning text-dark fw-semibold">Confirm Hold ID</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const modalEl = document.getElementById('holdCustomerModal');
    const modal = modalEl ? new bootstrap.Modal(modalEl) : null;
    document.querySelectorAll('.js-hold-cust-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('holdCustId').value = btn.dataset.userId;
            document.getElementById('holdCustName').textContent = btn.dataset.userName;
            modal.show();
        });
    });
});
</script>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>

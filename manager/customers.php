<?php
/**
 * Manager Controls All Customer Accounts (Hold/Release, Activate/Deactivate, Delete)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$managerUser = require_manager();
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $uid = (int)($_POST['user_id'] ?? 0);

    if ($uid > 0) {
        if ($action === 'toggle_status') {
            $pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE id = ? AND role_id = 2')->execute([$uid]);
            set_flash('success', 'Customer active status updated.');
        } elseif ($action === 'release_hold') {
            $pdo->prepare('UPDATE users SET is_held = 0, hold_reason = NULL, held_at = NULL, held_by = NULL WHERE id = ? AND role_id = 2')->execute([$uid]);
            set_flash('success', 'Customer hold released.');
        } elseif ($action === 'delete_customer') {
            $pdo->prepare('DELETE FROM users WHERE id = ? AND role_id = 2')->execute([$uid]);
            set_flash('success', 'Customer account deleted permanently.');
        }
    }
    redirect('manager/customers.php');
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

$managerTitle = 'Manage All Customers';
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="admin-card p-4">
    <form method="get" class="d-flex flex-wrap gap-2 mb-4">
        <input type="text" name="q" class="form-control form-control-sm" style="flex: 1 1 200px; max-width: 300px;" value="<?= e($q) ?>" placeholder="Search name, email, phone...">
        <button type="submit" class="btn btn-coffee btn-sm">Search</button>
        <a href="<?= e(url('manager/customers.php')) ?>" class="btn btn-light btn-sm border">Reset</a>
    </form>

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
                    <th class="text-end">Manager Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($customers as $c): ?>
                    <?php $isHeld = (int)($c['is_held'] ?? 0) === 1; $isActive = (int)$c['is_active'] === 1; ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('manager/customer-detail.php?id=' . (int)$c['id'])) ?>" class="fw-semibold text-decoration-none small"><?= e($c['name']) ?></a>
                            <div class="text-muted" style="font-size:0.75rem;"><?= e($c['email']) ?></div>
                            <?php if ($isHeld && !empty($c['hold_reason'])): ?>
                                <div class="text-warning-emphasis" style="font-size:0.72rem;">Admin Hold: <?= e($c['hold_reason']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="small"><?= e($c['phone'] ?: '—') ?></td>
                        <td class="text-center small"><?= (int)$c['orders_count'] ?></td>
                        <td class="text-end fw-semibold small"><?= e(format_price($c['total_spent'])) ?></td>
                        <td class="text-center">
                            <?php if (!$isActive): ?>
                                <span class="badge bg-danger-subtle text-danger">Deactivated</span>
                            <?php elseif ($isHeld): ?>
                                <span class="badge bg-warning text-dark">On Hold</span>
                            <?php else: ?>
                                <span class="badge bg-success-subtle text-success">Active</span>
                            <?php endif; ?>
                        </td>
                        <td class="small"><?= date('M j, Y', strtotime($c['created_at'])) ?></td>
                        <td class="text-end text-nowrap">
                            <a href="<?= e(url('manager/customer-detail.php?id=' . (int)$c['id'])) ?>" class="btn btn-outline-primary btn-sm">Profile</a>
                            <?php if ($isHeld): ?>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="release_hold">
                                    <input type="hidden" name="user_id" value="<?= (int)$c['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-success">Release Hold</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="user_id" value="<?= (int)$c['id'] ?>">
                                <button type="submit" class="btn btn-sm <?= $isActive ? 'btn-outline-warning text-dark' : 'btn-outline-success' ?>">
                                    <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>
                            <form method="post" class="d-inline" onsubmit="return confirm('Permanently delete this customer account?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_customer">
                                <input type="hidden" name="user_id" value="<?= (int)$c['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                            </form>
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
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>

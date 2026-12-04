<?php
/**
 * Manager Overview Dashboard
 */

declare(strict_types=1);

$managerTitle = 'Manager Control Overview';
require_once __DIR__ . '/includes/layout_top.php';

$pdo = db();

$totalAdmins = (int)$pdo->query("SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.name = 'admin'")->fetchColumn();
$activeAdmins = (int)$pdo->query("SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.name = 'admin' AND u.is_active = 1")->fetchColumn();
$totalCustomers = (int)$pdo->query("SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.name = 'customer'")->fetchColumn();
$custUnread = (int)$pdo->query("SELECT COUNT(*) FROM contact_messages WHERE complaint_source = 'customer' AND is_read_manager = 0")->fetchColumn();
$adminUnread = (int)$pdo->query("SELECT COUNT(*) FROM contact_messages WHERE complaint_source = 'admin' AND is_read_manager = 0")->fetchColumn();
$custPending = (int)$pdo->query("SELECT COUNT(*) FROM contact_messages WHERE complaint_source = 'customer' AND status != 'Solve'")->fetchColumn();
$adminPending = (int)$pdo->query("SELECT COUNT(*) FROM contact_messages WHERE complaint_source = 'admin' AND status != 'Solve'")->fetchColumn();
$totalRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE status NOT IN ('Cancelled','Refunded')")->fetchColumn();

$recentCustComplaints = $pdo->query("SELECT * FROM contact_messages WHERE complaint_source = 'customer' ORDER BY created_at DESC LIMIT 5")->fetchAll();
$recentAdminComplaints = $pdo->query("SELECT * FROM contact_messages WHERE complaint_source = 'admin' ORDER BY created_at DESC LIMIT 5")->fetchAll();
?>
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="kpi-card">
            <div class="text-muted small fw-semibold">Admins (Active / Total)</div>
            <div class="fs-4 fw-bold mt-1"><?= $activeAdmins ?> / <?= $totalAdmins ?></div>
            <a href="<?= e(url('manager/admins.php')) ?>" class="small text-decoration-none">Manage Admins &rarr;</a>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card">
            <div class="text-muted small fw-semibold">Total Customers</div>
            <div class="fs-4 fw-bold mt-1"><?= $totalCustomers ?></div>
            <a href="<?= e(url('manager/customers.php')) ?>" class="small text-decoration-none">Manage Customers &rarr;</a>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card">
            <div class="text-muted small fw-semibold">Customer Complaints (Unread / Open)</div>
            <div class="fs-4 fw-bold mt-1 text-primary"><?= $custUnread ?> / <?= $custPending ?></div>
            <a href="<?= e(url('manager/customer-complaints.php')) ?>" class="small text-decoration-none">Open Customer Section &rarr;</a>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card">
            <div class="text-muted small fw-semibold">Admin Complaints (Unread / Open)</div>
            <div class="fs-4 fw-bold mt-1 text-danger"><?= $adminUnread ?> / <?= $adminPending ?></div>
            <a href="<?= e(url('manager/admin-complaints.php')) ?>" class="small text-decoration-none">Open Admin Section &rarr;</a>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="admin-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Recent Customer Complaints</h2>
                <a href="<?= e(url('manager/customer-complaints.php')) ?>" class="btn btn-outline-secondary btn-sm">View All</a>
            </div>
            <?php if ($recentCustComplaints): ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($recentCustComplaints as $c): ?>
                        <div class="list-group-item px-0 small">
                            <div class="d-flex justify-content-between">
                                <strong><?= e($c['subject']) ?></strong>
                                <span class="badge <?= e(status_badge_class($c['status'])) ?>"><?= e($c['status']) ?></span>
                            </div>
                            <div class="text-muted"><?= e($c['name']) ?> &bull; <?= date('M j, Y', strtotime($c['created_at'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-0">No customer complaints yet.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="admin-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Recent Admin Complaints</h2>
                <a href="<?= e(url('manager/admin-complaints.php')) ?>" class="btn btn-outline-secondary btn-sm">View All</a>
            </div>
            <?php if ($recentAdminComplaints): ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($recentAdminComplaints as $a): ?>
                        <div class="list-group-item px-0 small">
                            <div class="d-flex justify-content-between">
                                <strong><?= e($a['subject']) ?></strong>
                                <span class="badge <?= e(status_badge_class($a['status'])) ?>"><?= e($a['status']) ?></span>
                            </div>
                            <div class="text-muted">Admin: <?= e($a['name']) ?> &bull; <?= date('M j, Y', strtotime($a['created_at'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-0">No admin complaints yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>

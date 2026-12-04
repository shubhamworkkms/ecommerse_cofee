<?php
/**
 * Manager — Customer Complaints Section (Strictly Separated from Admin Complaints)
 * Supports Mark as Read/Unread and Status: Active, Pending, Solve.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$managerUser = require_manager();
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'toggle_read') {
        $msgId = (int)($_POST['message_id'] ?? 0);
        $pdo->prepare("UPDATE contact_messages SET is_read_manager = 1 - is_read_manager WHERE id = ? AND complaint_source = 'customer'")->execute([$msgId]);
        set_flash('success', 'Customer complaint read status updated.');
    } elseif ($action === 'mark_all_read') {
        $pdo->exec("UPDATE contact_messages SET is_read_manager = 1 WHERE complaint_source = 'customer'");
        set_flash('success', 'All customer complaints marked as read.');
    } elseif ($action === 'reply_message') {
        $msgId = (int)($_POST['message_id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['Active', 'Pending', 'Solve'], true) ? $_POST['status'] : 'Pending';
        $reply = trim($_POST['manager_reply'] ?? '');

        $stmt = $pdo->prepare("SELECT * FROM contact_messages WHERE id = ? AND complaint_source = 'customer'");
        $stmt->execute([$msgId]);
        $row = $stmt->fetch();
        if ($row) {
            $pdo->prepare('UPDATE contact_messages SET status=?, manager_reply=?, is_read_manager=1 WHERE id=?')
                ->execute([$status, $reply ?: null, $msgId]);
            if ($row['user_id']) {
                create_notification(
                    (int)$row['user_id'],
                    'Manager Update on Complaint: ' . $row['subject'],
                    "Status: {$status}." . ($reply ? " Manager Reply: {$reply}" : ''),
                    $status === 'Solve' ? 'success' : 'info',
                    'account.php?tab=complaints'
                );
            }
            set_flash('success', "Customer complaint updated ({$status}) and marked as read.");
        }
    }
    redirect('manager/customer-complaints.php');
}

$statusFilter = $_GET['status'] ?? '';
$readFilter = $_GET['read'] ?? '';

$where = ["complaint_source = 'customer'"];
$params = [];
if (in_array($statusFilter, ['Active', 'Pending', 'Solve'], true)) {
    $where[] = 'status = ?';
    $params[] = $statusFilter;
}
if ($readFilter === 'unread') {
    $where[] = 'is_read_manager = 0';
}

$stmt = $pdo->prepare('SELECT * FROM contact_messages WHERE ' . implode(' AND ', $where) . ' ORDER BY is_read_manager ASC, created_at DESC LIMIT 100');
$stmt->execute($params);
$complaints = $stmt->fetchAll();

$unreadCount = (int)$pdo->query("SELECT COUNT(*) FROM contact_messages WHERE complaint_source = 'customer' AND is_read_manager = 0")->fetchColumn();

$managerTitle = 'Customer Complaints';
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="admin-card p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex flex-wrap gap-1">
            <a href="<?= e(url('manager/customer-complaints.php')) ?>" class="btn btn-sm <?= ($statusFilter === '' && $readFilter === '') ? 'btn-dark' : 'btn-outline-secondary' ?>">All Customer Complaints</a>
            <a href="<?= e(url('manager/customer-complaints.php?read=unread')) ?>" class="btn btn-sm <?= $readFilter === 'unread' ? 'btn-warning text-dark fw-semibold' : 'btn-outline-secondary' ?>">Unread (<?= $unreadCount ?>)</a>
            <a href="<?= e(url('manager/customer-complaints.php?status=Active')) ?>" class="btn btn-sm <?= $statusFilter === 'Active' ? 'btn-primary' : 'btn-outline-secondary' ?>">Active</a>
            <a href="<?= e(url('manager/customer-complaints.php?status=Pending')) ?>" class="btn btn-sm <?= $statusFilter === 'Pending' ? 'btn-warning text-dark' : 'btn-outline-secondary' ?>">Pending</a>
            <a href="<?= e(url('manager/customer-complaints.php?status=Solve')) ?>" class="btn btn-sm <?= $statusFilter === 'Solve' ? 'btn-success' : 'btn-outline-secondary' ?>">Solve</a>
        </div>
        <?php if ($unreadCount > 0): ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="mark_all_read">
                <button type="submit" class="btn btn-outline-dark btn-sm"><i class="bi bi-check2-all me-1"></i>Mark All Read</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($complaints): ?>
        <div class="d-flex flex-column gap-3">
            <?php foreach ($complaints as $c): ?>
                <?php $isRead = (int)$c['is_read_manager'] === 1; ?>
                <div class="border rounded-3 p-3 <?= $isRead ? 'bg-white' : 'bg-warning-subtle border-warning' ?>">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <div class="d-flex align-items-center gap-2">
                                <strong><?= e($c['subject']) ?></strong>
                                <span class="badge <?= $isRead ? 'bg-light text-secondary border' : 'bg-danger' ?>"><?= $isRead ? 'Read' : 'Unread' ?></span>
                                <span class="badge <?= e(status_badge_class($c['status'])) ?>"><?= e($c['status']) ?></span>
                            </div>
                            <div class="small text-muted">Customer: <?= e($c['name']) ?> (<?= e($c['email']) ?>) &bull; <?= date('M j, Y H:i', strtotime($c['created_at'])) ?></div>
                        </div>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="toggle_read">
                            <input type="hidden" name="message_id" value="<?= (int)$c['id'] ?>">
                            <button type="submit" class="btn btn-sm <?= $isRead ? 'btn-outline-secondary' : 'btn-dark' ?>">
                                <?= $isRead ? 'Mark Unread' : 'Mark as Read' ?>
                            </button>
                        </form>
                    </div>
                    <p class="small mb-2"><?= nl2br(e($c['message'])) ?></p>
                    <?php if (!empty($c['admin_reply'])): ?>
                        <div class="alert alert-light border py-2 px-3 small mb-2">
                            <strong>Admin Reply:</strong> <?= e($c['admin_reply']) ?>
                        </div>
                    <?php endif; ?>
                    <form method="post" class="row g-2 align-items-center">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="reply_message">
                        <input type="hidden" name="message_id" value="<?= (int)$c['id'] ?>">
                        <div class="col-md-3">
                            <select name="status" class="form-select form-select-sm">
                                <?php foreach (['Active', 'Pending', 'Solve'] as $st): ?>
                                    <option value="<?= e($st) ?>" <?= $c['status'] === $st ? 'selected' : '' ?>>Status: <?= e($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-7">
                            <input type="text" name="manager_reply" class="form-control form-control-sm" value="<?= e($c['manager_reply'] ?? '') ?>" placeholder="Manager reply / resolution...">
                        </div>
                        <div class="col-md-2 d-grid">
                            <button type="submit" class="btn btn-coffee btn-sm">Save &amp; Reply</button>
                        </div>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="text-muted small mb-0">No customer complaints match this filter.</p>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>

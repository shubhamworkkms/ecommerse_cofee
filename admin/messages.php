<?php
/**
 * Admin Customer Complaints (Mark as Read, Status: Active / Pending / Solve), Newsletter & Logs
 * Strictly shows ONLY Customer Complaints (never Admin complaints).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$adminUser = require_admin();
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'toggle_read') {
        $msgId = (int)($_POST['message_id'] ?? 0);
        $pdo->prepare("UPDATE contact_messages SET is_read_admin = 1 - is_read_admin WHERE id = ? AND complaint_source = 'customer'")->execute([$msgId]);
        set_flash('success', 'Complaint read status updated.');
    } elseif ($action === 'mark_all_read') {
        $pdo->exec("UPDATE contact_messages SET is_read_admin = 1 WHERE complaint_source = 'customer'");
        set_flash('success', 'All customer complaints marked as read.');
    } elseif ($action === 'reply_message') {
        $msgId = (int)($_POST['message_id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['Active', 'Pending', 'Solve'], true) ? $_POST['status'] : 'Pending';
        $reply = trim($_POST['admin_reply'] ?? '');

        $stmt = $pdo->prepare("SELECT * FROM contact_messages WHERE id = ? AND complaint_source = 'customer'");
        $stmt->execute([$msgId]);
        $msgRow = $stmt->fetch();
        if ($msgRow) {
            $pdo->prepare("UPDATE contact_messages SET status=?, admin_reply=?, is_read_admin=1 WHERE id=?")
                ->execute([$status, $reply ?: null, $msgId]);
            if ($reply !== '') {
                send_app_email(
                    $msgRow['email'],
                    'Re: ' . $msgRow['subject'] . ' — ' . get_setting('site_name'),
                    '<p>Hi ' . e($msgRow['name']) . ',</p><p>Status: <strong>' . e($status) . '</strong></p><p>' . nl2br(e($reply)) . '</p>'
                );
            }
            if ($msgRow['user_id']) {
                create_notification(
                    (int)$msgRow['user_id'],
                    'Complaint Updated: ' . $msgRow['subject'],
                    "Status is now {$status}." . ($reply ? " Reply: {$reply}" : ''),
                    $status === 'Solve' ? 'success' : 'info',
                    'account.php?tab=complaints'
                );
            }
            set_flash('success', "Customer complaint updated ({$status}) and marked as read.");
        }
    }
    redirect('admin/messages.php' . (!empty($_POST['redirect_qs']) ? '?' . $_POST['redirect_qs'] : ''));
}

$tab = $_GET['tab'] ?? 'inquiries';
$statusFilter = $_GET['status'] ?? '';
$readFilter = $_GET['read'] ?? '';

$where = ["complaint_source = 'customer'"];
$params = [];
if (in_array($statusFilter, ['Active', 'Pending', 'Solve'], true)) {
    $where[] = 'status = ?';
    $params[] = $statusFilter;
}
if ($readFilter === 'unread') {
    $where[] = 'is_read_admin = 0';
} elseif ($readFilter === 'read') {
    $where[] = 'is_read_admin = 1';
}

$cStmt = $pdo->prepare('SELECT * FROM contact_messages WHERE ' . implode(' AND ', $where) . ' ORDER BY is_read_admin ASC, created_at DESC LIMIT 100');
$cStmt->execute($params);
$messages = $cStmt->fetchAll();

$unreadCount = (int)$pdo->query("SELECT COUNT(*) FROM contact_messages WHERE complaint_source = 'customer' AND is_read_admin = 0")->fetchColumn();
$subscribers = $pdo->query('SELECT * FROM newsletter_subscribers ORDER BY subscribed_at DESC LIMIT 100')->fetchAll();
$emailLogs = $pdo->query('SELECT * FROM email_logs ORDER BY created_at DESC LIMIT 50')->fetchAll();
$smsLogs = $pdo->query('SELECT * FROM sms_logs ORDER BY created_at DESC LIMIT 50')->fetchAll();

$adminTitle = 'Customer Complaints & Logs';
require_once __DIR__ . '/includes/layout_top.php';
?>
<ul class="nav nav-pills rr-scroll-pills mb-4">
    <li class="nav-item"><a class="nav-link <?= $tab === 'inquiries' ? 'active bg-dark' : 'text-dark' ?>" href="<?= e(url('admin/messages.php?tab=inquiries')) ?>">Customer Complaints (<?= count($messages) ?> / <?= $unreadCount ?> unread)</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab === 'newsletter' ? 'active bg-dark' : 'text-dark' ?>" href="<?= e(url('admin/messages.php?tab=newsletter')) ?>">Newsletter Subscribers (<?= count($subscribers) ?>)</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab === 'emails' ? 'active bg-dark' : 'text-dark' ?>" href="<?= e(url('admin/messages.php?tab=emails')) ?>">Email Logs (<?= count($emailLogs) ?>)</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab === 'sms' ? 'active bg-dark' : 'text-dark' ?>" href="<?= e(url('admin/messages.php?tab=sms')) ?>">SMS OTP Logs (<?= count($smsLogs) ?>)</a></li>
</ul>

<?php if ($tab === 'inquiries'): ?>
    <div class="admin-card p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div class="d-flex flex-wrap gap-1">
                <a href="<?= e(url('admin/messages.php')) ?>" class="btn btn-sm <?= ($statusFilter === '' && $readFilter === '') ? 'btn-dark' : 'btn-outline-secondary' ?>">All</a>
                <a href="<?= e(url('admin/messages.php?read=unread')) ?>" class="btn btn-sm <?= $readFilter === 'unread' ? 'btn-warning text-dark fw-semibold' : 'btn-outline-secondary' ?>">Unread (<?= $unreadCount ?>)</a>
                <a href="<?= e(url('admin/messages.php?status=Active')) ?>" class="btn btn-sm <?= $statusFilter === 'Active' ? 'btn-primary' : 'btn-outline-secondary' ?>">Active</a>
                <a href="<?= e(url('admin/messages.php?status=Pending')) ?>" class="btn btn-sm <?= $statusFilter === 'Pending' ? 'btn-warning text-dark' : 'btn-outline-secondary' ?>">Pending</a>
                <a href="<?= e(url('admin/messages.php?status=Solve')) ?>" class="btn btn-sm <?= $statusFilter === 'Solve' ? 'btn-success' : 'btn-outline-secondary' ?>">Solve</a>
            </div>
            <?php if ($unreadCount > 0): ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="mark_all_read">
                    <button type="submit" class="btn btn-outline-dark btn-sm"><i class="bi bi-check2-all me-1"></i>Mark All as Read</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($messages): ?>
            <div class="d-flex flex-column gap-3">
                <?php foreach ($messages as $m): ?>
                    <?php $isRead = (int)$m['is_read_admin'] === 1; ?>
                    <div class="border rounded-3 p-3 <?= $isRead ? 'bg-white' : 'bg-warning-subtle border-warning' ?>">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <div class="d-flex align-items-center gap-2">
                                    <strong><?= e($m['subject']) ?></strong>
                                    <?php if (!$isRead): ?>
                                        <span class="badge bg-danger">Unread</span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-secondary border">Read</span>
                                    <?php endif; ?>
                                    <span class="badge <?= e(status_badge_class($m['status'])) ?>"><?= e($m['status']) ?></span>
                                </div>
                                <div class="small text-muted">From: <?= e($m['name']) ?> (<?= e($m['email']) ?><?= $m['phone'] ? ' &bull; ' . e($m['phone']) : '' ?>) &bull; <?= date('M j, Y H:i', strtotime($m['created_at'])) ?></div>
                            </div>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_read">
                                <input type="hidden" name="message_id" value="<?= (int)$m['id'] ?>">
                                <button type="submit" class="btn btn-sm <?= $isRead ? 'btn-outline-secondary' : 'btn-dark' ?>">
                                    <i class="bi <?= $isRead ? 'bi-envelope' : 'bi-envelope-open' ?> me-1"></i>
                                    <?= $isRead ? 'Mark Unread' : 'Mark as Read' ?>
                                </button>
                            </form>
                        </div>
                        <p class="small mb-3"><?= nl2br(e($m['message'])) ?></p>
                        <?php if (!empty($m['manager_reply'])): ?>
                            <div class="alert alert-info py-2 px-3 small mb-2">
                                <strong>Manager Note:</strong> <?= e($m['manager_reply']) ?>
                            </div>
                        <?php endif; ?>
                        <form method="post" class="row g-2 align-items-center">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="reply_message">
                            <input type="hidden" name="message_id" value="<?= (int)$m['id'] ?>">
                            <div class="col-md-3">
                                <select name="status" class="form-select form-select-sm">
                                    <?php foreach (['Active', 'Pending', 'Solve'] as $st): ?>
                                        <option value="<?= e($st) ?>" <?= $m['status'] === $st ? 'selected' : '' ?>>Status: <?= e($st) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-7">
                                <input type="text" name="admin_reply" class="form-control form-control-sm" value="<?= e($m['admin_reply'] ?? '') ?>" placeholder="Reply message to customer...">
                            </div>
                            <div class="col-md-2 d-grid">
                                <button type="submit" class="btn btn-coffee btn-sm">Update &amp; Reply</button>
                            </div>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="text-muted small mb-0">No customer complaints match this filter.</p>
        <?php endif; ?>
    </div>

<?php elseif ($tab === 'newsletter'): ?>
    <div class="admin-card p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h6 fw-bold mb-0">Newsletter Subscribers</h2>
            <a href="<?= e(url('admin/reports.php?export=newsletter')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download me-1"></i>Export CSV</a>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Email</th><th>Status</th><th>Subscribed At</th></tr></thead>
                <tbody>
                    <?php foreach ($subscribers as $sub): ?>
                        <tr>
                            <td class="small fw-semibold"><?= e($sub['email']) ?></td>
                            <td><span class="badge <?= (int)$sub['is_active'] === 1 ? 'bg-success-subtle text-success' : 'bg-secondary' ?>"><?= (int)$sub['is_active'] === 1 ? 'Active' : 'Unsubscribed' ?></span></td>
                            <td class="small"><?= date('M j, Y H:i', strtotime($sub['subscribed_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$subscribers): ?>
                        <tr><td colspan="3" class="text-center text-muted py-4">No newsletter subscribers yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($tab === 'sms'): ?>
    <div class="admin-card p-4">
        <h2 class="h6 fw-bold mb-3">Outgoing Mobile SMS OTP Logs</h2>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Mobile Number</th><th>Message</th><th>Status</th><th>Date</th></tr></thead>
                <tbody>
                    <?php foreach ($smsLogs as $sl): ?>
                        <tr>
                            <td class="small fw-semibold"><?= e($sl['recipient_phone']) ?></td>
                            <td class="small"><?= e($sl['message']) ?></td>
                            <td><span class="badge bg-light text-dark border"><?= e($sl['status']) ?></span></td>
                            <td class="small"><?= date('M j, Y H:i', strtotime($sl['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$smsLogs): ?>
                        <tr><td colspan="4" class="text-center text-muted py-4">No SMS messages logged yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else: ?>
    <div class="admin-card p-4">
        <h2 class="h6 fw-bold mb-3">Outgoing Email Logs</h2>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Recipient</th><th>Subject</th><th>Status</th><th>Date</th><th>Preview</th></tr></thead>
                <tbody>
                    <?php foreach ($emailLogs as $el): ?>
                        <tr>
                            <td class="small"><?= e($el['recipient_email']) ?></td>
                            <td class="small fw-semibold"><?= e($el['subject']) ?></td>
                            <td><span class="badge bg-light text-dark border"><?= e($el['status']) ?></span></td>
                            <td class="small"><?= date('M j, Y H:i', strtotime($el['created_at'])) ?></td>
                            <td class="small text-muted" style="max-width:340px;">
                                <?= e(mb_strimwidth(strip_tags($el['body']), 0, 120, '...')) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$emailLogs): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No outgoing emails logged yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>

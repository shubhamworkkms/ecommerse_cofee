<?php
/**
 * Admin -> Manager Complaint Submission & Tracking
 * Strictly for Admin-to-Manager complaints (separate from Customer complaints).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$adminUser = require_admin();
$pdo = db();

if (is_post()) {
    require_csrf();
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if (strlen($subject) < 3 || strlen($message) < 10) {
        set_flash('error', 'Please provide a clear subject and complaint message (at least 10 characters).');
    } else {
        $pdo->prepare(
            "INSERT INTO contact_messages (user_id, complaint_source, name, email, phone, subject, message, status, is_read_admin, is_read_manager)
             VALUES (?, 'admin', ?, ?, ?, ?, ?, 'Pending', 1, 0)"
        )->execute([
            $adminUser['id'],
            $adminUser['name'],
            $adminUser['email'],
            $adminUser['phone'] ?: null,
            $subject,
            $message,
        ]);

        notify_managers(
            'New Admin Complaint',
            "Admin {$adminUser['name']} filed a complaint: {$subject}",
            'warning',
            'manager/admin-complaints.php'
        );
        set_flash('success', 'Your complaint has been submitted to the Manager.');
    }
    redirect('admin/admin-complaints.php');
}

$myComplaints = $pdo->prepare(
    "SELECT * FROM contact_messages WHERE complaint_source = 'admin' AND user_id = ? ORDER BY created_at DESC"
);
$myComplaints->execute([$adminUser['id']]);
$list = $myComplaints->fetchAll();

$adminTitle = 'Submit Complaint to Manager';
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="row g-4">
    <div class="col-lg-5">
        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-2">File an Admin Complaint / Escalation</h2>
            <p class="small text-muted mb-3">Send operational issues, supplier problems, or escalations directly to the Store Manager.</p>
            <form method="post">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Subject *</label>
                    <input type="text" name="subject" class="form-control form-control-sm" required placeholder="e.g. Payment gateway discrepancy or stock issue">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Complaint Details *</label>
                    <textarea name="message" class="form-control form-control-sm" rows="4" required minlength="10" placeholder="Describe the issue for the Manager..."></textarea>
                </div>
                <button type="submit" class="btn btn-coffee btn-sm w-100">Submit to Manager</button>
            </form>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3">My Escalations to Manager (<?= count($list) ?>)</h2>
            <?php if ($list): ?>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($list as $c): ?>
                        <div class="border rounded p-3 small">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <strong><?= e($c['subject']) ?></strong>
                                <div class="d-flex gap-1">
                                    <span class="badge <?= (int)$c['is_read_manager'] === 1 ? 'bg-light text-secondary border' : 'bg-danger' ?>">
                                        <?= (int)$c['is_read_manager'] === 1 ? 'Read by Manager' : 'Unread by Manager' ?>
                                    </span>
                                    <span class="badge <?= e(status_badge_class($c['status'])) ?>"><?= e($c['status']) ?></span>
                                </div>
                            </div>
                            <p class="text-muted mb-2"><?= nl2br(e($c['message'])) ?></p>
                            <?php if (!empty($c['manager_reply'])): ?>
                                <div class="bg-light p-2 rounded border-start border-3 border-warning">
                                    <strong>Manager Reply:</strong> <?= e($c['manager_reply']) ?>
                                </div>
                            <?php endif; ?>
                            <div class="text-muted mt-1" style="font-size:0.74rem;"><?= date('M j, Y H:i', strtotime($c['created_at'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-0">You have not filed any complaints to the Manager yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>

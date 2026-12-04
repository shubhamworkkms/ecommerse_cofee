<?php
/**
 * Admin Returns & Replacements Verification Queue
 * Inspect customer-uploaded product photos and verify Returnable vs Replaceable eligibility.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$adminUser = require_admin();
$pdo = db();

if (is_post()) {
    require_csrf();
    $returnId = (int)($_POST['return_id'] ?? 0);
    $newStatus = $_POST['status'] ?? '';
    $verdict = $_POST['verification_status'] ?? 'Pending';
    $refundAmount = (float)($_POST['refund_amount'] ?? 0);
    $replacementTracking = trim($_POST['replacement_tracking'] ?? '');
    $isRestockable = isset($_POST['is_restockable']) ? 1 : 0;
    $adminNotes = trim($_POST['admin_notes'] ?? '');

    $allowedStatus = ['Requested', 'Approved', 'Rejected', 'Item Received', 'Replacement Shipped', 'Refunded'];
    $allowedVerdict = ['Pending', 'Returnable', 'Replaceable', 'Returnable_and_Replaceable', 'Not_Eligible'];

    if (in_array($newStatus, $allowedStatus, true) && in_array($verdict, $allowedVerdict, true)) {
        $stmt = $pdo->prepare(
            'SELECT r.*, o.order_number, o.user_id AS order_user_id
             FROM returns r INNER JOIN orders o ON o.id = r.order_id WHERE r.id = ?'
        );
        $stmt->execute([$returnId]);
        $ret = $stmt->fetch();
        if ($ret) {
            $pdo->prepare(
                'UPDATE returns
                 SET status=?, verification_status=?, refund_amount=?, replacement_tracking=?, is_restockable=?, admin_notes=?, processed_by=?, processed_at=NOW()
                 WHERE id=?'
            )->execute([
                $newStatus,
                $verdict,
                $refundAmount,
                $replacementTracking ?: null,
                $isRestockable,
                $adminNotes ?: null,
                $adminUser['id'],
                $returnId,
            ]);

            if ($newStatus === 'Refunded') {
                update_order_status(
                    (int)$ret['order_id'],
                    'Refunded',
                    (int)$adminUser['id'],
                    'Refund processed: ' . format_price($refundAmount),
                    null,
                    $isRestockable === 1
                );
                $pdo->prepare("UPDATE orders SET payment_status = 'refunded' WHERE id = ?")->execute([$ret['order_id']]);
                $pdo->prepare("UPDATE payments SET status = 'refunded' WHERE order_id = ?")->execute([$ret['order_id']]);
            } elseif ($newStatus === 'Item Received') {
                update_order_status(
                    (int)$ret['order_id'],
                    'Returned',
                    (int)$adminUser['id'],
                    'Returned item received & verified (' . $verdict . ')',
                    null,
                    $isRestockable === 1
                );
            }

            if ($ret['order_user_id']) {
                $verdictLabel = str_replace('_', ' ', $verdict);
                $msg = "Verification verdict: {$verdictLabel}. Status: {$newStatus}.";
                if ($replacementTracking !== '') {
                    $msg .= " Replacement tracking: {$replacementTracking}.";
                }
                create_notification(
                    (int)$ret['order_user_id'],
                    'Return / Replacement Update: ' . $ret['order_number'],
                    $msg,
                    $newStatus === 'Rejected' ? 'warning' : 'success',
                    'account.php?tab=orders'
                );
            }
            set_flash('success', "Return request updated ({$verdict} / {$newStatus}).");
        }
    }
    redirect('admin/returns.php');
}

$returns = $pdo->query(
    'SELECT r.*, o.order_number, o.total_amount, o.customer_name, o.customer_email
     FROM returns r
     INNER JOIN orders o ON o.id = r.order_id
     ORDER BY r.created_at DESC'
)->fetchAll();

$adminTitle = 'Returns, Replacements & Photo Verification';
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="admin-card p-4">
    <h2 class="h6 fw-bold mb-3">Customer Return / Replacement Requests &amp; Product Photo Verification</h2>
    <?php if ($returns): ?>
        <div class="d-flex flex-column gap-3">
            <?php foreach ($returns as $r): ?>
                <?php $proofImages = json_decode((string)($r['proof_images_json'] ?? '[]'), true) ?: []; ?>
                <div class="border rounded-3 p-3 bg-light-subtle">
                    <div class="row g-3 align-items-start">
                        <div class="col-lg-4">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <a href="<?= e(url('admin/order-detail.php?id=' . (int)$r['order_id'])) ?>" class="fw-bold text-decoration-none">
                                    <?= e($r['order_number']) ?>
                                </a>
                                <span class="badge bg-dark"><?= e(ucfirst($r['return_type'])) ?></span>
                                <span class="badge bg-warning text-dark"><?= e($r['status']) ?></span>
                            </div>
                            <div class="small text-muted mb-2">
                                <?= e($r['customer_name']) ?> (<?= e($r['customer_email']) ?>) &bull; Order: <?= e(format_price($r['total_amount'])) ?>
                            </div>
                            <div class="small mb-1">
                                <strong>Reported Condition:</strong>
                                <span class="badge bg-secondary-subtle text-dark"><?= e(ucwords(str_replace('_', ' ', $r['product_condition'] ?? 'same'))) ?></span>
                            </div>
                            <div class="small"><strong>Reason:</strong> <?= e($r['reason']) ?></div>
                            <?php if ($r['description']): ?>
                                <div class="small text-muted mt-1"><?= e($r['description']) ?></div>
                            <?php endif; ?>

                            <div class="mt-3">
                                <div class="small fw-semibold mb-1">Uploaded Verification Photos (<?= count($proofImages) ?>)</div>
                                <?php if ($proofImages): ?>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php foreach ($proofImages as $imgPath): ?>
                                            <a href="<?= e(img_url($imgPath)) ?>" target="_blank" class="d-inline-block border rounded overflow-hidden" title="Open full size">
                                                <img src="<?= e(img_url($imgPath)) ?>" alt="Proof photo" style="width:76px;height:76px;object-fit:cover;">
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="small text-danger">No proof images uploaded.</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="col-lg-8">
                            <form method="post" class="row g-2 bg-white p-3 rounded border">
                                <?= csrf_field() ?>
                                <input type="hidden" name="return_id" value="<?= (int)$r['id'] ?>">

                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold mb-1">Admin Verification Verdict</label>
                                    <select name="verification_status" class="form-select form-select-sm">
                                        <option value="Pending" <?= ($r['verification_status'] ?? '') === 'Pending' ? 'selected' : '' ?>>Pending Verification</option>
                                        <option value="Returnable" <?= ($r['verification_status'] ?? '') === 'Returnable' ? 'selected' : '' ?>>Verified: Returnable (Refund)</option>
                                        <option value="Replaceable" <?= ($r['verification_status'] ?? '') === 'Replaceable' ? 'selected' : '' ?>>Verified: Replaceable</option>
                                        <option value="Returnable_and_Replaceable" <?= ($r['verification_status'] ?? '') === 'Returnable_and_Replaceable' ? 'selected' : '' ?>>Verified: Returnable &amp; Replaceable</option>
                                        <option value="Not_Eligible" <?= ($r['verification_status'] ?? '') === 'Not_Eligible' ? 'selected' : '' ?>>Not Eligible / Mismatch</option>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold mb-1">Request Status</label>
                                    <select name="status" class="form-select form-select-sm">
                                        <?php foreach (['Requested', 'Approved', 'Rejected', 'Item Received', 'Replacement Shipped', 'Refunded'] as $st): ?>
                                            <option value="<?= e($st) ?>" <?= $r['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold mb-1">Refund Amount</label>
                                    <input type="number" step="0.01" name="refund_amount" class="form-control form-control-sm" value="<?= e((string)$r['refund_amount']) ?>">
                                </div>

                                <div class="col-md-5">
                                    <label class="form-label small fw-semibold mb-1">Replacement Tracking # (if replaced)</label>
                                    <input type="text" name="replacement_tracking" class="form-control form-control-sm" value="<?= e($r['replacement_tracking'] ?? '') ?>" placeholder="Optional tracking number">
                                </div>

                                <div class="col-md-7">
                                    <label class="form-label small fw-semibold mb-1">Admin Verification Notes</label>
                                    <input type="text" name="admin_notes" class="form-control form-control-sm" value="<?= e($r['admin_notes'] ?? '') ?>" placeholder="Photo verified: damaged seal / same product...">
                                </div>

                                <div class="col-12 d-flex flex-wrap justify-content-between align-items-center mt-2">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="is_restockable" id="restock<?= (int)$r['id'] ?>" <?= (int)($r['is_restockable'] ?? 1) === 1 ? 'checked' : '' ?>>
                                        <label class="form-check-label small" for="restock<?= (int)$r['id'] ?>">Restore item to sellable inventory when returned/refunded (uncheck if damaged)</label>
                                    </div>
                                    <button type="submit" class="btn btn-coffee btn-sm px-4">Save Verification</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="text-muted small mb-0">No return or replacement requests have been submitted yet.</p>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>

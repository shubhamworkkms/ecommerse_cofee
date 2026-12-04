<?php
/**
 * Admin Product Reviews Moderation & Replies
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$adminUser = require_admin();
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['review_id'] ?? 0);

    $pIdStmt = $pdo->prepare('SELECT product_id FROM reviews WHERE id = ?');
    $pIdStmt->execute([$id]);
    $productId = (int)$pIdStmt->fetchColumn();

    if ($action === 'reply') {
        $reply = trim($_POST['admin_reply'] ?? '');
        $approved = isset($_POST['is_approved']) ? 1 : 0;
        $pdo->prepare('UPDATE reviews SET admin_reply=?, is_approved=? WHERE id=?')->execute([$reply ?: null, $approved, $id]);
        set_flash('success', 'Review updated.');
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM reviews WHERE id = ?')->execute([$id]);
        set_flash('success', 'Review deleted.');
    }

    if ($productId > 0) {
        $agg = $pdo->prepare('SELECT COALESCE(AVG(rating),0) AS avg_r, COUNT(*) AS cnt FROM reviews WHERE product_id = ? AND is_approved = 1');
        $agg->execute([$productId]);
        $stat = $agg->fetch();
        $pdo->prepare('UPDATE products SET rating_avg = ?, rating_count = ? WHERE id = ?')
            ->execute([round((float)$stat['avg_r'], 2), (int)$stat['cnt'], $productId]);
    }
    redirect('admin/reviews.php');
}

$reviews = $pdo->query(
    'SELECT r.*, p.name AS product_name, u.name AS author_name
     FROM reviews r
     INNER JOIN products p ON p.id = r.product_id
     INNER JOIN users u ON u.id = r.user_id
     ORDER BY r.created_at DESC'
)->fetchAll();

$adminTitle = 'Product Reviews';
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="admin-card p-4">
    <h2 class="h6 fw-bold mb-3">Customer Product Reviews (<?= count($reviews) ?>)</h2>
    <?php if ($reviews): ?>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Product &amp; Author</th>
                        <th>Rating &amp; Comment</th>
                        <th>Moderation &amp; Reply</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reviews as $rev): ?>
                        <tr>
                            <td class="small">
                                <div class="fw-bold"><?= e($rev['product_name']) ?></div>
                                <div class="text-muted">by <?= e($rev['author_name']) ?></div>
                                <?php if ((int)$rev['is_verified_purchase'] === 1): ?>
                                    <span class="badge bg-success-subtle text-success">Verified</span>
                                <?php endif; ?>
                            </td>
                            <td class="small" style="max-width:340px;">
                                <div class="text-warning fw-bold"><?= (int)$rev['rating'] ?> / 5 ★</div>
                                <div class="fw-semibold"><?= e($rev['title']) ?></div>
                                <div class="text-muted"><?= e($rev['comment']) ?></div>
                            </td>
                            <td style="min-width:280px;">
                                <form method="post" class="d-flex flex-column gap-2">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="reply">
                                    <input type="hidden" name="review_id" value="<?= (int)$rev['id'] ?>">
                                    <input type="text" name="admin_reply" class="form-control form-control-sm" value="<?= e($rev['admin_reply'] ?? '') ?>" placeholder="Write store reply...">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="is_approved" id="revApp<?= (int)$rev['id'] ?>" <?= (int)$rev['is_approved'] === 1 ? 'checked' : '' ?>>
                                            <label class="form-check-label small" for="revApp<?= (int)$rev['id'] ?>">Published</label>
                                        </div>
                                        <div class="d-flex gap-1">
                                            <button type="submit" class="btn btn-coffee btn-sm">Save</button>
                                        </div>
                                    </div>
                                </form>
                                <form method="post" class="mt-1 text-end" onsubmit="return confirm('Delete this review?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="review_id" value="<?= (int)$rev['id'] ?>">
                                    <button type="submit" class="btn btn-link btn-sm text-danger p-0 text-decoration-none">Delete Review</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="text-muted small mb-0">No customer reviews yet.</p>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>

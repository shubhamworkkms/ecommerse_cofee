<?php
/**
 * Customer Wishlist Page
 */

declare(strict_types=1);

$pageTitle = 'My Wishlist';
require_once __DIR__ . '/includes/header.php';

$items = [];
if ($currentUser) {
    $stmt = db()->prepare(
        "SELECT w.id AS wishlist_id, p.*, c.name AS category_name, COALESCE(i.quantity, 0) AS stock_qty,
                (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS image_path
         FROM wishlists w
         INNER JOIN products p ON p.id = w.product_id
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN inventory i ON i.product_id = p.id
         WHERE w.user_id = ? AND p.is_active = 1
         ORDER BY w.created_at DESC"
    );
    $stmt->execute([$currentUser['id']]);
    $items = $stmt->fetchAll();
}
?>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0">My Wishlist</h1>
        <a href="<?= e(url('shop.php')) ?>" class="btn btn-outline-coffee btn-sm">Continue Shopping</a>
    </div>

    <?php if (!$currentUser): ?>
        <div class="rr-card p-5 text-center">
            <i class="bi bi-heart fs-1 text-muted"></i>
            <h2 class="h5 mt-3">Sign in to view your saved wishlist</h2>
            <p class="text-muted small">Save your favorite single-origin beans and brewing equipment across sessions.</p>
            <a href="<?= e(url('login.php')) ?>" class="btn btn-coffee">Sign In</a>
        </div>
    <?php elseif (!$items): ?>
        <div class="rr-card p-5 text-center">
            <i class="bi bi-heartbreak fs-1 text-muted"></i>
            <h2 class="h5 mt-3">Your wishlist is empty</h2>
            <p class="text-muted small">Tap the heart icon on any product to save it here for later.</p>
            <a href="<?= e(url('shop.php')) ?>" class="btn btn-coffee">Explore Products</a>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($items as $p): ?>
                <?php include __DIR__ . '/includes/product_card.php'; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

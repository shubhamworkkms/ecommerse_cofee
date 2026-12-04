<?php
/**
 * Storefront Homepage
 */

declare(strict_types=1);

$pageTitle = 'Artisan Coffee & Brewing Gear';
require_once __DIR__ . '/includes/header.php';

$pdo = db();

$categories = $pdo->query(
    "SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.is_active = 1) AS product_count
     FROM categories c
     WHERE c.is_active = 1
     ORDER BY c.sort_order ASC, c.name ASC
     LIMIT 6"
)->fetchAll();

$featuredProducts = $pdo->query(
    "SELECT p.*, c.name AS category_name, COALESCE(i.quantity, 0) AS stock_qty,
            (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS image_path
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     LEFT JOIN inventory i ON i.product_id = p.id
     WHERE p.is_active = 1 AND p.is_featured = 1
     ORDER BY p.created_at DESC
     LIMIT 8"
)->fetchAll();

$bestSellers = $pdo->query(
    "SELECT p.*, c.name AS category_name, COALESCE(i.quantity, 0) AS stock_qty,
            (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS image_path
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     LEFT JOIN inventory i ON i.product_id = p.id
     WHERE p.is_active = 1
     ORDER BY p.sales_count DESC, p.rating_avg DESC, p.id DESC
     LIMIT 4"
)->fetchAll();

$activeCoupons = $pdo->query(
    "SELECT * FROM coupons WHERE is_active = 1 AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY id DESC LIMIT 2"
)->fetchAll();

$recentReviews = $pdo->query(
    "SELECT r.*, u.name AS author_name, p.name AS product_name, p.slug AS product_slug
     FROM reviews r
     INNER JOIN users u ON u.id = r.user_id
     INNER JOIN products p ON p.id = r.product_id
     WHERE r.is_approved = 1
     ORDER BY r.created_at DESC
     LIMIT 3"
)->fetchAll();
?>

<div class="container py-4">
    <!-- Hero Banner -->
    <section class="rr-hero p-4 p-md-5 mb-5 shadow">
        <div class="row align-items-center g-4">
            <div class="col-lg-7">
                <span class="badge rr-hero-badge rounded-pill px-3 py-2 mb-3">Small-Batch Micro-Roastery</span>
                <h1 class="display-5 fw-bold mb-3">Freshly Roasted Beans, Crafted for Every Pour.</h1>
                <p class="lead opacity-75 mb-4">
                    Explore single-origin micro-lots, signature espresso blends, and precision brewing equipment shipped fresh from our roastery.
                </p>
                <div class="d-flex flex-wrap gap-3">
                    <a href="<?= e(url('shop.php')) ?>" class="btn btn-caramel btn-lg px-4">
                        <i class="bi bi-bag-heart me-2"></i>Shop Collection
                    </a>
                    <a href="<?= e(url('shop.php?sort=bestselling')) ?>" class="btn btn-outline-light btn-lg px-4">
                        Best Sellers
                    </a>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="bg-white bg-opacity-10 rounded-4 p-4 border border-light border-opacity-10">
                    <div class="row g-3 text-center">
                        <div class="col-6">
                            <div class="p-3 rounded-3 bg-dark bg-opacity-25">
                                <i class="bi bi-fire fs-3 text-warning"></i>
                                <div class="fw-bold mt-1">Daily Roasts</div>
                                <div class="small opacity-75">Peak aroma</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded-3 bg-dark bg-opacity-25">
                                <i class="bi bi-truck fs-3 text-warning"></i>
                                <div class="fw-bold mt-1">Fast Dispatch</div>
                                <div class="small opacity-75">Tracked shipping</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded-3 bg-dark bg-opacity-25">
                                <i class="bi bi-shield-check fs-3 text-warning"></i>
                                <div class="fw-bold mt-1">Verified Pay</div>
                                <div class="small opacity-75">Stripe / Razorpay / COD</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded-3 bg-dark bg-opacity-25">
                                <i class="bi bi-award fs-3 text-warning"></i>
                                <div class="fw-bold mt-1">Direct Trade</div>
                                <div class="small opacity-75">85+ SCA lots</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Categories -->
    <section class="mb-5">
        <div class="d-flex justify-content-between align-items-end mb-4">
            <div>
                <span class="text-uppercase small fw-bold text-muted">Curated Aisles</span>
                <h2 class="h3 mb-0">Browse by Category</h2>
            </div>
            <a href="<?= e(url('shop.php')) ?>" class="btn btn-outline-coffee btn-sm">View Full Catalog</a>
        </div>
        <div class="row g-3">
            <?php foreach ($categories as $cat): ?>
                <div class="col-6 col-md-4 col-lg-2">
                    <a href="<?= e(url('shop.php?category=' . urlencode($cat['slug']))) ?>" class="category-tile text-center">
                        <img src="<?= e(img_url($cat['image'])) ?>" alt="<?= e($cat['name']) ?>" class="rounded-3 mb-2" style="width:64px;height:64px;object-fit:cover;">
                        <div class="fw-bold small"><?= e($cat['name']) ?></div>
                        <div class="text-muted" style="font-size:0.75rem;"><?= (int)$cat['product_count'] ?> items</div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Featured Products -->
    <section class="mb-5">
        <div class="d-flex justify-content-between align-items-end mb-4">
            <div>
                <span class="text-uppercase small fw-bold text-muted">Roaster's Selection</span>
                <h2 class="h3 mb-0">Featured Products</h2>
            </div>
            <a href="<?= e(url('shop.php?featured=1')) ?>" class="btn btn-outline-coffee btn-sm">Explore Featured</a>
        </div>
        <?php if ($featuredProducts): ?>
            <div class="row g-4">
                <?php foreach ($featuredProducts as $p): ?>
                    <?php include __DIR__ . '/includes/product_card.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="rr-card p-5 text-center text-muted">
                No featured products available yet. <a href="<?= e(url('shop.php')) ?>">Browse all products</a>.
            </div>
        <?php endif; ?>
    </section>

    <!-- Active Coupon Promo Banner -->
    <?php if ($activeCoupons): ?>
        <section class="mb-5">
            <div class="rr-card p-4 bg-white border-warning-subtle shadow-sm">
                <div class="row align-items-center g-3">
                    <div class="col-lg-8">
                        <span class="badge bg-warning text-dark mb-2">Limited-Time Roastery Offers</span>
                        <h3 class="h4 mb-1">Save on Your Next Brew Order</h3>
                        <p class="text-muted small mb-0">Apply these active promo codes directly in your shopping cart or at checkout:</p>
                    </div>
                    <div class="col-lg-4 d-flex flex-wrap gap-2 justify-content-lg-end">
                        <?php foreach ($activeCoupons as $c): ?>
                            <div class="border border-dashed rounded-3 px-3 py-2 bg-light">
                                <div class="fw-bold text-dark"><?= e($c['code']) ?></div>
                                <div class="text-muted" style="font-size:0.75rem;">
                                    <?= $c['discount_type'] === 'percentage' ? (int)$c['discount_value'] . '% OFF' : format_price($c['discount_value']) . ' OFF' ?>
                                    <?php if ((float)$c['min_order_amount'] > 0): ?>
                                        (min <?= e(format_price($c['min_order_amount'])) ?>)
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <!-- Best Sellers -->
    <?php if ($bestSellers): ?>
        <section class="mb-5">
            <div class="d-flex justify-content-between align-items-end mb-4">
                <div>
                    <span class="text-uppercase small fw-bold text-muted">Customer Favorites</span>
                    <h2 class="h3 mb-0">Best Sellers</h2>
                </div>
                <a href="<?= e(url('shop.php?sort=bestselling')) ?>" class="btn btn-outline-coffee btn-sm">See All Best Sellers</a>
            </div>
            <div class="row g-4">
                <?php foreach ($bestSellers as $p): ?>
                    <?php include __DIR__ . '/includes/product_card.php'; ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- Customer Reviews -->
    <?php if ($recentReviews): ?>
        <section class="mb-4">
            <div class="mb-4">
                <span class="text-uppercase small fw-bold text-muted">Verified Community</span>
                <h2 class="h3 mb-0">Recent Coffee Reviews</h2>
            </div>
            <div class="row g-4">
                <?php foreach ($recentReviews as $rev): ?>
                    <div class="col-md-4">
                        <div class="rr-card p-4 h-100">
                            <div class="star-rating mb-2">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="bi <?= $i <= (int)$rev['rating'] ? 'bi-star-fill' : 'bi-star' ?>"></i>
                                <?php endfor; ?>
                            </div>
                            <h4 class="h6 fw-bold"><?= e($rev['title'] ?: 'Great Coffee!') ?></h4>
                            <p class="small text-muted mb-3"><?= e(mb_strimwidth($rev['comment'], 0, 140, '...')) ?></p>
                            <div class="small fw-semibold"><?= e($rev['author_name']) ?></div>
                            <a href="<?= e(url('product.php?slug=' . urlencode($rev['product_slug']))) ?>" class="small text-decoration-none">
                                on <?= e($rev['product_name']) ?>
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

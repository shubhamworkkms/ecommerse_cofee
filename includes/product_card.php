<?php
/**
 * Reusable Product Card Component
 * Expects $p (product row with category_name, image_path, stock_qty) and $wishlistIds array.
 */

$hasDiscount = ($p['discount_price'] !== null && (float)$p['discount_price'] > 0 && (float)$p['discount_price'] < (float)$p['price']);
$displayPrice = $hasDiscount ? (float)$p['discount_price'] : (float)$p['price'];
$discountPct = $hasDiscount ? (int)round((1 - ($displayPrice / (float)$p['price'])) * 100) : 0;
$stockQty = (int)($p['stock_qty'] ?? 0);
$inWishlist = in_array((int)$p['id'], $wishlistIds ?? [], true);
$productUrl = url('product.php?slug=' . urlencode($p['slug']));
?>
<div class="col-6 col-md-4 col-lg-3">
    <div class="rr-card h-100 d-flex flex-column">
        <div class="product-img-wrap">
            <a href="<?= e($productUrl) ?>" class="d-block w-100 h-100">
                <img src="<?= e(img_url($p['image_path'] ?? null)) ?>" alt="<?= e($p['name']) ?>" loading="lazy">
            </a>
            <?php if ($hasDiscount): ?>
                <span class="badge bg-danger discount-badge-float">-<?= $discountPct ?>%</span>
            <?php elseif ($stockQty <= 0): ?>
                <span class="badge bg-secondary discount-badge-float">Out of Stock</span>
            <?php endif; ?>
            <button type="button"
                    class="wishlist-btn-float js-toggle-wishlist <?= $inWishlist ? 'active' : '' ?>"
                    data-product-id="<?= (int)$p['id'] ?>"
                    title="Toggle Wishlist" aria-label="Toggle Wishlist">
                <i class="bi <?= $inWishlist ? 'bi-heart-fill' : 'bi-heart' ?>"></i>
            </button>
        </div>
        <div class="p-2 p-sm-3 d-flex flex-column flex-grow-1">
            <div class="d-flex justify-content-between align-items-center gap-1 mb-1">
                <span class="text-muted small text-truncate"><?= e($p['category_name'] ?? 'Specialty') ?></span>
                <?php if ((int)$p['rating_count'] > 0): ?>
                    <span class="small star-rating fw-semibold text-nowrap">
                        <i class="bi bi-star-fill"></i> <?= number_format((float)$p['rating_avg'], 1) ?>
                    </span>
                <?php endif; ?>
            </div>
            <h3 class="h6 mb-1" style="font-family: 'Plus Jakarta Sans', sans-serif; font-weight: 700;">
                <a href="<?= e($productUrl) ?>" class="text-decoration-none text-dark stretched-link-title"><?= e($p['name']) ?></a>
            </h3>
            <p class="text-muted small mb-2 mb-sm-3 flex-grow-1 d-none d-sm-block" style="font-size: 0.82rem;">
                <?= e(mb_strimwidth((string)($p['short_description'] ?? ''), 0, 75, '...')) ?>
            </p>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-2">
                <div>
                    <span class="fw-bold fs-6 text-dark"><?= e(format_price($displayPrice)) ?></span>
                    <?php if ($hasDiscount): ?>
                        <span class="text-muted text-decoration-line-through small ms-1"><?= e(format_price($p['price'])) ?></span>
                    <?php endif; ?>
                </div>
                <span class="small <?= $stockQty > 0 ? 'text-success' : 'text-danger' ?>">
                    <?= $stockQty > 0 ? ($stockQty <= 5 ? "Only {$stockQty} left" : 'In Stock') : 'Sold Out' ?>
                </span>
            </div>
            <div class="d-grid gap-2">
                <?php if ($stockQty > 0): ?>
                    <button type="button"
                            class="btn btn-coffee btn-sm js-add-to-cart"
                            data-product-id="<?= (int)$p['id'] ?>">
                        <i class="bi bi-bag-plus me-1"></i>Add to Cart
                    </button>
                <?php else: ?>
                    <a href="<?= e($productUrl) ?>" class="btn btn-outline-secondary btn-sm">View Details</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

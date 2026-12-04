<?php
/**
 * Product Detail Page — Multi-Image Gallery, Specs, Stock, Cart, Buy Now, Reviews
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/cart_helper.php';

$slug = trim($_GET['slug'] ?? '');
$id = (int)($_GET['id'] ?? 0);

$pdo = db();
if ($slug !== '') {
    $stmt = $pdo->prepare(
        "SELECT p.*, c.name AS category_name, c.slug AS category_slug, COALESCE(i.quantity, 0) AS stock_qty
         FROM products p
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN inventory i ON i.product_id = p.id
         WHERE p.slug = ? AND p.is_active = 1 LIMIT 1"
    );
    $stmt->execute([$slug]);
} else {
    $stmt = $pdo->prepare(
        "SELECT p.*, c.name AS category_name, c.slug AS category_slug, COALESCE(i.quantity, 0) AS stock_qty
         FROM products p
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN inventory i ON i.product_id = p.id
         WHERE p.id = ? AND p.is_active = 1 LIMIT 1"
    );
    $stmt->execute([$id]);
}
$product = $stmt->fetch();

if (!$product) {
    set_flash('warning', 'Product not found or currently unavailable.');
    redirect('shop.php');
}

// Handle Review Submission
if (is_post() && ($_POST['action'] ?? '') === 'submit_review') {
    require_csrf();
    $user = require_login('login.php');
    $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
    $title = trim($_POST['title'] ?? '');
    $comment = trim($_POST['comment'] ?? '');

    if (strlen($comment) < 5) {
        set_flash('error', 'Please write a review comment of at least 5 characters.');
    } else {
        // Check if user purchased this product
        $vpStmt = $pdo->prepare(
            "SELECT o.id FROM orders o
             INNER JOIN order_items oi ON oi.order_id = o.id
             WHERE o.user_id = ? AND oi.product_id = ? AND o.status != 'Cancelled'
             ORDER BY o.id DESC LIMIT 1"
        );
        $vpStmt->execute([$user['id'], $product['id']]);
        $verifiedOrderId = $vpStmt->fetchColumn();

        $rIns = $pdo->prepare(
            'INSERT INTO reviews (product_id, user_id, order_id, rating, title, comment, is_verified_purchase, is_approved)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $rIns->execute([
            $product['id'],
            $user['id'],
            $verifiedOrderId ?: null,
            $rating,
            $title ?: null,
            $comment,
            $verifiedOrderId ? 1 : 0,
        ]);

        // Recalculate product rating stats
        $agg = $pdo->prepare('SELECT AVG(rating) AS avg_r, COUNT(*) AS cnt FROM reviews WHERE product_id = ? AND is_approved = 1');
        $agg->execute([$product['id']]);
        $stat = $agg->fetch();
        $pdo->prepare('UPDATE products SET rating_avg = ?, rating_count = ? WHERE id = ?')
            ->execute([round((float)$stat['avg_r'], 2), (int)$stat['cnt'], $product['id']]);

        set_flash('success', 'Thank you! Your review has been published.');
    }
    redirect('product.php?slug=' . urlencode($product['slug']) . '#reviews');
}

$imagesStmt = $pdo->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC, id ASC');
$imagesStmt->execute([$product['id']]);
$images = $imagesStmt->fetchAll();

$reviewsStmt = $pdo->prepare(
    'SELECT r.*, u.name AS author_name FROM reviews r
     INNER JOIN users u ON u.id = r.user_id
     WHERE r.product_id = ? AND r.is_approved = 1
     ORDER BY r.created_at DESC'
);
$reviewsStmt->execute([$product['id']]);
$reviews = $reviewsStmt->fetchAll();

$relatedStmt = $pdo->prepare(
    "SELECT p.*, c.name AS category_name, COALESCE(i.quantity, 0) AS stock_qty,
            (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS image_path
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     LEFT JOIN inventory i ON i.product_id = p.id
     WHERE p.is_active = 1 AND p.id != ? AND (p.category_id = ? OR ? IS NULL)
     ORDER BY p.sales_count DESC LIMIT 4"
);
$relatedStmt->execute([$product['id'], $product['category_id'], $product['category_id']]);
$related = $relatedStmt->fetchAll();

$pageTitle = $product['name'];
require_once __DIR__ . '/includes/header.php';

$hasDiscount = ($product['discount_price'] !== null && (float)$product['discount_price'] > 0 && (float)$product['discount_price'] < (float)$product['price']);
$displayPrice = $hasDiscount ? (float)$product['discount_price'] : (float)$product['price'];
$stockQty = (int)$product['stock_qty'];
$inWishlist = in_array((int)$product['id'], $wishlistIds, true);
$mainImg = $images[0]['image_path'] ?? null;
?>

<div class="container py-4">
    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb small">
            <li class="breadcrumb-item"><a href="<?= e(url('index.php')) ?>">Home</a></li>
            <li class="breadcrumb-item"><a href="<?= e(url('shop.php')) ?>">Shop</a></li>
            <?php if ($product['category_name']): ?>
                <li class="breadcrumb-item"><a href="<?= e(url('shop.php?category=' . urlencode($product['category_slug']))) ?>"><?= e($product['category_name']) ?></a></li>
            <?php endif; ?>
            <li class="breadcrumb-item active" aria-current="page"><?= e($product['name']) ?></li>
        </ol>
    </nav>

    <div class="rr-card p-3 p-md-4 mb-5">
        <div class="row g-4">
            <!-- Gallery -->
            <div class="col-lg-6">
                <div class="border rounded-4 overflow-hidden bg-light mb-3" style="aspect-ratio: 4/3;">
                    <img id="mainProductImg" src="<?= e(img_url($mainImg)) ?>" alt="<?= e($product['name']) ?>" class="w-100 h-100 object-fit-cover">
                </div>
                <?php if (count($images) > 1): ?>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($images as $idx => $img): ?>
                            <button type="button" class="thumb-btn <?= $idx === 0 ? 'active' : '' ?>" onclick="switchProductImage(this, '<?= e(img_url($img['image_path'])) ?>')">
                                <img src="<?= e(img_url($img['image_path'])) ?>" alt="<?= e($img['alt_text'] ?: $product['name']) ?>">
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Details -->
            <div class="col-lg-6 d-flex flex-column">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <span class="badge bg-warning-subtle text-dark"><?= e($product['category_name'] ?? 'Specialty Coffee') ?></span>
                    <span class="text-muted small">SKU: <code><?= e($product['sku']) ?></code></span>
                </div>

                <h1 class="h2 mb-2"><?= e($product['name']) ?></h1>

                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="star-rating">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <i class="bi <?= $i <= round((float)$product['rating_avg']) ? 'bi-star-fill' : 'bi-star' ?>"></i>
                        <?php endfor; ?>
                        <span class="text-dark fw-semibold ms-1"><?= number_format((float)$product['rating_avg'], 1) ?></span>
                    </div>
                    <a href="#reviews" class="small text-muted text-decoration-none">(<?= (int)$product['rating_count'] ?> reviews)</a>
                    <span class="badge <?= $stockQty > 0 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                        <?= $stockQty > 0 ? "In Stock ({$stockQty} available)" : 'Out of Stock' ?>
                    </span>
                </div>

                <div class="mb-3">
                    <span class="fs-2 fw-bold text-dark"><?= e(format_price($displayPrice)) ?></span>
                    <?php if ($hasDiscount): ?>
                        <span class="fs-5 text-muted text-decoration-line-through ms-2"><?= e(format_price($product['price'])) ?></span>
                        <span class="badge bg-danger ms-2">Save <?= e(format_price((float)$product['price'] - $displayPrice)) ?></span>
                    <?php endif; ?>
                </div>

                <p class="text-muted mb-4"><?= e($product['short_description']) ?></p>

                <!-- Specs Grid -->
                <div class="row g-2 mb-4">
                    <?php if (!empty($product['roast_level']) && $product['roast_level'] !== 'N/A'): ?>
                        <div class="col-4">
                            <div class="p-2 bg-light rounded border text-center">
                                <div class="text-muted" style="font-size:0.72rem;">ROAST</div>
                                <div class="fw-semibold small"><?= e($product['roast_level']) ?></div>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($product['origin'])): ?>
                        <div class="col-4">
                            <div class="p-2 bg-light rounded border text-center">
                                <div class="text-muted" style="font-size:0.72rem;">ORIGIN</div>
                                <div class="fw-semibold small"><?= e($product['origin']) ?></div>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($product['weight'])): ?>
                        <div class="col-4">
                            <div class="p-2 bg-light rounded border text-center">
                                <div class="text-muted" style="font-size:0.72rem;">SIZE / WEIGHT</div>
                                <div class="fw-semibold small"><?= e($product['weight']) ?></div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Quantity & Actions -->
                <?php if ($stockQty > 0): ?>
                    <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                        <div class="input-group" style="width: 140px;">
                            <button class="btn btn-outline-secondary" type="button" onclick="stepProductQty(-1)">-</button>
                            <input type="number" id="productQtyInput" class="form-control text-center fw-semibold" value="1" min="1" max="<?= $stockQty ?>">
                            <button class="btn btn-outline-secondary" type="button" onclick="stepProductQty(1, <?= $stockQty ?>)">+</button>
                        </div>
                        <button type="button"
                                class="btn btn-coffee btn-lg flex-grow-1 js-add-to-cart"
                                data-product-id="<?= (int)$product['id'] ?>"
                                data-qty-selector="#productQtyInput">
                            <i class="bi bi-bag-plus me-2"></i>Add to Cart
                        </button>
                        <button type="button"
                                class="btn btn-caramel btn-lg js-add-to-cart"
                                data-product-id="<?= (int)$product['id'] ?>"
                                data-qty-selector="#productQtyInput"
                                data-buy-now="1">
                            Buy Now
                        </button>
                    </div>
                <?php else: ?>
                    <div class="alert alert-secondary mb-3">
                        <i class="bi bi-exclamation-circle me-2"></i>This item is currently sold out. Add it to your wishlist to check back soon.
                    </div>
                <?php endif; ?>

                <div>
                    <button type="button"
                            class="btn btn-outline-secondary btn-sm js-toggle-wishlist <?= $inWishlist ? 'active' : '' ?>"
                            data-product-id="<?= (int)$product['id'] ?>">
                        <i class="bi <?= $inWishlist ? 'bi-heart-fill text-danger' : 'bi-heart' ?> me-1"></i>
                        <?= $inWishlist ? 'Saved in Wishlist' : 'Add to Wishlist' ?>
                    </button>
                </div>

                <hr class="my-4">
                <div>
                    <h2 class="h5">Tasting Notes &amp; Details</h2>
                    <div class="text-muted small lh-lg"><?= nl2br(e($product['description'] ?: $product['short_description'])) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Reviews Section -->
    <section id="reviews" class="mb-5">
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="rr-card p-4">
                    <h2 class="h4 mb-2">Write a Review</h2>
                    <p class="text-muted small mb-3">Share your tasting notes or brewing experience with fellow coffee lovers.</p>
                    <?php if (is_logged_in()): ?>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="submit_review">
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Rating</label>
                                <select name="rating" class="form-select">
                                    <option value="5">5 Stars — Exceptional</option>
                                    <option value="4">4 Stars — Very Good</option>
                                    <option value="3">3 Stars — Good</option>
                                    <option value="2">2 Stars — Fair</option>
                                    <option value="1">1 Star — Poor</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Headline</label>
                                <input type="text" name="title" class="form-control" placeholder="e.g. Incredible crema and aroma">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Your Review</label>
                                <textarea name="comment" class="form-control" rows="3" required minlength="5" placeholder="Tell us what you loved..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-coffee w-100">Submit Review</button>
                        </form>
                    <?php else: ?>
                        <a href="<?= e(url('login.php')) ?>" class="btn btn-outline-coffee w-100">Sign in to Write a Review</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="rr-card p-4">
                    <h2 class="h4 mb-3">Customer Reviews (<?= count($reviews) ?>)</h2>
                    <?php if ($reviews): ?>
                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($reviews as $rev): ?>
                                <div class="border-bottom pb-3">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <div>
                                            <span class="star-rating me-2">
                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                    <i class="bi <?= $i <= (int)$rev['rating'] ? 'bi-star-fill' : 'bi-star' ?>"></i>
                                                <?php endfor; ?>
                                            </span>
                                            <strong class="small"><?= e($rev['title'] ?: 'Verified Review') ?></strong>
                                        </div>
                                        <span class="text-muted" style="font-size:0.75rem;"><?= date('M j, Y', strtotime($rev['created_at'])) ?></span>
                                    </div>
                                    <div class="small text-muted mb-1">
                                        by <?= e($rev['author_name']) ?>
                                        <?php if ((int)$rev['is_verified_purchase'] === 1): ?>
                                            <span class="badge bg-success-subtle text-success ms-1">Verified Purchase</span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="small mb-2"><?= nl2br(e($rev['comment'])) ?></p>
                                    <?php if (!empty($rev['admin_reply'])): ?>
                                        <div class="bg-light p-2 rounded small border-start border-3 border-warning">
                                            <strong>Store Reply:</strong> <?= e($rev['admin_reply']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted small mb-0">No reviews yet. Be the first to review this product!</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- Related Products -->
    <?php if ($related): ?>
        <section>
            <h2 class="h4 mb-3">You Might Also Enjoy</h2>
            <div class="row g-3">
                <?php foreach ($related as $p): ?>
                    <?php include __DIR__ . '/includes/product_card.php'; ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</div>

<script>
function switchProductImage(btn, src) {
    document.getElementById('mainProductImg').src = src;
    document.querySelectorAll('.thumb-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
}
function stepProductQty(delta, maxQty = 999) {
    const input = document.getElementById('productQtyInput');
    let val = parseInt(input.value || '1', 10) + delta;
    val = Math.max(1, Math.min(maxQty, val));
    input.value = val;
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

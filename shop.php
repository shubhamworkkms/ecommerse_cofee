<?php
/**
 * Product Catalog — Search, Filter, Sort & Pagination
 */

declare(strict_types=1);

$pageTitle = 'Shop Coffee & Equipment';
require_once __DIR__ . '/includes/header.php';

$pdo = db();

$q = trim($_GET['q'] ?? '');
$categorySlug = trim($_GET['category'] ?? '');
$roast = trim($_GET['roast'] ?? '');
$minPrice = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? (float)$_GET['min_price'] : null;
$maxPrice = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? (float)$_GET['max_price'] : null;
$inStockOnly = isset($_GET['in_stock']) && $_GET['in_stock'] === '1';
$featuredOnly = isset($_GET['featured']) && $_GET['featured'] === '1';
$sort = $_GET['sort'] ?? 'newest';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;

$where = ['p.is_active = 1'];
$params = [];

if ($q !== '') {
    $where[] = '(p.name LIKE ? OR p.short_description LIKE ? OR p.description LIKE ? OR p.sku LIKE ? OR p.origin LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($categorySlug !== '') {
    $where[] = 'c.slug = ?';
    $params[] = $categorySlug;
}
if ($roast !== '') {
    $where[] = 'p.roast_level = ?';
    $params[] = $roast;
}
if ($minPrice !== null) {
    $where[] = 'COALESCE(NULLIF(p.discount_price, 0), p.price) >= ?';
    $params[] = $minPrice;
}
if ($maxPrice !== null) {
    $where[] = 'COALESCE(NULLIF(p.discount_price, 0), p.price) <= ?';
    $params[] = $maxPrice;
}
if ($inStockOnly) {
    $where[] = 'COALESCE(i.quantity, 0) > 0';
}
if ($featuredOnly) {
    $where[] = 'p.is_featured = 1';
}

$whereSql = implode(' AND ', $where);

$orderBy = match ($sort) {
    'price_asc'   => 'COALESCE(NULLIF(p.discount_price, 0), p.price) ASC',
    'price_desc'  => 'COALESCE(NULLIF(p.discount_price, 0), p.price) DESC',
    'bestselling' => 'p.sales_count DESC, p.id DESC',
    'rating'      => 'p.rating_avg DESC, p.rating_count DESC',
    default       => 'p.is_featured DESC, p.created_at DESC',
};

$countStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     LEFT JOIN inventory i ON i.product_id = p.id
     WHERE {$whereSql}"
);
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$paging = paginate($totalRows, $perPage, $page);

$listSql = "SELECT p.*, c.name AS category_name, COALESCE(i.quantity, 0) AS stock_qty,
                   (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS image_path
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id
            LEFT JOIN inventory i ON i.product_id = p.id
            WHERE {$whereSql}
            ORDER BY {$orderBy}
            LIMIT {$paging['per_page']} OFFSET {$paging['offset']}";
$listStmt = $pdo->prepare($listSql);
$listStmt->execute($params);
$products = $listStmt->fetchAll();

$categories = $pdo->query('SELECT id, name, slug FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC')->fetchAll();
$roastLevels = $pdo->query("SELECT DISTINCT roast_level FROM products WHERE is_active = 1 AND roast_level IS NOT NULL AND roast_level != '' AND roast_level != 'N/A' ORDER BY roast_level ASC")->fetchAll(PDO::FETCH_COLUMN);
?>

<div class="container py-4">
    <div class="row g-4">
        <!-- Sidebar Filters (Collapsible on Mobile & Tablet) -->
        <div class="col-lg-3">
            <div class="d-flex d-lg-none justify-content-between align-items-center mb-2">
                <button class="btn btn-outline-coffee btn-sm w-100 d-flex justify-content-between align-items-center"
                        type="button" data-bs-toggle="collapse" data-bs-target="#shopFilterCollapse" aria-expanded="false">
                    <span><i class="bi bi-sliders me-2"></i>Filter Products</span>
                    <i class="bi bi-chevron-down"></i>
                </button>
            </div>
            <div class="collapse d-lg-block" id="shopFilterCollapse">
            <div class="rr-card p-3 p-md-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h5 mb-0">Filter Products</h2>
                    <a href="<?= e(url('shop.php')) ?>" class="small text-decoration-none">Reset</a>
                </div>
                <form method="get" action="<?= e(url('shop.php')) ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Search</label>
                        <input type="text" name="q" class="form-control form-control-sm" value="<?= e($q) ?>" placeholder="Name, origin, SKU...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Category</label>
                        <select name="category" class="form-select form-select-sm">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= e($cat['slug']) ?>" <?= $categorySlug === $cat['slug'] ? 'selected' : '' ?>>
                                    <?= e($cat['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($roastLevels): ?>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Roast Level</label>
                            <select name="roast" class="form-select form-select-sm">
                                <option value="">Any Roast</option>
                                <?php foreach ($roastLevels as $rl): ?>
                                    <option value="<?= e($rl) ?>" <?= $roast === $rl ? 'selected' : '' ?>><?= e($rl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Price Range</label>
                        <div class="row g-2">
                            <div class="col-6">
                                <input type="number" step="0.01" min="0" name="min_price" class="form-control form-control-sm" placeholder="Min" value="<?= $minPrice !== null ? e((string)$minPrice) : '' ?>">
                            </div>
                            <div class="col-6">
                                <input type="number" step="0.01" min="0" name="max_price" class="form-control form-control-sm" placeholder="Max" value="<?= $maxPrice !== null ? e((string)$maxPrice) : '' ?>">
                            </div>
                        </div>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="in_stock" value="1" id="fInStock" <?= $inStockOnly ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="fInStock">In Stock Only</label>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="featured" value="1" id="fFeatured" <?= $featuredOnly ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="fFeatured">Featured Only</label>
                    </div>
                    <input type="hidden" name="sort" value="<?= e($sort) ?>">
                    <button type="submit" class="btn btn-coffee btn-sm w-100">Apply Filters</button>
                </form>
            </div>
            </div>
        </div>

        <!-- Product Grid -->
        <div class="col-lg-9">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h1 class="h3 mb-0"><?= $categorySlug ? e(ucwords(str_replace('-', ' ', $categorySlug))) : 'All Products' ?></h1>
                    <span class="text-muted small">Showing <?= count($products) ?> of <?= $totalRows ?> products</span>
                </div>
                <form method="get" class="d-flex align-items-center gap-2">
                    <?php foreach (['q', 'category', 'roast', 'min_price', 'max_price', 'in_stock', 'featured'] as $keep): ?>
                        <?php if (isset($_GET[$keep]) && $_GET[$keep] !== ''): ?>
                            <input type="hidden" name="<?= e($keep) ?>" value="<?= e((string)$_GET[$keep]) ?>">
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <label class="small text-muted text-nowrap">Sort by:</label>
                    <select name="sort" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Featured &amp; Newest</option>
                        <option value="bestselling" <?= $sort === 'bestselling' ? 'selected' : '' ?>>Best Selling</option>
                        <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
                        <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
                        <option value="rating" <?= $sort === 'rating' ? 'selected' : '' ?>>Top Rated</option>
                    </select>
                </form>
            </div>

            <?php if ($products): ?>
                <div class="row g-3">
                    <?php foreach ($products as $p): ?>
                        <?php include __DIR__ . '/includes/product_card.php'; ?>
                    <?php endforeach; ?>
                </div>

                <?php if ($paging['total_pages'] > 1): ?>
                    <nav class="mt-4" aria-label="Catalog pagination">
                        <ul class="pagination justify-content-center">
                            <?php for ($i = 1; $i <= $paging['total_pages']; $i++): ?>
                                <?php
                                $qs = $_GET;
                                $qs['page'] = $i;
                                ?>
                                <li class="page-item <?= $i === $paging['current_page'] ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= e(url('shop.php?' . http_build_query($qs))) ?>"><?= $i ?></a>
                                </li>
                            <?php endfor; ?>
                        </ul>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <div class="rr-card p-5 text-center">
                    <i class="bi bi-cup fs-1 text-muted"></i>
                    <h3 class="h5 mt-3">No matching products found</h3>
                    <p class="text-muted small">Try clearing your filters or searching a different keyword.</p>
                    <a href="<?= e(url('shop.php')) ?>" class="btn btn-coffee btn-sm">View All Products</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

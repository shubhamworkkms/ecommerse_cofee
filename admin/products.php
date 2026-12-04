<?php
/**
 * Admin Products List — Search, Filter, Quick Toggle & Delete
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$adminUser = require_admin();
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'delete' && $id > 0) {
        $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);
        set_flash('success', 'Product deleted permanently.');
        redirect('admin/products.php');
    }

    if ($action === 'toggle_active' && $id > 0) {
        $pdo->prepare('UPDATE products SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
        set_flash('success', 'Product visibility updated.');
        redirect('admin/products.php');
    }
}

$q = trim($_GET['q'] ?? '');
$catId = (int)($_GET['category_id'] ?? 0);
$stockFilter = $_GET['stock'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;

$where = ['1=1'];
$params = [];

if ($q !== '') {
    $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.origin LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($catId > 0) {
    $where[] = 'p.category_id = ?';
    $params[] = $catId;
}
if ($stockFilter === 'low') {
    $where[] = 'COALESCE(i.quantity, 0) <= COALESCE(i.low_stock_threshold, 10) AND COALESCE(i.quantity, 0) > 0';
} elseif ($stockFilter === 'out') {
    $where[] = 'COALESCE(i.quantity, 0) <= 0';
}

$whereSql = implode(' AND ', $where);

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM products p LEFT JOIN inventory i ON i.product_id = p.id WHERE {$whereSql}");
$cntStmt->execute($params);
$paging = paginate((int)$cntStmt->fetchColumn(), $perPage, $page);

$sql = "SELECT p.*, c.name AS category_name, COALESCE(i.quantity, 0) AS stock_qty, COALESCE(i.low_stock_threshold, 10) AS low_thresh,
               (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS image_path
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN inventory i ON i.product_id = p.id
        WHERE {$whereSql}
        ORDER BY p.id DESC
        LIMIT {$paging['per_page']} OFFSET {$paging['offset']}";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();

$adminTitle = 'Manage Products';
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="admin-card p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <form method="get" class="d-flex flex-wrap gap-2 flex-grow-1">
            <input type="text" name="q" class="form-control form-control-sm" style="flex: 1 1 180px; min-width: 140px;" value="<?= e($q) ?>" placeholder="Search name, SKU...">
            <select name="category_id" class="form-select form-select-sm" style="flex: 0 1 170px; min-width: 140px;">
                <option value="">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int)$cat['id'] ?>" <?= $catId === (int)$cat['id'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="stock" class="form-select form-select-sm" style="flex: 0 1 140px; min-width: 120px;">
                <option value="">All Stock</option>
                <option value="low" <?= $stockFilter === 'low' ? 'selected' : '' ?>>Low Stock</option>
                <option value="out" <?= $stockFilter === 'out' ? 'selected' : '' ?>>Out of Stock</option>
            </select>
            <button type="submit" class="btn btn-outline-secondary btn-sm">Filter</button>
            <a href="<?= e(url('admin/products.php')) ?>" class="btn btn-light btn-sm border">Reset</a>
        </form>
        <a href="<?= e(url('admin/product-form.php')) ?>" class="btn btn-coffee btn-sm">
            <i class="bi bi-plus-lg me-1"></i>Add New Product
        </a>
    </div>

    <div class="table-responsive">
        <table class="table align-middle table-hover">
            <thead class="table-light">
                <tr>
                    <th>Product</th>
                    <th>SKU</th>
                    <th>Category</th>
                    <th class="text-end">Price</th>
                    <th class="text-center">Stock</th>
                    <th class="text-center">Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($products as $p): ?>
                    <?php $qty = (int)$p['stock_qty']; ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <img src="<?= e(img_url($p['image_path'])) ?>" alt="" class="rounded" style="width:44px;height:44px;object-fit:cover;">
                                <div>
                                    <a href="<?= e(url('admin/product-form.php?id=' . (int)$p['id'])) ?>" class="fw-semibold text-dark text-decoration-none small"><?= e($p['name']) ?></a>
                                    <?php if ((int)$p['is_featured'] === 1): ?>
                                        <span class="badge bg-warning text-dark ms-1">Featured</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td><code class="small"><?= e($p['sku']) ?></code></td>
                        <td class="small"><?= e($p['category_name'] ?? 'Uncategorized') ?></td>
                        <td class="text-end small">
                            <div class="fw-bold"><?= e(format_price($p['discount_price'] ?: $p['price'])) ?></div>
                            <?php if ($p['discount_price']): ?>
                                <div class="text-muted text-decoration-line-through"><?= e(format_price($p['price'])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <span class="badge <?= $qty <= 0 ? 'bg-danger' : ($qty <= (int)$p['low_thresh'] ? 'bg-warning text-dark' : 'bg-success-subtle text-success') ?>">
                                <?= $qty ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <form method="post" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_active">
                                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                <button type="submit" class="btn btn-sm <?= (int)$p['is_active'] === 1 ? 'btn-success-subtle text-success' : 'btn-secondary' ?> border py-0 px-2" style="font-size:0.75rem;">
                                    <?= (int)$p['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                                </button>
                            </form>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="<?= e(url('product.php?slug=' . urlencode($p['slug']))) ?>" target="_blank" class="btn btn-outline-secondary btn-sm" title="View on Store"><i class="bi bi-eye"></i></a>
                            <a href="<?= e(url('admin/product-form.php?id=' . (int)$p['id'])) ?>" class="btn btn-outline-primary btn-sm" title="Edit"><i class="bi bi-pencil"></i></a>
                            <form method="post" class="d-inline" onsubmit="return confirm('Delete this product permanently?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm" title="Delete"><i class="bi bi-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$products): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No products found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($paging['total_pages'] > 1): ?>
        <nav class="mt-3">
            <ul class="pagination pagination-sm justify-content-center mb-0">
                <?php for ($i = 1; $i <= $paging['total_pages']; $i++): ?>
                    <?php $qs = $_GET; $qs['page'] = $i; ?>
                    <li class="page-item <?= $i === $paging['current_page'] ? 'active' : '' ?>">
                        <a class="page-link" href="<?= e(url('admin/products.php?' . http_build_query($qs))) ?>"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
            </ul>
        </nav>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>

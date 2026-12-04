<?php
/**
 * Admin Add / Edit Product Form — Multi-Image Upload, Pricing, SKU & Stock
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$adminUser = require_admin();
$pdo = db();

$id = (int)($_GET['id'] ?? ($_POST['id'] ?? 0));
$product = null;
$images = [];
$inventoryRow = ['quantity' => 0, 'low_stock_threshold' => 10];

if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $product = $stmt->fetch();
    if (!$product) {
        set_flash('error', 'Product not found.');
        redirect('admin/products.php');
    }
    $imgStmt = $pdo->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC, id ASC');
    $imgStmt->execute([$id]);
    $images = $imgStmt->fetchAll();

    $invStmt = $pdo->prepare('SELECT * FROM inventory WHERE product_id = ? LIMIT 1');
    $invStmt->execute([$id]);
    $inventoryRow = $invStmt->fetch() ?: $inventoryRow;
}

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? 'save';

    if ($action === 'delete_image' && $id > 0) {
        $imgId = (int)($_POST['image_id'] ?? 0);
        $pdo->prepare('DELETE FROM product_images WHERE id = ? AND product_id = ?')->execute([$imgId, $id]);
        set_flash('success', 'Product image removed.');
        redirect('admin/product-form.php?id=' . $id);
    }

    if ($action === 'set_primary_image' && $id > 0) {
        $imgId = (int)($_POST['image_id'] ?? 0);
        $pdo->prepare('UPDATE product_images SET is_primary = 0 WHERE product_id = ?')->execute([$id]);
        $pdo->prepare('UPDATE product_images SET is_primary = 1 WHERE id = ? AND product_id = ?')->execute([$imgId, $id]);
        set_flash('success', 'Primary image updated.');
        redirect('admin/product-form.php?id=' . $id);
    }

    // Save Product
    $name = trim($_POST['name'] ?? '');
    $sku = strtoupper(trim($_POST['sku'] ?? ''));
    $categoryId = (int)($_POST['category_id'] ?? 0) ?: null;
    $price = (float)($_POST['price'] ?? 0);
    $discountPrice = $_POST['discount_price'] !== '' ? (float)$_POST['discount_price'] : null;
    $stockQty = max(0, (int)($_POST['stock_quantity'] ?? 0));
    $lowThresh = max(1, (int)($_POST['low_stock_threshold'] ?? 10));
    $roast = trim($_POST['roast_level'] ?? '');
    $origin = trim($_POST['origin'] ?? '');
    $weight = trim($_POST['weight'] ?? '');
    $shortDesc = trim($_POST['short_description'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $isFeatured = isset($_POST['is_featured']) ? 1 : 0;

    if (strlen($name) < 2 || $sku === '' || $price <= 0) {
        set_flash('error', 'Please enter valid Product Name, SKU, and Price (> 0).');
        redirect($id > 0 ? 'admin/product-form.php?id=' . $id : 'admin/product-form.php');
    }
    if ($discountPrice !== null && $discountPrice >= $price) {
        set_flash('error', 'Discount price must be less than the regular price.');
        redirect($id > 0 ? 'admin/product-form.php?id=' . $id : 'admin/product-form.php');
    }

    $pdo->beginTransaction();
    try {
        $slug = ensure_unique_slug('products', slugify($name), $id ?: null);

        if ($id > 0) {
            $pdo->prepare(
                'UPDATE products SET category_id=?, name=?, slug=?, sku=?, short_description=?, description=?, roast_level=?, origin=?, weight=?, price=?, discount_price=?, is_featured=?, is_active=? WHERE id=?'
            )->execute([$categoryId, $name, $slug, $sku, $shortDesc, $desc, $roast ?: null, $origin ?: null, $weight ?: null, $price, $discountPrice, $isFeatured, $isActive, $id]);

            $prevQty = (int)$inventoryRow['quantity'];
            $delta = $stockQty - $prevQty;
            $pdo->prepare('UPDATE inventory SET low_stock_threshold = ? WHERE product_id = ?')->execute([$lowThresh, $id]);
            if ($delta !== 0) {
                adjust_product_stock($id, $delta, 'manual_adjustment', 'Updated via product edit form', (int)$adminUser['id']);
            }
            $productId = $id;
        } else {
            $pdo->prepare(
                'INSERT INTO products (category_id, name, slug, sku, short_description, description, roast_level, origin, weight, price, discount_price, is_featured, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$categoryId, $name, $slug, $sku, $shortDesc, $desc, $roast ?: null, $origin ?: null, $weight ?: null, $price, $discountPrice, $isFeatured, $isActive]);
            $productId = (int)$pdo->lastInsertId();

            $pdo->prepare('INSERT INTO inventory (product_id, quantity, low_stock_threshold) VALUES (?, ?, ?)')->execute([$productId, $stockQty, $lowThresh]);
            if ($stockQty > 0) {
                $pdo->prepare(
                    "INSERT INTO inventory_transactions (product_id, user_id, change_amount, quantity_before, quantity_after, transaction_type, reason)
                     VALUES (?, ?, ?, 0, ?, 'initial', 'Initial product creation')"
                )->execute([$productId, $adminUser['id'], $stockQty, $stockQty]);
            }
        }

        // Handle Multiple Image Uploads
        if (!empty($_FILES['images']['name'][0])) {
            $hasPrimary = (int)$pdo->query("SELECT COUNT(*) FROM product_images WHERE product_id = {$productId} AND is_primary = 1")->fetchColumn() > 0;
            $files = $_FILES['images'];
            $count = count($files['name']);
            $imgIns = $pdo->prepare('INSERT INTO product_images (product_id, image_path, alt_text, is_primary, sort_order) VALUES (?, ?, ?, ?, ?)');

            for ($i = 0; $i < $count; $i++) {
                if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                    $singleFile = [
                        'name' => $files['name'][$i],
                        'type' => $files['type'][$i],
                        'tmp_name' => $files['tmp_name'][$i],
                        'error' => $files['error'][$i],
                        'size' => $files['size'][$i],
                    ];
                    $path = upload_image($singleFile, 'products');
                    if ($path) {
                        $isPrim = (!$hasPrimary && $i === 0) ? 1 : 0;
                        if ($isPrim) $hasPrimary = true;
                        $imgIns->execute([$productId, $path, $name, $isPrim, $i]);
                    }
                }
            }
        }

        $pdo->commit();
        set_flash('success', $id > 0 ? 'Product updated successfully.' : 'Product created successfully.');
        redirect('admin/products.php');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', 'Failed to save product: ' . $e->getMessage());
        redirect($id > 0 ? 'admin/product-form.php?id=' . $id : 'admin/product-form.php');
    }
}

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
$adminTitle = $id > 0 ? 'Edit Product' : 'Add New Product';
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="mb-3">
    <a href="<?= e(url('admin/products.php')) ?>" class="btn btn-outline-secondary btn-sm">&larr; Back to Products</a>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="admin-card p-4">
            <form method="post" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= $id ?>">

                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">Product Name *</label>
                        <input type="text" name="name" class="form-control" value="<?= e($product['name'] ?? '') ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">SKU *</label>
                        <input type="text" name="sku" class="form-control text-uppercase" value="<?= e($product['sku'] ?? '') ?>" required placeholder="e.g. RR-SO-105">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Category</label>
                        <select name="category_id" class="form-select">
                            <option value="">Uncategorized</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>" <?= (int)($product['category_id'] ?? 0) === (int)$cat['id'] ? 'selected' : '' ?>>
                                    <?= e($cat['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Regular Price *</label>
                        <input type="number" step="0.01" min="0.01" name="price" class="form-control" value="<?= e((string)($product['price'] ?? '')) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Discount Price (optional)</label>
                        <input type="number" step="0.01" min="0.01" name="discount_price" class="form-control" value="<?= e((string)($product['discount_price'] ?? '')) ?>">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Stock Quantity *</label>
                        <input type="number" min="0" name="stock_quantity" class="form-control" value="<?= (int)($inventoryRow['quantity'] ?? 0) ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Low Stock Alert At</label>
                        <input type="number" min="1" name="low_stock_threshold" class="form-control" value="<?= (int)($inventoryRow['low_stock_threshold'] ?? 10) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Roast Level</label>
                        <input type="text" name="roast_level" class="form-control" value="<?= e($product['roast_level'] ?? '') ?>" placeholder="Medium">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Origin</label>
                        <input type="text" name="origin" class="form-control" value="<?= e($product['origin'] ?? '') ?>" placeholder="Colombia">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Weight / Size</label>
                        <input type="text" name="weight" class="form-control" value="<?= e($product['weight'] ?? '') ?>" placeholder="340g">
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-semibold">Short Description</label>
                        <input type="text" name="short_description" class="form-control" maxlength="500" value="<?= e($product['short_description'] ?? '') ?>">
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-semibold">Full Description</label>
                        <textarea name="description" class="form-control" rows="5"><?= e($product['description'] ?? '') ?></textarea>
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-semibold">Upload Product Images (multiple allowed)</label>
                        <input type="file" name="images[]" class="form-control" accept="image/*" multiple>
                        <div class="form-text">Allowed: JPG, PNG, WebP, GIF (max 5 MB each).</div>
                    </div>

                    <div class="col-12 d-flex gap-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_active" id="pActive" <?= ($product['is_active'] ?? 1) ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="pActive">Available for Purchase</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_featured" id="pFeatured" <?= ($product['is_featured'] ?? 0) ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="pFeatured">Featured Product</label>
                        </div>
                    </div>

                    <div class="col-12">
                        <button type="submit" class="btn btn-coffee px-4"><?= $id > 0 ? 'Update Product' : 'Create Product' ?></button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3">Existing Product Images (<?= count($images) ?>)</h2>
            <?php if ($images): ?>
                <div class="row g-2">
                    <?php foreach ($images as $img): ?>
                        <div class="col-6">
                            <div class="border rounded p-2 text-center bg-light">
                                <img src="<?= e(img_url($img['image_path'])) ?>" alt="" class="img-fluid rounded mb-2" style="height:100px;object-fit:cover;">
                                <div class="d-flex justify-content-center gap-1">
                                    <?php if ((int)$img['is_primary'] === 1): ?>
                                        <span class="badge bg-success">Primary</span>
                                    <?php else: ?>
                                        <form method="post" class="d-inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="set_primary_image">
                                            <input type="hidden" name="id" value="<?= $id ?>">
                                            <input type="hidden" name="image_id" value="<?= (int)$img['id'] ?>">
                                            <button type="submit" class="btn btn-outline-secondary btn-sm py-0 px-1" style="font-size:0.72rem;">Make Primary</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Delete image?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_image">
                                        <input type="hidden" name="id" value="<?= $id ?>">
                                        <input type="hidden" name="image_id" value="<?= (int)$img['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-1" style="font-size:0.72rem;"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-0">No images uploaded yet. Upload one or more images using the form.</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>


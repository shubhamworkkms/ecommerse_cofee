<?php
/**
 * Admin Category Management (CRUD)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/order_helper.php';
$adminUser = require_admin();
$pdo = db();

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $sortOrder = (int)($_POST['sort_order'] ?? 0);
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if (strlen($name) < 2) {
            set_flash('error', 'Category name must be at least 2 characters.');
            redirect('admin/categories.php');
        }

        try {
            $imagePath = null;
            if (!empty($_FILES['image']['name'])) {
                $imagePath = upload_image($_FILES['image'], 'categories');
            }
            $slug = ensure_unique_slug('categories', slugify($name), $id ?: null);

            if ($id > 0) {
                $sql = 'UPDATE categories SET name = ?, slug = ?, description = ?, sort_order = ?, is_active = ?';
                $params = [$name, $slug, $description ?: null, $sortOrder, $isActive];
                if ($imagePath !== null) {
                    $sql .= ', image = ?';
                    $params[] = $imagePath;
                }
                $sql .= ' WHERE id = ?';
                $params[] = $id;
                $pdo->prepare($sql)->execute($params);
                set_flash('success', 'Category updated successfully.');
            } else {
                $pdo->prepare(
                    'INSERT INTO categories (name, slug, description, image, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([$name, $slug, $description ?: null, $imagePath, $sortOrder, $isActive]);
                set_flash('success', 'Category created successfully.');
            }
        } catch (Throwable $e) {
            set_flash('error', 'Category error: ' . $e->getMessage());
        }
        redirect('admin/categories.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
        set_flash('success', 'Category deleted. Associated products were preserved without category.');
        redirect('admin/categories.php');
    }
}

$categories = $pdo->query(
    'SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
     FROM categories c ORDER BY c.sort_order ASC, c.name ASC'
)->fetchAll();

$editCat = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM categories WHERE id = ?');
    $stmt->execute([(int)$_GET['edit']]);
    $editCat = $stmt->fetch();
}

$adminTitle = 'Manage Categories';
require_once __DIR__ . '/includes/layout_top.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3"><?= $editCat ? 'Edit Category' : 'Add New Category' ?></h2>
            <form method="post" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int)($editCat['id'] ?? 0) ?>">

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Category Name *</label>
                    <input type="text" name="name" class="form-control form-control-sm" value="<?= e($editCat['name'] ?? '') ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Description</label>
                    <textarea name="description" class="form-control form-control-sm" rows="3"><?= e($editCat['description'] ?? '') ?></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Category Image</label>
                    <input type="file" name="image" class="form-control form-control-sm" accept="image/*">
                    <?php if (!empty($editCat['image'])): ?>
                        <img src="<?= e(img_url($editCat['image'])) ?>" alt="" class="mt-2 rounded" style="height:48px;">
                    <?php endif; ?>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Sort Order</label>
                    <input type="number" name="sort_order" class="form-control form-control-sm" value="<?= (int)($editCat['sort_order'] ?? 0) ?>">
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" name="is_active" id="catActive" <?= ($editCat['is_active'] ?? 1) ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="catActive">Active on Storefront</label>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-coffee btn-sm flex-grow-1"><?= $editCat ? 'Update Category' : 'Create Category' ?></button>
                    <?php if ($editCat): ?>
                        <a href="<?= e(url('admin/categories.php')) ?>" class="btn btn-light btn-sm border">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="admin-card p-4">
            <h2 class="h6 fw-bold mb-3">All Categories (<?= count($categories) ?>)</h2>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Category</th>
                            <th>Slug</th>
                            <th class="text-center">Products</th>
                            <th class="text-center">Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="<?= e(img_url($cat['image'])) ?>" alt="" class="rounded" style="width:36px;height:36px;object-fit:cover;">
                                        <span class="fw-semibold small"><?= e($cat['name']) ?></span>
                                    </div>
                                </td>
                                <td class="small text-muted"><code><?= e($cat['slug']) ?></code></td>
                                <td class="text-center"><span class="badge bg-light text-dark border"><?= (int)$cat['product_count'] ?></span></td>
                                <td class="text-center">
                                    <span class="badge <?= (int)$cat['is_active'] === 1 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?>">
                                        <?= (int)$cat['is_active'] === 1 ? 'Active' : 'Hidden' ?>
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="<?= e(url('admin/categories.php?edit=' . (int)$cat['id'])) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-pencil"></i></a>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Delete this category?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$cat['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$categories): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No categories found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/layout_bottom.php'; ?>


<?php
/**
 * Admin Dashboard Shared Layout Top
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/order_helper.php';

$adminUser = require_admin();
$siteName = get_setting('site_name', 'Roast & Reserve');
$adminTitle = $adminTitle ?? 'Dashboard';
$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');

$flashes = get_flashes();

// Pending badges for sidebar
$pendingOrdersBadge = 0;
$pendingReturnsBadge = 0;
$lowStockBadge = 0;
$newMessagesBadge = 0;
try {
    $pendingOrdersBadge = (int)db()->query("SELECT COUNT(*) FROM orders WHERE status = 'Pending'")->fetchColumn();
    $pendingReturnsBadge = (int)db()->query("SELECT COUNT(*) FROM returns WHERE status = 'Requested'")->fetchColumn();
    $lowStockBadge = (int)db()->query("SELECT COUNT(*) FROM inventory i INNER JOIN products p ON p.id = i.product_id WHERE p.is_active = 1 AND i.quantity <= i.low_stock_threshold")->fetchColumn();
    $newMessagesBadge = (int)db()->query("SELECT COUNT(*) FROM contact_messages WHERE complaint_source = 'customer' AND is_read_admin = 0")->fetchColumn();
} catch (Throwable $e) {
}

$navLinks = [
    ['file' => 'index.php', 'icon' => 'bi-speedometer2', 'label' => 'Dashboard', 'badge' => 0],
    ['file' => 'orders.php', 'icon' => 'bi-receipt-cutoff', 'label' => 'Orders', 'badge' => $pendingOrdersBadge, 'match' => ['orders.php', 'order-detail.php']],
    ['file' => 'products.php', 'icon' => 'bi-cup-hot', 'label' => 'Products', 'badge' => 0, 'match' => ['products.php', 'product-form.php']],
    ['file' => 'categories.php', 'icon' => 'bi-tags', 'label' => 'Categories', 'badge' => 0],
    ['file' => 'inventory.php', 'icon' => 'bi-boxes', 'label' => 'Inventory', 'badge' => $lowStockBadge],
    ['file' => 'customers.php', 'icon' => 'bi-people', 'label' => 'Customers', 'badge' => 0, 'match' => ['customers.php', 'customer-detail.php']],
    ['file' => 'coupons.php', 'icon' => 'bi-ticket-perforated', 'label' => 'Coupons', 'badge' => 0],
    ['file' => 'returns.php', 'icon' => 'bi-arrow-return-left', 'label' => 'Returns & Refunds', 'badge' => $pendingReturnsBadge],
    ['file' => 'reviews.php', 'icon' => 'bi-star-half', 'label' => 'Reviews', 'badge' => 0],
    ['file' => 'messages.php', 'icon' => 'bi-chat-left-text', 'label' => 'Customer Complaints', 'badge' => $newMessagesBadge],
    ['file' => 'admin-complaints.php', 'icon' => 'bi-megaphone', 'label' => 'Complaint to Manager', 'badge' => 0],
    ['file' => 'reports.php', 'icon' => 'bi-graph-up-arrow', 'label' => 'Reports & Exports', 'badge' => 0],
    ['file' => 'settings.php', 'icon' => 'bi-gear', 'label' => 'Settings', 'badge' => 0],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="base-url" content="<?= e(BASE_URL) ?>">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($adminTitle) ?> — Admin | <?= e($siteName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="<?= e(url('assets/css/admin.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="admin-wrapper">
    <!-- Desktop Sidebar -->
    <aside class="admin-sidebar p-3">
        <a href="<?= e(url('admin/index.php')) ?>" class="d-flex align-items-center gap-2 text-white text-decoration-none px-2 py-2 mb-3">
            <i class="bi bi-cup-hot-fill fs-4 text-warning"></i>
            <div>
                <div class="fw-bold lh-1"><?= e($siteName) ?></div>
                <small class="text-secondary" style="font-size:0.72rem;">Admin Control Panel</small>
            </div>
        </a>
        <nav class="nav flex-column flex-grow-1">
            <?php foreach ($navLinks as $item): ?>
                <?php
                $matches = $item['match'] ?? [$item['file']];
                $active = in_array($currentPage, $matches, true);
                ?>
                <a class="nav-link <?= $active ? 'active' : '' ?>" href="<?= e(url('admin/' . $item['file'])) ?>">
                    <i class="bi <?= e($item['icon']) ?>"></i>
                    <span class="flex-grow-1"><?= e($item['label']) ?></span>
                    <?php if ($item['badge'] > 0): ?>
                        <span class="badge rounded-pill bg-warning text-dark"><?= (int)$item['badge'] ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <hr class="border-secondary">
        <a href="<?= e(url('index.php')) ?>" class="nav-link" target="_blank"><i class="bi bi-shop"></i> View Storefront</a>
        <a href="<?= e(url('logout.php')) ?>" class="nav-link text-danger"><i class="bi bi-box-arrow-right"></i> Logout</a>
    </aside>

    <!-- Mobile & Tablet Offcanvas Sidebar -->
    <div class="offcanvas offcanvas-start bg-dark text-white" tabindex="-1" id="adminMobileNav">
        <div class="offcanvas-header border-bottom border-secondary">
            <h5 class="offcanvas-title"><?= e($siteName) ?> Admin</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
        </div>
        <div class="offcanvas-body p-3">
            <nav class="nav flex-column">
                <?php foreach ($navLinks as $item): ?>
                    <?php
                    $matches = $item['match'] ?? [$item['file']];
                    $active = in_array($currentPage, $matches, true);
                    ?>
                    <a class="nav-link d-flex align-items-center justify-content-between py-2 px-3 rounded <?= $active ? 'bg-warning text-dark fw-semibold' : 'text-light' ?>" href="<?= e(url('admin/' . $item['file'])) ?>">
                        <span><i class="bi <?= e($item['icon']) ?> me-2"></i><?= e($item['label']) ?></span>
                        <?php if ($item['badge'] > 0): ?>
                            <span class="badge rounded-pill bg-danger"><?= (int)$item['badge'] ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
                <hr class="border-secondary">
                <a class="nav-link text-light py-2 px-3" href="<?= e(url('index.php')) ?>"><i class="bi bi-shop me-2"></i>Storefront</a>
                <a class="nav-link text-danger py-2 px-3" href="<?= e(url('logout.php')) ?>"><i class="bi bi-box-arrow-right me-2"></i>Logout</a>
            </nav>
        </div>
    </div>

    <div class="admin-main">
        <header class="admin-topbar d-flex justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button class="btn btn-outline-secondary btn-sm d-lg-none flex-shrink-0" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminMobileNav" aria-label="Open menu">
                    <i class="bi bi-list"></i>
                </button>
                <h1 class="h5 fw-bold mb-0 text-truncate"><?= e($adminTitle) ?></h1>
            </div>
            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <a href="<?= e(url('index.php')) ?>" class="btn btn-outline-secondary btn-sm d-none d-sm-inline-block" target="_blank">
                    <i class="bi bi-box-arrow-up-right me-1"></i>Storefront
                </a>
                <div class="dropdown">
                    <button class="btn btn-light btn-sm border dropdown-toggle" data-bs-toggle="dropdown">
                        <i class="bi bi-person-badge me-1"></i><?= e($adminUser['name']) ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                        <li><a class="dropdown-item" href="<?= e(url('admin/settings.php')) ?>"><i class="bi bi-gear me-2"></i>Settings</a></li>
                        <li><a class="dropdown-item" href="<?= e(url('account.php')) ?>"><i class="bi bi-person me-2"></i>My Account</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="<?= e(url('logout.php')) ?>"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                    </ul>
                </div>
            </div>
        </header>

        <div class="p-3 p-md-4 flex-grow-1">
            <?php if ($flashes): ?>
                <?php foreach ($flashes as $f): ?>
                    <?php $alertType = $f['type'] === 'error' ? 'danger' : ($f['type'] === 'warning' ? 'warning' : ($f['type'] === 'info' ? 'info' : 'success')); ?>
                    <div class="alert alert-<?= $alertType ?> alert-dismissible fade show shadow-sm" role="alert">
                        <?= e($f['message']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>


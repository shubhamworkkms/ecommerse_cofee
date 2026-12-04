<?php
/**
 * Manager Portal Shared Layout Top
 * Accessible ONLY by users with role 'manager' (distinct from 'admin').
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/order_helper.php';

$managerUser = require_manager();
$siteName = get_setting('site_name', 'Roast & Reserve');
$managerTitle = $managerTitle ?? 'Manager Dashboard';
$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$flashes = get_flashes();

$unreadCustComplaints = 0;
$unreadAdminComplaints = 0;
try {
    $unreadCustComplaints = (int)db()->query("SELECT COUNT(*) FROM contact_messages WHERE complaint_source = 'customer' AND is_read_manager = 0")->fetchColumn();
    $unreadAdminComplaints = (int)db()->query("SELECT COUNT(*) FROM contact_messages WHERE complaint_source = 'admin' AND is_read_manager = 0")->fetchColumn();
} catch (Throwable $e) {
}

$navLinks = [
    ['file' => 'index.php', 'icon' => 'bi-speedometer2', 'label' => 'Manager Overview', 'badge' => 0],
    ['file' => 'admins.php', 'icon' => 'bi-person-badge', 'label' => 'Manage Admins', 'badge' => 0],
    ['file' => 'customers.php', 'icon' => 'bi-people', 'label' => 'Manage Customers', 'badge' => 0, 'match' => ['customers.php', 'customer-detail.php']],
    ['file' => 'customer-complaints.php', 'icon' => 'bi-chat-square-text', 'label' => 'Customer Complaints', 'badge' => $unreadCustComplaints],
    ['file' => 'admin-complaints.php', 'icon' => 'bi-megaphone', 'label' => 'Admin Complaints', 'badge' => $unreadAdminComplaints],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="base-url" content="<?= e(BASE_URL) ?>">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($managerTitle) ?> — Manager | <?= e($siteName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="<?= e(url('assets/css/admin.css')) ?>" rel="stylesheet">
    <style>
        .manager-sidebar { background-color: #161b26 !important; }
        .manager-sidebar .nav-link.active { background: #c88a4b; color: #161b26; font-weight: 700; }
    </style>
</head>
<body>
<div class="admin-wrapper">
    <aside class="admin-sidebar manager-sidebar p-3">
        <a href="<?= e(url('manager/index.php')) ?>" class="d-flex align-items-center gap-2 text-white text-decoration-none px-2 py-2 mb-3">
            <i class="bi bi-shield-lock-fill fs-4 text-warning"></i>
            <div>
                <div class="fw-bold lh-1"><?= e($siteName) ?></div>
                <small class="text-warning" style="font-size:0.72rem;">Manager Control Portal</small>
            </div>
        </a>
        <nav class="nav flex-column flex-grow-1">
            <?php foreach ($navLinks as $item): ?>
                <?php
                $matches = $item['match'] ?? [$item['file']];
                $active = in_array($currentPage, $matches, true);
                ?>
                <a class="nav-link <?= $active ? 'active' : '' ?>" href="<?= e(url('manager/' . $item['file'])) ?>">
                    <i class="bi <?= e($item['icon']) ?>"></i>
                    <span class="flex-grow-1"><?= e($item['label']) ?></span>
                    <?php if ($item['badge'] > 0): ?>
                        <span class="badge rounded-pill bg-danger"><?= (int)$item['badge'] ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <hr class="border-secondary">
        <a href="<?= e(url('index.php')) ?>" class="nav-link" target="_blank"><i class="bi bi-shop"></i> View Storefront</a>
        <a href="<?= e(url('logout.php')) ?>" class="nav-link text-danger"><i class="bi bi-box-arrow-right"></i> Logout</a>
    </aside>

    <!-- Mobile & Tablet Offcanvas -->
    <div class="offcanvas offcanvas-start bg-dark text-white" tabindex="-1" id="managerMobileNav">
        <div class="offcanvas-header border-bottom border-secondary">
            <h5 class="offcanvas-title text-warning">Manager Portal</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
        </div>
        <div class="offcanvas-body p-3">
            <nav class="nav flex-column">
                <?php foreach ($navLinks as $item): ?>
                    <?php
                    $matches = $item['match'] ?? [$item['file']];
                    $active = in_array($currentPage, $matches, true);
                    ?>
                    <a class="nav-link d-flex align-items-center justify-content-between py-2 px-3 rounded <?= $active ? 'bg-warning text-dark fw-semibold' : 'text-light' ?>" href="<?= e(url('manager/' . $item['file'])) ?>">
                        <span><i class="bi <?= e($item['icon']) ?> me-2"></i><?= e($item['label']) ?></span>
                        <?php if ($item['badge'] > 0): ?>
                            <span class="badge rounded-pill bg-danger"><?= (int)$item['badge'] ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
                <hr class="border-secondary">
                <a class="nav-link text-danger py-2 px-3" href="<?= e(url('logout.php')) ?>"><i class="bi bi-box-arrow-right me-2"></i>Logout</a>
            </nav>
        </div>
    </div>

    <div class="admin-main">
        <header class="admin-topbar d-flex justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button class="btn btn-outline-secondary btn-sm d-lg-none flex-shrink-0" type="button" data-bs-toggle="offcanvas" data-bs-target="#managerMobileNav" aria-label="Open menu">
                    <i class="bi bi-list"></i>
                </button>
                <h1 class="h5 fw-bold mb-0 text-truncate"><?= e($managerTitle) ?></h1>
            </div>
            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <span class="badge bg-warning text-dark d-none d-sm-inline-block">Manager: <?= e($managerUser['username'] ?: $managerUser['name']) ?></span>
                <a href="<?= e(url('logout.php')) ?>" class="btn btn-outline-danger btn-sm">Logout</a>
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

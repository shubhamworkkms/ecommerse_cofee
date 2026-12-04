<?php

/**
 * Storefront Header & Navigation
 */

declare(strict_types=1);

require_once __DIR__ . '/cart_helper.php';

if (!Database::isDatabaseReady() || !has_admin_account()) {
    redirect('setup.php');
}

$pageTitle = $pageTitle ?? get_setting('site_name', 'Roast & Reserve');
$siteName = get_setting('site_name', 'Roast & Reserve');
$currentUser = current_user();
$cartCount = get_cart_item_count();
$wishlistIds = get_wishlist_product_ids();
$wishlistCount = count($wishlistIds);
$currentScript = basename($_SERVER['PHP_SELF'] ?? 'index.php');

// Fetch active categories for navbar dropdown
$navCategories = [];
try {
    $navCategories = db()->query(
        'SELECT id, name, slug FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC LIMIT 12'
    )->fetchAll();
} catch (Throwable $e) {
    $navCategories = [];
}

// Fetch user notifications
$unreadNotifs = 0;
$recentNotifs = [];
if ($currentUser) {
    try {
        $nStmt = db()->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 6');
        $nStmt->execute([$currentUser['id']]);
        $recentNotifs = $nStmt->fetchAll();
        foreach ($recentNotifs as $n) {
            if ((int)$n['is_read'] === 0) {
                $unreadNotifs++;
            }
        }
    } catch (Throwable $e) {
    }
}

$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="base-url" content="<?= e(BASE_URL) ?>">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> — <?= e($siteName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>

<body>
    <!-- Fixed Mobile/Tablet Header Wrapper -->
    <header class="rr-site-header" id="siteHeader">
        <!-- Top Announcement Bar -->
        <div class="rr-topbar py-1">
            <div class="container d-flex flex-wrap justify-content-center justify-content-md-between align-items-center gap-2">
                <div class="text-center text-md-start">
                    <i class="bi bi-truck me-1 text-warning"></i>
                    Free shipping over <?= e(format_price(get_setting('free_shipping_threshold', '60'))) ?>
                    <span class="mx-2 opacity-50 d-none d-sm-inline">|</span>
                    <span class="d-block d-sm-inline">Use code <strong class="text-warning">WELCOME15</strong> for 15% off</span>
                </div>
                <div class="d-none d-sm-flex align-items-center gap-3">
                    <a href="<?= e(url('track-order.php')) ?>" class="text-light text-decoration-none"><i class="bi bi-geo-alt me-1"></i>Track Order</a>
                    <a href="<?= e(url('contact.php')) ?>" class="text-light text-decoration-none"><i class="bi bi-envelope me-1"></i>Support</a>
                </div>
            </div>
        </div>

        <!-- Main Navbar -->
        <nav class="navbar navbar-expand-lg rr-navbar sticky-top">
            <div class="container">
                <a class="rr-brand d-flex align-items-center gap-2" href="<?= e(url('index.php')) ?>">
                    <i class="bi bi-cup-hot-fill"></i>
                    <span><?= e($siteName) ?></span>
                </a>

                <!-- Mobile & Tablet Header Actions: Profile + Cart + Toggler -->
                <div class="d-flex align-items-center gap-2 d-lg-none">
                    <!-- Profile Section in Header (Mobile & Tablet) -->
                    <?php if ($currentUser): ?>
                        <div class="dropdown">
                            <button class="btn btn-light btn-sm border d-flex align-items-center gap-1 position-relative px-2 py-1" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Profile Menu">
                                <?php if (!empty($currentUser['avatar'])): ?>
                                    <img src="<?= e(img_url($currentUser['avatar'])) ?>" alt="" class="rounded-circle object-fit-cover" style="width:22px;height:22px;">
                                <?php else: ?>
                                    <i class="bi bi-person-circle fs-6 text-dark"></i>
                                <?php endif; ?>
                                <span class="d-none d-sm-inline small fw-semibold"><?= e(explode(' ', $currentUser['name'])[0]) ?></span>
                                <?php if ($unreadNotifs > 0): ?>
                                    <span class="position-absolute top-0 start-100 translate-middle p-1 bg-warning border border-light rounded-circle js-notif-badge"></span>
                                <?php endif; ?>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                                <li class="px-3 py-2 border-bottom">
                                    <div class="fw-semibold small"><?= e($currentUser['name']) ?></div>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?= e($currentUser['email'] ?: ($currentUser['phone'] ?? '')) ?></div>
                                </li>
                                <?php if (is_admin()): ?>
                                    <li><a class="dropdown-item fw-semibold text-primary" href="<?= e(url('admin/index.php')) ?>"><i class="bi bi-speedometer2 me-2"></i>Admin Dashboard</a></li>
                                    <li>
                                        <hr class="dropdown-divider">
                                    </li>
                                <?php elseif (is_manager()): ?>
                                    <li><a class="dropdown-item fw-semibold text-warning-emphasis" href="<?= e(url('manager/index.php')) ?>"><i class="bi bi-shield-lock me-2"></i>Manager Portal</a></li>
                                    <li>
                                        <hr class="dropdown-divider">
                                    </li>
                                <?php endif; ?>
                                <li><a class="dropdown-item" href="<?= e(url('account.php')) ?>"><i class="bi bi-person me-2"></i>My Profile</a></li>
                                <li><a class="dropdown-item" href="<?= e(url('account.php?tab=orders')) ?>"><i class="bi bi-box-seam me-2"></i>My Orders</a></li>
                                <li><a class="dropdown-item" href="<?= e(url('account.php?tab=notifications')) ?>"><i class="bi bi-bell me-2"></i>Notifications <?php if ($unreadNotifs > 0): ?><span class="badge bg-warning text-dark ms-1"><?= $unreadNotifs ?></span><?php endif; ?></a></li>
                                <li><a class="dropdown-item" href="<?= e(url('account.php?tab=complaints')) ?>"><i class="bi bi-chat-square-text me-2"></i>My Complaints</a></li>
                                <li><a class="dropdown-item" href="<?= e(url('wishlist.php')) ?>"><i class="bi bi-heart me-2"></i>Wishlist</a></li>
                                <li>
                                    <hr class="dropdown-divider">
                                </li>
                                <li><a class="dropdown-item text-danger" href="<?= e(url('logout.php')) ?>"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                            </ul>
                        </div>
                    <?php else: ?>
                        <div class="dropdown">
                            <button class="btn btn-light btn-sm border d-flex align-items-center gap-1 px-2 py-1" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account">
                                <i class="bi bi-person-circle fs-6"></i>
                                <span class="d-none d-sm-inline small fw-semibold">Account</span>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                                <li><a class="dropdown-item fw-semibold" href="<?= e(url('login.php')) ?>"><i class="bi bi-box-arrow-in-right me-2"></i>Customer Login</a></li>
                                <li><a class="dropdown-item" href="<?= e(url('register.php')) ?>"><i class="bi bi-person-plus me-2"></i>Sign Up</a></li>
                                <li>
                                    <hr class="dropdown-divider">
                                </li>
                                <li><a class="dropdown-item small" href="<?= e(url('login.php?admin=1')) ?>"><i class="bi bi-speedometer2 me-2"></i>Admin Login</a></li>
                                <li><a class="dropdown-item small" href="<?= e(url('login.php?manager=1')) ?>"><i class="bi bi-shield-lock me-2"></i>Manager Login</a></li>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <a href="<?= e(url('cart.php')) ?>" class="btn btn-outline-coffee btn-sm position-relative px-2 py-1" aria-label="Cart">
                        <i class="bi bi-bag fs-6"></i>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger js-cart-count <?= $cartCount > 0 ? '' : 'd-none' ?>"><?= $cartCount ?></span>
                    </a>

                    <button class="navbar-toggler border-0 p-1" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
                        <span class="navbar-toggler-icon"></span>
                    </button>
                </div>

                <div class="collapse navbar-collapse" id="mainNavbar">
                    <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-4 gap-lg-1">
                        <li class="nav-item">
                            <a class="nav-link <?= $currentScript === 'index.php' ? 'active fw-semibold' : '' ?>" href="<?= e(url('index.php')) ?>">Home</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $currentScript === 'shop.php' ? 'active fw-semibold' : '' ?>" href="<?= e(url('shop.php')) ?>">Shop All</a>
                        </li>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                Categories
                            </a>
                            <ul class="dropdown-menu shadow-sm border-0">
                                <?php foreach ($navCategories as $cat): ?>
                                    <li>
                                        <a class="dropdown-item" href="<?= e(url('shop.php?category=' . urlencode($cat['slug']))) ?>">
                                            <?= e($cat['name']) ?>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                                <?php if (!$navCategories): ?>
                                    <li><span class="dropdown-item-text text-muted small">No categories yet</span></li>
                                <?php endif; ?>
                            </ul>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $currentScript === 'track-order.php' ? 'active fw-semibold' : '' ?>" href="<?= e(url('track-order.php')) ?>">Track Order</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $currentScript === 'contact.php' ? 'active fw-semibold' : '' ?>" href="<?= e(url('contact.php')) ?>">Contact</a>
                        </li>
                    </ul>

                    <!-- Search Bar -->
                    <form class="d-flex me-lg-3 my-2 my-lg-0" action="<?= e(url('shop.php')) ?>" method="get" role="search">
                        <div class="input-group input-group-sm">
                            <input class="form-control" type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Search coffee, gear..." aria-label="Search products">
                            <button class="btn btn-outline-coffee" type="submit" aria-label="Search"><i class="bi bi-search"></i></button>
                        </div>
                    </form>

                    <!-- Desktop Action Icons -->
                    <div class="d-none d-lg-flex align-items-center gap-2 mt-2 mt-lg-0">
                        <a href="<?= e(url('wishlist.php')) ?>" class="btn btn-light btn-sm position-relative border" title="Wishlist">
                            <i class="bi bi-heart"></i>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger js-wishlist-count <?= $wishlistCount > 0 ? '' : 'd-none' ?>"><?= $wishlistCount ?></span>
                        </a>

                        <a href="<?= e(url('cart.php')) ?>" class="btn btn-light btn-sm position-relative border d-none d-lg-inline-flex align-items-center gap-1" title="Shopping Cart">
                            <i class="bi bi-bag"></i>
                            <span class="badge rounded-pill bg-dark js-cart-count <?= $cartCount > 0 ? '' : 'd-none' ?>"><?= $cartCount ?></span>
                        </a>

                        <?php if ($currentUser): ?>
                            <!-- Notifications Dropdown -->
                            <div class="dropdown">
                                <button class="btn btn-light btn-sm border position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Notifications">
                                    <i class="bi bi-bell"></i>
                                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark js-notif-badge <?= $unreadNotifs > 0 ? '' : 'd-none' ?>"><?= $unreadNotifs ?></span>
                                </button>
                                <div class="dropdown-menu dropdown-menu-end shadow border-0 p-0" style="width: 310px;">
                                    <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom bg-light">
                                        <span class="fw-semibold small">Notifications</span>
                                        <a href="#" id="markAllNotifsReadBtn" class="small text-decoration-none">Mark all read</a>
                                    </div>
                                    <div class="list-group list-group-flush" style="max-height: 280px; overflow-y: auto;">
                                        <?php if ($recentNotifs): ?>
                                            <?php foreach ($recentNotifs as $n): ?>
                                                <a href="<?= e($n['link'] ? url($n['link']) : url('account.php?tab=notifications')) ?>"
                                                    class="list-group-item list-group-item-action py-2 js-notif-item <?= (int)$n['is_read'] === 0 ? 'bg-light fw-semibold' : '' ?>"
                                                    data-notif-id="<?= (int)$n['id'] ?>">
                                                    <div class="small"><?= e($n['title']) ?></div>
                                                    <div class="text-muted" style="font-size: 0.76rem;"><?= e($n['message']) ?></div>
                                                </a>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <div class="p-3 text-center text-muted small">No notifications yet.</div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="p-2 text-center border-top">
                                        <a href="<?= e(url('account.php?tab=notifications')) ?>" class="small text-decoration-none">View all notifications</a>
                                    </div>
                                </div>
                            </div>

                            <!-- User Dropdown -->
                            <div class="dropdown">
                                <button class="btn btn-coffee btn-sm dropdown-toggle d-flex align-items-center gap-1" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                    <?php if (!empty($currentUser['avatar'])): ?>
                                        <img src="<?= e(img_url($currentUser['avatar'])) ?>" alt="" class="rounded-circle object-fit-cover" style="width:20px;height:20px;">
                                    <?php else: ?>
                                        <i class="bi bi-person-circle"></i>
                                    <?php endif; ?>
                                    <span class="d-none d-xl-inline"><?= e(explode(' ', $currentUser['name'])[0]) ?></span>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                                    <li class="px-3 py-2 border-bottom">
                                        <div class="fw-semibold small"><?= e($currentUser['name']) ?></div>
                                        <div class="text-muted" style="font-size: 0.75rem;"><?= e($currentUser['email'] ?: ($currentUser['phone'] ?? '')) ?></div>
                                    </li>
                                    <?php if (is_admin()): ?>
                                        <li><a class="dropdown-item fw-semibold text-primary" href="<?= e(url('admin/index.php')) ?>"><i class="bi bi-speedometer2 me-2"></i>Admin Dashboard</a></li>
                                        <li>
                                            <hr class="dropdown-divider">
                                        </li>
                                    <?php elseif (is_manager()): ?>
                                        <li><a class="dropdown-item fw-semibold text-warning-emphasis" href="<?= e(url('manager/index.php')) ?>"><i class="bi bi-shield-lock me-2"></i>Manager Portal</a></li>
                                        <li>
                                            <hr class="dropdown-divider">
                                        </li>
                                    <?php endif; ?>
                                    <li><a class="dropdown-item" href="<?= e(url('account.php')) ?>"><i class="bi bi-person me-2"></i>My Profile</a></li>
                                    <li><a class="dropdown-item" href="<?= e(url('account.php?tab=orders')) ?>"><i class="bi bi-box-seam me-2"></i>My Orders</a></li>
                                    <li><a class="dropdown-item" href="<?= e(url('account.php?tab=addresses')) ?>"><i class="bi bi-geo-alt me-2"></i>Addresses</a></li>
                                    <li><a class="dropdown-item" href="<?= e(url('wishlist.php')) ?>"><i class="bi bi-heart me-2"></i>Wishlist</a></li>
                                    <li>
                                        <hr class="dropdown-divider">
                                    </li>
                                    <li><a class="dropdown-item text-danger" href="<?= e(url('logout.php')) ?>"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                                </ul>
                            </div>
                        <?php else: ?>
                            <a href="<?= e(url('login.php')) ?>" class="btn btn-outline-coffee btn-sm">Login</a>
                            <a href="<?= e(url('register.php')) ?>" class="btn btn-coffee btn-sm">Sign Up</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </nav>
    </header>

    <main>
        <?php if ($flashes): ?>
            <div class="container mt-3">
                <?php foreach ($flashes as $f): ?>
                    <?php
                    $alertType = match ($f['type']) {
                        'error' => 'danger',
                        'warning' => 'warning',
                        'info' => 'info',
                        default => 'success',
                    };
                    ?>
                    <div class="alert alert-<?= $alertType ?> alert-dismissible fade show shadow-sm" role="alert">
                        <?= e($f['message']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
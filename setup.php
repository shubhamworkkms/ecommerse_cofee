<?php
/**
 * Secure First-Run Setup & Initial Admin Account Creation
 * Automatically locks once an admin user exists in the database.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seed_starter.php';

$alreadyInstalled = Database::isDatabaseReady() && has_admin_account();
if ($alreadyInstalled) {
    set_flash('info', 'Application is already installed and secured. Sign in to continue.');
    redirect('login.php');
}

$errors = [];
$name = trim($_POST['name'] ?? '');
$email = trim($_POST['email'] ?? '');
$phone = trim($_POST['phone'] ?? '');
$seedStarter = isset($_POST['seed_starter']) || $_SERVER['REQUEST_METHOD'] !== 'POST';

if (is_post()) {
    require_csrf();
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (strlen($name) < 2) {
        $errors[] = 'Please enter the administrator full name (at least 2 characters).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid administrator email address.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Administrator password must be at least 8 characters long.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors) {
        try {
            // 1. Ensure database exists
            $serverPdo = Database::getServerConnection();
            $dbName = preg_replace('/[^a-zA-Z0-9_]/', '', DB_NAME);
            $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

            // 2. Execute schema.sql
            $pdo = Database::getConnection();
            $schemaSql = file_get_contents(__DIR__ . '/config/schema.sql');
            $pdo->exec($schemaSql);

            // 3. Seed roles
            $pdo->exec(
                "INSERT IGNORE INTO roles (id, name, description) VALUES
                 (1, 'admin', 'Store Administrator with full access'),
                 (2, 'customer', 'Registered storefront customer'),
                 (3, 'staff', 'Store operations staff'),
                 (4, 'manager', 'Store Manager overseeing Admins, Customers, and Complaints')"
            );

            // 4. Create initial admin user
            $pdo->beginTransaction();
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                'INSERT INTO users (role_id, name, email, password_hash, phone, is_active, email_verified_at)
                 VALUES (1, ?, ?, ?, ?, 1, NOW())'
            );
            $stmt->execute([$name, strtolower($email), $hash, $phone ?: null]);
            $adminId = (int)$pdo->lastInsertId();

            // 5. Optional starter coffee catalog & settings
            if ($seedStarter) {
                seed_starter_data($pdo, $adminId);
            }
            $pdo->commit();

            login_user_by_id($adminId);
            set_flash('success', 'Setup complete! Welcome to your Roast & Reserve Admin Dashboard.');
            redirect('admin/index.php');
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Setup error: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Initial Store Setup — Roast &amp; Reserve</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: linear-gradient(135deg, #1f140e 0%, #3d261a 55%, #6f4e37 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 1rem;
        }
        .setup-card {
            max-width: 560px;
            width: 100%;
            background: #fffcf8;
            border-radius: 1.25rem;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.35);
            overflow: hidden;
        }
        .setup-header {
            background: #2c1b12;
            color: #f8efe6;
            padding: 2rem;
        }
        .brand-font {
            font-family: 'Playfair Display', serif;
        }
        .btn-coffee {
            background: #6f4e37;
            border-color: #6f4e37;
            color: #fff;
        }
        .btn-coffee:hover {
            background: #583c29;
            border-color: #583c29;
            color: #fff;
        }
        .rr-pw-wrap { position: relative; width: 100%; }
        .rr-pw-wrap .rr-pw-input { padding-right: 2.5rem; }
        .rr-pw-toggle { position: absolute; top: 50%; right: 0.35rem; transform: translateY(-50%); width: 2rem; height: 2rem; border: 0; background: transparent; color: #766458; opacity: 0.75; display: inline-flex; align-items: center; justify-content: center; border-radius: 0.4rem; cursor: pointer; z-index: 4; }
        .rr-pw-wrap:focus-within .rr-pw-toggle, .rr-pw-wrap.is-typing .rr-pw-toggle, .rr-pw-toggle:hover { opacity: 1; color: #2c1e16; }
    </style>
</head>
<body>
<div class="setup-card">
    <div class="setup-header">
        <div class="d-flex align-items-center gap-2 mb-2 text-warning">
            <i class="bi bi-cup-hot-fill fs-4"></i>
            <span class="text-uppercase small fw-bold tracking-wide">First-Time Installation</span>
        </div>
        <h1 class="h3 brand-font mb-1">Roast &amp; Reserve Store Setup</h1>
        <p class="mb-0 small opacity-75">Initialize your MySQL database and create a secure administrator account.</p>
    </div>
    <div class="p-4 p-md-5">
        <?php if ($errors): ?>
            <div class="alert alert-danger">
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label fw-semibold">Administrator Full Name</label>
                <input type="text" name="name" class="form-control" value="<?= e($name) ?>" required placeholder="e.g. Alex Morgan">
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Administrator Email</label>
                <input type="email" name="email" class="form-control" value="<?= e($email) ?>" required placeholder="admin@yourstore.com">
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Phone Number (optional)</label>
                <input type="text" name="phone" class="form-control" value="<?= e($phone) ?>" placeholder="+1 555 010 2030">
            </div>
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Password (min 8 chars)</label>
                    <input type="password" name="password" class="form-control" minlength="8" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Confirm Password</label>
                    <input type="password" name="confirm_password" class="form-control" minlength="8" required>
                </div>
            </div>
            <div class="form-check form-switch mb-4 p-3 bg-light rounded border">
                <input class="form-check-input ms-0 me-2" type="checkbox" id="seedStarter" name="seed_starter" <?= $seedStarter ? 'checked' : '' ?>>
                <label class="form-check-label fw-semibold" for="seedStarter">
                    Load starter coffee categories, 8 specialty products, coupons &amp; store settings into MySQL
                </label>
                <div class="form-text mt-1">Database target: <code><?= e(DB_NAME) ?></code> on <code><?= e(DB_HOST) ?></code></div>
            </div>
            <button type="submit" class="btn btn-coffee btn-lg w-100 fw-semibold">
                <i class="bi bi-shield-check me-2"></i>Initialize Database &amp; Create Admin
            </button>
        </form>
    </div>
</div>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>

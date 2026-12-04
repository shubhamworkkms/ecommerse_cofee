<?php
/**
 * Reset Password Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/cart_helper.php';

$token = trim($_GET['token'] ?? ($_POST['token'] ?? ''));
$email = trim($_GET['email'] ?? ($_POST['email'] ?? ''));
$errors = [];

$resetRecord = null;
if ($token !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $tokenHash = hash('sha256', $token);
    $stmt = db()->prepare(
        'SELECT * FROM password_resets WHERE email = ? AND token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1'
    );
    $stmt->execute([strtolower($email), $tokenHash]);
    $resetRecord = $stmt->fetch();
}

if (is_post()) {
    require_csrf();
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!$resetRecord) {
        $errors[] = 'This password reset link is invalid or has expired.';
    } elseif (strlen($password) < 8) {
        $errors[] = 'New password must be at least 8 characters long.';
    } elseif ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors && $resetRecord) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $resetRecord['user_id']]);
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?')->execute([$resetRecord['id']]);
            $pdo->commit();
            set_flash('success', 'Your password has been updated. Please sign in with your new password.');
            redirect('login.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Unable to reset password. Please try again.';
        }
    }
}

$pageTitle = 'Reset Password';
require_once __DIR__ . '/includes/header.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="rr-card p-4 p-md-5 shadow-sm">
                <h1 class="h3 mb-2">Reset Password</h1>
                <?php if (!$resetRecord && !is_post()): ?>
                    <div class="alert alert-danger small">
                        This reset link is invalid or expired. Please <a href="<?= e(url('forgot-password.php')) ?>">request a new link</a>.
                    </div>
                <?php else: ?>
                    <p class="text-muted small mb-4">Choose a strong new password for <?= e($email) ?>.</p>
                    <?php if ($errors): ?>
                        <div class="alert alert-danger small">
                            <ul class="mb-0 ps-3">
                                <?php foreach ($errors as $err): ?>
                                    <li><?= e($err) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    <form method="post" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="token" value="<?= e($token) ?>">
                        <input type="hidden" name="email" value="<?= e($email) ?>">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">New Password (min 8 chars)</label>
                            <input type="password" name="password" class="form-control" minlength="8" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Confirm Password</label>
                            <input type="password" name="confirm_password" class="form-control" minlength="8" required>
                        </div>
                        <button type="submit" class="btn btn-coffee w-100">Update Password</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

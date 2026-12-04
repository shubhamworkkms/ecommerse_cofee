<?php
/**
 * Forgot Password Page — Supports Both Email Reset Link & Mobile SMS OTP Reset
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/cart_helper.php';

ensure_optional_email_schema();

$pdo = db();
$submitted = false;
$errors = [];
$contactInput = trim($_POST['contact'] ?? ($_POST['email'] ?? ''));
$pendingResetOtpId = (int)($_SESSION['pending_reset_otp_id'] ?? 0);
$step = 'request';
$resetPhone = '';

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? 'send_reset';

    if ($action === 'restart') {
        unset($_SESSION['pending_reset_otp_id']);
        redirect('forgot-password.php');
    }

    if ($action === 'send_reset') {
        if ($contactInput === '') {
            $errors[] = 'Please enter your registered Email Address or Mobile Number.';
        } elseif (strpos($contactInput, '@') !== false) {
            // Email path
            if (!filter_var($contactInput, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Please enter a valid email address.';
            } else {
                $submitted = true;
                $stmt = $pdo->prepare(
                    'SELECT id, name, email FROM users WHERE email IS NOT NULL AND LOWER(email) = ? AND is_active = 1 LIMIT 1'
                );
                $stmt->execute([strtolower($contactInput)]);
                $user = $stmt->fetch();

                if ($user) {
                    $rawToken = bin2hex(random_bytes(32));
                    $tokenHash = hash('sha256', $rawToken);
                    $expiresAt = date('Y-m-d H:i:s', time() + 3600);

                    $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$user['id']]);
                    $pdo->prepare(
                        'INSERT INTO password_resets (user_id, email, token_hash, expires_at) VALUES (?, ?, ?, ?)'
                    )->execute([$user['id'], $user['email'], $tokenHash, $expiresAt]);

                    $resetLink = url('reset-password.php?token=' . urlencode($rawToken) . '&email=' . urlencode($user['email']));
                    $body = '<p>Hi ' . e($user['name']) . ',</p>'
                        . '<p>We received a request to reset your password. Click the link below within 1 hour:</p>'
                        . '<p><a href="' . e($resetLink) . '">' . e($resetLink) . '</a></p>'
                        . '<p>If you did not request this, you can safely ignore this email.</p>';

                    send_app_email($user['email'], 'Password Reset Request — ' . get_setting('site_name', 'Roast & Reserve'), $body);
                }
            }
        } else {
            // Mobile SMS OTP path
            $digits = normalize_phone_digits($contactInput);
            if (strlen($digits) < 10 || strlen($digits) > 15) {
                $errors[] = 'Please enter a valid Email Address or Mobile Number (10–15 digits).';
            } else {
                $user = find_user_by_phone($contactInput);
                if (!$user || (int)$user['is_active'] !== 1) {
                    $errors[] = 'No active account found with this mobile number.';
                } else {
                    $targetPhone = (string)$user['phone'];
                    $issued = issue_mobile_otp($targetPhone, $user['email'] ?? null, [
                        'purpose' => 'password_reset',
                        'user_id' => (int)$user['id'],
                        'phone' => $targetPhone,
                    ]);
                    if ($issued['success']) {
                        $_SESSION['pending_reset_otp_id'] = $issued['otp_id'];
                        $pendingResetOtpId = $issued['otp_id'];
                        $resetPhone = $targetPhone;
                        $step = 'verify_mobile';
                        set_flash('info', $issued['message']);
                    } else {
                        $errors[] = $issued['message'];
                    }
                }
            }
        }
    } elseif ($action === 'resend_reset_otp' && $pendingResetOtpId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM registration_otps WHERE id = ? AND verified_at IS NULL LIMIT 1');
        $stmt->execute([$pendingResetOtpId]);
        $row = $stmt->fetch();
        if (!$row) {
            unset($_SESSION['pending_reset_otp_id']);
            set_flash('warning', 'Reset session expired. Please enter your mobile number again.');
            redirect('forgot-password.php');
        }
        $data = json_decode($row['payload_json'], true);
        $resetPhone = $data['phone'] ?? $row['phone'];
        $issued = issue_mobile_otp($resetPhone, $row['email'] ?? null, $data);
        if ($issued['success']) {
            $_SESSION['pending_reset_otp_id'] = $issued['otp_id'];
            $pendingResetOtpId = $issued['otp_id'];
            set_flash('success', 'New SMS OTP sent to your mobile number.');
        } else {
            $errors[] = $issued['message'];
        }
        $step = 'verify_mobile';
    } elseif ($action === 'verify_reset_otp' && $pendingResetOtpId > 0) {
        $phoneOtpInput = trim($_POST['phone_otp'] ?? '');
        $newPassword = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (strlen($newPassword) < 8) {
            $errors[] = 'New password must be at least 8 characters long.';
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = 'Passwords do not match.';
        }

        if ($errors) {
            $stmt = $pdo->prepare('SELECT phone FROM registration_otps WHERE id = ? LIMIT 1');
            $stmt->execute([$pendingResetOtpId]);
            $resetPhone = (string)($stmt->fetchColumn() ?: '');
            $step = 'verify_mobile';
        } else {
            $res = verify_mobile_otp($pendingResetOtpId, $phoneOtpInput);
            if (!$res['success']) {
                $errors = $res['errors'];
                if ($res['expired_session']) {
                    unset($_SESSION['pending_reset_otp_id']);
                    $step = 'request';
                } else {
                    $step = 'verify_mobile';
                    $pData = json_decode($res['row']['payload_json'] ?? '{}', true);
                    $resetPhone = $pData['phone'] ?? '';
                }
            } else {
                $data = $res['payload'];
                $userId = (int)($data['user_id'] ?? 0);
                if ($userId <= 0 || ($data['purpose'] ?? '') !== 'password_reset') {
                    $errors[] = 'Invalid password reset session. Please start again.';
                    unset($_SESSION['pending_reset_otp_id']);
                    $step = 'request';
                } else {
                    $pdo->beginTransaction();
                    try {
                        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $userId]);
                        $pdo->prepare('UPDATE registration_otps SET verified_at = NOW() WHERE id = ?')->execute([$pendingResetOtpId]);
                        $pdo->commit();
                        unset($_SESSION['pending_reset_otp_id']);
                        set_flash('success', 'Your password has been updated. Please sign in with your new password.');
                        redirect('login.php?mode=password');
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        $errors[] = 'Unable to update password. Please try again.';
                        $step = 'verify_mobile';
                    }
                }
            }
        }
    }
} elseif ($pendingResetOtpId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM registration_otps WHERE id = ? AND verified_at IS NULL AND expires_at > NOW() LIMIT 1');
    $stmt->execute([$pendingResetOtpId]);
    $pendingRow = $stmt->fetch();
    if ($pendingRow) {
        $pData = json_decode($pendingRow['payload_json'], true);
        if (($pData['purpose'] ?? '') === 'password_reset') {
            $step = 'verify_mobile';
            $resetPhone = $pData['phone'] ?? $pendingRow['phone'];
        } else {
            unset($_SESSION['pending_reset_otp_id']);
        }
    } else {
        unset($_SESSION['pending_reset_otp_id']);
    }
}

$pageTitle = 'Forgot Password';
require_once __DIR__ . '/includes/header.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="rr-card p-4 p-md-5 shadow-sm">
                <span class="badge rounded-pill bg-warning-subtle text-dark mb-2 px-3 py-2">
                    <?= $step === 'verify_mobile' ? 'Step 2 of 2 — SMS OTP & New Password' : 'Account Recovery' ?>
                </span>
                <h1 class="h3 mb-2">Forgot Password</h1>
                <p class="text-muted small mb-4">
                    <?= $step === 'verify_mobile'
                        ? 'Enter the SMS OTP sent to your mobile number and choose a new password.'
                        : 'Enter your registered Email Address (for a reset link) or Mobile Number (for an SMS OTP).' ?>
                </p>

                <?php if ($errors): ?>
                    <div class="alert alert-danger py-2 small">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if ($submitted && !$errors): ?>
                    <div class="alert alert-success small">
                        If an active account matches <strong><?= e($contactInput) ?></strong>, a password reset link has been sent (and recorded in Email Logs if SMTP is disabled).
                    </div>
                <?php endif; ?>

                <?php if ($step === 'verify_mobile'): ?>
                    <form method="post" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="verify_reset_otp">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Mobile Number OTP *</label>
                            <input type="text" name="phone_otp" class="form-control text-center fw-bold fs-5" maxlength="6" pattern="\d{4,6}" required placeholder="Enter SMS OTP" autocomplete="one-time-code" autofocus>
                            <div class="form-text">Sent via SMS to <?= e($resetPhone) ?></div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">New Password (min 8 chars) *</label>
                            <input type="password" name="password" class="form-control" minlength="8" required>
                        </div>
                        <div class="mb-4">
                            <label class="form-label fw-semibold small">Confirm Password *</label>
                            <input type="password" name="confirm_password" class="form-control" minlength="8" required>
                        </div>
                        <button type="submit" class="btn btn-coffee w-100 py-2">
                            <i class="bi bi-check2-circle me-2"></i>Verify OTP &amp; Reset Password
                        </button>
                    </form>
                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <form method="post" class="d-inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="resend_reset_otp">
                            <button type="submit" class="btn btn-link btn-sm p-0 text-decoration-none">Resend SMS OTP</button>
                        </form>
                        <form method="post" class="d-inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="restart">
                            <button type="submit" class="btn btn-link btn-sm p-0 text-muted text-decoration-none">Use Email / Another Number</button>
                        </form>
                    </div>
                <?php else: ?>
                    <form method="post" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="send_reset">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Email Address or Mobile Number *</label>
                            <input type="text" name="contact" class="form-control" value="<?= e($contactInput) ?>" required placeholder="e.g. +919876543210 or you@example.com" autofocus>
                            <div class="form-text">Optional email accounts recover via Email Link; mobile-only accounts recover via SMS OTP.</div>
                        </div>
                        <button type="submit" class="btn btn-coffee w-100 py-2">Continue</button>
                    </form>
                <?php endif; ?>

                <div class="text-center mt-4 small">
                    <a href="<?= e(url('login.php')) ?>" class="text-decoration-none">&larr; Back to Sign In</a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

<?php
/**
 * Customer Registration Page — Mobile SMS OTP Verification (Email Optional, No Email OTP)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/cart_helper.php';

if (!Database::isDatabaseReady() || !has_admin_account()) {
    redirect('setup.php');
}

if (is_logged_in()) {
    redirect('account.php');
}

ensure_optional_email_schema();

$pdo = db();
$errors = [];
$step = 'details';
$pendingId = (int)($_SESSION['pending_reg_otp_id'] ?? 0);

$name = trim($_POST['name'] ?? '');
$email = strtolower(trim($_POST['email'] ?? ''));
$phone = trim($_POST['phone'] ?? '');

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? 'send_otp';

    if ($action === 'restart') {
        unset($_SESSION['pending_reg_otp_id']);
        redirect('register.php');
    }

    if ($action === 'send_otp') {
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        $digitsOnly = normalize_phone_digits($phone);

        if (strlen($name) < 2) $errors[] = 'Full name must be at least 2 characters.';
        if (strlen($digitsOnly) < 10 || strlen($digitsOnly) > 15) $errors[] = 'Please enter a valid mobile number (10–15 digits) for SMS OTP.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address or leave it blank.';
        if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters long.';
        if ($password !== $confirm) $errors[] = 'Passwords do not match.';

        if (!$errors) {
            $phoneExists = find_user_by_phone($phone);
            $emailExists = false;
            if ($email !== '') {
                $stmt = $pdo->prepare('SELECT id FROM users WHERE email IS NOT NULL AND LOWER(email) = ? LIMIT 1');
                $stmt->execute([$email]);
                $emailExists = (bool)$stmt->fetch();
            }

            if ($phoneExists) {
                $errors[] = 'An account with this mobile number already exists.';
            } elseif ($emailExists) {
                $errors[] = 'An account with this email address already exists.';
            } else {
                $issued = issue_mobile_otp($phone, $email !== '' ? $email : null, [
                    'purpose' => 'register_customer',
                    'name' => $name,
                    'email' => $email,
                    'phone' => $phone,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                ]);
                if ($issued['success']) {
                    $_SESSION['pending_reg_otp_id'] = $issued['otp_id'];
                    $pendingId = $issued['otp_id'];
                    $step = 'verify_otp';
                    set_flash('info', $issued['message']);
                } else {
                    $errors[] = $issued['message'];
                }
            }
        }
    } elseif ($action === 'resend_otp' && $pendingId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM registration_otps WHERE id = ? AND verified_at IS NULL LIMIT 1');
        $stmt->execute([$pendingId]);
        $row = $stmt->fetch();
        if (!$row) {
            unset($_SESSION['pending_reg_otp_id']);
            set_flash('warning', 'Registration session expired. Please submit your details again.');
            redirect('register.php');
        }
        $data = json_decode($row['payload_json'], true);
        $email = $data['email'] ?? '';
        $phone = $data['phone'];
        $issued = issue_mobile_otp($phone, $email !== '' ? $email : null, $data);
        if ($issued['success']) {
            $_SESSION['pending_reg_otp_id'] = $issued['otp_id'];
            $pendingId = $issued['otp_id'];
            set_flash('success', 'New SMS OTP sent to your mobile number.');
        } else {
            $errors[] = $issued['message'];
        }
        $step = 'verify_otp';
    } elseif ($action === 'verify_otp' && $pendingId > 0) {
        $phoneOtpInput = trim($_POST['phone_otp'] ?? '');

        $res = verify_mobile_otp($pendingId, $phoneOtpInput);
        if (!$res['success']) {
            $errors = $res['errors'];
            if ($res['expired_session']) {
                unset($_SESSION['pending_reg_otp_id']);
                $step = 'details';
            } else {
                $step = 'verify_otp';
            }
        } else {
            $data = $res['payload'];
            $optEmail = !empty($data['email']) ? strtolower(trim((string)$data['email'])) : null;
            $pdo->beginTransaction();
            try {
                if (find_user_by_phone($data['phone'])) {
                    throw new RuntimeException('This mobile number is already registered.');
                }
                if ($optEmail !== null) {
                    $dup = $pdo->prepare('SELECT id FROM users WHERE email IS NOT NULL AND LOWER(email) = ? LIMIT 1');
                    $dup->execute([$optEmail]);
                    if ($dup->fetch()) {
                        throw new RuntimeException('This email address is already registered.');
                    }
                }

                $roleStmt = $pdo->query("SELECT id FROM roles WHERE name = 'customer' LIMIT 1");
                $roleId = (int)($roleStmt->fetchColumn() ?: 2);

                $uIns = $pdo->prepare(
                    'INSERT INTO users (role_id, name, email, password_hash, phone, is_active, email_verified_at, phone_verified_at)
                     VALUES (?, ?, ?, ?, ?, 1, NULL, NOW())'
                );
                $uIns->execute([$roleId, $data['name'], $optEmail, $data['password_hash'], $data['phone']]);
                $userId = (int)$pdo->lastInsertId();

                $pdo->prepare('INSERT INTO customers (user_id, full_name, email, phone) VALUES (?, ?, ?, ?)')
                    ->execute([$userId, $data['name'], $optEmail, $data['phone']]);

                $pdo->prepare('UPDATE registration_otps SET verified_at = NOW() WHERE id = ?')->execute([$pendingId]);
                $pdo->commit();

                unset($_SESSION['pending_reg_otp_id']);

                create_notification(
                    $userId,
                    'Welcome to ' . get_setting('site_name', 'Roast & Reserve') . '!',
                    'Your mobile number is verified. Enjoy 15% off with code WELCOME15.',
                    'success',
                    'shop.php'
                );

                if ($optEmail !== null) {
                    send_app_email(
                        $optEmail,
                        'Welcome to ' . get_setting('site_name', 'Roast & Reserve'),
                        '<p>Hi ' . e($data['name']) . ',</p><p>Your mobile number has been verified and your account is active!</p>'
                    );
                }

                login_user_by_id($userId);
                set_flash('success', 'Mobile number verified! Welcome to ' . get_setting('site_name', 'Roast & Reserve') . '.');
                redirect('account.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Registration failed: ' . $e->getMessage();
                $step = 'verify_otp';
            }
        }
    }
} elseif ($pendingId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM registration_otps WHERE id = ? AND verified_at IS NULL AND expires_at > NOW() LIMIT 1');
    $stmt->execute([$pendingId]);
    $pendingRow = $stmt->fetch();
    if ($pendingRow) {
        $step = 'verify_otp';
        $pData = json_decode($pendingRow['payload_json'], true);
        $email = $pData['email'] ?? '';
        $phone = $pData['phone'] ?? '';
    } else {
        unset($_SESSION['pending_reg_otp_id']);
    }
}

$pageTitle = 'Create Account';
require_once __DIR__ . '/includes/header.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-5">
            <div class="rr-card p-4 p-md-5 shadow-sm">
                <div class="text-center mb-4">
                    <span class="badge rounded-pill bg-warning-subtle text-dark mb-2 px-3 py-2">
                        <?= $step === 'verify_otp' ? 'Step 2 of 2 — Mobile OTP Verification' : 'Step 1 of 2 — Account Details' ?>
                    </span>
                    <h1 class="h3 mb-1">Create Customer Account</h1>
                    <p class="text-muted small mb-0">
                        <?= $step === 'verify_otp'
                            ? 'Enter the SMS OTP sent to your mobile number.'
                            : 'Verify your mobile number via SMS OTP. Email is optional.' ?>
                    </p>
                </div>

                <?php if ($errors): ?>
                    <div class="alert alert-danger py-2 small">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if ($step === 'verify_otp'): ?>
                    <form method="post" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="verify_otp">
                        <div class="mb-4">
                            <label class="form-label fw-semibold small">Mobile Number OTP *</label>
                            <input type="text" name="phone_otp" class="form-control text-center fw-bold fs-5" maxlength="6" pattern="\d{4,6}" required placeholder="Enter SMS OTP" autocomplete="one-time-code" autofocus>
                            <div class="form-text">Dispatched via SMS to <?= e($phone) ?></div>
                        </div>
                        <button type="submit" class="btn btn-coffee w-100 py-2">
                            <i class="bi bi-check2-circle me-2"></i>Verify Mobile OTP &amp; Create Account
                        </button>
                    </form>

                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <form method="post" class="d-inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="resend_otp">
                            <button type="submit" class="btn btn-link btn-sm p-0 text-decoration-none">Resend SMS OTP</button>
                        </form>
                        <form method="post" class="d-inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="restart">
                            <button type="submit" class="btn btn-link btn-sm p-0 text-muted text-decoration-none">Change Mobile Number</button>
                        </form>
                    </div>
                <?php else: ?>
                    <form method="post" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="send_otp">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Full Name *</label>
                            <input type="text" name="name" class="form-control" value="<?= e($name) ?>" required placeholder="Jane Doe">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Mobile Number (for SMS OTP) *</label>
                            <input type="tel" name="phone" class="form-control" value="<?= e($phone) ?>" required placeholder="+919876543210">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Email Address <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="email" name="email" class="form-control" value="<?= e($email) ?>" placeholder="jane@example.com (optional)">
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Password (min 8 chars) *</label>
                                <input type="password" name="password" class="form-control" minlength="8" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Confirm Password *</label>
                                <input type="password" name="confirm_password" class="form-control" minlength="8" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-coffee w-100 py-2 mt-2">
                            <i class="bi bi-phone me-2"></i>Send Mobile OTP
                        </button>
                    </form>
                <?php endif; ?>

                <hr class="my-4">
                <p class="text-center small mb-0">
                    <span class="text-muted">Already have an account?</span>
                    <a href="<?= e(url('login.php')) ?>" class="fw-semibold text-decoration-none ms-1">Sign in</a>
                    <span class="mx-2 text-muted">&bull;</span>
                    <a href="<?= e(url('admin-register.php')) ?>" class="text-muted text-decoration-none">Admin Register</a>
                </p>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

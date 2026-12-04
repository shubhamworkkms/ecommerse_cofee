<?php
/**
 * Admin Registration Page — Mobile SMS OTP Verification (Email Optional, No Email OTP)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/cart_helper.php';

if (!Database::isDatabaseReady() || !has_admin_account()) {
    redirect('setup.php');
}

if (is_logged_in()) {
    if (is_admin()) redirect('admin/index.php');
    if (is_manager()) redirect('manager/index.php');
    redirect('account.php');
}

ensure_optional_email_schema();

$pdo = db();
$errors = [];
$step = 'details';
$pendingId = (int)($_SESSION['pending_admin_otp_id'] ?? 0);

$name = trim($_POST['name'] ?? '');
$username = trim($_POST['username'] ?? '');
$email = strtolower(trim($_POST['email'] ?? ''));
$phone = trim($_POST['phone'] ?? '');
$inviteCode = trim($_POST['invite_code'] ?? '');

if (is_post()) {
    require_csrf();
    $action = $_POST['action'] ?? 'send_otp';

    if ($action === 'restart') {
        unset($_SESSION['pending_admin_otp_id']);
        redirect('admin-register.php');
    }

    if ($action === 'send_otp') {
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        $digitsOnly = normalize_phone_digits($phone);

        if (strlen($name) < 2) $errors[] = 'Full name must be at least 2 characters.';
        if (strlen($digitsOnly) < 10 || strlen($digitsOnly) > 15) $errors[] = 'Please enter a valid mobile number (10–15 digits) for SMS OTP.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address or leave it blank.';
        if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters.';
        if ($password !== $confirm) $errors[] = 'Passwords do not match.';

        $configuredInvite = trim(get_setting('admin_invite_code', ''));
        if ($inviteCode !== '' && ($configuredInvite === '' || !hash_equals($configuredInvite, $inviteCode))) {
            $errors[] = 'Invalid Manager Invite Code. Leave blank to request Manager approval, or enter the correct code.';
        }

        if (!$errors) {
            $phoneExists = find_user_by_phone($phone);
            $emailExists = false;
            if ($email !== '') {
                $stmt = $pdo->prepare('SELECT id FROM users WHERE email IS NOT NULL AND LOWER(email) = ? LIMIT 1');
                $stmt->execute([$email]);
                $emailExists = (bool)$stmt->fetch();
            }
            $userExists = false;
            if ($username !== '') {
                $stmt = $pdo->prepare('SELECT id FROM users WHERE username IS NOT NULL AND LOWER(username) = LOWER(?) LIMIT 1');
                $stmt->execute([$username]);
                $userExists = (bool)$stmt->fetch();
            }

            if ($phoneExists || $emailExists || $userExists) {
                $errors[] = 'An account with this mobile number, email, or login ID already exists.';
            } else {
                $issued = issue_mobile_otp($phone, $email !== '' ? $email : null, [
                    'purpose' => 'register_admin',
                    'name' => $name,
                    'username' => $username,
                    'email' => $email,
                    'phone' => $phone,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'invite_code' => $inviteCode,
                ]);
                if ($issued['success']) {
                    $_SESSION['pending_admin_otp_id'] = $issued['otp_id'];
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
            unset($_SESSION['pending_admin_otp_id']);
            set_flash('warning', 'Session expired. Please start again.');
            redirect('admin-register.php');
        }
        $data = json_decode($row['payload_json'], true);
        $email = $data['email'] ?? '';
        $phone = $data['phone'];
        $issued = issue_mobile_otp($phone, $email !== '' ? $email : null, $data);
        if ($issued['success']) {
            $_SESSION['pending_admin_otp_id'] = $issued['otp_id'];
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
                unset($_SESSION['pending_admin_otp_id']);
                $step = 'details';
            } else {
                $step = 'verify_otp';
            }
        } else {
            $data = $res['payload'];
            $optEmail = !empty($data['email']) ? strtolower(trim((string)$data['email'])) : null;
            $configuredInvite = trim(get_setting('admin_invite_code', ''));
            $instantApprove = $configuredInvite !== '' && !empty($data['invite_code']) && hash_equals($configuredInvite, $data['invite_code']);
            $isActive = $instantApprove ? 1 : 0;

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

                $uIns = $pdo->prepare(
                    'INSERT INTO users (role_id, name, username, email, password_hash, phone, is_active, email_verified_at, phone_verified_at)
                     VALUES (1, ?, ?, ?, ?, ?, ?, NULL, NOW())'
                );
                $uIns->execute([
                    $data['name'],
                    $data['username'] !== '' ? $data['username'] : null,
                    $optEmail,
                    $data['password_hash'],
                    $data['phone'],
                    $isActive,
                ]);
                $newAdminId = (int)$pdo->lastInsertId();
                $pdo->prepare('UPDATE registration_otps SET verified_at = NOW() WHERE id = ?')->execute([$pendingId]);
                $pdo->commit();

                unset($_SESSION['pending_admin_otp_id']);

                if ($instantApprove) {
                    login_user_by_id($newAdminId);
                    set_flash('success', 'Admin account verified and activated! Welcome to the Admin Dashboard.');
                    redirect('admin/index.php');
                }

                $contactLabel = $optEmail ?: $data['phone'];
                notify_managers(
                    'New Admin Registration Awaiting Approval',
                    "{$data['name']} ({$contactLabel}) registered as an Admin and awaits activation.",
                    'warning',
                    'manager/admins.php'
                );
                set_flash('info', 'Admin registration verified! Your account is awaiting Manager approval in Manager Portal → Manage Admins.');
                redirect('login.php?admin=1');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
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
        unset($_SESSION['pending_admin_otp_id']);
    }
}

$pageTitle = 'Admin Registration';
require_once __DIR__ . '/includes/header.php';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-5">
            <div class="rr-card p-4 p-md-5 shadow-sm">
                <div class="text-center mb-4">
                    <span class="badge rounded-pill bg-dark mb-2 px-3 py-2">
                        <?= $step === 'verify_otp' ? 'Step 2 of 2 — Mobile OTP Verification' : 'Administrator Registration' ?>
                    </span>
                    <h1 class="h3 mb-1">Register Admin Account</h1>
                    <p class="text-muted small mb-0">
                        Verify your mobile number via SMS OTP (email is optional). Accounts activate immediately with a Manager Invite Code or await Manager approval.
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
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="verify_otp">
                        <div class="mb-4">
                            <label class="form-label fw-semibold small">Mobile Number OTP *</label>
                            <input type="text" name="phone_otp" class="form-control text-center fw-bold fs-5" maxlength="6" pattern="\d{4,6}" required placeholder="Enter SMS OTP" autocomplete="one-time-code" autofocus>
                            <div class="form-text">Dispatched via SMS to <?= e($phone) ?></div>
                        </div>
                        <button type="submit" class="btn btn-dark w-100 py-2">Verify Mobile OTP &amp; Register Admin</button>
                    </form>
                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <form method="post"><input type="hidden" name="action" value="resend_otp"><?= csrf_field() ?><button type="submit" class="btn btn-link btn-sm p-0">Resend SMS OTP</button></form>
                        <form method="post"><input type="hidden" name="action" value="restart"><?= csrf_field() ?><button type="submit" class="btn btn-link btn-sm p-0 text-muted">Start Over</button></form>
                    </div>
                <?php else: ?>
                    <form method="post" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="send_otp">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Full Name *</label>
                            <input type="text" name="name" class="form-control" value="<?= e($name) ?>" required placeholder="Admin Full Name">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Admin Login ID / Username <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="text" name="username" class="form-control" value="<?= e($username) ?>" placeholder="e.g. admin 2">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Mobile Number (for SMS OTP) *</label>
                            <input type="tel" name="phone" class="form-control" value="<?= e($phone) ?>" required placeholder="+919876543210">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Email Address <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="email" name="email" class="form-control" value="<?= e($email) ?>" placeholder="admin@roastandreserve.com (optional)">
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Password (min 8 chars) *</label>
                                <input type="password" name="password" class="form-control" minlength="8" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Confirm Password *</label>
                                <input type="password" name="confirm_password" class="form-control" minlength="8" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Manager Invite Code <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="text" name="invite_code" class="form-control" value="<?= e($inviteCode) ?>" placeholder="Leave blank for Manager approval">
                        </div>
                        <button type="submit" class="btn btn-dark w-100 py-2">
                            <i class="bi bi-phone me-2"></i>Send Mobile OTP
                        </button>
                    </form>
                <?php endif; ?>

                <hr class="my-4">
                <div class="text-center small">
                    <a href="<?= e(url('login.php?admin=1')) ?>" class="fw-semibold text-decoration-none">Admin Sign In</a>
                    <span class="mx-2 text-muted">&bull;</span>
                    <a href="<?= e(url('register.php')) ?>" class="text-muted text-decoration-none">Customer Registration</a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

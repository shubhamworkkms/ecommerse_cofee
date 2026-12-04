<?php
/**
 * Authentication & Session Management
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name(SESSION_NAME);
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => 'Lax',
    ]);
    session_start();
}

start_app_session();

function has_admin_account(): bool
{
    try {
        if (!Database::isDatabaseReady()) {
            return false;
        }
        $stmt = db()->query(
            "SELECT u.id FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE r.name = 'admin' AND u.is_active = 1
             LIMIT 1"
        );
        return $stmt->fetchColumn() !== false;
    } catch (Throwable $e) {
        return false;
    }
}

function current_user(): ?array
{
    static $cachedUser = null;
    static $checked = false;

    if ($checked) {
        return $cachedUser;
    }
    $checked = true;

    $userId = $_SESSION['user_id'] ?? null;
    if (!$userId) {
        return null;
    }

    try {
        $stmt = db()->prepare(
            "SELECT u.*, r.name AS role_name, c.id AS customer_id, c.loyalty_points
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             LEFT JOIN customers c ON c.user_id = u.id
             WHERE u.id = ? LIMIT 1"
        );
        $stmt->execute([(int)$userId]);
        $user = $stmt->fetch();
        if (!$user || (int)$user['is_active'] !== 1) {
            unset($_SESSION['user_id'], $_SESSION['role_name']);
            return null;
        }
        $cachedUser = $user;
        return $cachedUser;
    } catch (Throwable $e) {
        return null;
    }
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    $user = current_user();
    return $user !== null && ($user['role_name'] ?? '') === 'admin';
}

function is_manager(): bool
{
    $user = current_user();
    return $user !== null && ($user['role_name'] ?? '') === 'manager';
}

function require_login(string $redirectTo = 'login.php'): array
{
    $user = current_user();
    if (!$user) {
        if (is_ajax()) {
            json_response(['success' => false, 'message' => 'Please sign in to continue.'], 401);
        }
        $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'] ?? '';
        set_flash('warning', 'Please sign in to access this page.');
        redirect($redirectTo);
    }
    return $user;
}

function require_admin(): array
{
    if (!Database::isDatabaseReady() || !has_admin_account()) {
        redirect('setup.php');
    }
    $user = current_user();
    if (!$user) {
        if (is_ajax()) {
            json_response(['success' => false, 'message' => 'Admin authentication required.'], 401);
        }
        $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'] ?? '';
        set_flash('warning', 'Please sign in with an administrator account.');
        redirect('login.php?admin=1');
    }
    if (($user['role_name'] ?? '') !== 'admin') {
        if (is_ajax()) {
            json_response(['success' => false, 'message' => 'Access denied. Administrator privileges required.'], 403);
        }
        set_flash('error', 'Access denied. Administrator privileges required.');
        redirect(is_manager() ? 'manager/index.php' : 'index.php');
    }
    return $user;
}

function require_manager(): array
{
    if (!Database::isDatabaseReady()) {
        redirect('setup.php');
    }
    $user = current_user();
    if (!$user) {
        if (is_ajax()) {
            json_response(['success' => false, 'message' => 'Manager authentication required.'], 401);
        }
        $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'] ?? '';
        set_flash('warning', 'Please sign in with a Manager account.');
        redirect('login.php?manager=1');
    }
    if (($user['role_name'] ?? '') !== 'manager') {
        if (is_ajax()) {
            json_response(['success' => false, 'message' => 'Access denied. Manager privileges required.'], 403);
        }
        set_flash('error', 'Access denied. Manager privileges required.');
        redirect(is_admin() ? 'admin/index.php' : 'index.php');
    }
    return $user;
}

function login_user_by_id(int $userId): void
{
    $guestSessionId = session_id();
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;

    $stmt = db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
    $stmt->execute([$userId]);

    // Merge guest session cart into user cart
    merge_guest_cart_to_user($guestSessionId, $userId);
}

function merge_guest_cart_to_user(string $guestSessionId, int $userId): void
{
    if ($guestSessionId === '') {
        return;
    }
    try {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT id, coupon_id FROM carts WHERE session_id = ? AND user_id IS NULL LIMIT 1');
        $stmt->execute([$guestSessionId]);
        $guestCart = $stmt->fetch();
        if (!$guestCart) {
            return;
        }

        $stmt = $pdo->prepare('SELECT id, coupon_id FROM carts WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $userCart = $stmt->fetch();

        if (!$userCart) {
            $upd = $pdo->prepare('UPDATE carts SET user_id = ?, session_id = NULL WHERE id = ?');
            $upd->execute([$userId, $guestCart['id']]);
            return;
        }

        // Merge items from guest cart into existing user cart
        $items = $pdo->prepare('SELECT product_id, quantity FROM cart_items WHERE cart_id = ?');
        $items->execute([$guestCart['id']]);
        foreach ($items->fetchAll() as $item) {
            $existing = $pdo->prepare('SELECT id, quantity FROM cart_items WHERE cart_id = ? AND product_id = ?');
            $existing->execute([$userCart['id'], $item['product_id']]);
            $row = $existing->fetch();
            if ($row) {
                $upd = $pdo->prepare('UPDATE cart_items SET quantity = quantity + ? WHERE id = ?');
                $upd->execute([$item['quantity'], $row['id']]);
            } else {
                $ins = $pdo->prepare('INSERT INTO cart_items (cart_id, product_id, quantity) VALUES (?, ?, ?)');
                $ins->execute([$userCart['id'], $item['product_id'], $item['quantity']]);
            }
        }

        if (!$userCart['coupon_id'] && $guestCart['coupon_id']) {
            $pdo->prepare('UPDATE carts SET coupon_id = ? WHERE id = ?')->execute([$guestCart['coupon_id'], $userCart['id']]);
        }

        $pdo->prepare('DELETE FROM carts WHERE id = ?')->execute([$guestCart['id']]);
    } catch (Throwable $e) {
        // Ignore cart merge errors safely
    }
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Ensure users/customers/registration_otps allow optional NULL email addresses.
 */
function ensure_optional_email_schema(): void
{
    if (!empty($_SESSION['_opt_email_schema_ok'])) {
        return;
    }
    try {
        $pdo = db();
        $pdo->exec('ALTER TABLE users MODIFY email VARCHAR(180) DEFAULT NULL');
        $pdo->exec('ALTER TABLE customers MODIFY email VARCHAR(180) DEFAULT NULL');
        $pdo->exec('ALTER TABLE registration_otps MODIFY email VARCHAR(180) DEFAULT NULL');
        $pdo->exec("ALTER TABLE registration_otps MODIFY email_otp_hash VARCHAR(255) NOT NULL DEFAULT ''");
        $_SESSION['_opt_email_schema_ok'] = 1;
    } catch (Throwable $e) {
    }
}

function normalize_phone_digits(string $phone): string
{
    return preg_replace('/\D+/', '', $phone) ?? '';
}

function find_user_by_phone(string $phone): ?array
{
    $cleanPhone = trim($phone);
    $digits = normalize_phone_digits($cleanPhone);
    if ($cleanPhone === '' || $digits === '') {
        return null;
    }

    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT u.*, r.name AS role_name
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         WHERE u.phone = ? LIMIT 1"
    );
    $stmt->execute([$cleanPhone]);
    $exact = $stmt->fetch();
    if ($exact) {
        return $exact;
    }

    $tail = strlen($digits) > 10 ? substr($digits, -10) : $digits;
    $all = $pdo->query(
        "SELECT u.*, r.name AS role_name
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         WHERE u.phone IS NOT NULL AND u.phone <> ''"
    );
    foreach ($all as $row) {
        $rowDigits = normalize_phone_digits((string)$row['phone']);
        if ($rowDigits === '') {
            continue;
        }
        $rowTail = strlen($rowDigits) > 10 ? substr($rowDigits, -10) : $rowDigits;
        if ($rowDigits === $digits || (strlen($tail) >= 10 && $rowTail === $tail)) {
            return $row;
        }
    }
    return null;
}

function find_user_by_login_identifier(string $identifier): ?array
{
    $lookup = strtolower(trim($identifier));
    if ($lookup === '') {
        return null;
    }

    $stmt = db()->prepare(
        "SELECT u.*, r.name AS role_name
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         WHERE (u.email IS NOT NULL AND LOWER(u.email) = ?)
            OR (u.username IS NOT NULL AND LOWER(u.username) = ?)
         LIMIT 1"
    );
    $stmt->execute([$lookup, $lookup]);
    $user = $stmt->fetch();
    if ($user) {
        return $user;
    }

    return find_user_by_phone($identifier);
}

/**
 * Mobile SMS OTP Issuer (2Factor.in AUTOGEN SMS or local SMS fallback)
 */
function issue_mobile_otp(string $phone, ?string $email, array $payload): array
{
    ensure_optional_email_schema();
    $pdo = db();
    $expiresAt = date('Y-m-d H:i:s', time() + 600);
    $siteName = get_setting('site_name', 'Roast & Reserve');
    $cleanEmail = ($email !== null && trim($email) !== '') ? strtolower(trim($email)) : null;

    $useTwoFactor = get_setting('enable_twofactor', '0') === '1' && trim(get_setting('twofactor_api_key', '')) !== '';
    $phoneSessionId = null;
    $phoneOtpHash = '';

    if ($useTwoFactor) {
        $smsRes = twofactor_send_otp($phone);
        if (!$smsRes['success']) {
            return ['success' => false, 'otp_id' => 0, 'message' => $smsRes['message']];
        }
        $phoneSessionId = $smsRes['session_id'];
    } else {
        $phoneOtp = (string)random_int(100000, 999999);
        $phoneOtpHash = password_hash($phoneOtp, PASSWORD_DEFAULT);
        send_app_sms($phone, "{$siteName}: Your verification OTP is {$phoneOtp}. Valid for 10 minutes.");
    }

    $pdo->prepare('DELETE FROM registration_otps WHERE phone = ?')->execute([$phone]);
    $ins = $pdo->prepare(
        'INSERT INTO registration_otps (email, phone, email_otp_hash, phone_otp_hash, phone_otp_session_id, payload_json, expires_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([
        $cleanEmail,
        $phone,
        '',
        $phoneOtpHash,
        $phoneSessionId,
        json_encode($payload, JSON_UNESCAPED_UNICODE),
        $expiresAt,
    ]);

    return [
        'success' => true,
        'otp_id' => (int)$pdo->lastInsertId(),
        'message' => 'SMS OTP sent to your mobile number.',
    ];
}

/**
 * Mobile SMS OTP Verifier (2Factor.in SMS VERIFY or local hash)
 */
function verify_mobile_otp(int $otpId, string $phoneOtpInput): array
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM registration_otps WHERE id = ? AND verified_at IS NULL LIMIT 1');
    $stmt->execute([$otpId]);
    $row = $stmt->fetch();

    if (!$row) {
        return ['success' => false, 'expired_session' => true, 'errors' => ['OTP session not found or already used. Please request a new OTP.']];
    }
    if (strtotime($row['expires_at']) < time()) {
        return ['success' => false, 'expired_session' => false, 'errors' => ['Mobile OTP has expired. Please click Resend OTP.']];
    }
    if ((int)$row['attempts'] >= 5) {
        return ['success' => false, 'expired_session' => true, 'errors' => ['Too many failed OTP attempts. Please start again.']];
    }

    $errors = [];
    if (!empty($row['phone_otp_session_id']) && get_setting('enable_twofactor', '0') === '1') {
        $verifyRes = twofactor_verify_otp($row['phone_otp_session_id'], $phoneOtpInput);
        if (!$verifyRes['success']) {
            $errors[] = 'Mobile OTP verification failed: ' . $verifyRes['message'];
        }
    } else {
        if ($row['phone_otp_hash'] === '' || !password_verify(trim($phoneOtpInput), $row['phone_otp_hash'])) {
            $errors[] = 'Mobile OTP is incorrect.';
        }
    }

    if ($errors) {
        $pdo->prepare('UPDATE registration_otps SET attempts = attempts + 1 WHERE id = ?')->execute([$otpId]);
        return ['success' => false, 'expired_session' => false, 'errors' => $errors];
    }

    return [
        'success' => true,
        'row' => $row,
        'payload' => json_decode($row['payload_json'], true),
    ];
}

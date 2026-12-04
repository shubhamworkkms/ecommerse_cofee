<?php
/**
 * Core Helper & Security Functions
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    $path = ltrim($path, '/');
    return BASE_URL . ($path !== '' ? '/' . $path : '');
}

function img_url(?string $path, string $fallback = 'assets/img/placeholder-coffee.svg'): string
{
    if (!$path) {
        return url($fallback);
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $clean = ltrim($path, '/');
    $fullPath = ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
    if (!file_exists($fullPath)) {
        return url($fallback);
    }
    $segments = array_map('rawurlencode', explode('/', $clean));
    return BASE_URL . '/' . implode('/', $segments);
}

function redirect(string $path): void
{
    $target = preg_match('#^https?://#i', $path) ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function is_ajax(): bool
{
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $xhr = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
    return strtolower($xhr) === 'xmlhttprequest' || strpos($accept, 'application/json') !== false;
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function get_json_input(): array
{
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

// CSRF Protection
function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION[CSRF_TOKEN_KEY])) {
        $_SESSION[CSRF_TOKEN_KEY] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_TOKEN_KEY];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $token = null): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $expected = $_SESSION[CSRF_TOKEN_KEY] ?? '';
    if ($expected === '') {
        return false;
    }
    $provided = $token ?? ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    return is_string($provided) && hash_equals($expected, $provided);
}

function require_csrf(): void
{
    if (!verify_csrf()) {
        if (is_ajax()) {
            json_response(['success' => false, 'message' => 'Invalid or expired security token. Please refresh the page.'], 419);
        }
        set_flash('error', 'Security token expired. Please try submitting the form again.');
        redirect($_SERVER['HTTP_REFERER'] ?? 'index.php');
    }
}

// Flash Messaging
function set_flash(string $type, string $message): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return $flashes;
}

// Settings Helpers
function get_all_settings(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $defaults = [
        'site_name' => 'Roast & Reserve',
        'site_tagline' => 'Small-Batch Artisan Coffee & Brewing Gear',
        'site_email' => 'hello@roastandreserve.local',
        'site_phone' => '+1 (555) 234-8910',
        'site_address' => '742 Roastery Lane, Artisan Quarter, Seattle, WA 98101',
        'currency_code' => 'USD',
        'currency_symbol' => '$',
        'tax_rate' => '8.5',
        'tax_label' => 'Sales Tax',
        'shipping_flat_rate' => '6.99',
        'free_shipping_threshold' => '60.00',
        'low_stock_threshold' => '10',
        'enable_cod' => '1',
        'enable_upi' => '1',
        'upi_id' => 'roastandreserve@upi',
        'upi_instructions' => 'Pay via any UPI app (GPay, PhonePe, Paytm) or bank transfer and enter your 12-digit UTR / Reference ID.',
        'enable_stripe' => '0',
        'stripe_publishable_key' => '',
        'stripe_secret_key' => '',
        'enable_razorpay' => '0',
        'razorpay_key_id' => '',
        'razorpay_key_secret' => '',
        'mail_from_name' => 'Roast & Reserve',
        'mail_from_email' => 'no-reply@roastandreserve.local',
        'enable_php_mail' => '0',
        'otp_sandbox_mode' => '0',
        'enable_twofactor' => '0',
        'twofactor_api_key' => '',
        'twofactor_template' => 'OTP1',
        'enable_smtp' => '0',
        'smtp_host' => 'smtp-relay.brevo.com',
        'smtp_port' => '587',
        'smtp_encryption' => 'tls',
        'smtp_username' => '',
        'smtp_password' => '',
        'email_otp_api_key' => '',
        'emailjs_service_id' => '',
        'emailjs_template_id' => '',
        'emailjs_private_key' => '',
        'twilio_sid' => '',
        'twilio_token' => '',
        'twilio_from' => '',
        'admin_invite_code' => '',
    ];
    try {
        $rows = db()->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
        foreach ($rows as $row) {
            $defaults[$row['setting_key']] = (string)$row['setting_value'];
        }
    } catch (Throwable $e) {
        // Table may not exist prior to setup
    }
    $cache = $defaults;
    return $cache;
}

function get_setting(string $key, string $default = ''): string
{
    $all = get_all_settings();
    return $all[$key] ?? $default;
}

function set_setting(string $key, string $value, string $group = 'general'): void
{
    $stmt = db()->prepare(
        'INSERT INTO settings (setting_key, setting_value, setting_group) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), setting_group = VALUES(setting_group)'
    );
    $stmt->execute([$key, $value, $group]);
}

function format_price(float|int|string $amount): string
{
    $symbol = get_setting('currency_symbol', '$');
    $val = (float)$amount;
    if ($val < 0) {
        return '-' . $symbol . number_format(abs($val), 2);
    }
    return $symbol . number_format($val, 2);
}

function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim((string)$text, '-') ?: 'item-' . uniqid();
}

function ensure_unique_slug(string $table, string $slug, ?int $excludeId = null): string
{
    $allowed = ['categories', 'products'];
    if (!in_array($table, $allowed, true)) {
        return $slug;
    }
    $base = $slug;
    $i = 1;
    while (true) {
        $sql = "SELECT id FROM {$table} WHERE slug = ?";
        $params = [$slug];
        if ($excludeId !== null) {
            $sql .= " AND id != ?";
            $params[] = $excludeId;
        }
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        if (!$stmt->fetch()) {
            return $slug;
        }
        $slug = $base . '-' . $i++;
    }
}

function paginate(int $total, int $perPage, int $currentPage): array
{
    $totalPages = max(1, (int)ceil($total / max(1, $perPage)));
    $currentPage = max(1, min($currentPage, $totalPages));
    $offset = ($currentPage - 1) * $perPage;
    return [
        'total' => $total,
        'per_page' => $perPage,
        'current_page' => $currentPage,
        'total_pages' => $totalPages,
        'offset' => $offset,
    ];
}

function upload_image(array $file, string $subdir = 'products'): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    if (($file['size'] ?? 0) > MAX_UPLOAD_BYTES) {
        throw new RuntimeException('Image exceeds the 5 MB size limit.');
    }
    $tmp = $file['tmp_name'] ?? '';
    if (!$tmp || !is_uploaded_file($tmp)) {
        throw new RuntimeException('Invalid uploaded file.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp);
    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    if (!isset($allowedMimes[$mime])) {
        throw new RuntimeException('Unsupported image format. Allowed: JPG, PNG, WebP, GIF.');
    }

    $ext = $allowedMimes[$mime];
    $safeDir = preg_replace('/[^a-z0-9_-]/i', '', $subdir) ?: 'misc';
    $targetDir = UPLOAD_PATH . DIRECTORY_SEPARATOR . $safeDir;
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    $filename = bin2hex(random_bytes(12)) . '.' . $ext;
    $destination = $targetDir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($tmp, $destination)) {
        throw new RuntimeException('Failed to save uploaded image.');
    }

    return 'uploads/' . $safeDir . '/' . $filename;
}

function create_notification(int $userId, string $title, string $message, string $type = 'info', ?string $link = null): void
{
    try {
        $stmt = db()->prepare(
            'INSERT INTO notifications (user_id, title, message, type, link) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $title, $message, $type, $link]);
    } catch (Throwable $e) {
        // Ignore non-critical notification failures
    }
}

function notify_admins(string $title, string $message, string $type = 'info', ?string $link = null): void
{
    try {
        $admins = db()->query(
            "SELECT u.id FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.name = 'admin' AND u.is_active = 1"
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach ($admins as $adminId) {
            create_notification((int)$adminId, $title, $message, $type, $link);
        }
    } catch (Throwable $e) {
        // Non-fatal
    }
}

function notify_managers(string $title, string $message, string $type = 'info', ?string $link = null): void
{
    try {
        $managers = db()->query(
            "SELECT u.id FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.name = 'manager' AND u.is_active = 1"
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach ($managers as $mgrId) {
            create_notification((int)$mgrId, $title, $message, $type, $link);
        }
    } catch (Throwable $e) {
        // Non-fatal
    }
}

function send_smtp_email(string $to, string $subject, string $htmlBody, string $fromName, string $fromEmail): array
{
    $host = trim(get_setting('smtp_host', ''));
    $port = (int)get_setting('smtp_port', '587');
    $enc = strtolower(trim(get_setting('smtp_encryption', 'tls')));
    $user = trim(get_setting('smtp_username', ''));
    $pass = trim(get_setting('smtp_password', ''));

    if ($host === '' || $user === '' || $pass === '') {
        return ['success' => false, 'error' => 'SMTP host, username, or password missing.'];
    }

    $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $sock = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT);
    if (!$sock) {
        return ['success' => false, 'error' => "SMTP connect failed: {$errstr} ({$errno})"];
    }
    stream_set_timeout($sock, 15);

    $readResp = function () use ($sock): string {
        $out = '';
        while (($line = fgets($sock, 515)) !== false) {
            $out .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return $out;
    };
    $sendCmd = function (string $cmd, array $okCodes) use ($sock, $readResp): string {
        fwrite($sock, $cmd . "\r\n");
        $resp = $readResp();
        $code = (int)substr($resp, 0, 3);
        if (!in_array($code, $okCodes, true)) {
            throw new RuntimeException(trim($resp));
        }
        return $resp;
    };

    try {
        $greeting = $readResp();
        if ((int)substr($greeting, 0, 3) !== 220) {
            throw new RuntimeException(trim($greeting));
        }
        $ehloHost = $_SERVER['SERVER_NAME'] ?? 'localhost';
        $sendCmd("EHLO {$ehloHost}", [250]);

        if ($enc === 'tls') {
            $sendCmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('Failed to enable STARTTLS encryption.');
            }
            $sendCmd("EHLO {$ehloHost}", [250]);
        }

        $sendCmd('AUTH LOGIN', [334]);
        $sendCmd(base64_encode($user), [334]);
        $sendCmd(base64_encode($pass), [235]);
        $sendCmd("MAIL FROM:<{$fromEmail}>", [250]);
        $sendCmd("RCPT TO:<{$to}>", [250, 251]);
        $sendCmd('DATA', [354]);

        $encodedSubj = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $headers = [
            "Date: " . date('r'),
            "From: {$fromName} <{$fromEmail}>",
            "To: <{$to}>",
            "Subject: {$encodedSubj}",
            "MIME-Version: 1.0",
            "Content-Type: text/html; charset=UTF-8",
            "Content-Transfer-Encoding: base64",
        ];
        $bodyB64 = chunk_split(base64_encode($htmlBody));
        $msg = implode("\r\n", $headers) . "\r\n\r\n" . $bodyB64 . "\r\n.";
        $sendCmd($msg, [250]);
        fwrite($sock, "QUIT\r\n");
        fclose($sock);
        return ['success' => true, 'error' => null];
    } catch (Throwable $e) {
        @fclose($sock);
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

function send_app_email(string $to, string $subject, string $htmlBody): bool
{
    $fromName = get_setting('mail_from_name', 'Roast & Reserve');
    $fromEmail = get_setting('mail_from_email', 'no-reply@roastandreserve.local');
    $useSmtp = get_setting('enable_smtp', '0') === '1';
    $usePhpMail = get_setting('enable_php_mail', '0') === '1';

    $status = 'logged';
    $errorMsg = null;

    if ($useSmtp) {
        $smtpRes = send_smtp_email($to, $subject, $htmlBody, $fromName, $fromEmail);
        $status = $smtpRes['success'] ? 'sent' : 'failed';
        $errorMsg = $smtpRes['error'];
    } elseif ($usePhpMail) {
        $headers = [
            'MIME-Version: 1.0',
            'Content-type: text/html; charset=UTF-8',
            'From: ' . $fromName . ' <' . $fromEmail . '>',
        ];
        $ok = @mail($to, $subject, $htmlBody, implode("\r\n", $headers));
        $status = $ok ? 'sent' : 'failed';
        if (!$ok) {
            $errorMsg = 'PHP mail() returned false. Check SMTP configuration.';
        }
    }

    try {
        $stmt = db()->prepare(
            'INSERT INTO email_logs (recipient_email, subject, body, status, error_message) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$to, $subject, $htmlBody, $status, $errorMsg]);
    } catch (Throwable $e) {
        // Ignore if table unavailable
    }

    return $status !== 'failed';
}

function send_app_sms(string $phone, string $message): bool
{
    $sid = trim(get_setting('twilio_sid', ''));
    $token = trim(get_setting('twilio_token', ''));
    $from = trim(get_setting('twilio_from', ''));

    $status = 'logged';
    $errorMsg = null;

    if ($sid !== '' && $token !== '' && $from !== '') {
        $ch = curl_init("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_USERPWD => $sid . ':' . $token,
            CURLOPT_POSTFIELDS => http_build_query([
                'To' => $phone,
                'From' => $from,
                'Body' => $message,
            ]),
            CURLOPT_TIMEOUT => 15,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($resp !== false && $code < 400) {
            $status = 'sent';
        } else {
            $status = 'failed';
            $errorMsg = $err ?: (string)$resp;
        }
    }

    try {
        db()->prepare(
            'INSERT INTO sms_logs (recipient_phone, message, status, error_message) VALUES (?, ?, ?, ?)'
        )->execute([$phone, $message, $status, $errorMsg]);
    } catch (Throwable $e) {
    }

    return $status !== 'failed';
}

/**
 * 2Factor.in SMS OTP: Step 1 - Generate & Send OTP to Mobile
 */
function twofactor_send_otp(string $phone): array
{
    $apiKey = trim(get_setting('twofactor_api_key', ''));
    if ($apiKey === '') {
        return ['success' => false, 'session_id' => null, 'message' => '2Factor API key is not configured.'];
    }

    // Format phone: keep leading + if present, otherwise digits
    $cleanPhone = preg_replace('/[^\d+]/', '', $phone);
    if ($cleanPhone === '') {
        return ['success' => false, 'session_id' => null, 'message' => 'Invalid mobile number.'];
    }

    $template = trim(get_setting('twofactor_template', 'OTP1'));
    $url = 'https://2factor.in/API/V1/' . rawurlencode($apiKey) . '/SMS/' . rawurlencode($cleanPhone) . '/AUTOGEN'
        . ($template !== '' ? '/' . rawurlencode($template) : '');
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    $resp = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data = is_string($resp) ? json_decode($resp, true) : null;
    $ok = ($resp !== false && $code < 400 && is_array($data) && ($data['Status'] ?? '') === 'Success' && !empty($data['Details']));

    try {
        db()->prepare(
            'INSERT INTO sms_logs (recipient_phone, message, status, error_message) VALUES (?, ?, ?, ?)'
        )->execute([
            $cleanPhone,
            $ok ? '2Factor AUTOGEN OTP dispatched (Session: ' . $data['Details'] . ')' : '2Factor AUTOGEN OTP request failed',
            $ok ? 'sent' : 'failed',
            $ok ? null : ($err ?: (string)($data['Details'] ?? $resp)),
        ]);
    } catch (Throwable $e) {
    }

    if (!$ok) {
        return [
            'success' => false,
            'session_id' => null,
            'message' => 'Mobile OTP dispatch failed: ' . ($data['Details'] ?? ($err ?: 'Gateway error')),
        ];
    }

    return [
        'success' => true,
        'session_id' => (string)$data['Details'],
        'message' => 'OTP sent to your mobile number.',
    ];
}

/**
 * 2Factor.in SMS OTP: Step 2 - Verify OTP Entered by User
 */
function twofactor_verify_otp(string $sessionId, string $otp): array
{
    $apiKey = trim(get_setting('twofactor_api_key', ''));
    if ($apiKey === '' || $sessionId === '') {
        return ['success' => false, 'message' => 'Mobile OTP session or API key missing.'];
    }
    $otpClean = preg_replace('/\D+/', '', $otp);
    if ($otpClean === '') {
        return ['success' => false, 'message' => 'Please enter a valid numeric mobile OTP.'];
    }

    $url = 'https://2factor.in/API/V1/' . rawurlencode($apiKey) . '/SMS/VERIFY/' . rawurlencode($sessionId) . '/' . rawurlencode($otpClean);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    $resp = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data = is_string($resp) ? json_decode($resp, true) : null;
    if ($resp !== false && $code < 400 && is_array($data) && ($data['Status'] ?? '') === 'Success') {
        return ['success' => true, 'message' => (string)($data['Details'] ?? 'OTP Matched')];
    }

    return [
        'success' => false,
        'message' => (string)($data['Details'] ?? ($err ?: 'Mobile OTP did not match.')),
    ];
}

/**
 * Email OTP Dispatch (SMTP / Brevo API / EmailJS API)
 * Returns ['success' => bool, 'message' => string] so callers never silently fake email delivery.
 */
function send_email_otp(string $toEmail, string $toName, string $otp, string $subject): array
{
    $publicKey = trim(get_setting('email_otp_api_key', ''));
    $serviceId = trim(get_setting('emailjs_service_id', ''));
    $templateId = trim(get_setting('emailjs_template_id', ''));
    $privateKey = trim(get_setting('emailjs_private_key', ''));
    $siteName = get_setting('site_name', 'Roast & Reserve');
    $fromName = get_setting('mail_from_name', $siteName);
    $fromEmail = get_setting('mail_from_email', 'no-reply@roastandreserve.local');
    $htmlBody = "<p>Hi " . e($toName) . ",</p><p>Your 6-digit email verification OTP is: <strong style=\"font-size:20px;\">{$otp}</strong></p><p>This code expires in 10 minutes.</p>";

    // 1. SMTP (Brevo / Gmail) if enabled
    if (get_setting('enable_smtp', '0') === '1') {
        $smtpRes = send_smtp_email($toEmail, $subject, $htmlBody, $fromName, $fromEmail);
        try {
            db()->prepare(
                'INSERT INTO email_logs (recipient_email, subject, body, status, error_message) VALUES (?, ?, ?, ?, ?)'
            )->execute([$toEmail, $subject, 'SMTP OTP dispatch', $smtpRes['success'] ? 'sent' : 'failed', $smtpRes['error']]);
        } catch (Throwable $e) {
        }
        return [
            'success' => $smtpRes['success'],
            'message' => $smtpRes['success'] ? 'Email OTP sent via SMTP.' : ('SMTP Email failed: ' . $smtpRes['error']),
        ];
    }

    // 2. Brevo v3 HTTP API if key starts with xkeysib-
    if ($publicKey !== '' && stripos($publicKey, 'xkeysib-') === 0) {
        $payload = [
            'sender' => ['name' => $fromName, 'email' => $fromEmail],
            'to' => [['email' => $toEmail, 'name' => $toName]],
            'subject' => $subject,
            'htmlContent' => $htmlBody,
        ];
        $ch = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'api-key: ' . $publicKey],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 20,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $ok = ($resp !== false && $code >= 200 && $code < 300);
        try {
            db()->prepare(
                'INSERT INTO email_logs (recipient_email, subject, body, status, error_message) VALUES (?, ?, ?, ?, ?)'
            )->execute([$toEmail, $subject, 'Brevo API OTP dispatch', $ok ? 'sent' : 'failed', $ok ? null : ($err ?: (string)$resp)]);
        } catch (Throwable $e) {
        }
        return [
            'success' => $ok,
            'message' => $ok ? 'Email OTP sent via Brevo API.' : ('Brevo API error: ' . ($err ?: (string)$resp)),
        ];
    }

    // 3. EmailJS REST API if Public Key + Service ID + Template ID are configured
    if ($publicKey !== '' && $serviceId !== '' && $templateId !== '') {
        $payload = [
            'service_id' => $serviceId,
            'template_id' => $templateId,
            'user_id' => $publicKey,
            'template_params' => [
                'to_email' => $toEmail,
                'email' => $toEmail,
                'to_name' => $toName,
                'otp' => $otp,
                'passcode' => $otp,
                'site_name' => $siteName,
                'message' => "Your {$siteName} verification OTP is {$otp}. Valid for 10 minutes.",
            ],
        ];
        if ($privateKey !== '') {
            $payload['accessToken'] = $privateKey;
        }

        $ch = curl_init('https://api.emailjs.com/api/v1.0/email/send');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 20,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        $ok = ($resp !== false && $code >= 200 && $code < 300);
        try {
            db()->prepare(
                'INSERT INTO email_logs (recipient_email, subject, body, status, error_message) VALUES (?, ?, ?, ?, ?)'
            )->execute([
                $toEmail,
                $subject,
                'EmailJS OTP dispatched',
                $ok ? 'sent' : 'failed',
                $ok ? null : ($err ?: (string)$resp),
            ]);
        } catch (Throwable $e) {
        }
        return [
            'success' => $ok,
            'message' => $ok ? 'Email OTP sent via EmailJS.' : ('EmailJS error: ' . ($err ?: (string)$resp)),
        ];
    }

    // 4. PHP mail() if explicitly enabled
    if (get_setting('enable_php_mail', '0') === '1') {
        $sent = send_app_email($toEmail, $subject, $htmlBody);
        return [
            'success' => $sent,
            'message' => $sent ? 'Email OTP sent via mail().' : 'PHP mail() failed.',
        ];
    }

    // Not configured yet: log and surface clear configuration error
    try {
        db()->prepare(
            'INSERT INTO email_logs (recipient_email, subject, body, status, error_message) VALUES (?, ?, ?, ?, ?)'
        )->execute([$toEmail, $subject, 'Email OTP not sent (provider incomplete)', 'failed', 'Configure SMTP (Brevo/Gmail) or EmailJS Service ID + Template ID in Admin -> Settings']);
    } catch (Throwable $e) {
    }
    return [
        'success' => false,
        'message' => 'Email OTP could not be sent: configure Brevo/Gmail SMTP credentials or EmailJS Service ID & Template ID in Admin → Settings.',
    ];
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'Pending'          => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
        'Confirmed'        => 'bg-info-subtle text-info-emphasis border border-info-subtle',
        'Processing'       => 'bg-primary-subtle text-primary-emphasis border border-primary-subtle',
        'Packed'           => 'bg-primary-subtle text-primary-emphasis border border-primary-subtle',
        'Shipped'          => 'bg-indigo-subtle text-primary border border-primary-subtle',
        'Out for Delivery' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
        'Delivered', 'Solve' => 'bg-success-subtle text-success-emphasis border border-success-subtle',
        'Active'           => 'bg-primary-subtle text-primary-emphasis border border-primary-subtle',
        'Cancelled'        => 'bg-danger-subtle text-danger-emphasis border border-danger-subtle',
        'Returned'         => 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
        'Refunded'         => 'bg-dark-subtle text-dark-emphasis border border-secondary',
        'paid'             => 'bg-success-subtle text-success-emphasis border border-success-subtle',
        'pending'          => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
        'failed'           => 'bg-danger-subtle text-danger-emphasis border border-danger-subtle',
        'refunded', 'partially_refunded' => 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
        default            => 'bg-light text-dark border',
    };
}

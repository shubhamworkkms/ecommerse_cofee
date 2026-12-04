<?php
/**
 * Newsletter Subscription JSON API
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

require_csrf();
$input = array_merge($_POST, get_json_input());
$email = strtolower(trim((string)($input['email'] ?? '')));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_response(['success' => false, 'message' => 'Please enter a valid email address.'], 400);
}

$pdo = db();
$stmt = $pdo->prepare(
    'INSERT INTO newsletter_subscribers (email, is_active) VALUES (?, 1)
     ON DUPLICATE KEY UPDATE is_active = 1'
);
$stmt->execute([$email]);

json_response(['success' => true, 'message' => 'Thank you for subscribing to our roast dispatch!']);

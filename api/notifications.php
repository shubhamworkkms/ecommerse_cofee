<?php
/**
 * Notifications JSON API
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_login();
require_csrf();
$input = array_merge($_POST, get_json_input());
$action = $input['action'] ?? '';
$pdo = db();

if ($action === 'mark_read') {
    $id = (int)($input['id'] ?? 0);
    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?')->execute([$id, $user['id']]);
    json_response(['success' => true]);
}

if ($action === 'mark_all_read') {
    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$user['id']]);
    json_response(['success' => true]);
}

json_response(['success' => false, 'message' => 'Invalid notification action.'], 400);

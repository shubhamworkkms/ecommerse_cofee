<?php
/**
 * Application Configuration
 * Roast & Reserve — Complete E-Commerce Platform
 */

declare(strict_types=1);

if (defined('APP_LOADED')) {
    return;
}
define('APP_LOADED', true);

// Database Configuration
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'coffee_shop_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

// Root Directory
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');

// Auto-detect Base URL safely for subdirectories (e.g., /cofee shoap) or root
if (!defined('BASE_URL')) {
    if (php_sapi_name() === 'cli') {
        define('BASE_URL', getenv('APP_BASE_URL') ?: 'http://localhost/cofee%20shoap');
    } else {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
        $appRoot = str_replace('\\', '/', realpath(ROOT_PATH) ?: '');
        $subPath = '';
        if ($docRoot !== '' && strpos($appRoot, $docRoot) === 0) {
            $subPath = substr($appRoot, strlen($docRoot));
        }
        $subPath = '/' . trim($subPath, '/');
        if ($subPath === '/') {
            $subPath = '';
        } else {
            // Encode path segments (e.g. spaces in 'cofee shoap')
            $segments = array_map('rawurlencode', explode('/', ltrim($subPath, '/')));
            $subPath = '/' . implode('/', $segments);
        }
        define('BASE_URL', $scheme . '://' . $host . $subPath);
    }
}

// Security & Session Settings
define('SESSION_NAME', 'roast_reserve_session');
define('CSRF_TOKEN_KEY', 'csrf_token');
define('MAX_UPLOAD_BYTES', 5 * 1024 * 1024); // 5 MB

// Timezone
date_default_timezone_set('Asia/Kolkata');

// Order Status Constants
define('ORDER_STATUSES', [
    'Pending',
    'Confirmed',
    'Processing',
    'Packed',
    'Shipped',
    'Out for Delivery',
    'Delivered',
    'Cancelled',
    'Returned',
    'Refunded',
]);

define('PAYMENT_STATUSES', [
    'pending',
    'paid',
    'failed',
    'refunded',
    'partially_refunded',
]);

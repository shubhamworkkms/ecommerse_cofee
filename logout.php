<?php
/**
 * Logout Endpoint
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

logout_user();
start_app_session();
set_flash('info', 'You have been logged out securely.');
redirect('login.php');

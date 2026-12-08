<?php
date_default_timezone_set('America/Los_Angeles');
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/account_helpers.php';
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
ini_set('log_errors', '1');
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$nonce = base64_encode(random_bytes(18));
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' https: data:; font-src 'self'; style-src 'self' 'nonce-$nonce' https://unpkg.com; script-src 'self' 'nonce-$nonce' https://unpkg.com https://www.googletagmanager.com; connect-src 'self' https://tiles.openfreemap.org https://www.googletagmanager.com https://www.google-analytics.com https://*.google-analytics.com https://*.analytics.google.com; worker-src blob:; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
header('Cache-Control: no-store');
if ($https) { header('Strict-Transport-Security: max-age=31536000'); }
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.gc_maxlifetime', '43200');
session_name('homesc_session');
session_set_cookie_params(['httponly'=>true, 'secure'=>$https, 'samesite'=>'Lax', 'path'=>'/']);
if (!session_start()) { throw new RuntimeException('Could not start the PHP session. Check the server session settings.'); }
if (!empty($_SESSION['user_id'])) {
    $now = time();
    if (empty($_SESSION['login_time']) || empty($_SESSION['last_activity']) ||
        $now - (int)$_SESSION['login_time'] >= 43200 || $now - (int)$_SESSION['last_activity'] >= 1800) {
        account_logout();
        session_start();
    } else {
        $_SESSION['last_activity'] = $now;
    }
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];
// The session user ID is set only after successful account authentication.
$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT,
    ['options'=>['min_range'=>1, 'max_range'=>2147483647]]);

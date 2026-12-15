<?php
// Authentication helpers shared by account and administrator pages.
function account_logout() {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $params['path'],
            'domain' => $params['domain'], 'secure' => $params['secure'],
            'httponly' => $params['httponly'], 'samesite' => $params['samesite']]);
    }
    session_destroy();
}

function account_start($id) {
    session_regenerate_id(true);
    $_SESSION = ['user_id' => (int)$id, 'login_time' => time(), 'last_activity' => time(),
        'csrf_token' => bin2hex(random_bytes(32))];
}

function account_is_admin(mysqli $db, $id) {
    $stmt = $db->prepare('SELECT is_admin FROM users WHERE user_id = ?');
    $stmt->bind_param('i', $id); $stmt->execute(); $stmt->bind_result($flag);
    $allowed = $stmt->fetch() && (int)$flag === 1;
    $stmt->close();
    return $allowed;
}

function account_password_valid($password, $login = false) {
    // Count Unicode code points, allowing older short passwords at sign-in.
    return is_string($password) && preg_match($login ? '/\A.{1,72}\z/us' : '/\A.{12,72}\z/us', $password) === 1;
}

function account_password_verify($password, $hash) {
    // Legacy bcrypt hashes only cover the first 72 bytes.
    if (password_get_info($hash)['algoName'] === 'bcrypt' && strlen($password) > 72) {
        return false;
    }
    return password_verify($password, $hash);
}

// Each IP has a fixed window; the atomic increment also covers concurrent attempts.
function account_allow_login(mysqli $db) {
    $key = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $stmt = $db->prepare('INSERT INTO login_attempts (address_hash, attempts, window_start) VALUES (?, 1, NOW())
        ON DUPLICATE KEY UPDATE attempts = IF(window_start < NOW() - INTERVAL 15 MINUTE, 1, attempts + 1),
        window_start = IF(window_start < NOW() - INTERVAL 15 MINUTE, NOW(), window_start)');
    $stmt->bind_param('s', $key); $stmt->execute(); $stmt->close();
    $stmt = $db->prepare('SELECT attempts FROM login_attempts WHERE address_hash = ?');
    $stmt->bind_param('s', $key); $stmt->execute(); $stmt->bind_result($attempts); $stmt->fetch(); $stmt->close();
    return $attempts <= 10;
}

function account_return_to($value) {
    if (!is_string($value) || strlen($value) > 500 || !preg_match('~\A(?:index\.php\#featured|details\.php\?property_id=[0-9]+&listing_id=[0-9]+(?:\#reviews)?|results\.php(?:\?[a-zA-Z0-9_%&+=.-]*)?|search\.php(?:\?[a-zA-Z0-9_%&+=.-]*)?|admin/)\z~', $value)) {
        return 'login.php';
    }
    return $value;
}

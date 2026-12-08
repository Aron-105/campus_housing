<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/browse_data.php';
$error = '';
$notice = $_SESSION['account_notice'] ?? '';
unset($_SESSION['account_notice']);
$mode = request_text($_GET, 'mode') === 'register' ? 'register' : 'login';
$returnTo = account_return_to($_POST['return_to'] ?? $_GET['return_to'] ?? '');
$account = null;
$savedHomes = [];
$reviews = [];
$isAdmin = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && request_text($_POST, 'action') === 'logout') {
    if (!hash_equals($csrfToken, request_text($_POST, 'csrf_token'))) { http_response_code(403); exit('Invalid session token.'); }
    account_logout();
    header('Location: index.php', true, 303);
    exit;
}

try {
    $db = browse_database();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($csrfToken, request_text($_POST, 'csrf_token'))) {
            http_response_code(403);
            exit('Invalid session token.');
        }
        $action = request_text($_POST, 'action');
        if ($userId && $action === 'unsave') {
            $propertyId = filter_var($_POST['property_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$propertyId) { throw new InvalidArgumentException('Invalid saved home.'); }
            $stmt = $db->prepare('DELETE FROM saved_properties WHERE user_id = ? AND property_id = ?');
            $stmt->bind_param('ii', $userId, $propertyId); $stmt->execute(); $stmt->close();
            $_SESSION['account_notice'] = 'Home removed from your saved homes.';
        } elseif ($userId && $action === 'profile') {
            $name = isset($_POST['display_name']) && is_string($_POST['display_name']) ? trim($_POST['display_name']) : '';
            if ($name === '' || strlen($name) > 80) { throw new InvalidArgumentException('Enter a display name of up to 80 bytes.'); }
            $stmt = $db->prepare('UPDATE users SET display_name = ? WHERE user_id = ?');
            $stmt->bind_param('si', $name, $userId); $stmt->execute(); $stmt->close();
            $_SESSION['account_notice'] = 'Your display name was updated.';
        } elseif ($userId && $action === 'password') {
            $current = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
            $password = $_POST['password'] ?? null;
            if (!account_password_valid($password)) { throw new InvalidArgumentException('Use a password between 12 and 72 bytes.'); }
            if ($password !== ($_POST['password_confirm'] ?? null)) { throw new InvalidArgumentException('Passwords do not match.'); }
            if (!account_allow_login($db)) { throw new InvalidArgumentException('Too many attempts. Please try again later.'); }
            $stmt = $db->prepare('SELECT password_hash FROM users WHERE user_id = ?');
            $stmt->bind_param('i', $userId); $stmt->execute(); $stmt->bind_result($hash); $found = $stmt->fetch(); $stmt->close();
            if (!$found || !$hash || !password_verify($current, $hash)) { throw new InvalidArgumentException('Current password is incorrect.'); }
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $db->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?');
            $stmt->bind_param('si', $hash, $userId); $stmt->execute(); $stmt->close();
            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['account_notice'] = 'Your password was updated.';
        } elseif (!$userId && in_array($action, ['login', 'register'], true)) {
            $mode = $action;
            $email = strtolower(trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : ''));
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255 || !$password || strlen($password) > 72) {
                throw new InvalidArgumentException('Enter a valid email and password.');
            }
            if (!account_allow_login($db)) { throw new InvalidArgumentException('Too many attempts. Please try again later.'); }
            if ($mode === 'register') {
                if (!account_password_valid($password)) { throw new InvalidArgumentException('Use a password between 12 and 72 bytes.'); }
                if ($password !== ($_POST['password_confirm'] ?? null)) { throw new InvalidArgumentException('Passwords do not match.'); }
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $username = 'user_' . bin2hex(random_bytes(16));
                $stmt = $db->prepare('INSERT INTO users (username, email, password_hash, is_usc_verified, last_login_at) VALUES (?, ?, ?, 0, NOW())');
                $stmt->bind_param('sss', $username, $email, $hash);
                try { $stmt->execute(); } catch (mysqli_sql_exception $e) {
                    if ((int)$e->getCode() === 1062) { throw new InvalidArgumentException('Unable to create an account with those details.'); }
                    throw $e;
                }
                $id = $db->insert_id; $stmt->close();
            } else {
                $stmt = $db->prepare('SELECT user_id, password_hash FROM users WHERE email = ? LIMIT 1');
                $stmt->bind_param('s', $email); $stmt->execute(); $stmt->bind_result($id, $hash); $found = $stmt->fetch(); $stmt->close();
                // Verify a dummy hash for missing and passwordless accounts as well.
                $valid = password_verify($password, $hash ?: '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
                if (!$found || !$hash || !$valid) { throw new InvalidArgumentException('Incorrect email or password.'); }
                if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
                    $newHash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $db->prepare('UPDATE users SET password_hash = ?, last_login_at = NOW() WHERE user_id = ?');
                    $stmt->bind_param('si', $newHash, $id);
                } else {
                    $stmt = $db->prepare('UPDATE users SET last_login_at = NOW() WHERE user_id = ?');
                    $stmt->bind_param('i', $id);
                }
                $stmt->execute(); $stmt->close();
            }
            account_start($id);
            header('Location: ' . $returnTo, true, 303);
            exit;
        } else {
            http_response_code(400);
            throw new InvalidArgumentException('Invalid account action.');
        }
        header('Location: login.php', true, 303);
        exit;
    }
} catch (InvalidArgumentException $e) {
    $error = $e->getMessage();
} catch (Throwable $e) {
    error_log('HomeSC account: ' . $e->getMessage());
    $error = 'Account service is temporarily unavailable.';
}

if ($userId) {
    try {
        if (!isset($db)) { $db = browse_database(); }
        $stmt = $db->prepare('SELECT email, display_name, last_login_at FROM users WHERE user_id = ?');
        $stmt->bind_param('i', $userId); $stmt->execute(); $rows = browse_statement_rows($stmt); $stmt->close();
        $account = $rows[0] ?? null;
        if (!$account) { account_logout(); header('Location: login.php', true, 303); exit; }
        $isAdmin = account_is_admin($db, $userId);
        $stmt = $db->prepare('SELECT p.property_id, p.name, (SELECT h.listing_id FROM vw_housing_overview h JOIN listings l ON l.listing_id=h.listing_id WHERE h.property_id = p.property_id AND l.status = \'active\' AND (l.available_until IS NULL OR l.available_until >= CURDATE()) ORDER BY h.listing_id DESC LIMIT 1) AS listing_id FROM saved_properties s JOIN properties p ON p.property_id = s.property_id WHERE s.user_id = ? ORDER BY s.saved_at DESC');
        $stmt->bind_param('i', $userId); $stmt->execute(); $savedHomes = browse_statement_rows($stmt); $stmt->close();
        $stmt = $db->prepare('SELECT p.property_id, p.name, r.overall_rating, r.body, (SELECT h.listing_id FROM vw_housing_overview h JOIN listings l ON l.listing_id=h.listing_id WHERE h.property_id = p.property_id AND l.status = \'active\' AND (l.available_until IS NULL OR l.available_until >= CURDATE()) ORDER BY h.listing_id DESC LIMIT 1) AS listing_id FROM reviews r JOIN properties p ON p.property_id = r.property_id WHERE r.user_id = ? AND r.source_id IS NULL ORDER BY r.review_date DESC, r.review_id DESC');
        $stmt->bind_param('i', $userId); $stmt->execute(); $reviews = browse_statement_rows($stmt); $stmt->close();
    } catch (Throwable $e) {
        error_log('HomeSC account details: ' . $e->getMessage());
        $error = 'Account details are temporarily unavailable.';
    }
}
if (isset($db)) { $db->close(); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/includes/analytics.php'; ?>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Account — HomeSC</title><link rel="stylesheet" href="assets/fonts/fonts.css"><link rel="stylesheet" href="browse.css"><link rel="stylesheet" href="account.css">
</head>
<body>
    <header class="site-header"><nav class="wrap header-inner"><a class="brand" href="index.php"><img src="assets/logo-header.png" width="110" height="34" alt="HomeSC home"></a><div class="nav-links"><a href="results.php">Browse listings</a></div></nav></header>
    <main class="wrap account-page <?= $userId ? 'account-dashboard' : 'account-auth' ?>">
        <?php if ($userId) { ?>
            <div class="account-heading">
                <div><h1>Your account</h1><p>Manage your profile and keep track of the homes you love.</p></div>
                <?php if ($isAdmin) { ?><a class="admin-dashboard-link" href="admin/">Admin dashboard <span aria-hidden="true">→</span></a><?php } ?>
            </div>
            <?php if ($error) { ?><p class="account-feedback account-error" role="alert"><?= escape($error) ?></p><?php } ?>
            <?php if ($notice) { ?><p class="account-feedback" role="status"><?= escape($notice) ?></p><?php } ?>
            <div class="account-layout">
                <aside class="account-sidebar" aria-label="Account navigation">
                    <?php if ($account) { ?><div class="account-identity"><span class="account-avatar" aria-hidden="true"><?= escape(strtoupper(substr($account['display_name'] ?: $account['email'], 0, 1))) ?></span><div><strong><?= escape($account['display_name'] ?: 'HomeSC member') ?></strong><span><?= escape($account['email']) ?></span></div></div><?php } ?>
                    <nav aria-label="Account sections"><a href="#saved-homes">Saved homes <span><?= count($savedHomes) ?></span></a><a href="#your-reviews">Your reviews <span><?= count($reviews) ?></span></a><a href="#profile">Personal information</a><a href="#security">Login &amp; security</a></nav>
                    <form method="post" class="account-logout"><input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>"><input type="hidden" name="action" value="logout"><button type="submit">Log out</button></form>
                </aside>
                <?php if ($account) { ?>
                <div class="account-content">
                    <section class="account-section" id="saved-homes">
                        <div class="account-section-heading"><div><h2>Saved homes</h2><p>All the places you want to come back to.</p></div><a href="results.php">Browse homes <span aria-hidden="true">→</span></a></div>
                        <?php if (!$savedHomes) { ?><div class="account-empty"><strong>Your saved homes will live here.</strong><p>When a place catches your eye, save it to find it again later.</p><a href="results.php">Explore homes <span aria-hidden="true">→</span></a></div><?php } else { ?>
                            <ul class="account-list"><?php foreach ($savedHomes as $home) { ?><li><div><strong><?php if ($home['listing_id']) { ?><a href="details.php?property_id=<?= (int)$home['property_id'] ?>&amp;listing_id=<?= (int)$home['listing_id'] ?>"><?= escape($home['name']) ?></a><?php } else { ?><?= escape($home['name']) ?><?php } ?></strong><span><?= $home['listing_id'] ? 'Saved home' : 'Listing unavailable' ?></span></div><form method="post"><input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>"><input type="hidden" name="action" value="unsave"><input type="hidden" name="property_id" value="<?= (int)$home['property_id'] ?>"><button type="submit" aria-label="Remove <?= escape($home['name']) ?> from saved homes">Remove</button></form></li><?php } ?></ul>
                        <?php } ?>
                    </section>
                    <section class="account-section" id="your-reviews">
                        <div class="account-section-heading"><div><h2>Your reviews</h2><p>The experiences you’ve shared with other students.</p></div></div>
                        <?php if (!$reviews) { ?><div class="account-empty"><strong>No reviews yet.</strong><p>Share your experience on a home’s listing page.</p><a href="results.php">Find a home to review <span aria-hidden="true">→</span></a></div><?php } else { ?>
                            <div class="account-reviews"><?php foreach ($reviews as $review) { ?><article><div class="review-heading"><h3><?= escape($review['name']) ?></h3><span><?= isset($review['overall_rating']) ? escape($review['overall_rating']) . ' / 5' : 'Unrated' ?></span></div><p><?= nl2br(escape($review['body'] ?? '')) ?></p><?php if ($review['listing_id']) { ?><a href="details.php?property_id=<?= (int)$review['property_id'] ?>&amp;listing_id=<?= (int)$review['listing_id'] ?>#reviews">Edit review <span aria-hidden="true">→</span></a><?php } else { ?><span>Listing unavailable</span><?php } ?></article><?php } ?></div>
                        <?php } ?>
                    </section>
                    <section class="account-section" id="profile">
                        <div class="account-section-heading"><div><h2>Personal information</h2><p>Manage the name shown alongside your public reviews.</p></div></div>
                        <form class="account-form" method="post"><input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>"><input type="hidden" name="action" value="profile"><label for="display_name">Display name</label><input id="display_name" name="display_name" maxlength="80" value="<?= escape($account['display_name'] ?? '') ?>" required><button class="account-primary" type="submit">Save name</button></form>
                    </section>
                    <section class="account-section" id="security">
                        <div class="account-section-heading"><div><h2>Login &amp; security</h2><p>Update the password you use to sign in.</p></div></div>
                        <form class="account-form" method="post"><input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>"><input type="hidden" name="action" value="password"><label for="current_password">Current password</label><input id="current_password" name="current_password" type="password" autocomplete="current-password" required><label for="new_password">New password</label><input id="new_password" name="password" type="password" autocomplete="new-password" aria-describedby="password-help" required><span id="password-help" class="account-help">Minimum of 12 characters.</span><label for="password_confirm">Confirm new password</label><input id="password_confirm" name="password_confirm" type="password" autocomplete="new-password" required><button class="account-primary" type="submit">Change password</button></form>
                    </section>
                </div>
                <?php } ?>
            </div>
        <?php } else { ?>
            <h1><?= $mode === 'register' ? 'Create an account' : 'Log in to HomeSC' ?></h1>
            <?php if ($error) { ?><p class="status-message" role="alert"><?= escape($error) ?></p><?php } ?>
            <?php if ($notice) { ?><p role="status"><?= escape($notice) ?></p><?php } ?>
            <form class="account-form" method="post"><input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>"><input type="hidden" name="action" value="<?= escape($mode) ?>"><input type="hidden" name="return_to" value="<?= escape($returnTo) ?>">
                <label for="email">Email</label><input id="email" name="email" type="email" maxlength="255" value="<?= escape($email ?? '') ?>" autocomplete="email" required>
                <label for="password">Password<?= $mode === 'register' ? ' (12–72 bytes)' : '' ?></label><input id="password" name="password" type="password" autocomplete="<?= $mode === 'register' ? 'new-password' : 'current-password' ?>" required>
                <?php if ($mode === 'register') { ?><label for="password_confirm">Confirm password</label><input id="password_confirm" name="password_confirm" type="password" autocomplete="new-password" required><?php } ?>
                <button class="search-button" type="submit"><?= $mode === 'register' ? 'Create account' : 'Log in' ?></button>
            </form>
            <p><?php if ($mode === 'register') { ?><a href="login.php?return_to=<?= rawurlencode($returnTo) ?>">Already have an account? Log in</a><?php } else { ?><a href="login.php?mode=register&amp;return_to=<?= rawurlencode($returnTo) ?>">Create an account</a><?php } ?></p>
        <?php } ?>
    </main>
</body>
</html>

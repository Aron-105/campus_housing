<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/browse_data.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); header('Allow: POST'); exit; }
$returnTo = account_return_to($_POST['return_to'] ?? '');
if ($returnTo === 'login.php' || $returnTo === 'admin/') { $returnTo = 'results.php'; }
$async = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
if (!$userId) {
    if ($async) { http_response_code(401); exit; }
    header('Location: login.php?return_to=' . rawurlencode($returnTo), true, 303);
    exit;
}
if (!hash_equals($csrfToken, request_text($_POST, 'csrf_token'))) { http_response_code(403); exit('Invalid session token.'); }
$propertyId = filter_var($_POST['property_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
$action = request_text($_POST, 'action');
if (!$propertyId || !in_array($action, ['save', 'unsave'], true)) { http_response_code(400); exit('Invalid request.'); }
try {
    $db = browse_database();
    if ($action === 'save') {
        $stmt = $db->prepare('SELECT property_id FROM vw_housing_overview h JOIN listings l USING (property_id, listing_id) WHERE property_id = ? AND l.status = \'active\' AND (l.available_until IS NULL OR l.available_until >= CURDATE()) LIMIT 1');
        $stmt->bind_param('i', $propertyId); $stmt->execute(); $stmt->store_result(); $exists = $stmt->num_rows > 0; $stmt->close();
        if (!$exists) { http_response_code(404); exit('Home not found.'); }
        $stmt = $db->prepare('INSERT INTO saved_properties (user_id, property_id, saved_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE saved_at = saved_at');
    } else {
        $stmt = $db->prepare('DELETE FROM saved_properties WHERE user_id = ? AND property_id = ?');
    }
    $stmt->bind_param('ii', $userId, $propertyId); $stmt->execute(); $stmt->close(); $db->close();
    if ($async) { http_response_code(204); exit; }
} catch (Throwable $e) {
    error_log('HomeSC favorite: ' . $e->getMessage());
    if ($async) { http_response_code(500); exit; }
    $_SESSION['favorite_notice'] = 'Could not update saved homes. Please try again.';
}
header('Location: ' . $returnTo, true, 303);
exit;

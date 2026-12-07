<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/browse_data.php';
$filters = browse_filters($_GET);
$neighborhoods = [];
$unitTypes = [];
$homes = [];
$savedIds = [];
$isResults = true;
$errorMessage = '';
try {
    $db = browse_database();
    $neighborhoods = browse_neighborhoods($db);
    $unitTypes = browse_unit_types($db);
    $homes = browse_listings($db, $filters);
    if ($userId) { $savedIds = browse_saved_ids($db, $userId); }
    $db->close();
} catch (Throwable $error) {
    error_log('HomeSC search page: ' . $error->getMessage());
    $errorMessage = 'Search options are temporarily unavailable. Please try again later.';
}
require __DIR__ . '/browse_template.php';

<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/browse_data.php';
$propertyId = filter_var($_GET['property_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
$listingId = filter_var($_GET['listing_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
$home = null;
$photos = [];
$offers = [];
$reviews = [];
$ownReview = null;
$errorMessage = '';
$notice = '';
$savedIds = [];
$favoriteNotice = $_SESSION['favorite_notice'] ?? '';
unset($_SESSION['favorite_notice']);
if (!$propertyId || (isset($_GET['listing_id']) && !$listingId)) {
    http_response_code(404);
    $errorMessage = 'Listing not found.';
} else try {
    $db = browse_database();
    $stmt = $db->prepare('SELECT h.*, l.title, l.last_seen_at, p.description, p.city, p.state, p.zip_code, l.available_until, l.listing_url, l.security_deposit, l.application_fee, l.utilities_included FROM vw_housing_overview h INNER JOIN properties p ON p.property_id = h.property_id INNER JOIN listings l ON l.listing_id = h.listing_id WHERE h.property_id = ? AND (? IS NULL OR h.listing_id = ?) AND l.status = \'active\' AND (l.available_until IS NULL OR l.available_until >= CURDATE()) ORDER BY h.monthly_rent, h.listing_id LIMIT 1');
    $requestedListing = $listingId ?: null;
    $stmt->bind_param('iii', $propertyId, $requestedListing, $requestedListing);
    $stmt->execute();
    $rows = browse_statement_rows($stmt);
    $home = $rows[0] ?? null;
    $stmt->close();
    if (!$home) {
        http_response_code(404);
        $errorMessage = 'Listing not found.';
    } else {
        $listingId = (int)$home['listing_id'];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$userId) {
                header('Location: login.php?return_to=' . rawurlencode('details.php?property_id=' . $propertyId . '&listing_id=' . $listingId . '#reviews'), true, 303);
                exit;
            }
            if (!hash_equals($csrfToken, request_text($_POST, 'csrf_token'))) {
                http_response_code(403);
                throw new RuntimeException('Invalid session token. Reload the page and try again.');
            }
            $rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
            $body = isset($_POST['body']) && is_string($_POST['body']) ? trim($_POST['body']) : '';
            if (!$rating || $body === '' || strlen($body) > 16000) {
                $errorMessage = 'Choose a rating and write a review of up to 4,000 characters.';
            } else {
                // A per-user/property lock prevents concurrent submissions from creating duplicates.
                $lock = 'review_' . $userId . '_' . $propertyId;
                $stmt = $db->prepare('SELECT GET_LOCK(?, 5)');
                $stmt->bind_param('s', $lock);
                $stmt->execute();
                $stmt->bind_result($locked);
                $stmt->fetch();
                $stmt->close();
                if ((int)$locked !== 1) {
                    throw new RuntimeException('Could not save the review. Please try again.');
                }
                try {
                    $stmt = $db->prepare('SELECT review_id FROM reviews WHERE user_id = ? AND property_id = ? AND source_id IS NULL ORDER BY review_id LIMIT 1');
                    $stmt->bind_param('ii', $userId, $propertyId);
                    $stmt->execute();
                    $stmt->bind_result($reviewId);
                    $exists = $stmt->fetch();
                    $stmt->close();
                    if ($exists) {
                        $stmt = $db->prepare("UPDATE reviews SET overall_rating = ?, body = ?, review_date = CURDATE(), status = 'published' WHERE review_id = ? AND user_id = ?");
                        $stmt->bind_param('isii', $rating, $body, $reviewId, $userId);
                    } else {
                        $stmt = $db->prepare("INSERT INTO reviews (property_id, user_id, overall_rating, body, review_date, status) VALUES (?, ?, ?, ?, CURDATE(), 'published')");
                        $stmt->bind_param('iiis', $propertyId, $userId, $rating, $body);
                    }
                    $stmt->execute();
                    $stmt->close();
                } finally {
                    $stmt = $db->prepare('SELECT RELEASE_LOCK(?)');
                    $stmt->bind_param('s', $lock);
                    $stmt->execute();
                    $stmt->close();
                }
                $_SESSION['review_notice'] = 'Your review was saved.';
                header('Location: details.php?property_id=' . $propertyId . '&listing_id=' . $listingId . '#reviews', true, 303);
                exit;
            }
        }
        if ($userId) { $savedIds = browse_saved_ids($db, $userId); }
        $stmt = $db->prepare("SELECT h.*, l.title, l.last_seen_at, l.listing_url, l.available_until,
                l.security_deposit, l.application_fee, l.lease_length_months
            FROM vw_housing_overview h JOIN listings l ON l.listing_id=h.listing_id
            WHERE h.property_id=? AND l.status='active' AND (l.available_until IS NULL OR l.available_until>=CURDATE())
            ORDER BY (l.listing_id=?) DESC, l.available_from, l.monthly_rent, l.title");
        $stmt->bind_param('ii', $propertyId, $listingId);
        $stmt->execute();
        $offers = browse_statement_rows($stmt);
        $stmt->close();
        $stmt = $db->prepare('SELECT file_url, caption FROM photos WHERE property_id = ? AND (unit_id = ? OR unit_id IS NULL) AND review_id IS NULL ORDER BY photo_id');
        $unitId = (int)$home['unit_id'];
        $stmt->bind_param('ii', $propertyId, $unitId);
        $stmt->execute();
        $photos = browse_statement_rows($stmt);
        $stmt->close();
        $stmt = $db->prepare("SELECT r.user_id, r.source_id, r.body, r.overall_rating, r.review_date, r.is_anonymous_publicly, u.display_name FROM reviews r LEFT JOIN users u ON u.user_id = r.user_id WHERE r.property_id = ? AND r.status = 'published' ORDER BY r.review_date DESC, r.review_id DESC");
        $stmt->bind_param('i', $propertyId);
        $stmt->execute();
        $reviews = browse_statement_rows($stmt);
        $stmt->close();
        if ($userId) {
            foreach ($reviews as $review) {
                if ((int)$review['user_id'] === $userId && $review['source_id'] === null) {
                    $ownReview = $review;
                    break;
                }
            }
        }
        $notice = $_SESSION['review_notice'] ?? '';
        unset($_SESSION['review_notice']);
    }
    $db->close();
} catch (Throwable $error) {
    error_log('HomeSC details: ' . $error->getMessage());
    if (http_response_code() !== 403) {
        http_response_code(503);
        $errorMessage = 'Listing details are temporarily unavailable. Please try again later.';
    } else {
        $errorMessage = 'Invalid session token. Reload the page and try again.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <?php require __DIR__ . '/includes/analytics.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= escape($home['property_name'] ?? 'Listing') ?> — HomeSC</title>
    <link rel="stylesheet" href="assets/fonts/fonts.css">
    <link rel="stylesheet" href="browse.css?v=<?= filemtime(__DIR__.'/browse.css') ?>">
</head>

<body>
    <header class="site-header">
        <nav class="wrap header-inner"><a class="brand" href="index.php"><img src="assets/logo-header.png" width="110" height="34" alt="HomeSC home"></a>
            <div class="nav-links"><a href="results.php">Browse listings</a><a href="login.php"><?= $userId ? 'Account' : 'Log in' ?></a></div>
        </nav>
    </header>
    <main class="wrap detail-page"><a class="back-link" href="results.php">← Browse listings</a>
        <?php if ($errorMessage) { ?><p class="status-message" role="alert"><?= escape($errorMessage) ?></p><?php } ?>
        <?php if ($home) { ?>
            <h1><?= escape($home['property_name']) ?></h1>
            <?php if ($favoriteNotice) { ?><p class="status-message" role="status"><?= escape($favoriteNotice) ?></p><?php } ?>
            <form action="favorite.php" method="post" class="save-form detail-save">
                <input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>"><input type="hidden" name="property_id" value="<?= (int)$propertyId ?>"><input type="hidden" name="action" value="<?= isset($savedIds[$propertyId]) ? 'unsave' : 'save' ?>"><input type="hidden" name="return_to" value="<?= escape('details.php?property_id=' . $propertyId . '&listing_id=' . $listingId) ?>">
                <button type="submit" class="save-button" aria-pressed="<?= isset($savedIds[$propertyId]) ? 'true' : 'false' ?>"><?= isset($savedIds[$propertyId]) ? '♥ Saved — remove from saved homes' : '♡ Save home' ?></button>
            </form>
            <p><?= escape(implode(', ', array_filter([$home['street_address'], $home['city'], $home['state'], $home['zip_code']]))) ?></p>

            <?php $external = original_url($home); if ($external) { ?>
                <a class="action-link" href="<?= escape($external) ?>" target="_blank" rel="noopener noreferrer">View original listing ↗</a>
            <?php } ?>
            <?php
            $gallery = [];
            foreach ($photos as $photo) {
                $src = photo_source($photo['file_url']);
                if ($src) { $gallery[$src] = $photo['caption'] ?: $home['property_name']; }
            }
            $count = count($gallery);
            ?>
            <?php if ($count) { ?>
                <section class="detail-photos" aria-label="Property photos">
                    <?php foreach ($gallery as $src => $caption) { ?>
                        <a class="photo-open" href="<?= escape($src) ?>" aria-label="View full screen, <?= escape($caption) ?>">
                            <img src="<?= escape($src) ?>" loading="lazy" alt="<?= escape($caption) ?>">
                        </a>
                    <?php } ?>
                    <?php if ($count >= 3) { ?>
                        <button class="photo-prev" type="button" aria-label="Previous photo" hidden>‹</button>
                        <button class="photo-next" type="button" aria-label="Next photo" hidden>›</button>
                        <span class="photo-count" aria-live="polite" hidden></span>
                    <?php } ?>
                </section>
                <dialog class="photo-viewer" aria-label="Full-screen property photos">
                    <button class="photo-close" type="button" aria-label="Close full screen" autofocus>×</button>
                    <img alt="">
                    <?php if ($count > 1) { ?>
                        <button class="photo-prev" type="button" aria-label="Previous photo">‹</button>
                        <button class="photo-next" type="button" aria-label="Next photo">›</button>
                        <span class="photo-count" aria-live="polite"></span>
                    <?php } ?>
                </dialog>
                <script src="gallery.js?v=<?= filemtime(__DIR__.'/gallery.js') ?>" defer></script>
            <?php } else { ?>
                <p>No property photos available.</p>
            <?php } ?>
            <div class="detail-columns">
                <div>
                    <section>
                        <h2>About this home</h2><?php if (!empty($home['description'])) { ?><p><?= nl2br(escape($home['description'])) ?></p><?php } else { ?><p>No description is available yet.</p><?php } ?>
                        <p><?= escape(property_summary($home)) ?></p>
                    </section>
                    <section aria-labelledby="offers-title">
                        <h2 id="offers-title">Rooms and units</h2>
                        <?php foreach ($offers as $offer) { ?>
                            <article class="room-offer">
                                <div><h3><?= escape($offer['title']) ?></h3>
                                    <p><?= escape(home_specs($offer)) ?></p>
                                    <p><?= escape(listing_dates($offer)) ?></p>
                                    <?php if ($offer['available_until']) { ?><p>Available until <?= escape($offer['available_until']) ?></p><?php } ?>
                                    <?php if ($offer['amenities']) { ?><p><?= escape($offer['amenities']) ?></p><?php } ?>
                                    <?php if ($offer['square_feet']) { ?><p><?= (int)$offer['square_feet'] ?> sq ft</p><?php } ?>
                                    <?php if ($offer['security_deposit'] !== null) { ?><p>Deposit $<?= number_format((float)$offer['security_deposit'], 2) ?></p><?php } ?>
                                    <?php if ($offer['application_fee'] !== null) { ?><p>Application fee $<?= number_format((float)$offer['application_fee'], 2) ?></p><?php } ?>
                                    <?php if ($offer['lease_type']) { ?><p><?= escape($offer['lease_type']) ?></p><?php } ?>
                                    <?php if ($offer['lease_length_months']) { ?><p><?= (int)$offer['lease_length_months'] ?> months</p><?php } ?>
                                    <?php if (($url = original_url($offer)) && $url !== $external) { ?><a class="source-link" href="<?= escape($url) ?>" target="_blank" rel="noopener noreferrer">Original listing ↗</a><?php } ?>
                                </div>
                                <strong><?= escape(rent_label($offer)) ?></strong>
                            </article>
                        <?php } ?>
                    </section>
                    <section id="reviews">
                        <h2>Student reviews</h2><?php if ($notice) { ?><p role="status"><?= escape($notice) ?></p><?php } ?>
                        <?php if (!$reviews) { ?><p>No reviews yet.</p><?php }
                                                                    foreach ($reviews as $review) { ?><article class="review">
                                <p><?= !empty($review['display_name']) && isset($review['is_anonymous_publicly']) && (int)$review['is_anonymous_publicly'] === 0 ? escape($review['display_name']) . ' · ' : '' ?><strong><?= isset($review['overall_rating']) ? escape($review['overall_rating']) . ' / 5' : 'Unrated' ?></strong> · <?= escape($review['review_date'] ?: 'Date unavailable') ?></p>
                                <p><?= nl2br(escape($review['body'] ?? '')) ?></p>
                            </article><?php } ?>
                        <?php if ($userId) { ?><form method="post" class="review-form">
                                <h3><?= $ownReview ? 'Edit your review' : 'Write a review' ?></h3><input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>"><label for="rating">Rating</label><select id="rating" name="rating" required>
                                    <option value="">Choose a rating</option><?php for ($i = 1; $i <= 5; $i++) { ?><option value="<?= $i ?>" <?= (int)($ownReview['overall_rating'] ?? 0) === $i ? 'selected' : '' ?>><?= $i ?> / 5</option><?php } ?>
                                </select><label for="body">Your review</label><textarea id="body" name="body" required maxlength="4000" rows="5"><?= escape($ownReview['body'] ?? '') ?></textarea><button class="search-button" type="submit">Save review</button>
                            </form><?php } else { ?><p><a class="back-link" href="login.php?return_to=<?= rawurlencode('details.php?property_id=' . $propertyId . '&listing_id=' . $listingId . '#reviews') ?>">Log in</a> to write a review.</p><?php } ?>
                    </section>
                </div>
                <aside>
                    <h2>Listing source</h2>
                    <p><?= escape($home['property_manager'] ?: 'Property manager') ?></p>
                    <?php if ($home['property_manager'] === 'Moo Housing') { ?>
                        <p>Property photos by Moo Housing. Photos may show other rooms in the building.</p>
                    <?php } ?>
                    <p>Confirm rates and availability with the manager before applying.</p>
                    <?php if ($external) { ?><a class="source-link" href="<?= escape($external) ?>" target="_blank" rel="noopener noreferrer">View original listing ↗</a><?php } ?>
                </aside>
            </div>
        <?php } ?>
    </main>
    <script src="favorites.js?v=<?= filemtime(__DIR__ . '/favorites.js') ?>"></script>
</body>

</html>

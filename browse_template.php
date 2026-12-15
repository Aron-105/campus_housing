<?php
$extraOpen = !$isResults || $filters['max_walk'] !== null ||
    $filters['bedrooms'] !== null || $filters['unit_type'] !== '';
$count = count($homes);
$perPage = 10;
$start = filter_var($_GET['start'] ?? null, FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]) ?: 1;
$pageIndex = intdiv($start - 1, $perPage);
$lastPageIndex = intdiv(max(0, $count - 1), $perPage);
$start = min($pageIndex, $lastPageIndex) * $perPage + 1;
$end = min($start + $perPage - 1, $count);
// The search has already grouped matching offers into one card per property.
$pageHomes = array_slice($homes, $start - 1, $perPage);
$resultsUrl = basename($_SERVER['SCRIPT_NAME']) . '?' . http_build_query($filters, '', '&');
$returnTo = $resultsUrl . '&start=' . $start;
$favoriteNotice = $_SESSION['favorite_notice'] ?? '';
unset($_SESSION['favorite_notice']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <?php require __DIR__ . '/includes/analytics.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Search student housing listings near USC by neighborhood, rent, and more.">
    <title><?= $isResults ? 'Browse listings' : 'Find a home' ?> — HomeSC</title>
    <link rel="icon" href="assets/logo.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/fonts/fonts.css">
    <link rel="stylesheet" href="browse.css?v=<?= filemtime(__DIR__ . '/browse.css') ?>">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="anonymous">
    <link rel="stylesheet" href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css">
</head>

<body>
    <a class="skip-link" href="#main">Skip to content</a>
    <header class="site-header">
        <nav class="wrap header-inner" aria-label="Main navigation">
            <a class="brand" href="index.php" aria-label="HomeSC home"><img src="assets/logo-header.png" alt="HomeSC" width="110" height="34"></a>
            <div class="nav-links"><a href="index.php">Home</a><a href="results.php" aria-current="page">Browse listings</a><a href="login.php"><?= $userId ? 'Account' : 'Log in' ?></a></div>
        </nav>
    </header>
    <main id="main">
        <section class="search-intro">
            <div class="wrap">
                <p class="eyebrow">Homes near USC</p>
                <h1><?= $isResults ? 'Find your fit.' : 'Start with what matters.' ?></h1>
                <form class="search-panel" action="results.php" method="get" aria-label="Search homes">
                    <div class="primary-filters">
                        <div class="field"><label for="location">Neighborhood</label><select id="location" name="location">
                                <option value="">Anywhere near USC</option>
                                <?php if ($filters['location'] !== '' && !in_array($filters['location'], $neighborhoods, true)) { ?><option value="<?= escape($filters['location']) ?>" selected><?= escape($filters['location']) ?></option><?php } ?>
                                <?php foreach ($neighborhoods as $neighborhood) { ?><option value="<?= escape($neighborhood) ?>" <?= $filters['location'] === $neighborhood ? 'selected' : '' ?>><?= escape($neighborhood) ?></option><?php } ?>
                            </select></div>
                        <div class="field"><label for="move-in">Move-in month</label><select id="move-in" name="move_in">
                                <option value="">Any time</option>
                                <?php for ($i = 0; $i < 24; $i++) {
                                    $month = strtotime('first day of +' . $i . ' month');
                                    $value = date('Y-m', $month); ?>
                                    <option value="<?= $value ?>" <?= $filters['move_in'] === $value ? 'selected' : '' ?>><?= date('F Y', $month) ?></option>
                                <?php } ?>
                            </select></div>
                        <div class="field"><label for="max-rent">Maximum rent / month</label>
                            <div class="money-input"><span aria-hidden="true">$</span><input id="max-rent" name="max_rent" type="number" min="1" max="100000" step="1" inputmode="numeric" placeholder="Any budget" value="<?= escape($filters['max_rent'] ?? '') ?>"></div>
                        </div>
                        <button class="search-button" type="submit">Search homes <span aria-hidden="true">→</span></button>
                    </div>
                    <details class="more-filters" <?= $extraOpen ? 'open' : '' ?>>
                        <summary>More filters <svg aria-hidden="true" width="12" height="8" viewBox="0 0 12 8"><path d="M1 2 6 6 11 2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></summary>
                        <div class="extra-fields">
                            <div class="field"><label for="max-walk">Estimated walk to campus</label><select id="max-walk" name="max_walk">
                                    <option value="">Any distance</option>
                                    <?php foreach ([10, 15, 20, 30] as $minutes) { ?><option value="<?= $minutes ?>" <?= $filters['max_walk'] === $minutes ? 'selected' : '' ?>>About <?= $minutes ?> minutes or less</option><?php } ?>
                                </select></div>
                            <div class="field"><label for="bedrooms">Bedrooms in the home</label><select id="bedrooms" name="bedrooms">
                                    <option value="">Any number of bedrooms</option>
                                    <?php foreach ([1, 2, 3, 4, 5] as $beds) { ?><option value="<?= $beds ?>" <?= $filters['bedrooms'] === $beds ? 'selected' : '' ?>><?= $beds ?>+ bedrooms</option><?php } ?>
                                </select></div>
                        </div>
                        <p class="filter-note">Walking times are estimates based on distance to USC.</p>
                    </details>
                </form>
            </div>
        </section>

        <?php if ($favoriteNotice) { ?><div class="wrap"><p class="status-message" role="status"><?= escape($favoriteNotice) ?></p></div><?php } ?>
        <?php if ($errorMessage) { ?><div class="wrap">
                <p class="status-message" role="alert"><?= escape($errorMessage) ?></p>
            </div><?php } ?>
        <?php if ($isResults && !$errorMessage) { ?>
            <section class="results wrap" aria-labelledby="results-title">
                <div class="results-heading">
                    <div>
                        <p class="eyebrow">Your search</p>
                        <h2 id="results-title"><?= $count ?> <?= $count === 1 ? 'home' : 'homes' ?> found</h2>
                    </div><a href="search.php">New search <span aria-hidden="true">→</span></a>
                </div>
                <?php if ($count === 0) { ?>
                    <div class="empty-state">
                        <h3>No homes match these filters yet.</h3>
                        <p>Try a higher budget, a different neighborhood, or fewer filters.</p><a href="results.php">See all homes →</a>
                    </div>
                <?php } else { ?>
                    <div id="map" class="listing-map" aria-label="Map of homes near USC"></div>
                    <p class="map-note"><span class="pin-key">Room rate</span><span class="pin-key unit-key">Entire unit</span> Starting monthly rent. Hover or tap for a property preview.</p>
                    <div class="home-grid">
                        <?php foreach ($pageHomes as $home) {
                            $photo = photo_source($home['photo_url'] ?? '');
                            $url = 'details.php?property_id=' . (int) $home['property_id'];
                            $name = $home['property_name'] ?? 'Home near USC'; ?>
                            <article class="home-card" data-property="<?= (int)$home['property_id'] ?>"
                                     data-lat="<?= escape($home['latitude']) ?>" data-lng="<?= escape($home['longitude']) ?>"
                                     data-basis="<?= escape($home['rent_basis']) ?>"
                                     data-price="<?= escape('$' . number_format((float)$home['monthly_rent'])) ?>">
                                <a class="photo-link" href="<?= escape($url) ?>" aria-label="View <?= escape($name) ?>"><img src="<?= escape($photo ?: 'assets/no-photo.svg') ?>" alt="<?= $photo ? escape($name . ' property photo') : '' ?>" loading="lazy" width="900" height="506"></a>
                                <div class="card-content"><div class="card-title-row">
                                        <h3><a href="<?= escape($url) ?>"><?= escape($name) ?></a></h3>
                                    <form action="favorite.php" method="post" class="save-form">
                                        <input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>"><input type="hidden" name="property_id" value="<?= (int)$home['property_id'] ?>"><input type="hidden" name="action" value="<?= isset($savedIds[(int)$home['property_id']]) ? 'unsave' : 'save' ?>"><input type="hidden" name="return_to" value="<?= escape($returnTo) ?>">
                                        <button type="submit" class="save-button" aria-pressed="<?= isset($savedIds[(int)$home['property_id']]) ? 'true' : 'false' ?>" aria-label="<?= isset($savedIds[(int)$home['property_id']]) ? 'Remove ' : 'Save ' ?><?= escape($name) ?><?= isset($savedIds[(int)$home['property_id']]) ? ' from saved homes' : '' ?>"><svg aria-hidden="true" width="23" height="23" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M12 21 3.6 12.6C-1.6 7.4 5.9-.6 11.3 4.8L12 5.5l.7-.7c5.4-5.4 12.9 2.6 7.7 7.8Z"/></svg></button>
                                    </form>
                                    </div>
                                    <?php if (isset($home['monthly_rent'])) { ?><p class="price">From <?= escape(rent_label($home)) ?></p><?php } ?>
                                    <p class="neighborhood"><?= escape($home['neighborhood'] ?? 'Location unavailable') ?></p>
                                    <?php if (!empty($home['review_count']) && isset($home['average_rating'])) { ?><p class="rating"><?= escape(number_format((float)$home['average_rating'], 1)) ?> / 5 · <?= (int)$home['review_count'] ?> reviews</p><?php } ?>
                                    <p class="specs"><?= escape(property_summary($home)) ?></p>
                                    <?php if ($source = original_url($home)) { ?><a class="source-link" href="<?= escape($source) ?>" target="_blank" rel="noopener noreferrer">Original listing ↗</a><?php } ?>
                                </div>
                            </article>
                        <?php } ?>
                    </div>
                    <?php if ($count > $perPage) { ?>
                        <nav class="results-pagination" aria-label="Search results pages">
                            <?php if ($start > 1) { ?>
                                <a class="action-link" rel="prev" href="<?= escape($resultsUrl . '&start=' . ($start - $perPage)) ?>#results-title">Previous</a>
                            <?php } ?>
                            <span>Showing <?= $start ?>–<?= $end ?> of <?= $count ?></span>
                            <?php if ($end < $count) { ?>
                                <a class="action-link" rel="next" href="<?= escape($resultsUrl . '&start=' . ($start + $perPage)) ?>#results-title">Next</a>
                            <?php } ?>
                        </nav>
                    <?php } ?>
                <?php } ?>
            </section>
        <?php } elseif (!$isResults) { ?><div class="wrap browse-link"><a href="results.php">Or browse every home <span aria-hidden="true">→</span></a></div><?php } ?>
    </main>
    <footer class="site-footer">
        <div class="wrap"><a href="index.php">HomeSC</a>
            <p>Made for students in Los Angeles.</p>
        </div>
    </footer>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="anonymous"></script>
    <script src="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.js"></script>
    <script src="https://unpkg.com/@maplibre/maplibre-gl-leaflet@0.0.22/leaflet-maplibre-gl.js"></script>
    <script src="property-map.js?v=<?= filemtime(__DIR__ . '/property-map.js') ?>"></script>
    <script nonce="<?= escape($nonce) ?>">
        const form = document.querySelector('.search-panel');
        let filterTimer;
        form.addEventListener('change', () => form.requestSubmit());
        form.querySelector('input').addEventListener('input', () => {
            clearTimeout(filterTimer);
            filterTimer = setTimeout(() => {
                if (form.checkValidity()) form.requestSubmit();
            }, 700);
        });
        const mapElement = document.getElementById('map');

        function mapUnavailable() {
            if (mapElement) mapElement.innerHTML = '<p class="map-error" role="status">The map is unavailable. Browse the homes below.</p>';
        }
        if (mapElement && window.L && window.maplibregl && L.maplibreGL) {
            try {
                const map = L.map(mapElement, {
                    minZoom: 11, zoomSnap: 0.25, scrollWheelZoom: true, touchZoom: true, doubleClickZoom: true, zoomControl: true
                }).setView([34.0224, -118.2851], 14);
                map.attributionControl.addAttribution('<a href="https://openfreemap.org/">OpenFreeMap</a> | &copy; <a href="https://openmaptiles.org/">OpenMapTiles</a> | Data &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors');
                const layer = L.maplibreGL({
                    style: 'https://tiles.openfreemap.org/styles/positron',
                    attributionControl: false
                }).addTo(map);
                const gl = layer.getMaplibreMap();
                let loaded = false;
                const loadTimeout = setTimeout(() => {
                    if (!loaded) {
                        map.remove();
                        mapUnavailable();
                    }
                }, 15000);
                gl.on('load', () => {
                    loaded = true;
                    clearTimeout(loadTimeout);
                });
                gl.on('error', event => {
                    if (!loaded && event.error) {
                        clearTimeout(loadTimeout);
                        map.remove();
                        mapUnavailable();
                    }
                });
                L.marker([34.0224, -118.2851], {
                    icon: L.divIcon({
                        className: 'campus-marker',
                        html: '<span>USC</span>',
                        iconSize: [46, 26],
                        iconAnchor: [23, 13]
                    }),
                    interactive: false
                }).addTo(map);
                addPropertyPins(map, document.querySelectorAll('.home-grid .home-card'));
            } catch (error) {
                mapUnavailable();
            }
        } else {
            mapUnavailable();
        }
    </script>
    <script src="favorites.js?v=<?= filemtime(__DIR__ . '/favorites.js') ?>"></script>
</body>

</html>

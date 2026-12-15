<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/browse_data.php';
require __DIR__ . '/includes/layout.php';
$pageTitle = 'Top Rated Places';
$currentPage = 'top_rated.php';

$db = browse_database();
$sql = "SELECT h.property_id, h.property_name, MAX(h.listing_id) AS listing_id,
        ROUND(AVG(r.overall_rating), 1) AS avg_rating,
        COUNT(DISTINCT r.review_id) AS num_reviews
    FROM reviews r
    JOIN vw_housing_overview h ON h.property_id = r.property_id
    WHERE r.status = 'published'
    GROUP BY h.property_id, h.property_name
    ORDER BY avg_rating DESC, num_reviews DESC
    LIMIT 10";
$result = $db->query($sql);

$places = [];
$names = [];
$ratings = [];
$counts = [];
while ($row = $result->fetch_assoc()) {
    $places[] = $row;
    $names[] = $row['property_name'];
    $ratings[] = $row['avg_rating'];
    $counts[] = $row['num_reviews'];
}

site_header();
page_hero('Top rated', 'Top Rated Places', 'The highest rated homes based on student reviews.');
?>
<style nonce="<?= $nonce ?>">
    .chart-card { padding: 28px; border: 1px solid var(--line); background: #fff; }
    .chart-card h2, .rankings h2 { margin-top: 0; font-size: 24px; }
    .chart-box { position: relative; height: 380px; }
    .rankings ol { margin: 0; padding: 0; list-style: none; counter-reset: rank; }
    .rankings li { display: flex; gap: 16px; align-items: center; padding: 14px 0; border-bottom: 1px solid var(--soft-line); counter-increment: rank; }
    .rankings li::before { content: counter(rank); display: grid; place-items: center; flex: none; width: 34px; height: 34px; border-radius: 50%; background: var(--gold); color: var(--red); font-weight: 700; }
    .rankings .name { flex: 1; }
    .rankings .score { color: var(--red); font-weight: 700; white-space: nowrap; }
    .rankings .count { display: block; color: var(--muted); font-size: 14px; }
</style>

<section class="section">
    <div class="wrap split top">
        <div class="chart-card">
            <h2>Average rating</h2>
            <div class="chart-box">
                <canvas id="chart"></canvas>
            </div>
        </div>

        <div class="rankings">
            <h2>Rankings</h2>
            <ol>
                <?php foreach ($places as $place) { ?>
                    <li>
                    <span class="name">
                        <a class="text-link" href="details.php?property_id=<?= $place['property_id'] ?>&listing_id=<?= $place['listing_id'] ?>"><?= escape($place['property_name']) ?></a>
                        <span class="count"><?= $place['num_reviews'] ?> <?= $place['num_reviews'] == 1 ? 'review' : 'reviews' ?></span>
                    </span>
                        <span class="score">★ <?= $place['avg_rating'] ?></span>
                    </li>
                <?php } ?>
            </ol>
        </div>
    </div>
</section>

<script nonce="<?= $nonce ?>" src="https://unpkg.com/chart.js@4.4.1/dist/chart.umd.js"></script>
<script nonce="<?= $nonce ?>">
    const counts = <?= json_encode($counts) ?>;

    Chart.defaults.font.family = 'DM Sans, Arial, sans-serif';
    Chart.defaults.color = '#5f6764';

    new Chart(document.getElementById('chart'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($names) ?>,
            datasets: [{
                data: <?= json_encode($ratings) ?>,
                backgroundColor: '#a00000',
                borderRadius: 4,
                maxBarThickness: 22
            }]
        },
        options: {
            indexAxis: 'y',
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (item) => item.raw + ' / 5 from ' + counts[item.dataIndex] + ' reviews'
                    }
                }
            },
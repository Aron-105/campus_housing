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
while ($row = $result->fetch_assoc()) {
    $places[] = $row;
    $names[] = $row['property_name'];
    $ratings[] = $row['avg_rating'];
}

site_header();
page_hero('Top rated', 'Top Rated Places', 'The highest rated homes based on student reviews.');
?>
    <section class="section">
        <div class="wrap">
            <canvas id="chart"></canvas>

            <h2>Rankings</h2>
            <ol>
                <?php foreach ($places as $place) { ?>
                    <li>
                        <a class="text-link" href="details.php?property_id=<?= $place['property_id'] ?>&listing_id=<?= $place['listing_id'] ?>"><?= escape($place['property_name']) ?></a>
                        - <?= $place['avg_rating'] ?> / 5 (<?= $place['num_reviews'] ?> reviews)
                    </li>
                <?php } ?>
            </ol>
        </div>
    </section>

    <script nonce="<?= $nonce ?>" src="https://unpkg.com/chart.js@4.4.1/dist/chart.umd.js"></script>
    <script nonce="<?= $nonce ?>">
        new Chart(document.getElementById('chart'), {
            type: 'bar',
            data: {
                labels: <?= json_encode($names) ?>,
                datasets: [{
                    label: 'Average Rating',
                    data: <?= json_encode($ratings) ?>,
                    backgroundColor: '#a00000'
                }]
            },
            options: {
                indexAxis: 'y', scales: {
                    x: { min: 0, max: 5 }
                }
            }
        });
    </script>
<?php site_footer(); ?>
<?php
$title = 'Site Stats';
include 'header.php';

$totals = $db->query("SELECT
        (SELECT COUNT(*) FROM users) AS users,
        (SELECT COUNT(*) FROM reviews WHERE status = 'published') AS reviews,
        (SELECT COUNT(*) FROM saved_properties) AS saves")->fetch_assoc();

$sql = "SELECT p.name, COUNT(*) AS saves
    FROM saved_properties s
    JOIN properties p ON p.property_id = s.property_id
    GROUP BY p.property_id, p.name
    ORDER BY saves DESC, p.name
    LIMIT 10";
$result = $db->query($sql);

$names = [];
$saves = [];
while ($row = $result->fetch_assoc()) {
    $names[] = $row['name'];
    $saves[] = $row['saves'];
}
?>
    <style nonce="<?= $nonce ?>">
        .card .stat { margin: 0; font: 700 40px 'Libre Baskerville', Georgia, serif; color: #a00000; }
        .chart-box { position: relative; height: 360px; margin-bottom: 60px; padding: 28px; background: #fff; border: 1px solid #b9b2a7; }
    </style>

    <h1>Site Stats</h1>
    <p class="intro">How students are using HomeSC.</p>

    <div class="cards">
        <div class="card">
            <p class="stat"><?= $totals['users'] ?></p>
            <p>User accounts</p>
        </div>
        <div class="card">
            <p class="stat"><?= $totals['reviews'] ?></p>
            <p>Published reviews</p>
        </div>
        <div class="card">
            <p class="stat"><?= $totals['saves'] ?></p>
            <p>Homes saved by users</p>
        </div>
    </div>

    <h2>Most saved homes</h2>
<?php if (!$names) { ?>
    <p class="muted">No homes have been saved yet.</p>
<?php } else { ?>
    <div class="chart-box">
        <canvas id="chart"></canvas>
    </div>
<?php } ?>

    <script nonce="<?= $nonce ?>" src="https://unpkg.com/chart.js@4.4.1/dist/chart.umd.js"></script>
    <script nonce="<?= $nonce ?>">
        const names = <?= json_encode($names) ?>;

        if (names.length) {
            Chart.defaults.font.family = 'DM Sans, Arial, sans-serif';
            Chart.defaults.color = '#5f6764';

            new Chart(document.getElementById('chart'), {
                type: 'bar',
                data: {
                    labels: names,
                    datasets: [{
                        data: <?= json_encode($saves) ?>,
                        backgroundColor: '#a00000',
                        borderRadius: 4,
                        maxBarThickness: 22
                    }]
                },
                options: {
                    indexAxis: 'y',
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { beginAtZero: true, ticks: { stepSize: 1 }, grid: { color: '#e1ddd4' }, border: { display: false } },
                        y: { grid: { display: false } }
                    }
                }
            });
        }
    </script>
<?php include 'footer.php'; ?>
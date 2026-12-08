<?php
require_once __DIR__.'/includes/app.php';
$about = textValue($_GET, 'view') === 'about';
pageStart($about ? 'What we do' : 'Home', true);
?>
<link rel="stylesheet" href="<?= APP_BASE ?>/assets/css/landing-home.css?v=<?= filemtime(__DIR__.'/assets/css/landing-home.css') ?>">
<div class="dorm-home">
<canvas class="gravity-stars" aria-hidden="true"></canvas>
<?php require __DIR__.'/includes/public_navigation.php'; ?>
<section aria-labelledby="home-title">
    <h1 id="home-title"><?= $about ? 'What we do' : 'Find your room.' ?></h1>
    <p><?= $about ? e(systemName()).' helps you check room availability and request a reservation. Our staff manage bookings, room assignments, and rent payments in one place.' : 'A girls-only dormitory for students and working boarders in '.e(systemLocation()).'.' ?></p>
    <a class="browse-link" href="booking/index.php">Browse rooms <span aria-hidden="true">↗</span></a>
</section>
</div>
</main><script defer src="<?= APP_BASE ?>/assets/js/gravity-stars.js?v=<?= filemtime(__DIR__.'/assets/js/gravity-stars.js') ?>"></script></body></html>

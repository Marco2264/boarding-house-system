<?php $bookingNav = str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/booking/'); ?>
<header class="dorm-navigation">
    <a class="dorm-brand" href="<?= APP_BASE ?>/landing.php"><?php if ($logo=systemImageUrl('logo')): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?><?= e(systemName()) ?></a>
    <nav aria-label="Main navigation"><a href="<?= APP_BASE ?>/landing.php" <?= isset($about) && !$about ? 'aria-current="page"' : '' ?>>Home</a><a href="<?= APP_BASE ?>/landing.php?view=about" <?= !empty($about) ? 'aria-current="page"' : '' ?>>What we do</a><a href="<?= APP_BASE ?>/booking/index.php" <?= $bookingNav ? 'aria-current="location"' : '' ?>>Rooms</a></nav>
    <?php if ($bookingNav): ?>
    <div class="booking-nav-actions">
        <form class="booking-search-filters" action="<?= APP_BASE ?>/booking/index.php" method="get" role="search">
            <label><input type="search" name="q" aria-label="Search rooms" placeholder="Search rooms" data-room-search value="<?= e(textValue($_GET,'q')) ?>"></label>
            <button type="button" data-room-clear hidden aria-label="Clear search">×</button>
        </form>
    <?php endif; ?>
    <a class="staff-link" href="<?= APP_BASE ?>/auth/login.php">Staff login</a>
    <?php if ($bookingNav): ?></div><?php endif; ?>
</header>

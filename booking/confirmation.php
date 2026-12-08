<?php
require_once __DIR__.'/../includes/app.php';
$reference=$_SESSION['booking_reference'] ?? null;
$receipt=$_SESSION['booking_receipt'] ?? null;
if (!$reference) redirect('index.php');
pageStart('Reservation submitted',true);
?>
<link rel="stylesheet" href="<?= APP_BASE ?>/assets/css/public-theme.css?v=<?= filemtime(__DIR__.'/../assets/css/public-theme.css') ?>">
<section class="booking-confirmation" aria-labelledby="confirmation-title">
<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg>
<h1 id="confirmation-title">Reservation request sent</h1>
<p>Our team will review your request. Keep your reference number for follow-up.</p>
<dl><div><dt>Reference</dt><dd><?= e($reference) ?></dd></div><?php if($receipt): ?><div><dt>Applicant</dt><dd><?= e($receipt['full_name']) ?></dd></div><div><dt>Room</dt><dd><?= e($receipt['room_name']) ?></dd></div><?php endif; ?><div><dt>Status</dt><dd>Pending approval</dd></div></dl>
<a class="btn" href="index.php">Back to rooms</a>
</section>
<?php pageEnd(); ?>

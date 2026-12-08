<?php
// Render the shared reservation handler as a dedicated form page.
$_GET['room_id'] = $_GET['room_id'] ?? '';
$_GET['reserve'] = '1';
require __DIR__.'/index.php';

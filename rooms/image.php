<?php
require_once __DIR__.'/../includes/app.php';
$image = dbOne($pdo, 'SELECT i.*, r.is_published FROM room_images i JOIN rooms r ON r.id=i.room_id WHERE i.id=?', [validId($_GET['id'] ?? null)]);
if (!$image || (!$image['is_published'] && !refreshAuthenticatedUser())) failPage('Image not found.');
if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D', $image['filename'])) failPage('Image not found.');
$path = __DIR__.'/../uploads/rooms/'.$image['filename'];
if (!is_file($path)) failPage('Image not found.');
header('Content-Type: '.$image['mime_type']);
header('Content-Length: '.filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
session_write_close();
readfile($path);

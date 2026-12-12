<?php
require_once __DIR__.'/../includes/app.php';
requireBoarderAccess();

$id = validId($_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['boarder_id'] ?? null) : ($_GET['id'] ?? null));
if (!$id || !dbOne($pdo, 'SELECT id FROM boarders WHERE id=? AND deleted_at IS NULL', [$id])) {
    failPage('Boarder not found.', 404);
}
$path = __DIR__.'/../uploads/client-photos/'.$id.'.img';
$allowed = ['image/jpeg', 'image/png', 'image/webp'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePermission('manage_clients');
    postGuard();
    try {
        $photo = $_FILES['photo'] ?? [];
        $tmp = $photo['tmp_name'] ?? '';
        if (($photo['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)) {
            throw new RuntimeException('Choose a JPG, PNG, or WebP image up to 5 MB.');
        }
        $size = filesize($tmp);
        if ($size === false || $size < 1 || $size > 5 * 1024 * 1024) {
            throw new RuntimeException('Profile photos must be 5 MB or smaller.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $dimensions = @getimagesize($tmp);
        if (!in_array($mime, $allowed, true) || !$dimensions || $dimensions['mime'] !== $mime || $dimensions[0] > 6000 || $dimensions[1] > 6000) {
            throw new RuntimeException('Choose a valid JPG, PNG, or WebP image no larger than 6000 × 6000 pixels.');
        }
        $staged = dirname($path).'/'.bin2hex(random_bytes(16)).'.tmp';
        try {
            if (!move_uploaded_file($tmp, $staged) || !@rename($staged, $path)) {
                throw new RuntimeException('Unable to save the profile photo.');
            }
        } finally {
            if (is_file($staged)) unlink($staged);
        }
        setFlash('success', 'Profile photo saved.');
    } catch (Throwable $error) {
        setFlash('error', friendlyError($error));
    }
    redirect('view.php?'.http_build_query(['id'=>$id, 'record_modal'=>'1']));
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, POST');
    failPage('Method not allowed.', 405);
}
if (!is_file($path)) failPage('Photo not found.', 404);
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
if (!in_array($mime, $allowed, true)) failPage('Photo not found.', 404);
header('Content-Type: '.$mime);
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
session_write_close();
readfile($path);

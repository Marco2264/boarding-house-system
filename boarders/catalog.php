<?php
require_once __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/boarder_catalogs.php';
requireLogin();
session_write_close();
header('Content-Type: application/json; charset=utf-8');
try {
    $kind = textValue($_GET, 'kind');
    $items = $kind === 'occupations' ? occupationChoices(textValue($_GET, 'q')) : addressChoices($kind, textValue($_GET, 'parent'));
    echo json_encode(['items'=>$items], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    http_response_code(503);
    echo json_encode(['error'=>friendlyError($error)]);
}

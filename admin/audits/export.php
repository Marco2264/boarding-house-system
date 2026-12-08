<?php
require_once __DIR__.'/../../includes/app.php';
require_once __DIR__.'/../../includes/activity_log_query.php';
requireRole('admin');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    failPage('Method not allowed.', 405);
}
$viewer = (int)currentUser()['id'];
$filters = activityLogFilters($_GET);
// The streamed export uses the same filter and sort as the table.
session_write_close();
$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
$statement = activityLogStatement($pdo, $filters, $viewer);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="activity-logs-'.date('Y-m-d').'.csv"');
header('Cache-Control: no-store');
$out = fopen('php://output', 'wb');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['User Name','Username','User Email','Action','Timestamp','Description'], ',', '"', '');
while ($entry = $statement->fetch()) {
    $cells = [
        activityLogActor($entry), $entry['username'], $entry['email'], $entry['action_label'],
        $entry['created_at'], $entry['description'],
    ];
    $cells = array_map(static function ($value): string {
        $cell = (string)$value;
        // Spreadsheet applications can interpret untrusted CSV cells as formulas.
        return preg_match('/^(?:[\t\r\n]|[\x00-\x20]*[=+@-])/', $cell) ? "'".$cell : $cell;
    }, $cells);
    fputcsv($out, $cells, ',', '"', '');
}
fclose($out);

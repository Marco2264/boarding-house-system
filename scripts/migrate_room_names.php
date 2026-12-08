<?php
// Run from the command line after starting MySQL in XAMPP.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/database.php';

$columns = $pdo->query('SHOW COLUMNS FROM rooms')->fetchAll(PDO::FETCH_UNIQUE);
$hasNumber = isset($columns['room_number']);
$nameExpression = $hasNumber
    ? "COALESCE(NULLIF(TRIM(room_name),''),NULLIF(TRIM(room_number),''),CONCAT('Room ',id))"
    : "COALESCE(NULLIF(TRIM(room_name),''),CONCAT('Room ',id))";
$duplicates = $pdo->query("SELECT {$nameExpression} AS name, COUNT(*) AS total FROM rooms GROUP BY {$nameExpression} HAVING COUNT(*) > 1")->fetchAll();
if ($duplicates) {
    fwrite(STDERR, "Migration stopped: these room names must be made unique first:\n".json_encode($duplicates, JSON_PRETTY_PRINT)."\n");
    exit(1);
}
$rows = $pdo->query('SELECT * FROM rooms ORDER BY id')->fetchAll();
$backup = tempnam(sys_get_temp_dir(), 'room-schema-backup-');
if ($backup === false || file_put_contents($backup, json_encode([
    'schema' => $pdo->query('SHOW CREATE TABLE rooms')->fetch()['Create Table'],
    'rooms' => $rows,
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false) {
    throw new RuntimeException('Cannot back up rooms; migration cancelled.');
}
echo "Room backup: {$backup}\n";
$pdo->exec("UPDATE rooms SET room_name={$nameExpression}");
$indexes = $pdo->query('SHOW INDEX FROM rooms')->fetchAll();
$uniqueNames = [];
foreach ($indexes as $index) {
    if (!(int)$index['Non_unique']) $uniqueNames[$index['Key_name']][] = $index['Column_name'];
}
$changes = ['MODIFY room_name VARCHAR(100) NOT NULL'];
if (!in_array(['room_name'], $uniqueNames, true)) $changes[] = 'ADD UNIQUE KEY uq_rooms_room_name (room_name)';
if (!str_contains($columns['id']['Extra'], 'auto_increment')) {
    // Preserve the existing integer type and every existing ID.
    $type = $columns['id']['Type'];
    if (!preg_match('/^(tinyint|smallint|mediumint|int|bigint)(\(\d+\))?( unsigned)?$/i', $type)) throw new RuntimeException('Unexpected room ID type.');
    $changes[] = "MODIFY id {$type} NOT NULL AUTO_INCREMENT";
}
if ($hasNumber) $changes[] = 'DROP COLUMN room_number';
$pdo->exec('ALTER TABLE rooms '.implode(', ', $changes));
$ids = $pdo->query('SELECT id FROM rooms ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
if ($ids !== array_column($rows, 'id')) throw new RuntimeException('Room ID verification failed.');
echo "Migration complete: unique required room names, automatic IDs, no room_number column. Existing IDs preserved.\n";

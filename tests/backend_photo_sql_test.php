<?php
require_once __DIR__ . '/../config/app.php';

$db = getDbConnection();

$tables = [
    ['destinations', 'image_url'],
    ['hotels', 'image_url'],
    ['vehicles', 'image_url'],
    ['guides', 'photo_url'],
    ['drivers', 'photo_url'],
];

$results = [];
foreach ($tables as [$table, $column]) {
    $stmt = $db->query("SHOW COLUMNS FROM `$table`");
    $columns = array_map(fn($row) => $row['Field'] ?? '', $stmt->fetchAll());
    $hasColumn = in_array($column, $columns, true);
    $count = $hasColumn ? (int)$db->query("SELECT COUNT(*) FROM `$table`")->fetchColumn() : 0;
    $empty = $hasColumn ? (int)$db->query("SELECT COUNT(*) FROM `$table` WHERE COALESCE(TRIM(`$column`), '') = ''")->fetchColumn() : 0;
    $results[] = [$table, $column, $hasColumn, $count, $empty];
}

header('Content-Type: application/json');
echo json_encode(['ok' => true, 'results' => $results], JSON_PRETTY_PRINT);

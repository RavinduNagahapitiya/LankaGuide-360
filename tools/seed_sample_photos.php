<?php
require_once __DIR__ . '/../config/app.php';

$db = getDbConnection();

function columnExists(PDO $db, string $table, string $column): bool
{
    $stmt = $db->query("SHOW COLUMNS FROM `$table`");
    foreach ($stmt->fetchAll() as $row) {
        if (($row['Field'] ?? '') === $column) {
            return true;
        }
    }
    return false;
}

function updateEmptyValues(PDO $db, string $table, string $column, string $value): int
{
    if (!columnExists($db, $table, $column)) {
        throw new RuntimeException("Column $column not found in $table");
    }

    $stmt = $db->prepare("UPDATE `$table` SET `$column` = :value WHERE COALESCE(TRIM(`$column`), '') = ''");
    $stmt->execute([':value' => $value]);
    return $stmt->rowCount();
}

$updates = [];
$updates[] = ['destinations', 'image_url', 'sample-destination.svg'];
$updates[] = ['hotels', 'image_url', 'sample-hotel.svg'];
$updates[] = ['vehicles', 'image_url', 'sample-vehicle.svg'];
$updates[] = ['guides', 'photo_url', 'sample-guide.svg'];
$updates[] = ['drivers', 'photo_url', 'sample-driver.svg'];

foreach ($updates as [$table, $column, $value]) {
    $updated = updateEmptyValues($db, $table, $column, $value);
    echo $table . '.' . $column . ' => ' . $updated . PHP_EOL;
}

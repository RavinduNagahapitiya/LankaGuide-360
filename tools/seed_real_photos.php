<?php
/**
 * seed_real_photos.php — Backfills richer image/photo URLs for the main
 * public-facing records so the planner and destination cards feel more vivid.
 *
 *   php tools/seed_real_photos.php
 */

require_once __DIR__ . '/../config/db.php';
$db = getDbConnection();
$nl = (php_sapi_name() === 'cli') ? "\n" : "<br>\n";
function say(string $s): void { global $nl; echo $s . $nl; }

function columnExists(PDO $db, string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (array_key_exists($key, $cache)) return $cache[$key];
    $stmt = $db->query("SHOW COLUMNS FROM `$table`");
    if (!$stmt) { $cache[$key] = false; return false; }
    foreach ($stmt->fetchAll() as $row) {
        if (($row['Field'] ?? '') === $column) { $cache[$key] = true; return true; }
    }
    $cache[$key] = false; return false;
}

function isPlaceholderValue(?string $value): bool
{
    $v = strtolower(trim((string)($value ?? '')));
    if ($v === '') {
        return true;
    }
    $placeholders = [
        'sample-destination.svg',
        'sample-hotel.svg',
        'sample-vehicle.svg',
        'sample-guide.svg',
        'sample-driver.svg',
        'planner-placeholder.svg',
        'planner-hero.svg',
        'sample-destination',
        'sample-hotel',
        'sample-vehicle',
        'sample-guide',
        'sample-driver',
        'placeholder',
        'placeholder.svg',
    ];
    foreach ($placeholders as $placeholder) {
        if ($v === $placeholder || strpos($v, $placeholder) !== false) {
            return true;
        }
    }
    return false;
}

$destinations = [
    'Cultural Triangle' => 'https://images.unsplash.com/photo-1518548419970-58e3b4079ab2?auto=format&fit=crop&w=1400&q=80',
    'Southern Coast' => 'https://images.unsplash.com/photo-1507525428034-b723cf961d3e?auto=format&fit=crop&w=1400&q=80',
    'Hill Country' => 'https://images.unsplash.com/photo-1501785888041-af3ef285b470?auto=format&fit=crop&w=1400&q=80',
    'East Coast' => 'https://images.unsplash.com/photo-1500375592092-40eb2168fd21?auto=format&fit=crop&w=1400&q=80',
    'Northern' => 'https://images.unsplash.com/photo-1517760444937-f6397edcbbcd?auto=format&fit=crop&w=1400&q=80',
    'Western' => 'https://images.unsplash.com/photo-1527631746610-bca00a040d60?auto=format&fit=crop&w=1400&q=80',
];

if (columnExists($db, 'destinations', 'image_url')) {
    $destRows = $db->query('SELECT id, region, image_url FROM destinations')->fetchAll();
    $updatedDest = 0;
    foreach ($destRows as $row) {
        $current = trim((string)($row['image_url'] ?? ''));
        if (!isPlaceholderValue($current)) {
            continue;
        }
        $region = trim((string)($row['region'] ?? ''));
        $url = $destinations[$region] ?? $destinations['Western'];
        $stmt = $db->prepare('UPDATE destinations SET image_url = ? WHERE id = ?');
        $stmt->execute([$url, (int)$row['id']]);
        $updatedDest += $stmt->rowCount();
    }
    say("✓ destinations updated: {$updatedDest}");
}

if (columnExists($db, 'hotels', 'image_url')) {
    $hotelRows = $db->query('SELECT id, image_url FROM hotels')->fetchAll();
    $updatedHotels = 0;
    $url = 'https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1400&q=80';
    foreach ($hotelRows as $row) {
        $current = trim((string)($row['image_url'] ?? ''));
        if (!isPlaceholderValue($current)) {
            continue;
        }
        $stmt = $db->prepare('UPDATE hotels SET image_url = ? WHERE id = ?');
        $stmt->execute([$url, (int)$row['id']]);
        $updatedHotels += $stmt->rowCount();
    }
    say("✓ hotels updated: {$updatedHotels}");
}

if (columnExists($db, 'vehicles', 'image_url')) {
    $vehicleRows = $db->query('SELECT id, image_url FROM vehicles')->fetchAll();
    $updatedVehicles = 0;
    $url = 'https://images.unsplash.com/photo-1489824904134-891ab64532f1?auto=format&fit=crop&w=1400&q=80';
    foreach ($vehicleRows as $row) {
        $current = trim((string)($row['image_url'] ?? ''));
        if (!isPlaceholderValue($current)) {
            continue;
        }
        $stmt = $db->prepare('UPDATE vehicles SET image_url = ? WHERE id = ?');
        $stmt->execute([$url, (int)$row['id']]);
        $updatedVehicles += $stmt->rowCount();
    }
    say("✓ vehicles updated: {$updatedVehicles}");
}

if (columnExists($db, 'guides', 'photo_url')) {
    $guideRows = $db->query('SELECT id, photo_url FROM guides')->fetchAll();
    $updatedGuides = 0;
    $url = 'https://images.unsplash.com/photo-1500648767791-00dcc994a43e?auto=format&fit=crop&w=900&q=80';
    foreach ($guideRows as $row) {
        $current = trim((string)($row['photo_url'] ?? ''));
        if (!isPlaceholderValue($current)) {
            continue;
        }
        $stmt = $db->prepare('UPDATE guides SET photo_url = ? WHERE id = ?');
        $stmt->execute([$url, (int)$row['id']]);
        $updatedGuides += $stmt->rowCount();
    }
    say("✓ guides updated: {$updatedGuides}");
}

if (columnExists($db, 'drivers', 'photo_url')) {
    $driverRows = $db->query('SELECT id, photo_url FROM drivers')->fetchAll();
    $updatedDrivers = 0;
    $url = 'https://images.unsplash.com/photo-1506794778202-cad84cf45f1d?auto=format&fit=crop&w=900&q=80';
    foreach ($driverRows as $row) {
        $current = trim((string)($row['photo_url'] ?? ''));
        if (!isPlaceholderValue($current)) {
            continue;
        }
        $stmt = $db->prepare('UPDATE drivers SET photo_url = ? WHERE id = ?');
        $stmt->execute([$url, (int)$row['id']]);
        $updatedDrivers += $stmt->rowCount();
    }
    say("✓ drivers updated: {$updatedDrivers}");
}

say('Done.');

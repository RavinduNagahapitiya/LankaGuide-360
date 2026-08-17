<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/TripRecommender.php';

$db = getDbConnection();
$pageTitle = 'Trip Planner — LankaGuide 360';

function plannerColumnExists(PDO $db, string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    $stmt = $db->query("SHOW COLUMNS FROM `$table`");
    if (!$stmt) {
        $cache[$key] = false;
        return false;
    }

    foreach ($stmt->fetchAll() as $row) {
        if (($row['Field'] ?? '') === $column) {
            $cache[$key] = true;
            return true;
        }
    }

    $cache[$key] = false;
    return false;
}

function plannerPhotoForRecord(?string $imageRef, ?string $label = null, string $fallback = 'assets/img/planner-placeholder.svg'): ?string
{
    $ref = trim((string)($imageRef ?? ''));
    if ($ref !== '') {
        if (str_starts_with($ref, 'assets/')) {
            return BASE_URL . '/' . ltrim($ref, '/');
        }
        if (str_starts_with($ref, '/assets/')) {
            return BASE_URL . ltrim($ref, '/');
        }
        if (preg_match('#^(https?:)?//#i', $ref) || $ref[0] === '/') {
            return $ref;
        }
        return asset('img/' . ltrim($ref, '/'));
    }

    $label = trim((string)$label);
    if ($label === '') {
        return asset(ltrim($fallback, '/'));
    }

    $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($label));
    $slug = trim((string)$slug, '-');
    if ($slug === '') {
        return asset(ltrim($fallback, '/'));
    }

    foreach (['.jpg', '.jpeg', '.png', '.webp', '.gif', '.svg'] as $ext) {
        $path = __DIR__ . '/../assets/img/' . $slug . $ext;
        if (file_exists($path)) {
            return asset('img/' . $slug . $ext);
        }
    }

    return asset(ltrim($fallback, '/'));
}

function plannerPhotoForLabel(?string $label, string $fallback = 'assets/img/planner-placeholder.svg'): ?string
{
    return plannerPhotoForRecord(null, $label, $fallback);
}

function plannerShortLabel(string $value, int $length = 24): string
{
    $value = trim($value);
    if (mb_strlen($value) <= $length) {
        return $value;
    }

    return mb_substr($value, 0, $length - 1) . '…';
}

function plannerDistrictPreview(PDO $db, array $districtRow): array
{
    $districtName = trim((string)($districtRow['name'] ?? ''));
    $region = trim((string)($districtRow['region'] ?? ''));

    $placesStmt = $db->prepare(
        'SELECT id, name, district, short_description, image_url FROM destinations WHERE is_active = 1 AND (district = ? OR region = ? OR district LIKE ?) ORDER BY rating DESC LIMIT 3'
    );
    $placesStmt->execute([$districtName, $region, '%' . $districtName . '%']);
    $places = $placesStmt->fetchAll();

    $hotelsStmt = $db->prepare(
        'SELECT id, name, region, district, image_url FROM hotels WHERE is_active = 1 AND (district = ? OR region = ? OR district LIKE ?) ORDER BY rating DESC LIMIT 2'
    );
    $hotelsStmt->execute([$districtName, $region, '%' . $districtName . '%']);
    $hotels = $hotelsStmt->fetchAll();

    $guidesStmt = $db->prepare(
        'SELECT id, full_name, region, photo_url FROM guides WHERE is_active = 1 AND (region = ? OR region LIKE ?) ORDER BY rating DESC LIMIT 2'
    );
    $guidesStmt->execute([$districtName, '%' . $districtName . '%']);
    $guides = $guidesStmt->fetchAll();

    $vehiclesStmt = $db->prepare(
        'SELECT id, name, region, type, image_url FROM vehicles WHERE is_active = 1 AND (region = ? OR region LIKE ?) ORDER BY rate_per_day_lkr LIMIT 2'
    );
    $vehiclesStmt->execute([$districtName, '%' . $districtName . '%']);
    $vehicles = $vehiclesStmt->fetchAll();

    return [
        'places' => $places,
        'hotels' => $hotels,
        'guides' => $guides,
        'vehicles' => $vehicles,
    ];
}

function plannerSelectedValue($currentValue, $candidate): string
{
    if (is_array($currentValue)) {
        return in_array($candidate, $currentValue, true) ? 'selected' : '';
    }

    return ((string)$currentValue === (string)$candidate) ? 'selected' : '';
}

function plannerCheckedValue($currentValue, $candidate): string
{
    if (is_array($currentValue)) {
        return in_array($candidate, $currentValue, true) ? 'checked' : '';
    }

    return ((string)$currentValue === (string)$candidate) ? 'checked' : '';
}

function plannerOptimizeDistricts(array $districtIds, ?int $startLocationId, ?int $endLocationId, array $locationRows): array
{
    if (!$districtIds) {
        return [];
    }

    $ordered = array_values(array_unique(array_map('intval', $districtIds)));
    $startId = $startLocationId ? (int)$startLocationId : null;
    $endId = $endLocationId ? (int)$endLocationId : null;

    $startInList = $startId && in_array($startId, $ordered, true);
    $endInList = $endId && in_array($endId, $ordered, true);

    if ($startInList) {
        $ordered = array_values(array_filter($ordered, fn($id) => $id !== $startId));
        array_unshift($ordered, $startId);
    }
    if ($endInList) {
        $ordered = array_values(array_filter($ordered, fn($id) => $id !== $endId));
        $ordered[] = $endId;
    }

    $lookup = [];
    foreach ($locationRows as $row) {
        $lookup[(int)$row['id']] = $row;
    }

    usort($ordered, function ($a, $b) use ($lookup): int {
        $rowA = $lookup[$a] ?? null;
        $rowB = $lookup[$b] ?? null;
        $regionA = strtolower((string)($rowA['region'] ?? ''));
        $regionB = strtolower((string)($rowB['region'] ?? ''));
        $priority = ['western' => 0, 'southern' => 1, 'central' => 2, 'uva' => 3, 'sabaragamuwa' => 4, 'north central' => 5, 'north western' => 6, 'northern' => 7, 'eastern' => 8];
        $pA = $priority[$regionA] ?? 9;
        $pB = $priority[$regionB] ?? 9;
        if ($pA !== $pB) {
            return $pA <=> $pB;
        }
        return $a <=> $b;
    });

    return $ordered;
}

function plannerRouteSvg(array $items): string
{
    $points = [];
    foreach ($items as $item) {
        $dest = $item['destination'] ?? null;
        if (!$dest) {
            continue;
        }
        $lat = isset($dest['latitude']) ? (float)$dest['latitude'] : null;
        $lng = isset($dest['longitude']) ? (float)$dest['longitude'] : null;
        if ($lat === null || $lng === null) {
            continue;
        }
        $points[] = ['lat' => $lat, 'lng' => $lng, 'name' => $dest['name'] ?? 'Stop'];
    }

    if (count($points) < 2) {
        return '<div class="text-muted small">Add a few destination stops to preview a route map.</div>';
    }

    $lats = array_column($points, 'lat');
    $lngs = array_column($points, 'lng');
    $minLat = min($lats) - 0.25;
    $maxLat = max($lats) + 0.25;
    $minLng = min($lngs) - 0.25;
    $maxLng = max($lngs) + 0.25;

    $coords = [];
    foreach ($points as $point) {
        $x = 50 + (($point['lng'] - $minLng) / ($maxLng - $minLng)) * 500;
        $y = 250 - (($point['lat'] - $minLat) / ($maxLat - $minLat)) * 200;
        $coords[] = ['x' => round($x, 1), 'y' => round($y, 1)];
    }

    $polyline = implode(' ', array_map(fn($p) => $p['x'] . ',' . $p['y'], $coords));
    $markers = '';
    foreach ($coords as $index => $coord) {
        $markers .= '<circle cx="' . $coord['x'] . '" cy="' . $coord['y'] . '" r="7" fill="#f4b942" stroke="#fff" stroke-width="3"></circle>';
        $markers .= '<circle cx="' . $coord['x'] . '" cy="' . $coord['y'] . '" r="18" fill="rgba(244,185,66,0.16)"></circle>';
    }

    return '<svg viewBox="0 0 600 320" role="img" aria-label="Generated route map"><path d="M' . $polyline . '" stroke="#2d8f71" stroke-width="8" fill="none" stroke-linecap="round"></path>' . $markers . '</svg>';
}

$categories = $db->query('SELECT * FROM categories ORDER BY name')->fetchAll();
$locations = $db->query('SELECT * FROM locations WHERE is_active = 1 ORDER BY name')->fetchAll();
$districtLocations = $db->query("SELECT * FROM locations WHERE is_active = 1 AND type = 'district' ORDER BY name")->fetchAll();
$priorities = $db->query('SELECT * FROM trip_priorities ORDER BY name')->fetchAll();

$hotels = $db->query('SELECT * FROM hotels WHERE is_active = 1 ORDER BY ' . (plannerColumnExists($db, 'hotels', 'rating') ? 'rating DESC, ' : '') . 'price_per_night_lkr')->fetchAll();
$vehicles = $db->query('SELECT * FROM vehicles WHERE is_active = 1 ORDER BY ' . (plannerColumnExists($db, 'vehicles', 'rating') ? 'rating DESC, ' : '') . 'rate_per_day_lkr')->fetchAll();
$guides = $db->query('SELECT * FROM guides WHERE is_active = 1 ORDER BY ' . (plannerColumnExists($db, 'guides', 'rating') ? 'rating DESC, ' : '') . 'daily_rate_lkr')->fetchAll();
$drivers = $db->query('SELECT * FROM drivers WHERE is_active = 1 ORDER BY ' . (plannerColumnExists($db, 'drivers', 'rating') ? 'rating DESC, ' : '') . 'daily_rate_lkr')->fetchAll();

$plannerState = $_SESSION['trip_planner_state'] ?? [];
$plannerResult = $_SESSION['trip_planner_last_result'] ?? null;
$planId = null;
$errors = [];
$step = 1;
$action = 'start';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['planner_action'] ?? 'next';
    $step = max(1, min(5, (int)($_POST['planner_step'] ?? 1)));

    if ($action === 'reset') {
        $_SESSION['trip_planner_state'] = [];
        $_SESSION['trip_planner_last_result'] = null;
        $plannerState = [];
        $plannerResult = null;
        $step = 1;
    } elseif ($action === 'back') {
        $step = max(1, $step - 1);
    } elseif ($action === 'next') {
        $step = min(5, $step + 1);
    }

    $incoming = $_POST;
    unset($incoming['planner_action'], $incoming['planner_step']);
    if (!empty($incoming['selected_categories'])) {
        $incoming['interests'] = array_values(array_filter(array_map('trim', (array)$incoming['selected_categories'])));
    }
    if (!empty($incoming['selected_districts'])) {
        $incoming['districts'] = array_values(array_filter(array_map('intval', (array)$incoming['selected_districts'])));
    }
    if (!empty($incoming['selected_places'])) {
        $incoming['selected_places'] = array_values(array_filter(array_map('intval', (array)$incoming['selected_places'])));
    }
    if (!empty($incoming['meal_preferences'])) {
        $incoming['meal_preferences'] = array_values(array_filter(array_map('trim', (array)$incoming['meal_preferences'])));
    }

    $plannerState = array_replace($plannerState, $incoming);
    $_SESSION['trip_planner_state'] = $plannerState;

    if ($action === 'generate' || ($action === 'next' && $step === 5)) {
        $interests = array_values(array_filter(array_map('trim', $plannerState['interests'] ?? [])));
        if (!$interests) {
            $interests = ['culture', 'beaches', 'hill-country', 'wildlife'];
        }

        $budget = in_array($plannerState['budget'] ?? 'medium', ['low', 'medium', 'high'], true) ? $plannerState['budget'] : 'medium';
        $days = max(1, min(21, (int)($plannerState['days'] ?? 5)));
        $travelers = max(1, min(40, (int)($plannerState['travelers'] ?? 2)));
        $travelStyle = trim((string)($plannerState['travel_style'] ?? ''));
        $startLocationId = !empty($plannerState['start_location_id']) ? (int)$plannerState['start_location_id'] : null;
        $mainDestinationId = !empty($plannerState['main_destination_id']) ? (int)$plannerState['main_destination_id'] : null;
        $selectedDistricts = array_values(array_filter(array_map('intval', $plannerState['districts'] ?? [])));
        $selectedTowns = array_values(array_filter(array_map('intval', $plannerState['towns'] ?? [])));
        $includePopular = !empty($plannerState['include_popular']);
        $includeHidden = !empty($plannerState['include_hidden_gems']);
        $priorityId = !empty($plannerState['priority_id']) ? (int)$plannerState['priority_id'] : null;
        $selectedPlaces = array_values(array_filter(array_map('intval', $plannerState['selected_places'] ?? [])));

        $recommender = new TripRecommender($db);
        $plannerResult = $recommender->recommend(
            $interests,
            $budget,
            $days,
            $travelStyle ?: null,
            $startLocationId,
            $mainDestinationId,
            array_values(array_unique(array_merge($selectedTowns, $selectedDistricts))),
            $includePopular,
            $includeHidden,
            $priorityId,
            $travelers,
            $selectedPlaces
        );

        try {
            $visitorId = isLoggedIn() && currentUser()['role'] === 'customer' ? (int)currentUser()['id'] : null;
            $planId = $recommender->savePlan($plannerResult, $visitorId, 'My Sri Lanka Trip');
            $_SESSION['trip_planner_last_result'] = $plannerResult;
        } catch (Throwable $e) {
            error_log('trip planner save failed: ' . $e->getMessage());
        }
    }
}

$selectedCategories = array_values(array_filter(array_map('trim', $plannerState['interests'] ?? [])));
$selectedDistricts = array_values(array_filter(array_map('intval', $plannerState['districts'] ?? [])));
$selectedPlaces = array_values(array_filter(array_map('intval', $plannerState['selected_places'] ?? [])));
$selectedTowns = array_values(array_filter(array_map('intval', $plannerState['towns'] ?? [])));
$mealPreferences = array_values(array_filter(array_map('trim', $plannerState['meal_preferences'] ?? [])));
$optimizedDistricts = plannerOptimizeDistricts($selectedDistricts, !empty($plannerState['start_location_id']) ? (int)$plannerState['start_location_id'] : null, !empty($plannerState['end_location_id']) ? (int)$plannerState['end_location_id'] : null, $districtLocations);

$selectedDistrictNames = [];
$districtLookup = [];
foreach ($districtLocations as $district) {
    $districtLookup[(int)$district['id']] = $district;
}
foreach ($optimizedDistricts as $districtId) {
    $districtRow = $districtLookup[$districtId] ?? null;
    if ($districtRow) {
        $selectedDistrictNames[] = $districtRow['name'];
    }
}

$categoryLookup = [];
foreach ($categories as $category) {
    $categoryLookup[$category['slug']] = $category;
}

$heroPhoto = asset('img/planner-hero.svg');

include __DIR__ . '/../includes/header.php';
?>

<section class="section-pad" style="padding-top:2.8rem;padding-bottom:4.5rem;">
  <div class="container">
    <div class="text-center mb-4" style="max-width:980px;margin:0 auto 2rem;">
      <span class="eyebrow">Sample-inspired trip planner</span>
      <h2 class="mb-3">Build a Sri Lanka route that feels like a polished travel app</h2>
      <p class="text-muted mb-0">This flow mirrors the sample experience with a hero start, interest selection, district discovery, place picks, stays and a final itinerary.</p>
    </div>

    <div class="row g-4 align-items-start">
      <div class="col-lg-4">
        <div class="planner-shell p-4 sticky-top" style="top:95px;">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
              <div class="eyebrow">Planner flow</div>
              <h4 class="mb-0">Step <?= (int)$step ?> of 5</h4>
            </div>
            <span class="badge text-bg-success-subtle text-success">Live recommendation</span>
          </div>
          <div class="progress" style="height:8px;">
            <div class="progress-bar" role="progressbar" style="width:<?= round(($step / 5) * 100) ?>%"></div>
          </div>
          <div class="planner-step-list mt-4">
            <?php $stepLabels = ['Preferences', 'Districts', 'Places', 'Services', 'Trip Plan']; foreach ($stepLabels as $idx => $label): ?>
              <div class="planner-step-item <?= $idx + 1 === $step ? 'active' : '' ?>">
                <span class="step-num"><?= $idx + 1 ?></span>
                <span><?= e($label) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
          <?php if ($plannerResult): ?>
            <a href="itinerary.php?plan=<?= (int)$planId ?>" class="btn lg-btn-cta w-100 mt-4"><i class="bi bi-route"></i> Open itinerary</a>
          <?php endif; ?>
        </div>
      </div>

      <div class="col-lg-8">
        <form method="post" class="planner-shell p-4 p-lg-4">
          <input type="hidden" name="planner_action" value="next">
          <input type="hidden" name="planner_step" value="<?= (int)$step ?>">

          <?php if ($step === 1): ?>
            <div class="trip-hero-card rounded-4 overflow-hidden mb-4 position-relative">
              <img src="<?= e($heroPhoto) ?>" alt="Sri Lanka planner hero" class="w-100 h-100 object-fit-cover">
              <div class="position-absolute top-0 start-0 w-100 h-100" style="background:linear-gradient(90deg,rgba(6,41,26,.92) 0%,rgba(6,41,26,.68) 35%,rgba(6,41,26,.3) 100%)"></div>
              <div class="position-absolute top-0 start-0 p-4 p-lg-5 w-100 h-100 d-flex flex-column justify-content-center" style="z-index:2;">
                <div class="d-inline-flex align-items-center gap-2 rounded-pill px-3 py-2 bg-white/10 text-white mb-3" style="width:max-content;backdrop-filter:blur(10px);">
                  <i class="bi bi-compass-fill"></i>
                  Pearl of the Indian Ocean
                </div>
                <h3 class="text-white fw-bold mb-3" style="font-size:clamp(1.75rem,2.3vw,2.6rem);">Plan your dream Sri Lanka adventure in minutes.</h3>
                <p class="text-white-50 mb-4" style="max-width:680px;">Choose your preferred travel style, select iconic districts and hidden gems, then let the planner turn it into a day-by-day route with stays and transport.</p>
                <div class="d-flex flex-wrap gap-2">
                  <span class="trip-pill">25+ districts</span>
                  <span class="trip-pill">100+ places</span>
                  <span class="trip-pill">Curated stays</span>
                </div>
              </div>
            </div>

            <div class="mb-4">
              <div class="d-flex align-items-center gap-2 mb-2">
                <span class="step-num">1</span>
                <h5 class="mb-0">What kind of journey do you want?</h5>
              </div>
              <div class="row g-3 mt-2">
                <?php foreach ($categories as $category): $isActive = in_array($category['slug'], $selectedCategories, true); ?>
                  <div class="col-sm-6 col-lg-4">
                    <label class="trip-card d-flex align-items-start gap-2 p-3 h-100 <?= $isActive ? 'active' : '' ?>">
                      <input type="checkbox" name="selected_categories[]" value="<?= e($category['slug']) ?>" <?= $isActive ? 'checked' : '' ?>>
                      <span>
                        <strong><?= e($category['name']) ?></strong><br>
                        <span class="text-muted small">Matched to your interests and route preferences.</span>
                      </span>
                    </label>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label fw-semibold">Budget</label>
                <select name="budget" class="form-select">
                  <option value="low" <?= plannerSelectedValue($plannerState['budget'] ?? 'medium', 'low') ?>>Low</option>
                  <option value="medium" <?= plannerSelectedValue($plannerState['budget'] ?? 'medium', 'medium') ?>>Medium</option>
                  <option value="high" <?= plannerSelectedValue($plannerState['budget'] ?? 'medium', 'high') ?>>High</option>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold">Trip length</label>
                <input type="number" name="days" min="1" max="21" class="form-control" value="<?= e((string)($plannerState['days'] ?? 7)) ?>">
              </div>
            </div>

            <div class="row g-3 mt-2">
              <div class="col-md-6">
                <label class="form-label fw-semibold">Travelers</label>
                <input type="number" name="travelers" min="1" max="40" class="form-control" value="<?= e((string)($plannerState['travelers'] ?? 2)) ?>">
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold">Travel style</label>
                <select name="travel_style" class="form-select">
                  <option value="">Flexible</option>
                  <option value="relaxed" <?= plannerSelectedValue($plannerState['travel_style'] ?? '', 'relaxed') ?>>Relaxed</option>
                  <option value="adventurous" <?= plannerSelectedValue($plannerState['travel_style'] ?? '', 'adventurous') ?>>Adventurous</option>
                  <option value="family" <?= plannerSelectedValue($plannerState['travel_style'] ?? '', 'family') ?>>Family friendly</option>
                  <option value="romantic" <?= plannerSelectedValue($plannerState['travel_style'] ?? '', 'romantic') ?>>Romantic</option>
                </select>
              </div>
            </div>
          <?php elseif ($step === 2): ?>
            <div class="mb-4">
              <div class="d-flex align-items-center gap-2 mb-2">
                <span class="step-num">2</span>
                <h5 class="mb-0">Choose the districts you want to explore</h5>
              </div>
              <p class="text-muted mb-3">Pick as many districts as you like and we will shape a route around them with a richer set of local highlights.</p>
              <div class="row g-3">
                <?php foreach ($districtLocations as $district): $active = in_array((int)$district['id'], $selectedDistricts, true); $photo = plannerPhotoForLabel($district['name']); $preview = plannerDistrictPreview($db, $district); ?>
                  <div class="col-lg-6">
                    <label class="trip-card p-3 h-100 <?= $active ? 'active' : '' ?>">
                      <div class="d-flex align-items-start gap-3">
                        <div class="trip-photo-card" style="background-image:url('<?= e($photo) ?>')"></div>
                        <div class="flex-grow-1">
                          <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                              <strong><?= e($district['name']) ?></strong><br>
                              <span class="text-muted small"><?= e($district['region']) ?></span>
                            </div>
                            <input type="checkbox" name="selected_districts[]" value="<?= (int)$district['id'] ?>" <?= $active ? 'checked' : '' ?>>
                          </div>
                          <div class="mt-3">
                            <div class="small text-muted mb-2">Local highlights</div>
                            <div class="d-flex flex-wrap gap-2">
                              <?php if ($preview['places']): foreach ($preview['places'] as $place): ?><span class="trip-pill"><i class="bi bi-geo-alt-fill"></i><?= e(plannerShortLabel($place['name'], 20)) ?></span><?php endforeach; endif; ?>
                              <?php if ($preview['hotels']): foreach ($preview['hotels'] as $hotel): ?><span class="trip-pill"><i class="bi bi-building"></i><?= e(plannerShortLabel($hotel['name'], 20)) ?></span><?php endforeach; endif; ?>
                              <?php if ($preview['guides']): foreach ($preview['guides'] as $guide): ?><span class="trip-pill"><i class="bi bi-person-badge"></i><?= e(plannerShortLabel($guide['full_name'], 20)) ?></span><?php endforeach; endif; ?>
                              <?php if ($preview['vehicles']): foreach ($preview['vehicles'] as $vehicle): ?><span class="trip-pill"><i class="bi bi-car-front-fill"></i><?= e(plannerShortLabel($vehicle['name'], 20)) ?></span><?php endforeach; endif; ?>
                            </div>
                          </div>
                        </div>
                      </div>
                    </label>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label fw-semibold">Start location</label>
                <select name="start_location_id" class="form-select">
                  <option value="">Flexible</option>
                  <?php foreach ($locations as $location): ?>
                    <option value="<?= (int)$location['id'] ?>" <?= plannerSelectedValue($plannerState['start_location_id'] ?? null, $location['id']) ?>><?= e($location['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold">End location</label>
                <select name="end_location_id" class="form-select">
                  <option value="">Flexible</option>
                  <?php foreach ($locations as $location): ?>
                    <option value="<?= (int)$location['id'] ?>" <?= plannerSelectedValue($plannerState['end_location_id'] ?? null, $location['id']) ?>><?= e($location['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
          <?php elseif ($step === 3): ?>
            <div class="mb-4">
              <div class="d-flex align-items-center gap-2 mb-2">
                <span class="step-num">3</span>
                <h5 class="mb-0">Pick the places that matter most</h5>
              </div>
              <p class="text-muted mb-3">Your shortlisted districts are grouped so you can browse the best picks by region.</p>
              <?php
                $groupedPlaces = [];
                if ($selectedDistrictNames) {
                    foreach ($selectedDistrictNames as $districtName) {
                        $placeStmt = $db->prepare('SELECT * FROM destinations WHERE is_active = 1 AND district = ? ORDER BY rating DESC LIMIT 6');
                        $placeStmt->execute([$districtName]);
                        $rows = $placeStmt->fetchAll();
                        if ($rows) {
                            $groupedPlaces[$districtName] = $rows;
                        }
                    }
                }
                if (!$groupedPlaces) {
                    $defaultStmt = $db->query('SELECT * FROM destinations WHERE is_active = 1 ORDER BY rating DESC LIMIT 12');
                    $groupedPlaces = ['Popular picks' => $defaultStmt->fetchAll()];
                }
              ?>
              <div class="d-flex flex-column gap-4">
                <?php foreach ($groupedPlaces as $districtName => $placeRows): ?>
                  <div>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                      <h6 class="mb-0"><?= e($districtName) ?></h6>
                      <span class="badge text-bg-success-subtle text-success"><?= count($placeRows) ?> ideas</span>
                    </div>
                    <div class="row g-3">
                      <?php foreach ($placeRows as $place): $active = in_array((int)$place['id'], $selectedPlaces, true); $photo = plannerPhotoForRecord($place['image_url'] ?? null, $place['name']); ?>
                        <div class="col-md-6">
                          <label class="trip-card p-0 overflow-hidden h-100 <?= $active ? 'active' : '' ?>">
                            <div class="trip-photo-card w-100" style="height:180px;border-radius:0;background-image:url('<?= e($photo) ?>')"></div>
                            <div class="p-3">
                              <div class="d-flex justify-content-between align-items-start gap-2">
                                <div>
                                  <strong><?= e($place['name']) ?></strong><br>
                                  <span class="text-muted small"><?= e($place['district']) ?></span>
                                </div>
                                <input type="checkbox" name="selected_places[]" value="<?= (int)$place['id'] ?>" <?= $active ? 'checked' : '' ?>>
                              </div>
                              <p class="text-muted small mt-2 mb-0"><?= e($place['short_description']) ?></p>
                            </div>
                          </label>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          <?php elseif ($step === 4): ?>
            <div class="mb-4">
              <div class="d-flex align-items-center gap-2 mb-2">
                <span class="step-num">4</span>
                <h5 class="mb-0">Choose the stays and services for each stop</h5>
              </div>
              <p class="text-muted mb-3">Select a hotel, ride, and optional local guide for the route.</p>
              <div class="row g-3">
                <div class="col-md-6">
                  <label class="form-label fw-semibold">Hotel</label>
                  <select name="hotel_id" class="form-select">
                    <option value="">No hotel selected</option>
                    <?php foreach ($hotels as $hotel): $photo = plannerPhotoForRecord($hotel['image_url'] ?? null, $hotel['name']); ?>
                      <option value="<?= (int)$hotel['id'] ?>" <?= plannerSelectedValue($plannerState['hotel_id'] ?? null, $hotel['id']) ?>><?= e($hotel['name']) ?> · <?= e($hotel['region']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold">Vehicle</label>
                  <select name="vehicle_id" class="form-select">
                    <option value="">No vehicle selected</option>
                    <?php foreach ($vehicles as $vehicle): ?>
                      <option value="<?= (int)$vehicle['id'] ?>" <?= plannerSelectedValue($plannerState['vehicle_id'] ?? null, $vehicle['id']) ?>><?= e($vehicle['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>
              <div class="row g-3 mt-2">
                <div class="col-md-6">
                  <label class="form-label fw-semibold">Guide</label>
                  <select name="guide_id" class="form-select">
                    <option value="">No guide selected</option>
                    <?php foreach ($guides as $guide): ?>
                      <option value="<?= (int)$guide['id'] ?>" <?= plannerSelectedValue($plannerState['guide_id'] ?? null, $guide['id']) ?>><?= e($guide['full_name']) ?> · <?= e($guide['region']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold">Driver</label>
                  <select name="driver_id" class="form-select">
                    <option value="">No driver selected</option>
                    <?php foreach ($drivers as $driver): ?>
                      <option value="<?= (int)$driver['id'] ?>" <?= plannerSelectedValue($plannerState['driver_id'] ?? null, $driver['id']) ?>><?= e($driver['full_name']) ?> · <?= e($driver['region']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>
              <div class="mt-4">
                <label class="form-label fw-semibold">Meal preferences</label>
                <div class="d-flex flex-wrap gap-2">
                  <?php $mealOptions = ['Local Sri Lankan', 'Seafood', 'Vegetarian', 'Halal', 'Breakfast buffet']; foreach ($mealOptions as $meal): $active = in_array($meal, $mealPreferences, true); ?>
                    <label class="trip-pill <?= $active ? 'active' : '' ?>">
                      <input type="checkbox" name="meal_preferences[]" value="<?= e($meal) ?>" <?= $active ? 'checked' : '' ?>>
                      <?= e($meal) ?>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>
          <?php else: ?>
            <div class="mb-4">
              <div class="d-flex align-items-center gap-2 mb-2">
                <span class="step-num">5</span>
                <h5 class="mb-0">Generate your tailored itinerary</h5>
              </div>
              <div class="row g-3">
                <div class="col-md-6">
                  <div class="trip-card p-3">
                    <div class="eyebrow">Selected route</div>
                    <div class="fw-semibold"><?= e(implode(', ', $selectedDistrictNames)) ?: 'Your chosen districts' ?></div>
                    <div class="text-muted small mt-1"><?= count($selectedPlaces) ?> places selected</div>
                  </div>
                </div>
                <div class="col-md-6">
                  <div class="trip-card p-3">
                    <div class="eyebrow">Trip details</div>
                    <div class="text-muted small">Budget: <?= e(ucfirst($plannerState['budget'] ?? 'medium')) ?></div>
                    <div class="text-muted small">Days: <?= e((string)($plannerState['days'] ?? 7)) ?></div>
                    <div class="text-muted small">Travelers: <?= e((string)($plannerState['travelers'] ?? 2)) ?></div>
                  </div>
                </div>
              </div>
              <?php if ($plannerResult): ?>
                <div class="trip-card p-3 mt-3">
                  <div class="eyebrow">Preview</div>
                  <div class="planner-map-preview mt-2" aria-label="Optimized route preview">
                    <?= plannerRouteSvg($plannerResult['items']) ?>
                  </div>
                  <div class="mt-3">
                    <?php foreach ($plannerResult['items'] as $item): $dest = $item['destination']; ?>
                      <div class="d-flex justify-content-between align-items-center gap-2 py-2 border-top">
                        <div>
                          <strong><?= e($dest['name']) ?></strong><br>
                          <span class="text-muted small"><?= e($dest['region']) ?></span>
                        </div>
                        <span class="badge text-bg-success-subtle text-success">Day <?= (int)$item['day'] ?></span>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <?php foreach ($errors as $err): ?>
            <div class="alert alert-danger py-2 small"><?= e($err) ?></div>
          <?php endforeach; ?>

          <div class="d-flex justify-content-between align-items-center gap-2 mt-4">
            <?php if ($step > 1): ?>
              <button type="submit" name="planner_action" value="back" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Back</button>
            <?php else: ?>
              <span></span>
            <?php endif; ?>
            <?php if ($step < 5): ?>
              <button type="submit" name="planner_action" value="next" class="btn lg-btn-cta"><i class="bi bi-arrow-right"></i> Continue</button>
            <?php else: ?>
              <button type="submit" name="planner_action" value="generate" class="btn lg-btn-cta"><i class="bi bi-magic"></i> Generate itinerary</button>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>

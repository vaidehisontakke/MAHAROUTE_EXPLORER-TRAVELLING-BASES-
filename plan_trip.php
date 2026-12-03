<?php
require 'includes/auth.php';
require 'includes/db.php';
require 'includes/image_helper.php';
require 'includes/route_planner.php';
require 'includes/visit_duration_helper.php';
require 'includes/translator.php'; // needed early: t() is used in validation below, before header.php
$pageTitle = 'Trip Planner';

// ---- Dropdown A: all distinct states/UTs ----
$allStates = $pdo->query("SELECT DISTINCT state FROM cities ORDER BY state")->fetchAll(PDO::FETCH_COLUMN);

// ---- Dropdown B: every city grouped by state (embedded as JSON for client-side cascade) ----
$allCities = $pdo->query("SELECT id, name, state FROM cities ORDER BY state, name")->fetchAll();
$citiesByStateForJs = [];
foreach ($allCities as $c) {
    $citiesByStateForJs[$c['state']][] = ['id' => (int)$c['id'], 'name' => $c['name']];
}

// ---- Dropdown C: all Maharashtra cities (destination is always MH) ----
$destCities = $pdo->query("SELECT * FROM cities WHERE state = 'Maharashtra' ORDER BY name")->fetchAll();

// ---- Handle the submitted form ----
$sourceCityId = (int)($_GET['source_city'] ?? 0);
$destCityId   = (int)($_GET['dest_city']   ?? 0);
$category     = trim($_GET['category'] ?? '');
$daysInput    = trim($_GET['days'] ?? '');

$planned = false;
$result  = null;
$stopCities = [];
$routeCategories = [];
$errorMsg    = '';
$userDays    = null;
$recommendedDays = null;
$driveDays   = null;
$destIdealDays = 1;
$destCityRow = null;
$stopsByDay  = [];
$isCompressed = false;
$isAdjusted   = false;
$stopPlacesPartitioned = [];
$totalExcludedCount = 0;
$dayTravelHours = [];

const TRIP_PLANNER_MAX_PLACES_COMPRESSED = 2;

if ($sourceCityId && $destCityId) {
    $planned = true;

    // Validate destination is a Maharashtra city
    $destCheck = $pdo->prepare("SELECT id, name, state FROM cities WHERE id = ? AND state = 'Maharashtra'");
    $destCheck->execute([$destCityId]);
    $destCityRow = $destCheck->fetch();

    if (!$destCityRow) {
        $errorMsg = t('dest_must_be_maharashtra');
    } elseif ($sourceCityId === $destCityId) {
        $errorMsg = t('same_city_error');
    } else {
        $result = findShortestRoute($pdo, $sourceCityId, $destCityId);

        if ($result['path']) {
            $stopCities = getCitiesByIds($pdo, $result['path']);

            // Get count of tourist attractions at destination
            $destPlacesStmt = $pdo->prepare("SELECT COUNT(*) FROM tourist_places WHERE city_id = ?");
            $destPlacesStmt->execute([$destCityId]);
            $destPlacesCount = (int)$destPlacesStmt->fetchColumn();

            // Calculate timing: driving days + destination ideal exploration days
            $timing = calculateTripTiming((float)$result['total_hours'], $destPlacesCount);
            $driveDays       = $timing['drive_days'];
            $destIdealDays   = $timing['dest_ideal_days'];
            $recommendedDays = $timing['recommended_days'];

            $userDays = ($daysInput !== '' && (int)$daysInput > 0) ? (int)$daysInput : $recommendedDays;
            $isCompressed = ($userDays < $recommendedDays);
            $isAdjusted   = ($userDays < $recommendedDays || $userDays < $destIdealDays);

            // Log as a search to feed "Trending Routes" on the homepage
            if (isLoggedIn() && count($stopCities) >= 2) {
                $log = $pdo->prepare("INSERT INTO searches (user_id, source, destination) VALUES (?, ?, ?)");
                $log->execute([$_SESSION['user_id'], $stopCities[0]['name'], end($stopCities)['name']]);
            }
        }
    }
}

require 'includes/header.php';

$stopCityIds     = array_column($stopCities, 'id');
$routeCategories = getRouteCategories($pdo, $stopCityIds);
$stopData        = getRouteStopData($pdo, $stopCityIds, $category !== '' ? $category : null);

// Perform intelligent place distribution across all selected itinerary days
$distribution = distributePlacesAcrossDays(
    $result['path'] ?? [],
    $result['cumulative_hours'] ?? [],
    (float)($result['total_hours'] ?? 0.0),
    $stopCities,
    $stopData,
    (int)($userDays ?? 1),
    (int)($recommendedDays ?? 1),
    (int)$destCityId,
    (bool)$isAdjusted
);

$itineraryData       = $distribution['itinerary'] ?? [];
$dayForCity          = $distribution['city_target_day'] ?? [];
$totalExcludedCount = $distribution['total_excluded_count'] ?? 0;



$serviceIcons = ['Hospital' => '🏥', 'Medical Store' => '💊', 'ATM' => '🏧', 'Petrol Pump' => '⛽'];
$serviceOrder = ['Hospital', 'Medical Store', 'ATM', 'Petrol Pump'];
?>

<section class="section">
  <div class="container">
    <div class="section-head" style="text-align:left;">
      <h2><?php echo t('trip_planner_title'); ?></h2>
      <p><?php echo t('trip_planner_sub'); ?></p>
    </div>

    <div class="search-card" style="margin:0 0 30px;">
      <form method="get" action="plan_trip.php" class="search-form" id="tripPlannerForm">

        <!-- Dropdown A: Source State -->
        <div class="form-group">
          <label for="state_select"><?php echo t('label_state'); ?></label>
          <select id="state_select">
            <option value=""><?php echo t('select_state'); ?></option>
            <?php foreach ($allStates as $st): ?>
              <option value="<?php echo e($st); ?>"><?php echo e(translateStateName($st, $lang)); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <!-- Dropdown B: Source District (cascades from State) -->
        <div class="form-group">
          <label for="source_city"><?php echo t('label_source_district'); ?></label>
          <select name="source_city" id="source_city" required disabled>
            <option value=""><?php echo t('select_source_district'); ?></option>
          </select>
        </div>

        <!-- Dropdown C: Destination — Maharashtra city -->
        <div class="form-group">
          <label for="dest_city"><?php echo t('label_end_city'); ?> <span style="font-weight:400;color:var(--muted);">( <?php echo e(translateStateName('Maharashtra', $lang)); ?> )</span></label>
          <select name="dest_city" id="dest_city" required>
            <option value=""><?php echo t('select_end_city'); ?></option>
            <?php foreach ($destCities as $c): ?>
              <option value="<?php echo (int)$c['id']; ?>" <?php echo $c['id']==$destCityId?'selected':''; ?>>
                <?php echo e(translateCityName($c['name'], $lang)); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <?php if ($routeCategories): ?>
        <div class="form-group">
          <label for="category"><?php echo t('label_category'); ?></label>
          <select name="category" id="category">
            <option value=""><?php echo t('all_categories'); ?></option>
            <?php foreach ($routeCategories as $rc): ?>
              <option value="<?php echo e($rc); ?>" <?php echo $rc===$category?'selected':''; ?>><?php echo e(translateCategory($rc, $lang)); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>

        <!-- Optional Trip Days in initial form -->
        <div class="form-group" style="max-width:130px;">
          <label for="form_days"><?php echo t('label_num_days'); ?></label>
          <input type="number" name="days" id="form_days" min="1" max="30" value="<?php echo $daysInput !== '' ? (int)$daysInput : ''; ?>" placeholder="<?php echo t('num_days_placeholder'); ?>">
        </div>

        <div class="form-group" style="flex:0 0 auto;">
          <button type="submit" class="btn"><?php echo t('btn_plan_trip'); ?></button>
        </div>
      </form>
      <p class="empty-state" id="stateFirstNote" style="padding:10px 0 0;font-size:13px;"><?php echo t('select_state_first_note'); ?></p>
    </div>

    <?php if ($planned): ?>
      <?php if ($errorMsg): ?>
        <div class="alert alert-error"><?php echo e($errorMsg); ?></div>

      <?php elseif (!$result || !$result['path']): ?>
        <div class="empty-state">
          <h3><?php echo t('no_route_found'); ?></h3>
        </div>

      <?php else: ?>

        <div class="detail-info-card mb-20">
          <h3 style="color:var(--teal);margin-bottom:14px;"><?php echo t('trip_summary'); ?></h3>
          <div class="info-row"><span class="label"><?php echo t('total_distance'); ?></span><span><?php echo (int)$result['total_km']; ?> km</span></div>
          <div class="info-row"><span class="label"><?php echo t('estimated_duration'); ?></span><span><?php echo e($result['total_hours']); ?> hrs</span></div>
          <?php if (!empty($destCityRow)): ?>
            <div class="info-row">
              <span class="label"><?php echo t('dest_ideal_days'); ?> (<?php echo e(translateCityName($destCityRow['name'], $lang)); ?>)</span>
              <span><strong style="color:var(--teal);"><?php echo $destIdealDays; ?> <?php echo t('days_suffix'); ?></strong></span>
            </div>
          <?php endif; ?>
          <div class="info-row">
            <span class="label"><?php echo t('estimated_days'); ?></span>
            <span><strong><?php echo $recommendedDays; ?> <?php echo t('days_suffix'); ?></strong></span>
          </div>
          <div class="info-row">
            <span class="label"><?php echo t('selected_days_label'); ?></span>
            <span><strong style="color:var(--saffron-dark);"><?php echo $userDays; ?> <?php echo t('days_suffix'); ?></strong></span>
          </div>
          <p style="font-size:13px;color:var(--muted);margin-top:12px;">
            <?php if (!empty($destCityRow)): ?>
              <?php echo sprintf(t('dest_ideal_note'), e(translateCityName($destCityRow['name'], $lang)), $destIdealDays); ?><br>
            <?php endif; ?>
            <?php echo t('trip_days_note'); ?>
          </p>

          <?php if ($isAdjusted): ?>
            <div class="alert-optimization">
              <h4>⚡ <?php echo t('itinerary_optimized_title'); ?></h4>
              <p><?php echo sprintf(
                t('itinerary_optimized_alert'),
                '<strong>' . e(translateCityName($destCityRow['name'] ?? '', $lang)) . '</strong>',
                $destIdealDays,
                $userDays,
                $totalExcludedCount
              ); ?></p>
              <div class="optimization-actions">
                <a href="plan_trip.php?source_city=<?php echo (int)$sourceCityId; ?>&dest_city=<?php echo (int)$destCityId; ?>&days=<?php echo (int)$recommendedDays; ?><?php echo $category !== '' ? '&category='.urlencode($category) : ''; ?>" class="btn btn-sm">
                  <?php echo sprintf(t('btn_switch_to_recommended'), $recommendedDays); ?>
                </a>
                <span style="font-size:13px;color:var(--muted);"><?php echo t('switch_to_recommended_hint'); ?></span>
              </div>
            </div>
          <?php elseif ($daysInput === ''): ?>
            <div class="alert alert-success" style="margin-top:12px;"><?php echo sprintf(t('auto_days_used'), $recommendedDays); ?></div>
          <?php endif; ?>

          <!-- "How many days?" adjuster — shown after route is calculated -->
          <form method="get" action="plan_trip.php" style="margin-top:18px;padding-top:16px;border-top:1px solid var(--sand-dark);display:flex;gap:14px;align-items:flex-end;flex-wrap:wrap;">
            <input type="hidden" name="source_city" value="<?php echo (int)$sourceCityId; ?>">
            <input type="hidden" name="dest_city"   value="<?php echo (int)$destCityId; ?>">
            <?php if ($category !== ''): ?><input type="hidden" name="category" value="<?php echo e($category); ?>"><?php endif; ?>
            <div class="form-group" style="margin:0;">
              <label for="days"><?php echo t('label_num_days'); ?></label>
              <input type="number" name="days" id="days" min="1" max="30" value="<?php echo (int)$userDays; ?>">
            </div>
            <button type="submit" class="btn btn-sm"><?php echo t('update_days_btn'); ?></button>
          </form>
        </div>


        <div class="section-head" style="text-align:left;">
          <h2 style="font-size:22px;"><?php echo t('itinerary_by_day'); ?></h2>
        </div>

        <?php for ($d = 1; $d <= $userDays; $d++):
          $dayInfo     = $itineraryData[$d] ?? null;
          $dayStops    = $dayInfo['stops'] ?? [];
          $isFreeExp   = $dayInfo['is_free_exploration'] ?? false;
          $freeExpCity = $dayInfo['free_exploration_city'] ?? null;
          $daySummary  = $dayInfo['summary'] ?? [];
        ?>
          <div class="detail-info-card day-timeline-item mb-20" style="border-left:4px solid var(--saffron);" data-animate="fade-up">
            <h3 style="color:var(--teal);margin-bottom:14px;">
              <span class="place-tag" style="background:var(--saffron);color:#fff;"><?php echo t('day'); ?> <?php echo $d; ?></span>
            </h3>

            <?php if ($isFreeExp): ?>
              <div style="padding:16px;background:var(--sand);border-radius:var(--radius);border:1px dashed var(--sand-dark);">
                <h4 style="color:var(--teal);font-size:16px;">🌿 <?php echo t('free_exploration_title'); ?></h4>
                <p style="font-size:14px;color:var(--muted);margin-top:6px;"><?php echo t('free_exploration_desc'); ?></p>
                <?php if ($freeExpCity):
                  $fCid = (int)$freeExpCity['id'];
                  $fHotels = $stopData[$fCid]['hotels'] ?? [];
                  $fRestaurants = $stopData[$fCid]['restaurants'] ?? [];
                ?>
                  <?php if ($fHotels || $fRestaurants): ?>
                    <h4 style="margin:16px 0 10px;font-size:14px;color:var(--saffron-dark);">
                      🏨 <?php echo sprintf(t('free_exploration_stay_eat'), e(translateCityName($freeExpCity['name'], $lang))); ?>
                    </h4>
                    <?php if ($fHotels): ?>
                      <h5 style="font-size:13px;color:var(--muted);margin-bottom:8px;"><?php echo t('hotels_at_stop'); ?></h5>
                      <div class="grid grid-3 mb-14">
                        <?php foreach (array_slice($fHotels, 0, 3) as $h): ?>
                          <div class="place-card">
                            <img src="<?php echo e(place_img_src($h['image'])); ?>" alt="<?php echo e($h['hotel_name']); ?>" onerror="this.src='https://placehold.co/400x260/3E7C59/ffffff?text=Hotel'" loading="lazy">
                            <div class="card-body">
                              <h4><?php echo e($h['hotel_name']); ?></h4>
                              <p class="desc">📍 <?php echo e($h['address']); ?></p>
                              <span class="rating-badge">★ <?php echo e($h['rating']); ?></span>
                            </div>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                    <?php if ($fRestaurants): ?>
                      <h5 style="font-size:13px;color:var(--muted);margin-bottom:8px;"><?php echo t('restaurants_at_stop'); ?></h5>
                      <div class="grid grid-3">
                        <?php foreach (array_slice($fRestaurants, 0, 3) as $r): ?>
                          <div class="place-card">
                            <div class="card-body">
                              <h4><?php echo e($r['restaurant_name']); ?></h4>
                              <p class="desc">🍲 <?php echo e($r['cuisine']); ?></p>
                              <span class="rating-badge">★ <?php echo e($r['rating']); ?></span>
                            </div>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  <?php endif; ?>
                <?php endif; ?>
              </div>

            <?php else: ?>
              <?php foreach ($dayStops as $stopIdx => $entry):
                $city            = $entry['city'];
                $i               = $entry['index'];
                $includedPlaces  = $entry['included_places'] ?? [];
                $excludedPlaces  = $entry['excluded_places'] ?? [];
                $hotelsHere      = $entry['hotels']          ?? [];
                $restaurantsHere = $entry['restaurants']     ?? [];
                $servicesHere    = $entry['services']        ?? [];
              ?>
                <div class="flex-between" style="margin-top:<?php echo $stopIdx === 0 ? '0' : '22px'; ?>;">
                  <h4 style="color:var(--saffron-dark);">
                    <span class="place-tag"><?php echo t('stop'); ?> <?php echo $i + 1; ?></span>
                    <?php echo e(translateCityName($city['name'], $lang)); ?>, <?php echo e(translateStateName($city['state'], $lang)); ?>
                  </h4>
                  <?php if ($i === 0): ?>
                    <span class="rating-badge"><?php echo t('trip_start_badge'); ?></span>
                  <?php elseif ($i === count($stopCities) - 1): ?>
                    <span class="rating-badge"><?php echo t('trip_destination_badge'); ?></span>
                  <?php endif; ?>
                </div>

                <?php if ($includedPlaces): ?>
                  <h4 style="margin:14px 0 10px;font-size:14px;color:var(--muted);display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <span><?php echo t('attractions_at_stop'); ?></span>
                    <?php if ($isAdjusted): ?>
                      <span class="badge-priority"><?php echo t('badge_highest_priority'); ?></span>
                      <span class="badge-included"><?php echo sprintf(t('badge_included_in_plan'), $userDays); ?></span>
                    <?php endif; ?>
                  </h4>
                  <div class="grid grid-3">
                    <?php foreach ($includedPlaces as $p): ?>
                      <div class="place-card">
                        <div style="position:relative;">
                          <img src="<?php echo e(place_img_src($p['image'])); ?>" alt="<?php echo e(localized($p, 'place_name', $lang)); ?>" onerror="this.src='https://placehold.co/400x260/0E4749/ffffff?text=<?php echo urlencode($p['place_name']); ?>'" loading="lazy">
                          <?php if ($isAdjusted): ?>
                            <span style="position:absolute;top:10px;left:10px;" class="badge-priority"><?php echo t('badge_highest_priority'); ?></span>
                            <span style="position:absolute;top:10px;right:10px;" class="badge-included"><?php echo sprintf(t('badge_included_in_plan'), $userDays); ?></span>
                          <?php endif; ?>
                        </div>
                        <div class="card-body">
                          <span class="place-tag"><?php echo e(translateCategory($p['category'], $lang)); ?></span>
                          <h4><?php echo e(localized($p, 'place_name', $lang)); ?></h4>
                          <p class="desc"><?php echo e(mb_strimwidth(localized($p, 'description', $lang), 0, 70, '...')); ?></p>
                          <span class="rating-badge"><?php echo e(placeRatingText($p)); ?></span>
                          <p style="font-size:13px;color:var(--muted);margin-top:8px;">
                            ⏱️ <?php echo e(t('estimated_visit')); ?>: <?php echo e(formatVisitDuration((int)($p['estimated_visit_minutes'] ?? 0))); ?>
                          </p>
                          <div class="card-actions mt-20">
                            <a href="tourist_details.php?id=<?php echo (int)$p['id']; ?>" class="btn btn-sm"><?php echo t('btn_view_details'); ?></a>
                          </div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>

                <?php if (!empty($excludedPlaces) && $isAdjusted): ?>
                  <div class="not-included-box" style="margin-top:24px;padding:20px;background:var(--sand);border-radius:var(--radius);border:2px dashed var(--sand-dark);">
                    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
                      <div>
                        <h4 style="color:#8B4513;font-size:15px;display:flex;align-items:center;gap:8px;">
                          <span>⏳</span> <?php echo sprintf(t('not_included_section_title'), $userDays); ?>
                        </h4>
                        <p style="font-size:13px;color:var(--muted);margin-top:3px;">
                          <?php echo sprintf(t('not_included_section_desc'), $destIdealDays); ?>
                        </p>
                      </div>
                      <span class="badge-excluded">
                        <?php echo count($excludedPlaces); ?> <?php echo sprintf(t('badge_not_included'), $userDays); ?>
                      </span>
                    </div>
                    <div class="grid grid-3">
                      <?php foreach ($excludedPlaces as $p): ?>
                        <div class="place-card place-card-excluded">
                          <div style="position:relative;">
                            <img src="<?php echo e(place_img_src($p['image'])); ?>" alt="<?php echo e(localized($p, 'place_name', $lang)); ?>" onerror="this.src='https://placehold.co/400x260/8B4513/ffffff?text=<?php echo urlencode($p['place_name']); ?>'" loading="lazy">
                            <span style="position:absolute;top:10px;left:10px;" class="badge-excluded">
                              <?php echo sprintf(t('badge_not_included'), $userDays); ?>
                            </span>
                            <span style="position:absolute;top:10px;right:10px;" class="badge-longer-trip">
                              <?php echo sprintf(t('badge_longer_trip'), $destIdealDays); ?>
                            </span>
                          </div>
                          <div class="card-body">
                            <span class="place-tag"><?php echo e(translateCategory($p['category'], $lang)); ?></span>
                            <h4><?php echo e(localized($p, 'place_name', $lang)); ?></h4>
                            <p class="desc"><?php echo e(mb_strimwidth(localized($p, 'description', $lang), 0, 70, '...')); ?></p>
                            <div style="display:flex;justify-content:space-between;align-items:center;">
                              <span class="rating-badge" style="background:#7F8C8D;"><?php echo e(placeRatingText($p)); ?></span>
                              <span style="font-size:12px;color:#8B4513;font-weight:600;">⏱️ <?php echo sprintf(t('badge_longer_trip'), $destIdealDays); ?></span>
                            </div>
                            <div class="card-actions mt-20">
                              <a href="tourist_details.php?id=<?php echo (int)$p['id']; ?>" class="btn btn-sm btn-secondary"><?php echo t('btn_view_details'); ?></a>
                            </div>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>
                <?php endif; ?>

                <?php if ($hotelsHere): ?>
                  <h4 style="margin:14px 0 10px;font-size:14px;color:var(--muted);"><?php echo t('hotels_at_stop'); ?></h4>
                  <div class="grid grid-3">
                    <?php foreach ($hotelsHere as $h): ?>
                      <div class="place-card">
                        <img src="<?php echo e(place_img_src($h['image'])); ?>" alt="<?php echo e($h['hotel_name']); ?>" onerror="this.src='https://placehold.co/400x260/3E7C59/ffffff?text=Hotel'" loading="lazy">
                        <div class="card-body">
                          <h4><?php echo e($h['hotel_name']); ?></h4>
                          <p class="desc">📍 <?php echo e($h['address']); ?></p>
                          <div class="place-meta">
                            <span>📞 <?php echo e($h['contact']); ?></span>
                            <span>💰 <?php echo e($h['price']); ?></span>
                          </div>
                          <span class="rating-badge">★ <?php echo e($h['rating']); ?></span>
                          <?php echo hotelTierBadge($h['hotel_tier']); ?>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>

                <?php if ($restaurantsHere): ?>
                  <h4 style="margin:14px 0 10px;font-size:14px;color:var(--muted);"><?php echo t('restaurants_at_stop'); ?></h4>
                  <div class="grid grid-3">
                    <?php foreach ($restaurantsHere as $r): ?>
                      <div class="place-card">
                        <div class="card-body">
                          <h4><?php echo e($r['restaurant_name']); ?></h4>
                          <p class="desc">🍲 <?php echo e($r['cuisine']); ?></p>
                          <div class="place-meta">
                            <span>📍 <?php echo e($r['address']); ?></span>
                            <span>📞 <?php echo e($r['contact']); ?></span>
                          </div>
                          <span class="rating-badge">★ <?php echo e($r['rating']); ?></span>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>

                <?php if ($servicesHere): ?>
                  <h4 style="margin:14px 0 10px;font-size:14px;color:var(--muted);"><?php echo t('essential_services'); ?></h4>
                  <div class="grid grid-4">
                    <?php foreach ($serviceOrder as $type): if (empty($servicesHere[$type])) continue; ?>
                      <?php foreach ($servicesHere[$type] as $svc): ?>
                        <div class="place-card">
                          <div class="card-body">
                            <span class="place-tag"><?php echo $serviceIcons[$type]; ?> <?php echo e($type); ?></span>
                            <h4 style="font-size:14px;"><?php echo e($svc['name']); ?></h4>
                            <p class="desc" style="font-size:12px;">📞 <?php echo e($svc['contact']); ?><?php echo $svc['is_24_7'] ? ' · 🕒 ' . t('open_24_7') : ''; ?></p>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($daySummary)): ?>
              <div class="not-included-box" style="margin-top:24px;padding:20px;background:var(--sand);border-radius:var(--radius);border:2px dashed var(--sand-dark);">
                <h4 style="color:var(--teal);margin-bottom:10px;"><?php echo e(t('day_summary')); ?></h4>
                <div class="info-row"><span class="label"><?php echo e(t('places_label')); ?></span><span><?php echo (int)$daySummary['place_count']; ?></span></div>
                <div class="info-row"><span class="label"><?php echo e(t('total_visiting_time')); ?></span><span><?php echo e(formatVisitDuration($daySummary['visit_minutes'])); ?></span></div>
                <div class="info-row"><span class="label"><?php echo e(t('total_travel_time')); ?></span><span><?php echo e(formatVisitDuration($daySummary['travel_minutes'])); ?></span></div>
                <div class="info-row"><span class="label"><strong><?php echo e(t('estimated_total_time')); ?></strong></span><span><strong><?php echo e(formatVisitDuration($daySummary['total_minutes'])); ?></strong></span></div>
                <div class="info-row"><span class="label"><?php echo e(t('available_time')); ?></span><span><?php echo e(formatVisitDuration($daySummary['available_minutes'])); ?></span></div>
                <p style="margin-top:12px;font-size:14px;font-weight:600;color:<?php echo $daySummary['fits_available_time'] ? 'var(--teal)' : '#8B4513'; ?>;">
                  <?php echo $daySummary['fits_available_time'] ? e(t('time_fits_available')) : e(t('time_warning_over')); ?>
                </p>
              </div>
            <?php endif; ?>
          </div>
        <?php endfor; ?>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<script>
  // Cascading Source State → Source District dropdown (client-side, no page reload).
  var CITIES_BY_STATE  = <?php echo json_encode($citiesByStateForJs, JSON_UNESCAPED_UNICODE); ?>;
  var PRESELECT_SOURCE = <?php echo json_encode($sourceCityId); ?>;
  var CITY_LABELS = <?php
    $cityLabelMap = [];
    foreach ($allCities as $c) { $cityLabelMap[$c['id']] = translateCityName($c['name'], $lang); }
    echo json_encode($cityLabelMap, JSON_UNESCAPED_UNICODE);
  ?>;

  (function () {
    var stateSelect     = document.getElementById('state_select');
    var sourceSelect    = document.getElementById('source_city');
    var stateFirstNote  = document.getElementById('stateFirstNote');
    var selectDistrictLabel = <?php echo json_encode(t('select_source_district')); ?>;

    function populateSourceForState(stateName, preselectId) {
      sourceSelect.innerHTML = '';
      var placeholder = document.createElement('option');
      placeholder.value = '';
      placeholder.textContent = selectDistrictLabel;
      sourceSelect.appendChild(placeholder);

      if (!stateName || !CITIES_BY_STATE[stateName]) {
        sourceSelect.disabled = true;
        if (stateFirstNote) stateFirstNote.style.display = '';
        return;
      }
      sourceSelect.disabled = false;
      if (stateFirstNote) stateFirstNote.style.display = 'none';

      CITIES_BY_STATE[stateName].forEach(function (c) {
        var opt = document.createElement('option');
        opt.value = c.id;
        opt.textContent = CITY_LABELS[c.id] || c.name;
        if (preselectId && parseInt(preselectId, 10) === c.id) opt.selected = true;
        sourceSelect.appendChild(opt);
      });
    }

    stateSelect.addEventListener('change', function () {
      populateSourceForState(this.value, null);
    });

    // On page load: if a source city was already chosen (e.g. after form submit),
    // figure out which state it belongs to and re-populate both dropdowns.
    if (PRESELECT_SOURCE) {
      var foundState = null;
      Object.keys(CITIES_BY_STATE).forEach(function (st) {
        CITIES_BY_STATE[st].forEach(function (c) {
          if (c.id === PRESELECT_SOURCE) foundState = st;
        });
      });
      if (foundState) {
        stateSelect.value = foundState;
        populateSourceForState(foundState, PRESELECT_SOURCE);
      }
    }
  })();
</script>

<?php require 'includes/footer.php'; ?>

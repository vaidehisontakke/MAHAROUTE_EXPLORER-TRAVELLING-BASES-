<?php
require 'includes/auth.php';
require 'includes/db.php';
require 'includes/image_helper.php';
require 'includes/route_planner.php';
require 'includes/translator.php'; // needed early: t() is used in validation below, before header.php
require 'includes/travel_tips.php';
$pageTitle = 'Route Search';

// Source: all cities grouped by state for cascading dropdown.
$allCities = $pdo->query("SELECT * FROM cities ORDER BY state, name")->fetchAll();
$citiesByState = [];
foreach ($allCities as $c) {
    $citiesByState[$c['state']][] = $c;
}
$allStates = array_keys($citiesByState);

// Destination: this project's tourist data is Maharashtra-only, so the
// destination dropdown is restricted to Maharashtra cities (same as the
// Trip Planner).
$destCities = $pdo->query("SELECT * FROM cities WHERE state = 'Maharashtra' ORDER BY name")->fetchAll();

$source = trim($_GET['source'] ?? '');
$destination = trim($_GET['destination'] ?? '');
$category = trim($_GET['category'] ?? '');
$searched = false;
$errorMsg = '';
$result = null;
$stopCities = [];
$stopData = [];
$routeCategories = [];

if ($source !== '' && $destination !== '') {
    $searched = true;

    $sourceCityId = resolveCityId($pdo, $source);
    $destCityId = resolveCityId($pdo, $destination);
    $destIsMaharashtra = false;
    if ($destCityId) {
        $chk = $pdo->prepare("SELECT id FROM cities WHERE id = ? AND state = 'Maharashtra'");
        $chk->execute([$destCityId]);
        $destIsMaharashtra = (bool)$chk->fetch();
    }

    if (!$sourceCityId || !$destCityId) {
        $errorMsg = t('city_not_found');
    } elseif (!$destIsMaharashtra) {
        $errorMsg = t('dest_must_be_maharashtra');
    } elseif ($sourceCityId === $destCityId) {
        $errorMsg = t('same_city_error');
    } else {
        // Core fix: dynamically compute the FULL route between any two
        // cities using our own Dijkstra shortest-path algorithm over the
        // MySQL `city_connections` graph (includes/route_planner.php).
        // This works for ANY source/destination pair in the database —
        // nothing here is specific to any particular city or route.
        $result = findShortestRoute($pdo, $sourceCityId, $destCityId);

        if ($result['path']) {
            $stopCities = getCitiesByIds($pdo, $result['path']);
            $stopCityIds = array_column($stopCities, 'id');

            // Categories available anywhere along this specific route
            $routeCategories = getRouteCategories($pdo, $stopCityIds);

            // Tourist places / hotels / restaurants / essential services for
            // EVERY city on the calculated route — sourced purely from
            // tourist_places.city_id (and the matching city_id on hotels /
            // restaurants / essential_services), not from any hardcoded
            // source-destination pair. This is what makes intermediate
            // stops show up automatically for any route.
            $stopData = getRouteStopData($pdo, $stopCityIds, $category !== '' ? $category : null);

            // Log the search (feeds dashboard "recent searches" + homepage "Trending Routes")
            if (isLoggedIn()) {
                $log = $pdo->prepare("INSERT INTO searches (user_id, source, destination) VALUES (?, ?, ?)");
                $log->execute([$_SESSION['user_id'], $source, $destination]);
            }
        }
    }
}

// Favorite IDs for the current user, to toggle button state
$favIds = [];
if (isLoggedIn()) {
    $fq = $pdo->prepare("SELECT tourist_place_id FROM favorites WHERE user_id = ?");
    $fq->execute([$_SESSION['user_id']]);
    $favIds = array_column($fq->fetchAll(), 'tourist_place_id');
}

require 'includes/header.php';

$serviceIcons = ['Hospital' => '🏥', 'Medical Store' => '💊', 'ATM' => '🏧', 'Petrol Pump' => '⛽'];
$serviceOrder = ['Hospital', 'Medical Store', 'ATM', 'Petrol Pump'];
?>

<section class="section" style="padding-bottom:20px;">
  <div class="container">
    <div class="search-card" style="margin:0 0 30px;">
      <h3><?php echo t('search_heading_results'); ?></h3>
      <form method="get" action="search.php" class="search-form">
        <!-- Dropdown 1: Source State (UI-only, not submitted) -->
        <div class="form-group">
          <label for="sr_state_select"><?php echo t('label_state'); ?></label>
          <select id="sr_state_select">
            <option value=""><?php echo t('select_state'); ?></option>
            <?php foreach ($allStates as $st): ?>
              <option value="<?php echo e($st); ?>"><?php echo e(translateStateName($st, $lang)); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

      <!-- Dropdown 2: Source District (cascades from state) -->
      <div class="form-group">
        <label for="source"><?php echo t('label_source_district'); ?></label>
        <select name="source" id="source" required disabled>
          <option value=""><?php echo t('select_source_district'); ?></option>
        </select>
      </div>
        <div class="form-group">
          <label for="destination"><?php echo t('label_destination'); ?> <span style="font-weight:400;color:var(--muted);">(<?php echo e(translateStateName('Maharashtra', $lang)); ?>)</span></label>
          <select name="destination" id="destination" required>
            <option value=""><?php echo t('select_destination'); ?></option>
            <?php foreach ($destCities as $c): ?>
              <option value="<?php echo e($c['name']); ?>" <?php echo $c['name']===$destination?'selected':''; ?>><?php echo e(translateCityName($c['name'], $lang)); ?></option>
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
        <div class="form-group" style="flex:0 0 auto;">
          <button type="submit" class="btn"><?php echo t('btn_search'); ?></button>
        </div>
      </form>
    </div>

    <?php if ($searched): ?>
      <?php if ($errorMsg): ?>
        <div class="alert alert-error"><?php echo e($errorMsg); ?></div>

      <?php elseif (!$result || !$result['path']): ?>
        <div class="empty-state">
          <h3><?php echo t('no_route_found'); ?></h3>
        </div>

      <?php else: ?>
        <div class="detail-info-card mb-20">
          <h3 style="color:var(--teal);margin-bottom:14px;"><?php echo t('places_between'); ?> <?php echo e(translateCityName($source, $lang)); ?> → <?php echo e(translateCityName($destination, $lang)); ?></h3>
          <div class="info-row"><span class="label"><?php echo t('total_distance'); ?></span><span><?php echo (int)$result['total_km']; ?> km</span></div>
          <div class="info-row"><span class="label"><?php echo t('estimated_duration'); ?></span><span><?php echo e($result['total_hours']); ?> hrs</span></div>
          <div class="info-row"><span class="label"><?php echo t('estimated_days'); ?></span><span><strong style="color:var(--saffron-dark);"><?php echo estimateTripDays($result['total_hours']); ?> <?php echo t('days_suffix'); ?></strong></span></div>
          <div class="info-row"><span class="label"><?php echo t('num_stops'); ?></span><span><?php echo count($stopCities); ?></span></div>
          <p style="font-size:13px;color:var(--muted);margin-top:12px;"><?php echo t('trip_days_note'); ?></p>
        </div>

        <div class="section-head" style="text-align:left;">
          <h2 style="font-size:22px;"><?php echo t('route_stops'); ?></h2>
        </div>

        <?php foreach ($stopCities as $i => $city):
          $data = $stopData[$city['id']] ?? [];
          $places = $data['places'] ?? [];
          $hotelsHere = $data['hotels'] ?? [];
          $restaurantsHere = $data['restaurants'] ?? [];
          $servicesHere = $data['services'] ?? [];
        ?>
          <div class="detail-info-card mb-20">
            <div class="flex-between">
              <h3 style="color:var(--teal);">
                <span class="place-tag"><?php echo t('stop'); ?> <?php echo $i + 1; ?></span>
                <?php echo e(translateCityName($city['name'], $lang)); ?>, <?php echo e(translateStateName($city['state'], $lang)); ?>
              </h3>
              <?php if ($i === 0): ?>
                <span class="rating-badge">🚗 <?php echo e(translateCityName($source, $lang)); ?></span>
              <?php elseif ($i === count($stopCities) - 1): ?>
                <span class="rating-badge">🏁 <?php echo e(translateCityName($destination, $lang)); ?></span>
              <?php endif; ?>
            </div>

            <?php if ($places): ?>
              <h4 style="margin:18px 0 10px;font-size:15px;color:var(--saffron-dark);"><?php echo t('attractions_at_stop'); ?></h4>
              <div class="grid grid-3">
                <?php foreach ($places as $p):
                  $isFav = in_array($p['id'], $favIds);
                  $localName = localized($p, 'place_name', $lang);
                ?>
                  <div class="place-card">
                    <img src="<?php echo e(place_img_src($p['image'])); ?>" alt="<?php echo e($localName); ?>" onerror="this.src='https://placehold.co/400x260/0E4749/ffffff?text=<?php echo urlencode($p['place_name']); ?>'" loading="lazy">
                    <div class="card-body">
                      <span class="place-tag"><?php echo e(translateCategory($p['category'], $lang)); ?></span>
                      <h4><?php echo e($localName); ?></h4>
                      <p class="desc"><?php echo e(mb_strimwidth(localized($p, 'description', $lang), 0, 70, '...')); ?></p>
                      <div class="place-meta">
                        <span>📍 <?php echo e(translateCityName($p['district'], $lang)); ?></span>
                        <span>🎟️ <?php echo e($p['entry_fee']); ?></span>
                      </div>
                      <span class="rating-badge"><?php echo e(placeRatingText($p)); ?></span>
                      <div class="card-actions mt-20">
                        <a href="tourist_details.php?id=<?php echo (int)$p['id']; ?>" class="btn btn-sm"><?php echo t('btn_view_details'); ?></a>
                        <button class="btn btn-sm btn-secondary fav-btn" data-place-id="<?php echo (int)$p['id']; ?>" data-action="<?php echo $isFav?'remove':'add'; ?>">
                          <?php echo $isFav ? t('btn_saved') : t('btn_add_favorite'); ?>
                        </button>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <p class="empty-state" style="padding:14px 0;"><?php echo t('no_attractions_stop'); ?></p>
            <?php endif; ?>

            <?php if ($hotelsHere): ?>
              <h4 style="margin:18px 0 10px;font-size:15px;color:var(--saffron-dark);"><?php echo t('hotels_at_stop'); ?></h4>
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
              <h4 style="margin:18px 0 10px;font-size:15px;color:var(--saffron-dark);"><?php echo t('restaurants_at_stop'); ?></h4>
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
              <h4 style="margin:18px 0 10px;font-size:15px;color:var(--saffron-dark);"><?php echo t('essential_services'); ?></h4>
              <div class="grid grid-4">
                <?php foreach ($serviceOrder as $type): if (empty($servicesHere[$type])) continue; ?>
                  <?php foreach ($servicesHere[$type] as $svc): ?>
                    <div class="place-card">
                      <div class="card-body">
                        <span class="place-tag"><?php echo $serviceIcons[$type]; ?> <?php echo e($type); ?></span>
                        <h4 style="font-size:15px;"><?php echo e($svc['name']); ?></h4>
                        <p class="desc" style="font-size:13px;">📞 <?php echo e($svc['contact']); ?><?php echo $svc['is_24_7'] ? ' · 🕒 ' . t('open_24_7') : ''; ?></p>
                      </div>
                    </div>
                  <?php endforeach; ?>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>

        <div class="section-head" style="text-align:left;">
          <h2 style="font-size:22px;"><?php echo t('travel_tips'); ?></h2>
        </div>
        <div class="grid grid-3 mb-20">
          <?php foreach ($travelTips as $title => $tip): ?>
            <div class="detail-info-card">
              <h4 style="color:var(--saffron-dark);margin-bottom:8px;font-size:16px;"><?php echo e($title); ?></h4>
              <p style="font-size:14px;color:var(--muted);"><?php echo e($tip); ?></p>
            </div>
          <?php endforeach; ?>
        </div>

      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<?php require 'includes/footer.php'; ?>

<script>
(function () {
  var CITIES_BY_STATE = <?php
    $srJsMap = [];
    foreach ($citiesByState as $state => $cities) {
        foreach ($cities as $c) {
            $srJsMap[$state][] = ['value' => $c['name'], 'label' => translateCityName($c['name'], $lang)];
        }
    }
    echo json_encode($srJsMap, JSON_UNESCAPED_UNICODE);
  ?>;
  var PRESELECT_SOURCE = <?php echo json_encode($source); ?>;
  var stateSelect  = document.getElementById('sr_state_select');
  var sourceSelect = document.getElementById('source');
  var placeholder  = <?php echo json_encode(t('select_source_district')); ?>;

  function populateDistricts(stateName, preselectValue) {
    sourceSelect.innerHTML = '';
    var ph = document.createElement('option');
    ph.value = ''; ph.textContent = placeholder;
    sourceSelect.appendChild(ph);
    if (!stateName || !CITIES_BY_STATE[stateName]) {
      sourceSelect.disabled = true;
      return;
    }
    sourceSelect.disabled = false;
    CITIES_BY_STATE[stateName].forEach(function (c) {
      var opt = document.createElement('option');
      opt.value = c.value;
      opt.textContent = c.label;
      if (preselectValue && c.value === preselectValue) opt.selected = true;
      sourceSelect.appendChild(opt);
    });
  }

  stateSelect.addEventListener('change', function () {
    populateDistricts(this.value, null);
  });

  // On page load: if source was already submitted, restore state + district
  if (PRESELECT_SOURCE) {
    var foundState = null;
    Object.keys(CITIES_BY_STATE).forEach(function (st) {
      CITIES_BY_STATE[st].forEach(function (c) {
        if (c.value === PRESELECT_SOURCE) foundState = st;
      });
    });
    if (foundState) {
      stateSelect.value = foundState;
      populateDistricts(foundState, PRESELECT_SOURCE);
    }
  }
})();
</script>

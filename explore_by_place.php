<?php
require 'includes/auth.php';
require 'includes/db.php';
require 'includes/image_helper.php';
require 'includes/route_planner.php';
require 'includes/translator.php'; // needed early: t() is used in validation below, before header.php
$pageTitle = 'Explore by Place';

// ---- Dropdown data ----
// All states/UTs (for the first dropdown)
$allStates = $pdo->query("SELECT DISTINCT state FROM cities ORDER BY state")->fetchAll(PDO::FETCH_COLUMN);

// Every city grouped by state, embedded as JSON so the Source dropdown can
// be filtered instantly client-side when a State is chosen — no page
// reload needed for the cascading behaviour.
$allCities = $pdo->query("SELECT id, name, state FROM cities ORDER BY state, name")->fetchAll();
$citiesByStateForJs = [];
foreach ($allCities as $c) {
    $citiesByStateForJs[$c['state']][] = ['id' => (int)$c['id'], 'name' => $c['name']];
}

// Destination: EVERY tourist place in Maharashtra, regardless of which
// state was picked for the source — always the same full list.
$maharashtraPlaces = $pdo->query("
    SELECT tp.*, c.name AS city_name FROM tourist_places tp
    JOIN cities c ON c.id = tp.city_id
    WHERE c.state = 'Maharashtra'
    ORDER BY tp.place_name
")->fetchAll();

// ---- Handle the search ----
$sourceCityId = (int)($_GET['source_city'] ?? 0);
$destPlaceId = (int)($_GET['dest_place'] ?? 0);
$planned = false;
$result = null;
$stopCities = [];
$errorMsg = '';
$destPlace = null;

if ($sourceCityId && $destPlaceId) {
    $planned = true;

    $placeStmt = $pdo->prepare("SELECT tp.*, c.id AS city_id FROM tourist_places tp JOIN cities c ON c.id = tp.city_id WHERE tp.id = ?");
    $placeStmt->execute([$destPlaceId]);
    $destPlace = $placeStmt->fetch();

    if (!$destPlace) {
        $errorMsg = t('city_not_found');
    } else {
        $destCityId = (int)$destPlace['city_id'];
        $result = findShortestRoute($pdo, $sourceCityId, $destCityId);

        if ($result['path']) {
            $stopCities = getCitiesByIds($pdo, $result['path']);

            // Log the search too, so it feeds the homepage "Trending Routes"
            if (isLoggedIn() && count($stopCities) >= 1) {
                $log = $pdo->prepare("INSERT INTO searches (user_id, source, destination) VALUES (?, ?, ?)");
                $log->execute([$_SESSION['user_id'], $stopCities[0]['name'], end($stopCities)['name']]);
            }
        }
    }
}

require 'includes/header.php';

// Tourist places / hotels / restaurants / essential services for EVERY
// city on the calculated route — shared helper, same dynamic logic used
// by search.php and plan_trip.php.
$stopCityIds = array_column($stopCities, 'id');
$stopData = getRouteStopData($pdo, $stopCityIds);
$serviceIcons = ['Hospital' => '🏥', 'Medical Store' => '💊', 'ATM' => '🏧', 'Petrol Pump' => '⛽'];
$serviceOrder = ['Hospital', 'Medical Store', 'ATM', 'Petrol Pump'];

$favIds = [];
if (isLoggedIn()) {
    $fq = $pdo->prepare("SELECT tourist_place_id FROM favorites WHERE user_id = ?");
    $fq->execute([$_SESSION['user_id']]);
    $favIds = array_column($fq->fetchAll(), 'tourist_place_id');
}
?>

<section class="section">
  <div class="container">
    <div class="section-head" style="text-align:left;">
      <h2><?php echo t('explore_by_place_title'); ?></h2>
      <p><?php echo t('explore_by_place_sub'); ?></p>
    </div>

    <div class="search-card" style="margin:0 0 30px;">
      <form method="get" action="explore_by_place.php" class="search-form" id="explorePlaceForm">
        <div class="form-group">
          <label for="state_select"><?php echo t('label_state'); ?></label>
          <select id="state_select">
            <option value=""><?php echo t('select_state'); ?></option>
            <?php foreach ($allStates as $st): ?>
              <option value="<?php echo e($st); ?>"><?php echo e(translateStateName($st, $lang)); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="source_city"><?php echo t('label_source_district'); ?></label>
          <select name="source_city" id="source_city" required disabled>
            <option value=""><?php echo t('select_source_district'); ?></option>
          </select>
        </div>
        <div class="form-group">
          <label for="dest_place"><?php echo t('label_destination_place'); ?></label>
          <select name="dest_place" id="dest_place" required>
            <option value=""><?php echo t('select_destination_place'); ?></option>
            <?php foreach ($maharashtraPlaces as $p): ?>
              <option value="<?php echo (int)$p['id']; ?>" <?php echo $p['id']==$destPlaceId?'selected':''; ?>>
                <?php echo e(localized($p, 'place_name', $lang)); ?> — <?php echo e(translateCityName($p['city_name'], $lang)); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="flex:0 0 auto;">
          <button type="submit" class="btn"><?php echo t('btn_search'); ?></button>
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
          <div class="info-row"><span class="label"><?php echo t('estimated_days'); ?></span><span><strong style="color:var(--saffron-dark);"><?php echo estimateTripDays($result['total_hours']); ?> <?php echo t('days_suffix'); ?></strong></span></div>
          <div class="info-row"><span class="label"><?php echo t('num_stops'); ?></span><span><?php echo count($stopCities); ?></span></div>

          <?php if ($result['total_km'] == 0): ?>
            <div class="alert alert-success" style="margin-top:12px;"><?php echo t('same_city_note'); ?></div>
          <?php endif; ?>
        </div>

        <div class="detail-info-card mb-20" style="border:2px solid var(--saffron);">
          <span class="place-tag" style="background:var(--saffron);color:#fff;"><?php echo t('your_destination_badge'); ?></span>
          <div class="grid grid-3" style="margin-top:14px;">
            <div class="place-card">
              <img src="<?php echo e(place_img_src($destPlace['image'])); ?>" alt="<?php echo e(localized($destPlace, 'place_name', $lang)); ?>" onerror="this.src='https://placehold.co/400x260/E8720C/ffffff?text=<?php echo urlencode($destPlace['place_name']); ?>'" loading="lazy">
              <div class="card-body">
                <span class="place-tag"><?php echo e(translateCategory($destPlace['category'], $lang)); ?></span>
                <h4><?php echo e(localized($destPlace, 'place_name', $lang)); ?></h4>
                <p class="desc"><?php echo e(mb_strimwidth(localized($destPlace, 'description', $lang), 0, 90, '...')); ?></p>
                <span class="rating-badge"><?php echo e(placeRatingText($destPlace)); ?></span>
                <div class="card-actions mt-20">
                  <a href="tourist_details.php?id=<?php echo (int)$destPlace['id']; ?>" class="btn btn-sm"><?php echo t('btn_view_details'); ?></a>
                </div>
              </div>
            </div>
          </div>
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
                <span class="rating-badge"><?php echo t('trip_start_badge'); ?></span>
              <?php elseif ($i === count($stopCities) - 1): ?>
                <span class="rating-badge"><?php echo t('trip_destination_badge'); ?></span>
              <?php endif; ?>
            </div>

            <?php if ($places): ?>
              <h4 style="margin:18px 0 10px;font-size:15px;color:var(--saffron-dark);"><?php echo t('attractions_at_stop'); ?></h4>
              <div class="grid grid-4">
                <?php foreach ($places as $p):
                  $isFav = in_array($p['id'], $favIds);
                  $localName = localized($p, 'place_name', $lang);
                  $isChosenDestination = ((int)$p['id'] === (int)$destPlaceId);
                ?>
                  <div class="place-card" <?php echo $isChosenDestination ? 'style="border:2px solid var(--saffron);"' : ''; ?>>
                    <img src="<?php echo e(place_img_src($p['image'])); ?>" alt="<?php echo e($localName); ?>" onerror="this.src='https://placehold.co/400x260/0E4749/ffffff?text=<?php echo urlencode($p['place_name']); ?>'" loading="lazy">
                    <div class="card-body">
                      <span class="place-tag"><?php echo e(translateCategory($p['category'], $lang)); ?></span>
                      <?php if ($isChosenDestination): ?><span class="place-tag" style="background:var(--saffron);color:#fff;"><?php echo t('your_destination_badge'); ?></span><?php endif; ?>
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
              <div class="grid grid-4">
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
              <div class="grid grid-4">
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
                        <h4 style="font-size:14px;"><?php echo e($svc['name']); ?></h4>
                        <p class="desc" style="font-size:12px;">📞 <?php echo e($svc['contact']); ?><?php echo $svc['is_24_7'] ? ' · 🕒 ' . t('open_24_7') : ''; ?></p>
                      </div>
                    </div>
                  <?php endforeach; ?>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<script>
  // Cascading State -> Source District dropdown, filtered instantly
  // client-side (no page reload) from the same data PHP already has.
  var CITIES_BY_STATE = <?php echo json_encode($citiesByStateForJs, JSON_UNESCAPED_UNICODE); ?>;
  var PRESELECT_SOURCE = <?php echo json_encode($sourceCityId); ?>;
  var CITY_LABELS = <?php
    $cityLabelMap = [];
    foreach ($allCities as $c) { $cityLabelMap[$c['id']] = translateCityName($c['name'], $lang); }
    echo json_encode($cityLabelMap, JSON_UNESCAPED_UNICODE);
  ?>;

  (function () {
    var stateSelect = document.getElementById('state_select');
    var sourceSelect = document.getElementById('source_city');
    var stateFirstNote = document.getElementById('stateFirstNote');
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

    // On page load: if a source city was already selected (e.g. after
    // submitting the form), figure out which state it belongs to and
    // pre-populate both dropdowns so the selection isn't lost.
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

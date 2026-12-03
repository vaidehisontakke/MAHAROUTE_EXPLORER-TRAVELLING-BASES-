<?php
require 'includes/auth.php';
require 'includes/db.php';
require 'includes/image_helper.php';
$pageTitle = 'Home';

// Dropdown data for the quick search box.
// Source: all states/UTs + cities grouped by state (for cascading JS).
$allCities = $pdo->query("SELECT * FROM cities ORDER BY state, name")->fetchAll();
$allStates = [];
$citiesByState = [];
foreach ($allCities as $c) {
    $citiesByState[$c['state']][] = $c;
}
$allStates = array_keys($citiesByState);
// Destination: this project's tourist data is Maharashtra-only.
$destCities = $pdo->query("SELECT * FROM cities WHERE state = 'Maharashtra' ORDER BY name")->fetchAll();

// Popular places = highest rated
$popular = $pdo->query("SELECT * FROM tourist_places ORDER BY rating DESC LIMIT 8")->fetchAll();

// Categories with counts
$categories = $pdo->query("SELECT category, COUNT(*) AS cnt FROM tourist_places GROUP BY category ORDER BY category")->fetchAll();
$catIcons = [
  'Forts'=>'🏰','Temples'=>'🛕','Beaches'=>'🏖️','Hill Stations'=>'⛰️','Waterfalls'=>'💦',
  'Wildlife'=>'🐅','Caves'=>'🕳️','Museums'=>'🏛️','Lakes'=>'🌊','Historical Places'=>'🏯'
];

// Featured destinations = 4 highest rated across distinct districts
$featured = $pdo->query("SELECT * FROM tourist_places ORDER BY rating DESC, id ASC LIMIT 4")->fetchAll();

// Real counts for the homepage stats strip (never invented — straight from the DB)
$totalPlacesCount     = (int)$pdo->query("SELECT COUNT(*) FROM tourist_places")->fetchColumn();
$totalDistrictsCount  = (int)$pdo->query("SELECT COUNT(DISTINCT district) FROM tourist_places")->fetchColumn();
$totalCategoriesCount = (int)$pdo->query("SELECT COUNT(DISTINCT category) FROM tourist_places")->fetchColumn();
$totalCitiesCount     = (int)$pdo->query("SELECT COUNT(*) FROM cities WHERE state='Maharashtra'")->fetchColumn();

// Trending routes = most searched source->destination pairs (idea: surfaces real user demand)
$trending = $pdo->query("
  SELECT source, destination, COUNT(*) AS cnt
  FROM searches GROUP BY source, destination
  ORDER BY cnt DESC LIMIT 4
")->fetchAll();

require 'includes/header.php';
?>

<section class="hero">
  <video class="hero-video" autoplay muted loop playsinline poster="images/hero-poster.jpg">
    <source src="videos/hero-bg.mp4" type="video/mp4">
  </video>
  <div class="hero-overlay" aria-hidden="true"></div>
  <div class="hero-shapes" aria-hidden="true">
    <span class="orb-1"></span>
    <span class="orb-2"></span>
    <span class="orb-3"></span>
    <span class="orb-4"></span>
    <span class="orb-5"></span>
  </div>
  <div class="container hero-content">
    <h1><?php echo t('hero_title'); ?></h1>
    <p><?php echo t('hero_subtitle'); ?></p>
    <div class="hero-actions">
      <a href="search.php" class="btn"><?php echo t('hero_cta1'); ?></a>
      <a href="plan_trip.php" class="btn btn-outline"><?php echo t('nav_trip_planner'); ?></a>
      <a href="category.php" class="btn btn-outline"><?php echo t('hero_cta2'); ?></a>
    </div>
  </div>
</section>

<div class="container">
  <div class="search-card">
    <h3><?php echo t('search_heading'); ?></h3>
    <form action="search.php" method="get" class="search-form" id="homeSearchForm">

      <!-- Dropdown 1: Source State -->
      <div class="form-group">
        <label for="home_state_select"><?php echo t('label_state'); ?></label>
        <select id="home_state_select">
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

      <!-- Dropdown 3: Destination — Maharashtra cities only -->
      <div class="form-group">
        <label for="destination"><?php echo t('label_destination'); ?> <span style="font-weight:400;color:var(--muted);">( <?php echo e(translateStateName('Maharashtra', $lang)); ?> )</span></label>
        <select name="destination" id="destination" required>
          <option value=""><?php echo t('select_destination'); ?></option>
          <?php foreach ($destCities as $c): ?>
            <option value="<?php echo e($c['name']); ?>"><?php echo e(translateCityName($c['name'], $lang)); ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group" style="flex:0 0 auto;">
        <button type="submit" class="btn"><?php echo t('btn_search'); ?></button>
      </div>
    </form>
  </div>
</div>

<section class="section" style="padding-top:0;padding-bottom:20px;">
  <div class="container">
    <div class="stat-cards stat-cards-4">
      <div class="stat-card" data-animate="fade-up">
        <div class="num" data-counter="<?php echo $totalPlacesCount; ?>">0</div>
        <div class="label"><?php echo t('stat_places'); ?></div>
      </div>
      <div class="stat-card" data-animate="fade-up" data-delay="80">
        <div class="num" data-counter="<?php echo $totalDistrictsCount; ?>">0</div>
        <div class="label"><?php echo t('stat_districts'); ?></div>
      </div>
      <div class="stat-card" data-animate="fade-up" data-delay="160">
        <div class="num" data-counter="<?php echo $totalCategoriesCount; ?>">0</div>
        <div class="label"><?php echo t('stat_categories'); ?></div>
      </div>
      <div class="stat-card" data-animate="fade-up" data-delay="240">
        <div class="num" data-counter="<?php echo $totalCitiesCount; ?>">0</div>
        <div class="label"><?php echo t('stat_cities'); ?></div>
      </div>
    </div>
  </div>
</section>

<?php if ($trending): ?>
<section class="section" style="padding-top:0;">
  <div class="container">
    <div class="section-head">
      <h2><?php echo t('trending_title'); ?></h2>
      <p><?php echo t('trending_sub'); ?></p>
    </div>
    <div class="grid grid-4">
      <?php foreach ($trending as $tr): ?>
        <a href="search.php?source=<?php echo urlencode($tr['source']); ?>&destination=<?php echo urlencode($tr['destination']); ?>" class="cat-tile">
          <div class="cat-icon">🛣️</div>
          <h4><?php echo e($tr['source']); ?> → <?php echo e($tr['destination']); ?></h4>
          <p style="font-size:13px;margin-top:4px;"><?php echo (int)$tr['cnt']; ?> <?php echo t('places_found_prefix'); ?></p>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="container">
    <div class="section-head">
      <h2><?php echo t('section_popular_title'); ?></h2>
      <p><?php echo t('section_popular_sub'); ?></p>
    </div>
    <div class="grid grid-4">
      <?php foreach ($popular as $p): ?>
        <div class="place-card">
          <img src="<?php echo e(place_img_src($p['image'])); ?>" alt="<?php echo e(localized($p, 'place_name', $lang)); ?>" onerror="this.src='https://placehold.co/400x260/0E4749/ffffff?text=<?php echo urlencode($p['place_name']); ?>'" loading="lazy">
          <div class="card-body">
            <span class="place-tag"><?php echo e(translateCategory($p['category'], $lang)); ?></span>
            <h4><?php echo e(localized($p, 'place_name', $lang)); ?></h4>
            <p class="desc"><?php echo e(mb_strimwidth(localized($p, 'description', $lang), 0, 80, '...')); ?></p>
            <span class="rating-badge"><?php echo e(placeRatingText($p)); ?></span>
            <div class="card-actions mt-20">
              <a href="tourist_details.php?id=<?php echo (int)$p['id']; ?>" class="btn btn-sm"><?php echo t('btn_view_details'); ?></a>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section section-alt">
  <div class="container">
    <div class="section-head">
      <h2><?php echo t('section_categories_title'); ?></h2>
      <p><?php echo t('section_categories_sub'); ?></p>
    </div>
    <div class="grid grid-4">
      <?php foreach ($categories as $c): ?>
        <a href="category.php?cat=<?php echo urlencode($c['category']); ?>" class="cat-tile">
          <div class="cat-icon"><?php echo $catIcons[$c['category']] ?? '📍'; ?></div>
          <h4><?php echo e(translateCategory($c['category'], $lang)); ?></h4>
          <p style="font-size:13px;margin-top:4px;"><?php echo (int)$c['cnt']; ?> places</p>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="section-head">
      <h2><?php echo t('section_featured_title'); ?></h2>
      <p><?php echo t('section_featured_sub'); ?></p>
    </div>
    <div class="grid grid-4">
      <?php foreach ($featured as $f): ?>
        <div class="place-card">
          <img src="<?php echo e(place_img_src($f['image'])); ?>" alt="<?php echo e(localized($f, 'place_name', $lang)); ?>" onerror="this.src='https://placehold.co/400x260/E8720C/ffffff?text=<?php echo urlencode($f['place_name']); ?>'" loading="lazy">
          <div class="card-body">
            <span class="place-tag"><?php echo e(translateCityName($f['district'], $lang)); ?></span>
            <h4><?php echo e(localized($f, 'place_name', $lang)); ?></h4>
            <p class="desc"><?php echo e(mb_strimwidth(localized($f, 'description', $lang), 0, 80, '...')); ?></p>
            <div class="card-actions">
              <a href="tourist_details.php?id=<?php echo (int)$f['id']; ?>" class="btn btn-sm"><?php echo t('btn_view_details'); ?></a>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<script>
(function () {
  var CITIES_BY_STATE = <?php
    $homeJsMap = [];
    foreach ($citiesByState as $state => $cities) {
        foreach ($cities as $c) {
            $homeJsMap[$state][] = ['value' => $c['name'], 'label' => translateCityName($c['name'], $lang)];
        }
    }
    echo json_encode($homeJsMap, JSON_UNESCAPED_UNICODE);
  ?>;
  var stateSelect  = document.getElementById('home_state_select');
  var sourceSelect = document.getElementById('source');
  var placeholder  = <?php echo json_encode(t('select_source_district')); ?>;

  function populateDistricts(stateName) {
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
      sourceSelect.appendChild(opt);
    });
  }

  stateSelect.addEventListener('change', function () {
    populateDistricts(this.value);
  });
})();
</script>

<?php require 'includes/footer.php'; ?>

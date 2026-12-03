<?php
require 'includes/auth.php';
require 'includes/db.php';
require 'includes/image_helper.php';

$allCategories = ['Forts','Temples','Beaches','Hill Stations','Waterfalls','Wildlife','Caves','Museums','Lakes','Historical Places'];
$catIcons = [
  'Forts'=>'🏰','Temples'=>'🛕','Beaches'=>'🏖️','Hill Stations'=>'⛰️','Waterfalls'=>'💦',
  'Wildlife'=>'🐅','Caves'=>'🕳️','Museums'=>'🏛️','Lakes'=>'🌊','Historical Places'=>'🏯'
];

$cat = trim($_GET['cat'] ?? '');
$pageTitle = $cat !== '' ? $cat : 'Categories';

$places = [];
if ($cat !== '' && in_array($cat, $allCategories, true)) {
    $stmt = $pdo->prepare("SELECT * FROM tourist_places WHERE category = ? ORDER BY rating DESC");
    $stmt->execute([$cat]);
    $places = $stmt->fetchAll();
}

// counts for the tile grid
$counts = $pdo->query("SELECT category, COUNT(*) cnt FROM tourist_places GROUP BY category")->fetchAll(PDO::FETCH_KEY_PAIR);

require 'includes/header.php';
?>
<section class="section">
  <div class="container">

    <div class="section-head" style="text-align:left;">
      <h2><?php echo $cat !== '' ? sprintf(t('category_heading'), translateCategory($cat, $lang)) : t('section_categories_title'); ?></h2>
      <p><?php echo $cat !== '' ? sprintf(t('category_sub'), translateCategory($cat, $lang)) : t('section_categories_sub'); ?></p>
    </div>

    <div class="grid grid-4 mb-20">
      <?php foreach ($allCategories as $c): ?>
        <a href="category.php?cat=<?php echo urlencode($c); ?>" class="cat-tile" style="<?php echo $c===$cat ? 'background:var(--teal);color:#fff;' : ''; ?>">
          <div class="cat-icon"><?php echo $catIcons[$c]; ?></div>
          <h4><?php echo e(translateCategory($c, $lang)); ?></h4>
          <p style="font-size:13px;margin-top:4px;"><?php echo (int)($counts[$c] ?? 0); ?> places</p>
        </a>
      <?php endforeach; ?>
    </div>

    <?php if ($cat !== ''): ?>
      <?php if ($places): ?>
        <div class="grid grid-4">
          <?php foreach ($places as $p): ?>
            <div class="place-card">
              <img src="<?php echo e(place_img_src($p['image'])); ?>" alt="<?php echo e(localized($p, 'place_name', $lang)); ?>" onerror="this.src='https://placehold.co/400x260/0E4749/ffffff?text=<?php echo urlencode($p['place_name']); ?>'" loading="lazy">
              <div class="card-body">
                <span class="place-tag"><?php echo e(translateCityName($p['district'], $lang)); ?></span>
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
      <?php else: ?>
        <div class="empty-state">
          <h3><?php echo t('no_category_places'); ?></h3>
        </div>
      <?php endif; ?>
    <?php endif; ?>

  </div>
</section>
<?php require 'includes/footer.php'; ?>

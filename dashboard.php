<?php
require 'includes/auth.php';
require 'includes/db.php';
requireLogin();
$pageTitle = 'Dashboard';

$userId = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

$recentSearches = $pdo->prepare("SELECT * FROM searches WHERE user_id = ? ORDER BY searched_at DESC LIMIT 5");
$recentSearches->execute([$userId]);
$recentSearches = $recentSearches->fetchAll();

$favorites = $pdo->prepare("
  SELECT tp.* FROM favorites f
  JOIN tourist_places tp ON tp.id = f.tourist_place_id
  WHERE f.user_id = ? ORDER BY f.created_at DESC LIMIT 6
");
$favorites->execute([$userId]);
$favorites = $favorites->fetchAll();

require 'includes/header.php';
?>
<div class="dash-wrap container">
  <div class="dash-welcome">
    <h2><?php echo t('dashboard_welcome'); ?>, <?php echo e($user['name']); ?> 👋</h2>
    <p><?php echo t('dashboard_subtitle'); ?></p>
  </div>

  <div class="dash-grid">
    <div class="dash-box">
      <h3><?php echo t('recent_searches'); ?></h3>
      <?php if ($recentSearches): ?>
        <ul class="dash-list">
          <?php foreach ($recentSearches as $s): ?>
            <li>
              <span><?php echo e($s['source']); ?> → <?php echo e($s['destination']); ?></span>
              <a href="search.php?source=<?php echo urlencode($s['source']); ?>&destination=<?php echo urlencode($s['destination']); ?>" class="btn btn-sm">Search Again</a>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="empty-state"><?php echo t('no_searches_yet'); ?> <a href="search.php"><?php echo t('try_one_now'); ?></a></p>
      <?php endif; ?>
    </div>

    <div class="dash-box">
      <h3><?php echo t('favorite_places_title'); ?></h3>
      <?php if ($favorites): ?>
        <ul class="dash-list">
          <?php foreach ($favorites as $f): ?>
            <li>
              <span><?php echo e(localized($f, 'place_name', $lang)); ?> (<?php echo e($f['district']); ?>)</span>
              <a href="tourist_details.php?id=<?php echo (int)$f['id']; ?>" class="btn btn-sm">View</a>
            </li>
          <?php endforeach; ?>
        </ul>
        <a href="favorites.php" class="btn btn-secondary btn-sm mt-20">View All Favorites</a>
      <?php else: ?>
        <p class="empty-state"><?php echo t('no_favorites_saved'); ?></p>
      <?php endif; ?>
    </div>

    <div class="dash-box">
      <h3><?php echo t('my_profile'); ?></h3>
      <p><strong>Name:</strong> <?php echo e($user['name']); ?></p>
      <p><strong>Email:</strong> <?php echo e($user['email']); ?></p>
      <p><strong>Mobile:</strong> <?php echo e($user['mobile']); ?></p>
      <a href="profile.php" class="btn btn-sm mt-20">Edit Profile</a>
    </div>

    <div class="dash-box">
      <h3><?php echo t('quick_actions'); ?></h3>
      <a href="search.php" class="btn btn-block mb-20"><?php echo t('search_new_route'); ?></a>
      <a href="favorites.php" class="btn btn-secondary btn-block mb-20"><?php echo t('nav_favorites'); ?></a>
      <a href="logout.php" class="btn btn-danger btn-block"><?php echo t('nav_logout'); ?></a>
    </div>
  </div>
</div>
<?php require 'includes/footer.php'; ?>

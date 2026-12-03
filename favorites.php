<?php
require 'includes/auth.php';
require 'includes/db.php';

// ---- AJAX handler (called from js/script.js for Add/Remove buttons) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    if (!isLoggedIn()) {
        echo json_encode(['status' => 'login_required']);
        exit;
    }
    $userId = $_SESSION['user_id'];
    $placeId = (int)($_POST['place_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $stmt = $pdo->prepare("INSERT IGNORE INTO favorites (user_id, tourist_place_id) VALUES (?, ?)");
        $stmt->execute([$userId, $placeId]);
    } elseif ($action === 'remove') {
        $stmt = $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND tourist_place_id = ?");
        $stmt->execute([$userId, $placeId]);
    }
    echo json_encode(['status' => 'ok']);
    exit;
}

// ---- Normal page view ----
requireLogin();
$pageTitle = 'My Favorites';

$stmt = $pdo->prepare("
  SELECT tp.* FROM favorites f
  JOIN tourist_places tp ON tp.id = f.tourist_place_id
  WHERE f.user_id = ?
  ORDER BY f.created_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$favorites = $stmt->fetchAll();

require 'includes/header.php';
?>
<section class="section">
  <div class="container">
    <div class="section-head" style="text-align:left;">
      <h2><?php echo t('favorite_places_title'); ?></h2>
      <p>Places you've saved for your next trip.</p>
    </div>

    <?php if ($favorites): ?>
      <div class="grid grid-4">
        <?php foreach ($favorites as $p): ?>
          <div class="place-card">
            <img src="<?php echo e($p['image']); ?>" alt="<?php echo e(localized($p, 'place_name', $lang)); ?>" onerror="this.src='https://placehold.co/400x260/0E4749/ffffff?text=<?php echo urlencode($p['place_name']); ?>'">
            <div class="card-body">
              <span class="place-tag"><?php echo e(translateCategory($p['category'], $lang)); ?></span>
              <h4><?php echo e(localized($p, 'place_name', $lang)); ?></h4>
              <p class="desc"><?php echo e(mb_strimwidth(localized($p, 'description', $lang), 0, 80, '...')); ?></p>
              <span class="rating-badge"><?php echo e(placeRatingText($p)); ?></span>
              <div class="card-actions mt-20">
                <a href="tourist_details.php?id=<?php echo (int)$p['id']; ?>" class="btn btn-sm"><?php echo t('btn_view_details'); ?></a>
                <button class="btn btn-sm btn-danger fav-btn" data-place-id="<?php echo (int)$p['id']; ?>" data-action="remove" data-remove-reload="1">Remove</button>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="empty-state">
        <h3><?php echo t('no_favorites_full'); ?></h3>
        <a href="search.php" class="btn mt-20"><?php echo t('explore_places'); ?></a>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php require 'includes/footer.php'; ?>

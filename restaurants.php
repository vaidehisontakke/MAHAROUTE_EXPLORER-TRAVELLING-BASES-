<?php
require 'includes/auth.php';
require 'includes/db.php';
$pageTitle = 'Restaurants';

$placeId = (int)($_GET['place_id'] ?? 0);

if ($placeId) {
    $stmt = $pdo->prepare("
      SELECT r.*, tp.place_name FROM restaurants r
      JOIN tourist_places tp ON tp.id = r.tourist_place_id
      WHERE r.tourist_place_id = ? ORDER BY r.rating DESC
    ");
    $stmt->execute([$placeId]);
} else {
    $stmt = $pdo->query("
      SELECT r.*, tp.place_name FROM restaurants r
      JOIN tourist_places tp ON tp.id = r.tourist_place_id
      ORDER BY r.rating DESC
    ");
}
$restaurants = $stmt->fetchAll();

require 'includes/header.php';
?>
<section class="section">
  <div class="container">
    <div class="section-head" style="text-align:left;">
      <h2>🍽️ Restaurants</h2>
      <p>Local eateries and dining spots near popular tourist destinations.</p>
    </div>

    <?php if ($restaurants): ?>
      <div class="grid grid-4">
        <?php foreach ($restaurants as $r): ?>
          <div class="place-card">
            <div class="card-body">
              <span class="place-tag">Near <?php echo e($r['place_name']); ?></span>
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
    <?php else: ?>
      <div class="empty-state"><h3>No restaurants found.</h3></div>
    <?php endif; ?>
  </div>
</section>
<?php require 'includes/footer.php'; ?>

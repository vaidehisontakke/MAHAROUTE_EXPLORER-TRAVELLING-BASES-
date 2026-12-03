<?php
require 'includes/auth.php';
require 'includes/db.php';
$pageTitle = 'Hotels';

$placeId = (int)($_GET['place_id'] ?? 0);

if ($placeId) {
    $stmt = $pdo->prepare("
      SELECT h.*, tp.place_name FROM hotels h
      JOIN tourist_places tp ON tp.id = h.tourist_place_id
      WHERE h.tourist_place_id = ? ORDER BY h.rating DESC
    ");
    $stmt->execute([$placeId]);
} else {
    $stmt = $pdo->query("
      SELECT h.*, tp.place_name FROM hotels h
      JOIN tourist_places tp ON tp.id = h.tourist_place_id
      ORDER BY h.rating DESC
    ");
}
$hotels = $stmt->fetchAll();

require 'includes/header.php';
?>
<section class="section">
  <div class="container">
    <div class="section-head" style="text-align:left;">
      <h2>🏨 Hotels</h2>
      <p>Places to stay near popular tourist destinations across Maharashtra.</p>
    </div>

    <?php if ($hotels): ?>
      <div class="grid grid-4">
        <?php foreach ($hotels as $h): ?>
          <div class="place-card">
            <img src="<?php echo e($h['image']); ?>" alt="<?php echo e($h['hotel_name']); ?>" onerror="this.src='https://placehold.co/400x260/3E7C59/ffffff?text=Hotel'">
            <div class="card-body">
              <span class="place-tag">Near <?php echo e($h['place_name']); ?></span>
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
    <?php else: ?>
      <div class="empty-state"><h3>No hotels found.</h3></div>
    <?php endif; ?>
  </div>
</section>
<?php require 'includes/footer.php'; ?>

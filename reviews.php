<?php
require 'includes/auth.php';
require 'includes/db.php';
requireLogin();
$pageTitle = 'My Reviews';

$stmt = $pdo->prepare("
  SELECT r.*, tp.place_name, tp.id AS place_id FROM reviews r
  JOIN tourist_places tp ON tp.id = r.tourist_place_id
  WHERE r.user_id = ?
  ORDER BY r.created_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$myReviews = $stmt->fetchAll();

require 'includes/header.php';
?>
<section class="section">
  <div class="container">
    <div class="section-head" style="text-align:left;">
      <h2><?php echo t('my_reviews_title'); ?></h2>
      <p>Add a review from any tourist place's detail page. Reviews are shown publicly once approved by an admin.</p>
    </div>

    <?php if ($myReviews): ?>
      <div class="detail-info-card">
        <?php foreach ($myReviews as $rv): ?>
          <div class="review-item">
            <div class="flex-between">
              <strong><a href="tourist_details.php?id=<?php echo (int)$rv['place_id']; ?>"><?php echo e($rv['place_name']); ?></a></strong>
              <span class="stars"><?php echo str_repeat('★', (int)$rv['rating']) . str_repeat('☆', 5-(int)$rv['rating']); ?></span>
            </div>
            <p style="margin-top:6px;color:var(--muted);font-size:14px;"><?php echo e($rv['review']); ?></p>
            <span class="place-tag" style="margin-top:8px;">
              <?php echo $rv['approved'] ? 'Published' : 'Pending Approval'; ?>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="empty-state">
        <h3><?php echo t('no_reviews_written'); ?></h3>
        <a href="search.php" class="btn mt-20"><?php echo t('find_place_to_review'); ?></a>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php require 'includes/footer.php'; ?>

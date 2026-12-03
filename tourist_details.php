<?php
require 'includes/auth.php';
require 'includes/db.php';
require 'includes/image_helper.php';
require 'includes/ratings.php';
require 'includes/translator.php'; // needed early: t() is used in review validation below, before header.php

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM tourist_places WHERE id = ?");
$stmt->execute([$id]);
$place = $stmt->fetch();

if (!$place) {
    require 'includes/header.php';
    echo '<div class="container empty-state"><h2>' . e(t('place_not_found')) . '</h2><a href="index.php" class="btn mt-20">' . e(t('back_to_home')) . '</a></div>';
    require 'includes/footer.php';
    exit;
}
$pageTitle = $place['place_name'];

// Handle review submission
$reviewError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_review'])) {
    if (!isLoggedIn()) {
        redirect('login.php');
    }
    $rating = (int)($_POST['rating'] ?? 0);
    $reviewText = trim($_POST['review'] ?? '');
    if ($rating < 1 || $rating > 5) {
        $reviewError = t('select_star_rating');
    } elseif ($reviewText === '') {
        $reviewError = t('write_short_review');
    } else {
        // One review per user per place. Re-submitting EDITS the old one and sends it
        // back to "pending", so it stops counting until the admin approves it again.
        $pdo->prepare("INSERT INTO reviews (user_id, tourist_place_id, rating, review, approved)
                       VALUES (?, ?, ?, ?, 0)
                       ON DUPLICATE KEY UPDATE rating = VALUES(rating), review = VALUES(review),
                                               approved = 0, updated_at = NOW()")
            ->execute([$_SESSION['user_id'], $id, $rating, $reviewText]);
        recalcPlaceRating($pdo, $id);   // an edited, previously-approved review no longer counts
        redirect("tourist_details.php?id=$id&reviewed=1");
    }
}

// Related hotels/restaurants
$hotels = $pdo->prepare("SELECT * FROM hotels WHERE tourist_place_id = ?");
$hotels->execute([$id]);
$hotels = $hotels->fetchAll();

$restaurants = $pdo->prepare("SELECT * FROM restaurants WHERE tourist_place_id = ?");
$restaurants->execute([$id]);
$restaurants = $restaurants->fetchAll();

// Essential services (Hospital, Medical Store, ATM, Petrol Pump) for this place's city
$services = [];
if (!empty($place['city_id'])) {
    $sStmt = $pdo->prepare("SELECT * FROM essential_services WHERE city_id = ? ORDER BY name");
    $sStmt->execute([$place['city_id']]);
    foreach ($sStmt->fetchAll() as $svc) {
        $services[$svc['service_type']][] = $svc;
    }
}
$serviceIcons = ['Hospital' => '🏥', 'Medical Store' => '💊', 'ATM' => '🏧', 'Petrol Pump' => '⛽'];
$serviceOrder = ['Hospital', 'Medical Store', 'ATM', 'Petrol Pump'];

// Approved reviews
$reviews = $pdo->prepare("
  SELECT r.*, u.name FROM reviews r
  JOIN users u ON u.id = r.user_id
  WHERE r.tourist_place_id = ? AND r.approved = 1
  ORDER BY r.created_at DESC
");
$reviews->execute([$id]);
$reviews = $reviews->fetchAll();

$avgRating = $pdo->prepare("SELECT AVG(rating) avg_r, COUNT(*) cnt FROM reviews WHERE tourist_place_id = ? AND approved = 1");
$avgRating->execute([$id]);
$avgRating = $avgRating->fetch();
$breakdown = placeRatingBreakdown($pdo, $id);

// The logged-in user's own review for this place (pending or approved)
$myReview = null;
if (isLoggedIn()) {
    $mq = $pdo->prepare("SELECT * FROM reviews WHERE user_id = ? AND tourist_place_id = ?");
    $mq->execute([$_SESSION['user_id'], $id]);
    $myReview = $mq->fetch() ?: null;
}

// Favorite status
$isFav = false;
if (isLoggedIn()) {
    $fq = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND tourist_place_id = ?");
    $fq->execute([$_SESSION['user_id'], $id]);
    $isFav = (bool)$fq->fetch();
}

require 'includes/header.php';

$localName = localized($place, 'place_name', $lang);
$localDesc = localized($place, 'description', $lang);
$shareText = rawurlencode($localName . ' - ' . $place['address']);
$shareUrl = rawurlencode((isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']) . '/tourist_details.php?id=' . $id);
?>

<div class="detail-hero">
  <img src="<?php echo e(place_img_src($place['image'])); ?>" alt="<?php echo e($localName); ?>" onerror="this.src='https://placehold.co/1200x400/0E4749/ffffff?text=<?php echo urlencode($place['place_name']); ?>'">
</div>

<div class="container">
  <div class="detail-wrap">
    <div>
      <span class="place-tag"><?php echo e(translateCategory($place['category'], $lang)); ?></span>
      <h1 style="color:var(--teal);margin:8px 0;"><?php echo e($localName); ?></h1>
      <span class="rating-badge"><?php echo e(placeRatingText($place)); ?></span>
      <a href="https://wa.me/?text=<?php echo $shareText; ?>%20<?php echo $shareUrl; ?>" target="_blank" rel="noopener" class="btn btn-sm btn-secondary" style="margin-left:10px;"><?php echo t('share_on_whatsapp'); ?></a>
      <p style="margin-top:16px;color:var(--muted);"><?php echo e($localDesc); ?></p>

      <div class="tips-box">
        <h4 style="color:var(--saffron-dark);margin-bottom:8px;"><?php echo t('tourist_tips'); ?></h4>
        <p><?php echo e($place['tips']); ?></p>
      </div>

      <?php if ($hotels): ?>
      <h3 style="margin:34px 0 16px;color:var(--teal);"><?php echo t('nearby_hotels'); ?></h3>
      <div class="grid grid-3">
        <?php foreach ($hotels as $h): ?>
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

      <?php if ($restaurants): ?>
      <h3 style="margin:34px 0 16px;color:var(--teal);"><?php echo t('nearby_restaurants'); ?></h3>
      <div class="grid grid-3">
        <?php foreach ($restaurants as $r): ?>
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

      <?php if ($services): ?>
      <h3 style="margin:34px 0 16px;color:var(--teal);"><?php echo t('essential_services'); ?></h3>
      <div class="grid grid-3">
        <?php foreach ($serviceOrder as $type): if (empty($services[$type])) continue; ?>
          <?php foreach ($services[$type] as $svc): ?>
            <div class="place-card">
              <div class="card-body">
                <span class="place-tag"><?php echo $serviceIcons[$type]; ?> <?php echo e($type); ?></span>
                <h4><?php echo e($svc['name']); ?></h4>
                <p class="desc">📍 <?php echo e($svc['address']); ?></p>
                <div class="place-meta">
                  <span>📞 <?php echo e($svc['contact']); ?></span>
                  <?php if ($svc['is_24_7']): ?><span>🕒 <?php echo t('open_24_7'); ?></span><?php endif; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <h3 style="margin:34px 0 16px;color:var(--teal);">
        <?php echo t('reviews'); ?>
        </h3>

      <?php if (isset($_GET['reviewed'])): ?>
        <div class="alert alert-success"><?php echo t('review_thanks'); ?></div>
      <?php endif; ?>

      <?php if ((int)$avgRating['cnt'] > 0): ?>
      <div class="rating-summary">
        <div class="rating-summary-score">
          <div class="big"><?php echo number_format((float)$avgRating['avg_r'], 1); ?></div>
          <div class="stars"><?php $rs = (int)round($avgRating['avg_r']); echo str_repeat('★', $rs) . str_repeat('☆', 5-$rs); ?></div>
          <small><?php echo (int)$avgRating['cnt']; ?> <?php echo t('ratings_word'); ?></small>
        </div>
        <div class="rating-summary-bars">
          <?php foreach ($breakdown as $star => $c): $pct = $avgRating['cnt'] ? round($c * 100 / $avgRating['cnt']) : 0; ?>
            <div class="rating-bar-row"><span><?php echo $star; ?>★</span><div class="rating-bar"><i style="width:<?php echo $pct; ?>%"></i></div><span><?php echo (int)$c; ?></span></div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <div class="detail-info-card">
        <?php if ($reviews): ?>
          <?php foreach ($reviews as $rv): ?>
            <div class="review-item">
              <div class="flex-between">
                <strong><?php echo e($rv['name']); ?></strong>
                <span class="stars"><?php echo str_repeat('★', (int)$rv['rating']) . str_repeat('☆', 5-(int)$rv['rating']); ?></span>
              </div>
              <p style="margin-top:6px;color:var(--muted);font-size:14px;"><?php echo e($rv['review']); ?></p>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <p class="empty-state" style="padding:20px;"><?php echo t('no_reviews_yet'); ?></p>
        <?php endif; ?>

        <hr style="margin:20px 0;border:none;border-top:1px solid var(--sand-dark);">

        <?php if (isLoggedIn()): ?>
          <h4 style="margin-bottom:12px;color:var(--teal);"><?php echo $myReview ? t('edit_your_review') : t('add_your_review'); ?></h4>
          <?php if ($myReview): ?>
            <div class="alert <?php echo $myReview['approved'] ? 'alert-success' : 'alert-error'; ?>" style="margin-bottom:12px;">
              <?php echo $myReview['approved'] ? t('your_review_published') : t('your_review_pending'); ?>
            </div>
          <?php endif; ?>
          <?php if ($reviewError): ?><div class="alert alert-error"><?php echo e($reviewError); ?></div><?php endif; ?>
          <form method="post" action="tourist_details.php?id=<?php echo $id; ?>">
            <div class="form-group">
              <label><?php echo t('your_rating'); ?></label>
              <div class="star-input">
                <span data-v="1">★</span><span data-v="2">★</span><span data-v="3">★</span><span data-v="4">★</span><span data-v="5">★</span>
              </div>
              <input type="hidden" name="rating" value="<?php echo (int)($myReview['rating'] ?? 0); ?>">
            </div>
            <div class="form-group">
              <label for="review"><?php echo t('your_review'); ?></label>
              <textarea name="review" id="review" rows="3" required><?php echo e($myReview['review'] ?? ''); ?></textarea>
            </div>
            <button type="submit" name="submit_review" class="btn"><?php echo t('submit_review'); ?></button>
          </form>
        <?php else: ?>
          <p><a href="login.php"><?php echo t('nav_login'); ?></a> <?php echo t('to_add_review'); ?></p>
        <?php endif; ?>
      </div>
    </div>

    <div>
      <div class="detail-info-card">
        <h3 style="color:var(--teal);margin-bottom:14px;"><?php echo t('place_information'); ?></h3>
        <div class="info-row"><span class="label"><?php echo t('label_district'); ?></span><span><?php echo e(translateCityName($place['district'], $lang)); ?></span></div>
        <div class="info-row"><span class="label"><?php echo t('label_category'); ?></span><span><?php echo e(translateCategory($place['category'], $lang)); ?></span></div>
        <div class="info-row"><span class="label"><?php echo t('label_opening'); ?></span><span><?php echo e(date('h:i A', strtotime($place['opening_time']))); ?></span></div>
        <div class="info-row"><span class="label"><?php echo t('label_closing'); ?></span><span><?php echo e(date('h:i A', strtotime($place['closing_time']))); ?></span></div>
        <div class="info-row"><span class="label"><?php echo t('label_entry_fee'); ?></span><span><?php echo e($place['entry_fee']); ?></span></div>
        <div class="info-row"><span class="label"><?php echo t('label_contact'); ?></span><span><?php echo e($place['contact']); ?></span></div>
        <div class="info-row"><span class="label"><?php echo t('label_address'); ?></span><span><?php echo e($place['address']); ?></span></div>
        <div class="info-row"><span class="label"><?php echo t('label_rating'); ?></span><span><?php echo e(placeRatingText($place)); ?></span></div>

        <button class="btn btn-block mt-20 fav-btn" data-place-id="<?php echo (int)$place['id']; ?>" data-action="<?php echo $isFav?'remove':'add'; ?>" data-remove-reload="0">
          <?php echo $isFav ? t('btn_saved') : t('btn_add_favorite'); ?>
        </button>
        <a href="search.php" class="btn btn-secondary btn-block mt-20"><?php echo t('back_to_search'); ?></a>
      </div>
    </div>
  </div>
</div>

<?php require 'includes/footer.php'; ?>

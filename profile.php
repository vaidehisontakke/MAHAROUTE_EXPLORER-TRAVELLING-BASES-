<?php
require 'includes/auth.php';
require 'includes/db.php';
requireLogin();
require 'includes/translator.php'; // needed early: t() is used in validation below, before header.php
require 'includes/validators.php';
$pageTitle = 'My Profile';

$userId = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $mobile = trim($_POST['mobile'] ?? '');
    $newPassword = $_POST['new_password'] ?? '';

    if ($name === '') {
        $errors[] = t('err_name_required');
    } elseif (!isValidName($name)) {
        $errors[] = t('err_name_letters_only');
    }
    if (!isValidMobile($mobile)) $errors[] = t('err_mobile_invalid');

    if (empty($errors)) {
        if (!empty($newPassword)) {
            if (strlen($newPassword) < 6) {
                $errors[] = t('err_password_length');
            } else {
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE users SET name=?, mobile=?, password=? WHERE id=?")
                    ->execute([$name, $mobile, $hash, $userId]);
            }
        } else {
            $pdo->prepare("UPDATE users SET name=?, mobile=? WHERE id=?")
                ->execute([$name, $mobile, $userId]);
        }

        if (empty($errors)) {
            $_SESSION['user_name'] = $name;
            $success = 'Profile updated successfully.';
            $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch();
        }
    }
}

require 'includes/header.php';
?>
<div class="auth-wrap">
  <div class="auth-card">
    <h2><?php echo t('my_profile_title'); ?></h2>
    <p class="sub">Update your account details below.</p>

    <?php if ($success): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
    <?php foreach ($errors as $err): ?><div class="alert alert-error"><?php echo e($err); ?></div><?php endforeach; ?>

    <form method="post" action="profile.php">
      <div class="form-group">
        <label><?php echo t('label_email_readonly'); ?></label>
        <input type="email" value="<?php echo e($user['email']); ?>" disabled>
      </div>
      <div class="form-group">
        <label for="name"><?php echo t('label_name'); ?></label>
        <input type="text" id="name" name="name" value="<?php echo e($user['name']); ?>" pattern="[A-Za-z\s]+" title="Letters only, no numbers or symbols" required>
      </div>
      <div class="form-group">
        <label for="mobile"><?php echo t('label_mobile'); ?></label>
        <input type="text" id="mobile" name="mobile" maxlength="10" inputmode="numeric" pattern="[0-9]{10}" title="Exactly 10 digits" value="<?php echo e($user['mobile']); ?>" required>
      </div>
      <div class="form-group">
        <label for="new_password"><?php echo t('label_new_password'); ?></label>
        <input type="password" id="new_password" name="new_password">
      </div>
      <button type="submit" class="btn btn-block"><?php echo t('save_changes'); ?></button>
    </form>
    <p class="auth-switch"><a href="dashboard.php">← Back to Dashboard</a></p>
  </div>
</div>
<?php require 'includes/footer.php'; ?>

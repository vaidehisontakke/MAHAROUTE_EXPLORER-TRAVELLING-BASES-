<?php
require 'includes/auth.php';
require 'includes/db.php';
require 'includes/translator.php'; // needed early: t() is used in validation below, before header.php
require 'includes/validators.php';
$pageTitle = 'Register';

if (isLoggedIn()) redirect('dashboard.php');

$errors = [];
$name = $email = $mobile = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $mobile = trim($_POST['mobile'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($name === '') {
        $errors[] = t('err_name_required');
    } elseif (!isValidName($name)) {
        $errors[] = t('err_name_letters_only');
    }
    if (!isValidEmail($email)) $errors[] = t('err_email_invalid');
    if (!isValidMobile($mobile)) $errors[] = t('err_mobile_invalid');
    if (strlen($password) < 6) $errors[] = t('err_password_length');
    if ($password !== $confirm) $errors[] = t('err_password_mismatch');

    if (empty($errors)) {
        $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $check->execute([$email]);
        if ($check->fetch()) {
            $errors[] = t('err_email_exists');
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (name, email, mobile, password) VALUES (?, ?, ?, ?)");
            $stmt->execute([$name, $email, $mobile, $hash]);

            $_SESSION['user_id'] = $pdo->lastInsertId();
            $_SESSION['user_name'] = $name;
            redirect('dashboard.php');
        }
    }
}

require 'includes/header.php';
?>
<div class="auth-wrap">
  <div class="auth-card">
    <h2><?php echo t('register_title'); ?></h2>
    <p class="sub"><?php echo t('register_sub'); ?></p>

    <?php foreach ($errors as $err): ?>
      <div class="alert alert-error"><?php echo e($err); ?></div>
    <?php endforeach; ?>

    <form id="registerForm" method="post" action="register.php">
      <div class="form-group">
        <label for="name"><?php echo t('label_name'); ?></label>
        <input type="text" id="name" name="name" value="<?php echo e($name); ?>" pattern="[A-Za-z\s]+" title="Letters only, no numbers or symbols" required>
      </div>
      <div class="form-group">
        <label for="email"><?php echo t('label_email'); ?></label>
        <input type="email" id="email" name="email" value="<?php echo e($email); ?>" required>
      </div>
      <div class="form-group">
        <label for="mobile"><?php echo t('label_mobile'); ?></label>
        <input type="text" id="mobile" name="mobile" maxlength="10" inputmode="numeric" pattern="[0-9]{10}" title="Exactly 10 digits" value="<?php echo e($mobile); ?>" required>
      </div>
      <div class="form-group">
        <label for="password"><?php echo t('label_password'); ?></label>
        <input type="password" id="password" name="password" required>
      </div>
      <div class="form-group">
        <label for="confirm_password"><?php echo t('label_confirm_password'); ?></label>
        <input type="password" id="confirm_password" name="confirm_password" required>
      </div>
      <button type="submit" class="btn btn-block"><?php echo t('btn_register'); ?></button>
    </form>
    <p class="auth-switch"><?php echo t('have_account'); ?> <a href="login.php"><?php echo t('login_here'); ?></a></p>
  </div>
</div>
<?php require 'includes/footer.php'; ?>

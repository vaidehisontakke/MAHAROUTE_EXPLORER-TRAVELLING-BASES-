<?php
require 'includes/auth.php';
require 'includes/db.php';
require 'includes/translator.php'; // needed early: t() is used in validation below, before header.php
require 'includes/validators.php';
$pageTitle = 'Login';

if (isLoggedIn()) redirect('dashboard.php');

$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!isValidEmail($email)) {
        $errors[] = t('err_email_invalid');
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            redirect('dashboard.php');
        } else {
            $errors[] = t('err_login_invalid');
        }
    }
}

require 'includes/header.php';
?>
<div class="auth-wrap">
  <div class="auth-card">
    <h2><?php echo t('login_title'); ?></h2>
    <p class="sub"><?php echo t('login_sub'); ?></p>

    <?php foreach ($errors as $err): ?>
      <div class="alert alert-error"><?php echo e($err); ?></div>
    <?php endforeach; ?>

    <form method="post" action="login.php">
      <div class="form-group">
        <label for="email"><?php echo t('label_email'); ?></label>
        <input type="email" id="email" name="email" value="<?php echo e($email); ?>" required>
      </div>
      <div class="form-group">
        <label for="password"><?php echo t('label_password'); ?></label>
        <input type="password" id="password" name="password" required>
      </div>
      <button type="submit" class="btn btn-block"><?php echo t('btn_login'); ?></button>
    </form>
    <p class="auth-switch"><?php echo t('no_account'); ?> <a href="register.php"><?php echo t('register_here'); ?></a></p>
  </div>
</div>
<?php require 'includes/footer.php'; ?>

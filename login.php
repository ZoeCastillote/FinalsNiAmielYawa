<?php
require 'includes/init.php';
if ($user) redirect('dashboard.php');

$error = '';
$email = post('email');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Simple brute-force slowdown: 5 wrong tries locks this browser for 1 minute.
    if (($_SESSION['locked_until'] ?? 0) > time()) {
        $error = 'Too many attempts. Wait one minute and try again.';
    } else {
        $u = one('SELECT * FROM users WHERE email = ?', [$email]);
        if ($u && password_verify((string)($_POST['password'] ?? ''), $u['password_hash'])) {
            if (!$u['is_active']) {
                $error = 'Your account is deactivated. Please contact the librarian.';
            } else {
                session_regenerate_id(true);
                unset($_SESSION['fails'], $_SESSION['locked_until']);
                $_SESSION['uid'] = $u['id'];
                log_activity('Logged in', (int)$u['id']);
                redirect('dashboard.php');
            }
        } else {
            $error = 'Wrong email or password.';
            $_SESSION['fails'] = ($_SESSION['fails'] ?? 0) + 1;
            if ($_SESSION['fails'] >= 5) { $_SESSION['locked_until'] = time() + 60; $_SESSION['fails'] = 0; }
        }
    }
}
page_head('Log in');
?>
<form method="post" class="card narrow">
  <h1>Log in</h1>
  <?php if ($error) echo '<div class="flash error">' . e($error) . '</div>'; ?>
  <?= csrf_field() ?>
  <p><label>Email<input type="email" name="email" value="<?= e($email) ?>" required autofocus></label></p>
  <p><label>Password<input type="password" name="password" required></label></p>
  <div class="form-actions"><button class="btn">Log in</button><a href="register.php">Create a student account</a></div>
</form>
<?php page_foot();

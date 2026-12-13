<?php
require 'includes/init.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('action') === 'password') {
        $new = (string)($_POST['new'] ?? '');
        if (!password_verify((string)($_POST['current'] ?? ''), $user['password_hash'])) flash('Current password is wrong.', 'error');
        elseif ($err = password_error($new)) flash($err, 'error');
        elseif ($new !== (string)($_POST['confirm'] ?? '')) flash('New passwords do not match.', 'error');
        else {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            flash('Password changed.');
        }
    } elseif (post('full_name') === '' || !filter_var(post('email'), FILTER_VALIDATE_EMAIL)) {
        flash('Enter your name and a valid email.', 'error');
    } else {
        try {
            q('UPDATE users SET full_name=?, email=?, course=?, contact=? WHERE id=?', [post('full_name'), post('email'), post('course'), post('contact'), $user['id']]);
            flash('Profile updated.');
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') throw $ex;
            flash('That email is already used.', 'error');
        }
    }
    redirect('profile.php');
}

page_head('My Profile');
?>
<form method="post" class="card">
  <?= csrf_field() ?>
  <?php if ($user['student_no']) echo '<p class="muted">Student number: ' . e($user['student_no']) . '</p>'; ?>
  <div class="grid">
    <label>Full name<input name="full_name" value="<?= e($user['full_name']) ?>" maxlength="100" required></label>
    <label>Email<input type="email" name="email" value="<?= e($user['email']) ?>" maxlength="150" required></label>
    <label>Course / Section<input name="course" value="<?= e($user['course']) ?>" maxlength="100"></label>
    <label>Contact<input name="contact" value="<?= e($user['contact']) ?>" maxlength="30"></label>
  </div>
  <div class="form-actions"><button class="btn">Save profile</button></div>
</form>
<form method="post" class="card">
  <?= csrf_field() ?><input type="hidden" name="action" value="password">
  <strong>Change password</strong>
  <div class="grid">
    <label>Current password<input type="password" name="current" required></label>
    <label>New password<input type="password" name="new" minlength="8" required></label>
    <label>Confirm new password<input type="password" name="confirm" required></label>
  </div>
  <div class="form-actions"><button class="btn">Change password</button></div>
</form>
<?php page_foot();

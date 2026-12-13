<?php
require 'includes/init.php';
if ($user) redirect('dashboard.php');

$error = '';
$f = [];
foreach (['full_name', 'student_no', 'course', 'contact', 'email'] as $k) $f[$k] = post($k);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass = (string)($_POST['password'] ?? '');
    if ($f['full_name'] === '' || $f['student_no'] === '' || !filter_var($f['email'], FILTER_VALIDATE_EMAIL))
        $error = 'Enter your name, student number and a valid email.';
    elseif ($err = password_error($pass)) $error = $err;
    elseif ($pass !== (string)($_POST['confirm'] ?? '')) $error = 'Passwords do not match.';
    else {
        try {
            q("INSERT INTO users (role, full_name, student_no, course, contact, email, password_hash) VALUES ('student',?,?,?,?,?,?)",
                [$f['full_name'], $f['student_no'], $f['course'], $f['contact'], $f['email'], password_hash($pass, PASSWORD_DEFAULT)]);
            log_activity('New student registered: ' . $f['full_name'], (int)$pdo->lastInsertId());
            flash('Account created. You can now log in.');
            redirect('login.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') throw $ex;
            $error = 'That email or student number is already registered.';
        }
    }
}
page_head('Register');
?>
<form method="post" class="card narrow">
  <h1>Student registration</h1>
  <?php if ($error) echo '<div class="flash error">' . e($error) . '</div>'; ?>
  <?= csrf_field() ?>
  <p><label>Full name<input name="full_name" maxlength="100" value="<?= e($f['full_name']) ?>" required></label></p>
  <p><label>Student number<input name="student_no" maxlength="30" value="<?= e($f['student_no']) ?>" required></label></p>
  <p><label>Course / Section<input name="course" maxlength="100" value="<?= e($f['course']) ?>"></label></p>
  <p><label>Contact number<input name="contact" maxlength="30" value="<?= e($f['contact']) ?>"></label></p>
  <p><label>Email<input type="email" name="email" maxlength="150" value="<?= e($f['email']) ?>" required></label></p>
  <p><label>Password (8+ characters)<input type="password" name="password" minlength="8" maxlength="72" required></label></p>
  <p><label>Confirm password<input type="password" name="confirm" required></label></p>
  <div class="form-actions"><button class="btn">Register</button><a href="login.php">I already have an account</a></div>
</form>
<?php page_foot();

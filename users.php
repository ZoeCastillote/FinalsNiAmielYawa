<?php
require 'includes/init.php';
require_admin();

$error = '';
$editId = (int)($_GET['edit'] ?? 0);
$edit = $editId ? one('SELECT * FROM users WHERE id = ?', [$editId]) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)post('id');
    if (post('action') === 'toggle') {
        if ($id === (int)$user['id']) flash('You cannot deactivate your own account.', 'error');
        else {
            q('UPDATE users SET is_active = 1 - is_active WHERE id = ?', [$id]);
            // A deactivated student should not keep holding places in the queue.
            q("UPDATE reservations r JOIN users u ON u.id = r.user_id SET r.status = 'cancelled' WHERE u.id = ? AND u.is_active = 0 AND r.status IN ('waiting','ready')", [$id]);
            log_activity("Changed account status (user #$id)");
            flash('Account status updated.');
        }
        redirect('users.php');
    }
    $role = post('role') === 'admin' ? 'admin' : 'student';
    $name = post('full_name');
    $email = post('email');
    $pass = (string)($_POST['password'] ?? '');
    $sno = $role === 'student' && post('student_no') !== '' ? post('student_no') : null;
    $old = $id ? one('SELECT * FROM users WHERE id = ?', [$id]) : null;

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Enter a name and a valid email.';
    elseif ((!$id || $pass !== '') && ($err = password_error($pass))) $error = $err;
    elseif ($id && !$old) $error = 'Account not found.';
    elseif ($id === (int)$user['id'] && $role !== 'admin') $error = 'You cannot remove your own admin role.';
    elseif ($old && $old['role'] !== $role && val('SELECT COUNT(*) FROM borrowings WHERE user_id = ?', [$id])) $error = 'This account has borrowing records, so its role cannot be changed.';
    else {
        try {
            $vals = [$role, $name, $email, $sno, post('course'), post('contact')];
            if ($id) {
                q('UPDATE users SET role=?, full_name=?, email=?, student_no=?, course=?, contact=? WHERE id=?', [...$vals, $id]);
                if ($pass !== '') q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
            } else {
                q('INSERT INTO users (role, full_name, email, student_no, course, contact, password_hash) VALUES (?,?,?,?,?,?,?)', [...$vals, password_hash($pass, PASSWORD_DEFAULT)]);
            }
            log_activity(($id ? 'Updated' : 'Added') . " account: $name");
            flash('Account saved.');
            redirect('users.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') throw $ex;
            $error = 'That email or student number is already used.';
        }
    }
    $edit = ['id' => $id, 'role' => $role, 'full_name' => $name, 'email' => $email, 'student_no' => $sno, 'course' => post('course'), 'contact' => post('contact')];
}

page_head('User Management');
if ($error) echo '<div class="flash error">' . e($error) . '</div>';
$v = fn($k) => e($edit[$k] ?? '');
?>
<form method="post" class="card" action="users.php<?= !empty($edit['id']) ? '?edit=' . (int)$edit['id'] : '' ?>">
  <strong><?= !empty($edit['id']) ? 'Edit account' : 'Add account' ?></strong>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
  <div class="grid">
    <label>Role<select name="role"><option value="student">Student</option><option value="admin" <?= ($edit['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Admin / Librarian</option></select></label>
    <label>Full name<input name="full_name" value="<?= $v('full_name') ?>" maxlength="100" required></label>
    <label>Email<input type="email" name="email" value="<?= $v('email') ?>" maxlength="150" required></label>
    <label>Student number<input name="student_no" value="<?= $v('student_no') ?>" maxlength="30"></label>
    <label>Course / Section<input name="course" value="<?= $v('course') ?>" maxlength="100"></label>
    <label>Contact<input name="contact" value="<?= $v('contact') ?>" maxlength="30"></label>
    <label>Password<?= !empty($edit['id']) ? ' (blank = keep)' : '' ?><input type="password" name="password" autocomplete="new-password"></label>
  </div>
  <div class="form-actions"><button class="btn">Save</button><?php if ($edit) echo '<a href="users.php">Cancel</a>'; ?></div>
</form>
<?php
$search = get('q');
echo '<form class="toolbar"><input name="q" placeholder="Search name, email, student no." value="' . e($search) . '"><button class="btn">Search</button></form>';
$like = '%' . addcslashes($search, '%_\\') . '%';
$rows = [];
foreach (all("SELECT * FROM users WHERE full_name LIKE ? OR email LIKE ? OR COALESCE(student_no,'') LIKE ? ORDER BY role, full_name", [$like, $like, $like]) as $u) {
    $rows[] = [
        e($u['full_name']) . '<div class="muted">' . e($u['email']) . '</div>',
        $u['role'] === 'admin' ? 'Librarian' : 'Student', e($u['student_no'] ?? '—'), e($u['course']),
        badge($u['is_active'] ? 'active' : 'inactive'),
        '<a class="btn small ghost" href="users.php?edit=' . $u['id'] . '">Edit</a> '
        . ($u['id'] != $user['id'] ? action_button('toggle', $u['id'], $u['is_active'] ? 'Deactivate' : 'Activate', $u['is_active'] ? 'danger' : 'ok', 'Change the status of this account?') : ''),
    ];
}
table(['Name', 'Role', 'Student no.', 'Course', 'Status', 'Actions'], $rows);
page_foot();

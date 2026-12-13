<?php
require 'includes/init.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    $id = (int)post('id');
    try {
        if (is_admin() && $action === 'walkin') {
            // Librarian records a loan for a student at the desk and releases it right away.
            $student = one("SELECT id FROM users WHERE id = ? AND role = 'student' AND is_active = 1", [(int)post('user_id')]);
            if (!$student) throw new RuntimeException('Choose a student.');
            request_book((int)$student['id'], (int)post('book_id'));
            $loan = one("SELECT id, status FROM borrowings WHERE user_id = ? AND book_id = ? AND status IN ('pending','approved') ORDER BY id DESC", [$student['id'], (int)post('book_id')]);
            if ($loan['status'] === 'pending') change_loan((int)$loan['id'], 'approve');
            flash(change_loan((int)$loan['id'], 'issue'));
        } elseif (is_admin()) {
            flash(change_loan($id, $action));
        } else {
            if ($action !== 'cancel' || !val('SELECT COUNT(*) FROM borrowings WHERE id = ? AND user_id = ?', [$id, $user['id']]))
                throw new RuntimeException('Not allowed.');
            flash(change_loan($id, 'cancel'));
        }
    } catch (RuntimeException $ex) {
        if ($ex instanceof PDOException) throw $ex;
        flash($ex->getMessage(), 'error');
    }
    redirect('borrowings.php');
}

page_head(is_admin() ? 'Borrowing & Returns' : 'My Borrowings');

if (is_admin()) {
    echo '<form method="post" class="card"><strong>Walk-in borrowing</strong>' . csrf_field() . '<input type="hidden" name="action" value="walkin"><div class="grid">';
    echo '<label>Student<select name="user_id" required><option value="">Choose…</option>';
    foreach (all("SELECT id, full_name, student_no FROM users WHERE role = 'student' AND is_active = 1 ORDER BY full_name") as $s)
        echo '<option value="' . $s['id'] . '">' . e($s['full_name'] . ' (' . $s['student_no'] . ')') . '</option>';
    echo '</select></label><label>Book<select name="book_id" required><option value="">Choose…</option>';
    foreach (all('SELECT b.id, b.title FROM books b WHERE b.is_archived = 0 ORDER BY b.title') as $b)
        echo '<option value="' . $b['id'] . '">' . e($b['title']) . '</option>';
    echo '</select></label></div><div class="form-actions"><button class="btn">Release book</button></div></form>';
}

$status = get('status');
$options = ['pending', 'approved', 'borrowed', 'overdue', 'returned', 'rejected', 'cancelled'];
echo '<form class="toolbar"><select name="status"><option value="">All statuses</option>';
foreach ($options as $o) echo '<option value="' . $o . '"' . ($o === $status ? ' selected' : '') . '>' . ucfirst($o) . '</option>';
echo '</select><button class="btn">Filter</button></form>';

$where = [];
$params = [];
if (!is_admin()) { $where[] = 'l.user_id = ?'; $params[] = $user['id']; }
if ($status === 'overdue') $where[] = "l.status = 'borrowed' AND l.due_date < CURDATE()";
elseif (in_array($status, $options, true)) { $where[] = 'l.status = ?'; $params[] = $status; }

$rows = [];
$sql = 'SELECT l.*, b.title, u.full_name FROM borrowings l JOIN books b ON b.id = l.book_id JOIN users u ON u.id = l.user_id'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY l.id DESC';
foreach (all($sql, $params) as $l) {
    $id = (int)$l['id'];
    $days = $l['status'] === 'borrowed' ? overdue_days($l['due_date']) : 0;
    $actions = '';
    if (is_admin()) {
        if ($l['status'] === 'pending') $actions = action_button('approve', $id, 'Approve', 'ok') . action_button('reject', $id, 'Reject', 'danger', 'Reject this request?');
        if ($l['status'] === 'approved') $actions = action_button('issue', $id, 'Release book') . action_button('cancel', $id, 'Cancel', 'ghost', 'Cancel this pickup?');
        if ($l['status'] === 'borrowed') $actions = action_button('return', $id, 'Mark returned', 'ok', 'Confirm that the book was returned?');
    } elseif (in_array($l['status'], ['pending', 'approved'], true)) {
        $actions = action_button('cancel', $id, 'Cancel', 'ghost', 'Cancel this request?');
    }
    $rows[] = [
        e($l['title']), e($l['full_name']), fdate($l['requested_at']), fdate($l['borrowed_at']), fdate($l['due_date']), fdate($l['returned_at']),
        $days ? badge('overdue') . '<div class="muted">' . $days . ' day(s), ' . money($days * (float)setting('fine_per_day')) . '</div>' : badge($l['status']),
        $actions,
    ];
}
table(['Book', 'Borrower', 'Requested', 'Borrowed', 'Due', 'Returned', 'Status', 'Actions'], $rows);
page_foot();

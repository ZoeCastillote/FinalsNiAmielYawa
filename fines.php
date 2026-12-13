<?php
require 'includes/init.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    $action = post('action');
    if ($action === 'add') {
        $amount = filter_var(post('amount'), FILTER_VALIDATE_FLOAT);
        $student = one("SELECT id, full_name FROM users WHERE id = ? AND role = 'student'", [(int)post('user_id')]);
        if (!$student || post('reason') === '' || $amount === false || $amount <= 0 || $amount > 100000) flash('Choose a student and enter a valid amount and reason.', 'error');
        else {
            q('INSERT INTO fines (user_id, amount, reason) VALUES (?,?,?)', [$student['id'], $amount, mb_substr(post('reason'), 0, 200)]);
            log_activity("Added fine for {$student['full_name']}: " . money($amount));
            flash('Fine added.');
        }
    } elseif ($action === 'pay' || $action === 'waive') {
        $done = q("UPDATE fines SET status = ?, settled_at = NOW() WHERE id = ? AND status = 'unpaid'", [$action === 'pay' ? 'paid' : 'waived', (int)post('id')])->rowCount();
        if ($done) { log_activity('Fine #' . (int)post('id') . ($action === 'pay' ? ' paid' : ' waived')); flash('Fine updated.'); }
    }
    redirect('fines.php');
}

page_head(is_admin() ? 'Fine Management' : 'My Fines');
echo '<p class="muted">Overdue rate: ' . money(setting('fine_per_day')) . ' per day. Fines are created automatically when a late book is returned' . (is_admin() ? '.' : '. Pay at the library desk.') . '</p>';
if (is_admin()) {
    echo '<form method="post" class="card"><strong>Add a manual fine (lost or damaged book)</strong>' . csrf_field() . '<input type="hidden" name="action" value="add"><div class="grid">';
    echo '<label>Student<select name="user_id" required><option value="">Choose…</option>';
    foreach (all("SELECT id, full_name FROM users WHERE role = 'student' ORDER BY full_name") as $s) echo '<option value="' . $s['id'] . '">' . e($s['full_name']) . '</option>';
    echo '</select></label><label>Amount (₱)<input type="number" name="amount" step="0.01" min="0.01" required></label><label>Reason<input name="reason" maxlength="200" required></label></div><div class="form-actions"><button class="btn">Add fine</button></div></form>';
}
$sql = 'SELECT f.*, u.full_name FROM fines f JOIN users u ON u.id = f.user_id';
$list = is_admin() ? all("$sql ORDER BY f.id DESC") : all("$sql WHERE f.user_id = ? ORDER BY f.id DESC", [$user['id']]);
$rows = [];
foreach ($list as $f) {
    $btn = is_admin() && $f['status'] === 'unpaid'
        ? action_button('pay', $f['id'], 'Mark paid', 'ok', 'Record this payment?') . action_button('waive', $f['id'], 'Waive', 'ghost', 'Waive this fine?') : '';
    $rows[] = [e($f['full_name']), e($f['reason']), money($f['amount']), badge($f['status']), fdate($f['created_at']), fdate($f['settled_at']), $btn];
}
table(['Student', 'Reason', 'Amount', 'Status', 'Issued', 'Settled', 'Actions'], $rows);
page_foot();

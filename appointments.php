<?php
require 'includes/init.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    if ($action === 'create' && !is_admin()) {
        $when = DateTime::createFromFormat('!Y-m-d\TH:i', post('scheduled_at'));
        $purpose = mb_substr(post('purpose'), 0, 200);
        if (!$when || $purpose === '') flash('Enter a date, time and purpose.', 'error');
        elseif ($when <= new DateTime()) flash('Choose a future date and time.', 'error');
        elseif ($when->format('H:i') < setting('open_time') || $when->format('H:i') > setting('close_time'))
            flash('Choose a time within library hours.', 'error');
        elseif (val("SELECT COUNT(*) FROM appointments WHERE user_id = ? AND scheduled_at = ? AND status IN ('pending','approved')", [$user['id'], $when->format('Y-m-d H:i:s')]))
            flash('You already have an appointment at that time.', 'error');
        else {
            q('INSERT INTO appointments (user_id, scheduled_at, purpose) VALUES (?,?,?)', [$user['id'], $when->format('Y-m-d H:i:s'), $purpose]);
            log_activity('Booked a library appointment');
            flash('Appointment requested.');
        }
    } else {
        $a = one('SELECT * FROM appointments WHERE id = ?', [(int)post('id')]);
        $next = ['approve' => [['pending'], 'approved'], 'reject' => [['pending'], 'rejected'], 'complete' => [['approved'], 'completed'], 'cancel' => [['pending', 'approved'], 'cancelled']];
        $allowed = $a && isset($next[$action]) && in_array($a['status'], $next[$action][0], true)
            && (is_admin() || ($action === 'cancel' && $a['user_id'] == $user['id']));
        if ($allowed) {
            q('UPDATE appointments SET status = ? WHERE id = ?', [$next[$action][1], $a['id']]);
            log_activity("Appointment #{$a['id']} {$next[$action][1]}");
            flash('Appointment updated.');
        } else flash('That action is not allowed.', 'error');
    }
    redirect('appointments.php');
}

page_head('Library Appointments');
if (!is_admin()) {
    echo '<form method="post" class="card"><strong>Book an appointment</strong>' . csrf_field() . '<input type="hidden" name="action" value="create"><div class="grid">'
        . '<label>Date and time<input type="datetime-local" name="scheduled_at" min="' . date('Y-m-d\TH:i') . '" required></label>'
        . '<label>Purpose<input name="purpose" maxlength="200" placeholder="e.g. Research help, book pickup" required></label></div>'
        . '<p class="muted">Library hours: ' . e(setting('open_time')) . ' to ' . e(setting('close_time')) . '</p><button class="btn">Request appointment</button></form>';
}
$sql = 'SELECT a.*, u.full_name FROM appointments a JOIN users u ON u.id = a.user_id';
$list = is_admin() ? all("$sql ORDER BY a.scheduled_at DESC") : all("$sql WHERE a.user_id = ? ORDER BY a.scheduled_at DESC", [$user['id']]);
$rows = [];
foreach ($list as $a) {
    $btn = '';
    if (is_admin() && $a['status'] === 'pending') $btn = action_button('approve', $a['id'], 'Approve', 'ok') . action_button('reject', $a['id'], 'Reject', 'danger');
    if (is_admin() && $a['status'] === 'approved') $btn = action_button('complete', $a['id'], 'Complete', 'ok') . action_button('cancel', $a['id'], 'Cancel', 'ghost', 'Cancel this appointment?');
    if (!is_admin() && in_array($a['status'], ['pending', 'approved'], true)) $btn = action_button('cancel', $a['id'], 'Cancel', 'ghost', 'Cancel this appointment?');
    $rows[] = [fdate($a['scheduled_at'], true), e($a['full_name']), e($a['purpose']), badge($a['status']), $btn];
}
table(['Schedule', 'Student', 'Purpose', 'Status', 'Actions'], $rows);
page_foot();

<?php
require 'includes/init.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $r = one('SELECT * FROM reservations WHERE id = ?', [(int)post('id')]);
    try {
        if (!$r || (!is_admin() && $r['user_id'] != $user['id'])) throw new RuntimeException('Reservation not found.');
        if (post('action') === 'claim' && $r['status'] === 'ready') {
            flash(request_book((int)$r['user_id'], (int)$r['book_id']));
        } elseif (post('action') === 'cancel' && in_array($r['status'], ['waiting', 'ready'], true)) {
            q("UPDATE reservations SET status = 'cancelled' WHERE id = ? AND status IN ('waiting','ready')", [$r['id']]);
            sync_queues();
            log_activity('Cancelled a reservation');
            flash('Reservation cancelled.');
        }
    } catch (RuntimeException $ex) {
        if ($ex instanceof PDOException) throw $ex;
        flash($ex->getMessage(), 'error');
    }
    redirect('reservations.php');
}

page_head(is_admin() ? 'Reservations' : 'My Reservations');
echo '<p class="muted">Students can reserve a book when all copies are taken. When one is returned, the first in line has ' . (int)setting('reservation_days') . ' day(s) to claim it.</p>';
$sql = 'SELECT r.*, b.title, u.full_name FROM reservations r JOIN books b ON b.id = r.book_id JOIN users u ON u.id = r.user_id';
$list = is_admin() ? all("$sql ORDER BY r.id DESC") : all("$sql WHERE r.user_id = ? ORDER BY r.id DESC", [$user['id']]);
$rows = [];
foreach ($list as $r) {
    $actions = '';
    if ($r['status'] === 'ready') $actions .= action_button('claim', $r['id'], is_admin() ? 'Prepare for pickup' : 'Claim', 'ok');
    if (in_array($r['status'], ['waiting', 'ready'], true)) $actions .= action_button('cancel', $r['id'], 'Cancel', 'ghost', 'Cancel this reservation?');
    $rows[] = [e($r['title']), e($r['full_name']), fdate($r['reserved_at'], true), badge($r['status']), $r['status'] === 'ready' ? fdate($r['expires_at']) : '—', $actions];
}
table(['Book', 'Student', 'Reserved on', 'Status', 'Claim by', 'Actions'], $rows);
page_foot();

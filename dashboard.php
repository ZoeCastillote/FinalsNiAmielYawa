<?php
require 'includes/init.php';
require_login();
page_head('Dashboard');

function stat_card(string $label, $value, string $link): void {
    echo '<a class="stat" href="' . $link . '"><b>' . e($value) . '</b><span>' . e($label) . '</span></a>';
}
$uid = $user['id'];
echo '<div class="stats">';
if (is_admin()) {
    stat_card('Book titles', val('SELECT COUNT(*) FROM books WHERE is_archived = 0'), 'books.php');
    stat_card('Total copies', val('SELECT COALESCE(SUM(total_copies),0) FROM books WHERE is_archived = 0'), 'books.php');
    stat_card('Students', val("SELECT COUNT(*) FROM users WHERE role = 'student' AND is_active = 1"), 'users.php');
    stat_card('Books borrowed', val("SELECT COUNT(*) FROM borrowings WHERE status = 'borrowed'"), 'borrowings.php?status=borrowed');
    stat_card('Overdue', val("SELECT COUNT(*) FROM borrowings WHERE status = 'borrowed' AND due_date < CURDATE()"), 'borrowings.php?status=overdue');
    stat_card('Pending requests', val("SELECT COUNT(*) FROM borrowings WHERE status = 'pending'"), 'borrowings.php?status=pending');
    stat_card('Active reservations', val("SELECT COUNT(*) FROM reservations WHERE status IN ('waiting','ready')"), 'reservations.php');
    stat_card('Pending appointments', val("SELECT COUNT(*) FROM appointments WHERE status = 'pending'"), 'appointments.php');
    stat_card('Unpaid fines', money(val("SELECT COALESCE(SUM(amount),0) FROM fines WHERE status = 'unpaid'")), 'fines.php');
} else {
    stat_card('Books borrowed', val("SELECT COUNT(*) FROM borrowings WHERE user_id = ? AND status = 'borrowed'", [$uid]), 'borrowings.php');
    stat_card('Pending / for pickup', val("SELECT COUNT(*) FROM borrowings WHERE user_id = ? AND status IN ('pending','approved')", [$uid]), 'borrowings.php');
    stat_card('Reservations', val("SELECT COUNT(*) FROM reservations WHERE user_id = ? AND status IN ('waiting','ready')", [$uid]), 'reservations.php');
    stat_card('Upcoming appointments', val("SELECT COUNT(*) FROM appointments WHERE user_id = ? AND status IN ('pending','approved') AND scheduled_at >= NOW()", [$uid]), 'appointments.php');
    stat_card('Unpaid fines', money(val("SELECT COALESCE(SUM(amount),0) FROM fines WHERE user_id = ? AND status = 'unpaid'", [$uid])), 'fines.php');
}
echo '</div>';

if (is_admin()) {
    echo '<h2>Most borrowed books</h2>';
    $rows = [];
    foreach (all("SELECT b.title, COUNT(*) n FROM borrowings l JOIN books b ON b.id = l.book_id WHERE l.borrowed_at IS NOT NULL GROUP BY b.id, b.title ORDER BY n DESC LIMIT 5") as $r)
        $rows[] = [e($r['title']), (int)$r['n']];
    table(['Title', 'Times borrowed'], $rows, 'No books have been borrowed yet.');
} else {
    echo '<h2>Announcements</h2>';
    foreach (all('SELECT * FROM announcements WHERE is_published = 1 ORDER BY id DESC LIMIT 3') as $n)
        echo '<div class="card"><strong>' . e($n['title']) . '</strong><p>' . nl2br(e($n['body'])) . '</p></div>';
}

echo '<h2>Recent activity</h2>';
$rows = [];
$acts = is_admin()
    ? all('SELECT a.*, u.full_name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 12')
    : all('SELECT a.*, u.full_name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.user_id = ? ORDER BY a.id DESC LIMIT 8', [$uid]);
foreach ($acts as $a) $rows[] = [fdate($a['created_at'], true), e($a['full_name']), e($a['action'])];
table(['When', 'User', 'Activity'], $rows, 'No activity yet.');
page_foot();

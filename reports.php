<?php
require 'includes/init.php';
require_admin();

// type => [label, column headers, SQL, date column used by the From/To filter (or null)]
$reports = [
    'books' => ['Book inventory', ['ISBN', 'Title', 'Author', 'Category', 'Copies', 'Available', 'State'],
        'SELECT b.isbn, b.title, b.author, b.category, b.total_copies, GREATEST(' . AVAILABLE_SQL . ", 0), IF(b.is_archived,'Archived','Active') FROM books b {where} ORDER BY b.title", null],
    'users' => ['Users', ['Name', 'Email', 'Role', 'Student no.', 'Course', 'Status', 'Registered'],
        "SELECT full_name, email, role, student_no, course, IF(is_active,'Active','Inactive'), created_at FROM users {where} ORDER BY full_name", 'created_at'],
    'transactions' => ['Borrowing transactions', ['Book', 'Student', 'Status', 'Requested', 'Borrowed', 'Due', 'Returned'],
        'SELECT b.title, u.full_name, l.status, l.requested_at, l.borrowed_at, l.due_date, l.returned_at FROM borrowings l JOIN books b ON b.id=l.book_id JOIN users u ON u.id=l.user_id {where} ORDER BY l.id', 'l.requested_at'],
    'overdue' => ['Overdue books', ['Book', 'Student', 'Contact', 'Due date', 'Days late'],
        "SELECT b.title, u.full_name, u.contact, l.due_date, DATEDIFF(CURDATE(), l.due_date) FROM borrowings l JOIN books b ON b.id=l.book_id JOIN users u ON u.id=l.user_id {where} ORDER BY l.due_date", 'l.due_date'],
    'reservations' => ['Reservations', ['Book', 'Student', 'Status', 'Reserved on'],
        'SELECT b.title, u.full_name, r.status, r.reserved_at FROM reservations r JOIN books b ON b.id=r.book_id JOIN users u ON u.id=r.user_id {where} ORDER BY r.id', 'r.reserved_at'],
    'appointments' => ['Appointments', ['Schedule', 'Student', 'Purpose', 'Status'],
        'SELECT a.scheduled_at, u.full_name, a.purpose, a.status FROM appointments a JOIN users u ON u.id=a.user_id {where} ORDER BY a.scheduled_at', 'a.scheduled_at'],
    'fines' => ['Fines', ['Student', 'Reason', 'Amount', 'Status', 'Issued', 'Settled'],
        'SELECT u.full_name, f.reason, f.amount, f.status, f.created_at, f.settled_at FROM fines f JOIN users u ON u.id=f.user_id {where} ORDER BY f.id', 'f.created_at'],
];
$type = isset($reports[get('type')]) ? get('type') : 'transactions';
[$label, $headers, $sql, $dateCol] = $reports[$type];
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', get('from')) ? get('from') : '';
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', get('to')) ? get('to') : '';

$where = $type === 'overdue' ? ["l.status = 'borrowed'", 'l.due_date < CURDATE()'] : [];
$params = [];
if ($dateCol && $from) { $where[] = "DATE($dateCol) >= ?"; $params[] = $from; }
if ($dateCol && $to) { $where[] = "DATE($dateCol) <= ?"; $params[] = $to; }
$data = q(str_replace('{where}', $where ? 'WHERE ' . implode(' AND ', $where) : '', $sql), $params)->fetchAll(PDO::FETCH_NUM);

if (get('export') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"$type-report-" . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // lets Excel read UTF-8
    fputcsv($out, $headers, ',', '"', '');
    // Prefix formula-like cells so spreadsheets don't execute them.
    foreach ($data as $row) fputcsv($out, array_map(fn($c) => preg_match('/^[=+\-@\t\r]/', (string)$c) ? "'$c" : $c, $row), ',', '"', '');
    exit;
}

page_head('Reports');
echo '<form class="toolbar"><label>Report<select name="type">';
foreach ($reports as $key => $r) echo '<option value="' . $key . '"' . ($key === $type ? ' selected' : '') . '>' . e($r[0]) . '</option>';
echo '</select></label><label>From<input type="date" name="from" value="' . e($from) . '"></label><label>To<input type="date" name="to" value="' . e($to) . '"></label>'
    . '<button class="btn">Generate</button><a class="btn ghost" href="?' . e(http_build_query(['type' => $type, 'from' => $from, 'to' => $to, 'export' => 'csv'])) . '">Export CSV</a>'
    . '<button type="button" class="btn ghost" onclick="window.print()">Print / PDF</button></form>';
echo '<h2>' . e($label) . ' Report</h2><p class="muted">' . e(setting('library_name')) . ' · Generated ' . date('M j, Y g:i A') . ' · ' . count($data) . ' record(s)'
    . (!$dateCol ? ' · Date filter does not apply to this report' : ($from || $to ? ' · ' . e(($from ?: 'start') . ' to ' . ($to ?: 'today')) : '')) . '</p>';
table($headers, array_map(fn($row) => array_map(fn($c) => e($c ?? '—'), $row), $data));
page_foot();

<?php
require 'includes/init.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)post('id');
    $action = post('action');
    try {
        if (is_admin() && ($action === 'archive' || $action === 'restore')) {
            with_book_lock($id, function ($book) use ($action) {
                if ($action === 'archive') {
                    if (val("SELECT COUNT(*) FROM borrowings WHERE book_id = ? AND status IN ('approved','borrowed')", [$book['id']]))
                        throw new RuntimeException('Copies of this book are still out or waiting for pickup.');
                    q("UPDATE borrowings SET status = 'rejected' WHERE book_id = ? AND status = 'pending'", [$book['id']]);
                    q("UPDATE reservations SET status = 'cancelled' WHERE book_id = ? AND status IN ('waiting','ready')", [$book['id']]);
                }
                q('UPDATE books SET is_archived = ? WHERE id = ?', [$action === 'archive' ? 1 : 0, $book['id']]);
                log_activity(ucfirst($action) . "d book: {$book['title']}");
            });
            flash($action === 'archive' ? 'Book archived.' : 'Book restored.');
        } elseif (!is_admin() && $action === 'borrow') {
            flash(request_book((int)$user['id'], $id));
        } elseif (!is_admin() && $action === 'reserve') {
            flash(reserve_book((int)$user['id'], $id));
            sync_queues();
        }
    } catch (RuntimeException $ex) {
        if ($ex instanceof PDOException) throw $ex;
        flash($ex->getMessage(), 'error');
    }
    redirect('books.php' . ($action === 'restore' ? '?view=archived' : ''));
}

$search = get('q');
$cat = get('category');
$archived = is_admin() && get('view') === 'archived';
page_head($archived ? 'Archived Books' : (is_admin() ? 'Book Management' : 'Book Catalog'));

$where = 'b.is_archived = ?';
$params = [$archived ? 1 : 0];
if ($search !== '') {
    $like = '%' . addcslashes($search, '%_\\') . '%';
    $where .= " AND (b.title LIKE ? OR b.author LIKE ? OR COALESCE(b.isbn,'') LIKE ?)";
    array_push($params, $like, $like, $like);
}
if ($cat !== '') { $where .= ' AND b.category = ?'; $params[] = $cat; }

echo '<form class="toolbar"><input name="q" placeholder="Search title, author or ISBN" value="' . e($search) . '"><select name="category"><option value="">All categories</option>';
foreach (q('SELECT DISTINCT category FROM books ORDER BY category')->fetchAll(PDO::FETCH_COLUMN) as $c)
    echo '<option' . ($c === $cat ? ' selected' : '') . '>' . e($c) . '</option>';
echo '</select>' . ($archived ? '<input type="hidden" name="view" value="archived">' : '') . '<button class="btn">Search</button>';
if (is_admin()) {
    echo '<a class="btn ok" href="book_form.php">+ Add book</a>';
    echo '<a class="btn ghost" href="books.php' . ($archived ? '">View active books' : '?view=archived">View archive') . '</a>';
}
echo '</form>';

$rows = [];
foreach (all('SELECT b.*, ' . AVAILABLE_SQL . " AS free FROM books b WHERE $where ORDER BY b.title", $params) as $b) {
    $id = (int)$b['id'];
    $free = max(0, (int)$b['free']);
    if (is_admin()) {
        $actions = '<a class="btn small ghost" href="book_form.php?id=' . $id . '">Edit</a> '
            . ($archived ? action_button('restore', $id, 'Restore', 'ok')
                         : action_button('archive', $id, 'Archive', 'danger', 'Archive this book? Pending requests and reservations will be closed.'));
    } else {
        $hold = val("SELECT status FROM reservations WHERE user_id = ? AND book_id = ? AND status IN ('waiting','ready')", [$user['id'], $id]);
        $loan = val("SELECT status FROM borrowings WHERE user_id = ? AND book_id = ? AND status IN ('pending','approved','borrowed')", [$user['id'], $id]);
        if ($loan) $actions = badge($loan);
        elseif ($hold === 'ready') $actions = action_button('borrow', $id, 'Claim reserved copy', 'ok');
        elseif ($hold) $actions = badge('waiting');
        elseif ($free > 0) $actions = action_button('borrow', $id, 'Request to borrow');
        else $actions = action_button('reserve', $id, 'Reserve', 'ghost');
    }
    $rows[] = [
        '<strong>' . e($b['title']) . '</strong><div class="muted">' . e($b['description']) . '</div>',
        e($b['author']), e($b['category']), e($b['isbn'] ?? '—'), e($b['shelf']),
        $archived ? badge('archived') : badge($free > 0 ? 'available' : 'unavailable') . '<div class="muted">' . $free . ' of ' . (int)$b['total_copies'] . '</div>',
        $actions,
    ];
}
table(['Title', 'Author', 'Category', 'ISBN', 'Shelf', 'Availability', 'Actions'], $rows);
page_foot();

<?php
require 'includes/init.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$book = $id ? one('SELECT * FROM books WHERE id = ?', [$id]) : [];
if ($id && !$book) { flash('Book not found.', 'error'); redirect('books.php'); }
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['isbn', 'title', 'author', 'category', 'publisher', 'year_published', 'shelf', 'total_copies', 'description'] as $k) $book[$k] = post($k);
    $copies = filter_var($book['total_copies'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]);
    $year = $book['year_published'] === '' ? null : filter_var($book['year_published'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1000, 'max_range' => (int)date('Y') + 1]]);
    $inUse = $id ? (int)val("SELECT COUNT(*) FROM borrowings WHERE book_id = ? AND status IN ('approved','borrowed')", [$id])
        + (int)val("SELECT COUNT(*) FROM reservations WHERE book_id = ? AND status = 'ready'", [$id]) : 0;

    if ($book['title'] === '' || $book['author'] === '') $error = 'Title and author are required.';
    elseif ($copies === false) $error = 'Copies must be a whole number, 0 or more.';
    elseif ($year === false) $error = 'Enter a valid year or leave it blank.';
    elseif ($copies < $inUse) $error = "$inUse copies are currently out or on hold, so the total cannot be lower.";
    else {
        $vals = [$book['isbn'] === '' ? null : $book['isbn'], $book['title'], $book['author'], $book['category'] ?: 'General',
            $book['publisher'], $year, $book['shelf'], $copies, $book['description']];
        try {
            if ($id) q('UPDATE books SET isbn=?, title=?, author=?, category=?, publisher=?, year_published=?, shelf=?, total_copies=?, description=? WHERE id=?', [...$vals, $id]);
            else q('INSERT INTO books (isbn,title,author,category,publisher,year_published,shelf,total_copies,description) VALUES (?,?,?,?,?,?,?,?,?)', $vals);
            sync_queues();
            log_activity(($id ? 'Updated' : 'Added') . " book: {$book['title']}");
            flash('Book saved.');
            redirect('books.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') throw $ex;
            $error = 'Another book already uses that ISBN.';
        }
    }
}

page_head($id ? 'Edit Book' : 'Add Book');
if ($error) echo '<div class="flash error">' . e($error) . '</div>';
$v = fn($k, $d = '') => e($book[$k] ?? $d);
?>
<form method="post" class="card">
  <?= csrf_field() ?>
  <div class="grid">
    <label>Title<input name="title" value="<?= $v('title') ?>" maxlength="200" required></label>
    <label>Author<input name="author" value="<?= $v('author') ?>" maxlength="150" required></label>
    <label>ISBN<input name="isbn" value="<?= $v('isbn') ?>" maxlength="20"></label>
    <label>Category<input name="category" value="<?= $v('category') ?>" maxlength="80"></label>
    <label>Publisher<input name="publisher" value="<?= $v('publisher') ?>" maxlength="150"></label>
    <label>Year published<input type="number" name="year_published" value="<?= $v('year_published') ?>"></label>
    <label>Shelf location<input name="shelf" value="<?= $v('shelf') ?>" maxlength="30"></label>
    <label>Total copies<input type="number" name="total_copies" min="0" value="<?= $v('total_copies', 1) ?>" required></label>
  </div>
  <p><label>Description<textarea name="description" rows="4"><?= $v('description') ?></textarea></label></p>
  <div class="form-actions"><button class="btn">Save book</button><a href="books.php">Cancel</a></div>
</form>
<?php page_foot();

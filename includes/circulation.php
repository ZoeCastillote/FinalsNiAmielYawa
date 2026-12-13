<?php
// Borrowing and reservation rules. Availability is always computed, never stored:
// total copies - (approved + borrowed loans) - reservations that are ready for pickup.

const AVAILABLE_SQL = "(b.total_copies
  - (SELECT COUNT(*) FROM borrowings x WHERE x.book_id = b.id AND x.status IN ('approved','borrowed'))
  - (SELECT COUNT(*) FROM reservations r WHERE r.book_id = b.id AND r.status = 'ready'))";

function available(int $bookId): int {
    return (int)val('SELECT ' . AVAILABLE_SQL . ' FROM books b WHERE b.id = ?', [$bookId]);
}

/** Run $fn in a transaction while holding a lock on the book row, so two people can't take the last copy. */
function with_book_lock(int $bookId, callable $fn) {
    global $pdo;
    $pdo->beginTransaction();
    try {
        $book = one('SELECT * FROM books WHERE id = ? FOR UPDATE', [$bookId]);
        if (!$book) throw new RuntimeException('Book not found.');
        $result = $fn($book);
        $pdo->commit();
        return $result;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/** Expire unclaimed holds, then give free copies to the longest-waiting students. */
function sync_queues(): void {
    $ids = q("SELECT DISTINCT book_id FROM reservations WHERE status = 'waiting' OR (status = 'ready' AND expires_at < CURDATE())")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $bookId) {
        with_book_lock((int)$bookId, function ($book) {
            q("UPDATE reservations SET status = 'expired' WHERE book_id = ? AND status = 'ready' AND expires_at < CURDATE()", [$book['id']]);
            if ($book['is_archived']) return;
            $free = available($book['id']);
            $days = max(1, (int)setting('reservation_days'));
            while ($free-- > 0) {
                $next = one("SELECT r.id FROM reservations r JOIN users u ON u.id = r.user_id
                    WHERE r.book_id = ? AND r.status = 'waiting' AND u.is_active = 1 ORDER BY r.id LIMIT 1", [$book['id']]);
                if (!$next) break;
                q("UPDATE reservations SET status = 'ready', expires_at = ? WHERE id = ?", [date('Y-m-d', strtotime("+$days days")), $next['id']]);
            }
        });
    }
}

/** Reason the student may not take another book, or null if allowed. */
function borrow_block_reason(int $userId, int $bookId): ?string {
    if (val("SELECT COUNT(*) FROM fines WHERE user_id = ? AND status = 'unpaid'", [$userId]))
        return 'There are unpaid fines. Please settle them first.';
    if (val("SELECT COUNT(*) FROM borrowings WHERE user_id = ? AND status = 'borrowed' AND due_date < CURDATE()", [$userId]))
        return 'There is an overdue book. Please return it first.';
    if (val("SELECT COUNT(*) FROM borrowings WHERE user_id = ? AND book_id = ? AND status IN ('pending','approved','borrowed')", [$userId, $bookId]))
        return 'This book is already requested or borrowed by this student.';
    $max = (int)setting('max_books');
    if (val("SELECT COUNT(*) FROM borrowings WHERE user_id = ? AND status IN ('pending','approved','borrowed')", [$userId]) >= $max)
        return "The limit of $max active books has been reached.";
    return null;
}

function request_book(int $userId, int $bookId): string {
    return with_book_lock($bookId, function ($book) use ($userId) {
        q('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId]);
        if ($book['is_archived']) throw new RuntimeException('This book is no longer available.');
        if ($why = borrow_block_reason($userId, $book['id'])) throw new RuntimeException($why);
        $hold = one("SELECT id FROM reservations WHERE user_id = ? AND book_id = ? AND status = 'ready'", [$userId, $book['id']]);
        if ($hold) {
            q("UPDATE reservations SET status = 'fulfilled' WHERE id = ?", [$hold['id']]);
            q("INSERT INTO borrowings (user_id, book_id, status) VALUES (?, ?, 'approved')", [$userId, $book['id']]);
            log_activity("Claimed reserved book: {$book['title']}");
            return 'Reservation claimed. Pick up the book at the library.';
        }
        if (available($book['id']) < 1) throw new RuntimeException('No copies available. You can reserve it instead.');
        q('INSERT INTO borrowings (user_id, book_id) VALUES (?, ?)', [$userId, $book['id']]);
        log_activity("Requested to borrow: {$book['title']}");
        return 'Borrow request sent. Wait for the librarian to approve it.';
    });
}

function reserve_book(int $userId, int $bookId): string {
    return with_book_lock($bookId, function ($book) use ($userId) {
        if ($book['is_archived']) throw new RuntimeException('This book is no longer available.');
        if (available($book['id']) > 0) throw new RuntimeException('Copies are available. Send a borrow request instead.');
        if (val("SELECT COUNT(*) FROM reservations WHERE user_id = ? AND book_id = ? AND status IN ('waiting','ready')", [$userId, $book['id']])
            || val("SELECT COUNT(*) FROM borrowings WHERE user_id = ? AND book_id = ? AND status IN ('pending','approved','borrowed')", [$userId, $book['id']]))
            throw new RuntimeException('You already have this book or a request for it.');
        q('INSERT INTO reservations (user_id, book_id) VALUES (?, ?)', [$userId, $book['id']]);
        log_activity("Reserved: {$book['title']}");
        return 'Book reserved. You are in the queue.';
    });
}

/** Move a loan to its next state. $action: approve, reject, issue, cancel, return. */
function change_loan(int $loanId, string $action): string {
    $bookId = val('SELECT book_id FROM borrowings WHERE id = ?', [$loanId]);
    if (!$bookId) throw new RuntimeException('Record not found.');
    $msg = with_book_lock((int)$bookId, function ($book) use ($loanId, $action) {
        $loan = one('SELECT l.*, u.full_name, u.is_active FROM borrowings l JOIN users u ON u.id = l.user_id WHERE l.id = ? FOR UPDATE', [$loanId]);
        $allowed = ['approve' => ['pending'], 'reject' => ['pending'], 'issue' => ['approved'], 'cancel' => ['pending', 'approved'], 'return' => ['borrowed']];
        if (!in_array($loan['status'], $allowed[$action] ?? [], true)) throw new RuntimeException('That action is no longer possible for this record.');

        switch ($action) {
            case 'approve':
                if (!$loan['is_active']) throw new RuntimeException('This student account is deactivated.');
                if ($book['is_archived'] || available($book['id']) < 1) throw new RuntimeException('No copies are available to approve.');
                q("UPDATE borrowings SET status = 'approved' WHERE id = ?", [$loanId]);
                $msg = 'Request approved. Ready for pickup.';
                break;
            case 'reject':
                q("UPDATE borrowings SET status = 'rejected' WHERE id = ?", [$loanId]);
                $msg = 'Request rejected.';
                break;
            case 'cancel':
                q("UPDATE borrowings SET status = 'cancelled' WHERE id = ?", [$loanId]);
                $msg = 'Request cancelled.';
                break;
            case 'issue':
                if (!$loan['is_active']) throw new RuntimeException('This student account is deactivated.');
                $due = date('Y-m-d', strtotime('+' . max(1, (int)setting('loan_days')) . ' days'));
                q("UPDATE borrowings SET status = 'borrowed', borrowed_at = NOW(), due_date = ? WHERE id = ?", [$due, $loanId]);
                $msg = 'Book released. Due on ' . fdate($due) . '.';
                break;
            case 'return':
                q("UPDATE borrowings SET status = 'returned', returned_at = NOW() WHERE id = ?", [$loanId]);
                $days = overdue_days($loan['due_date']);
                $fine = $days * (float)setting('fine_per_day');
                $msg = 'Book returned.';
                if ($fine > 0) {
                    q('INSERT INTO fines (user_id, borrowing_id, amount, reason) VALUES (?, ?, ?, ?)',
                        [$loan['user_id'], $loanId, $fine, "Overdue $days day(s): {$book['title']}"]);
                    $msg .= ' Overdue fine: ' . money($fine) . '.';
                }
                break;
        }
        log_activity(ucfirst($action) . ": {$book['title']} ({$loan['full_name']})");
        return $msg;
    });
    sync_queues();
    return $msg;
}

function overdue_days(?string $due): int {
    if (!$due) return 0;
    $diff = (new DateTime($due))->diff(new DateTime('today'));
    return $diff->invert ? 0 : $diff->days;
}

# Web-Based Library Management System (PHP + MySQL)

## Setup with XAMPP
1. Extract the zip and copy the `library` folder into `C:\xampp\htdocs\`.
2. Open the XAMPP Control Panel and start **Apache** and **MySQL**.
3. Go to http://localhost/phpmyadmin, open the **Import** tab, choose `library/database.sql`, then click Import.
4. Open http://localhost/library/

If your MySQL root account has a password, put it in `config.php`. Requires PHP 8.1 or newer.

## Demo accounts (change these passwords after first login)
| Role | Email | Password |
|---|---|---|
| Admin / Librarian | admin@library.test | Admin@123 |
| Student | student@library.test | Student@123 |

## Features
| # | Requirement | Where |
|---|---|---|
| 1 | Login and registration | register.php, login.php |
| 2 | Dashboard | dashboard.php (different view per role) |
| 3 | User management | users.php (add, edit, search, activate/deactivate) |
| 4 | Book management | books.php, book_form.php (add, view, update, archive, restore, search) |
| 5 | Borrowing and returning | borrowings.php |
| 6 | Reservation, appointment, fines | reservations.php, appointments.php, fines.php |
| 7 | Reports | reports.php (date filter, CSV export, print) |
| 8 | Settings / CMS | settings.php, profile.php, index.php |

## How borrowing works
1. Student requests a book (Pending).
2. Librarian approves it (Approved, ready for pickup) or rejects it.
3. Librarian releases the book (Borrowed, due date is set).
4. Librarian marks it returned. A late return creates a fine automatically.

If all copies are taken, students can reserve the book. When a copy is freed, the first in line gets a
limited time to claim it. Students with unpaid fines or overdue books cannot borrow.

## Database tables
users, books, borrowings, reservations, fines, appointments, announcements, settings, activity_log

## Security
Hashed passwords, prepared statements, output escaping, CSRF tokens, role checks on admin pages.

## Code layout
`includes/init.php` (connection, session, CSRF), `includes/circulation.php` (borrowing and reservation rules),
`includes/layout.php` (page layout), `assets/style.css`.

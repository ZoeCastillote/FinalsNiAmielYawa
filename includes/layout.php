<?php
function page_head(string $title): void {
    global $user;
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    $current = basename($_SERVER['SCRIPT_NAME']);
    $nav = is_admin()
        ? ['dashboard' => 'Dashboard', 'users' => 'Users', 'books' => 'Books', 'borrowings' => 'Borrowing & Returns', 'reservations' => 'Reservations', 'appointments' => 'Appointments', 'fines' => 'Fines', 'reports' => 'Reports', 'settings' => 'Settings / CMS', 'profile' => 'My Profile']
        : ['dashboard' => 'Dashboard', 'books' => 'Book Catalog', 'borrowings' => 'My Borrowings', 'reservations' => 'My Reservations', 'appointments' => 'Appointments', 'fines' => 'My Fines', 'profile' => 'My Profile'];
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . e($title) . ' · ' . e(setting('library_name')) . '</title><link rel="stylesheet" href="assets/style.css"></head>';
    if ($user) {
        echo '<body class="app"><aside><a class="brand" href="index.php">' . e(setting('library_name')) . '</a><nav>';
        foreach ($nav as $file => $label)
            echo '<a href="' . $file . '.php"' . ($current === "$file.php" ? ' class="active"' : '') . '>' . $label . '</a>';
        echo '</nav><div class="who">' . e($user['full_name']) . '<small>' . (is_admin() ? 'Admin / Librarian' : 'Student') . '</small>'
            . '<form method="post" action="logout.php">' . csrf_field() . '<button class="btn small ghost">Log out</button></form></div></aside><main><h1>' . e($title) . '</h1>';
    } else {
        echo '<body class="public"><header><a class="brand" href="index.php">' . e(setting('library_name')) . '</a>'
            . '<span><a href="login.php">Log in</a> <a class="btn" href="register.php">Register</a></span></header><main>';
    }
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) echo '<div class="flash ' . e($type) . '">' . e($msg) . '</div>';
    unset($_SESSION['flash']);
}

function page_foot(): void {
    echo '</main><script>document.addEventListener("submit",function(e){var m=e.target.dataset.confirm;if(m&&!confirm(m))e.preventDefault();});</script></body></html>';
}

/** Render a table. $rows is a list of arrays of ready-to-print (already escaped) cells. */
function table(array $headers, array $rows, string $empty = 'No records found.'): void {
    echo '<div class="table-wrap"><table><thead><tr>';
    foreach ($headers as $h) echo '<th>' . e($h) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $r) echo '<tr><td>' . implode('</td><td>', $r) . '</td></tr>';
    if (!$rows) echo '<tr><td class="empty" colspan="' . count($headers) . '">' . e($empty) . '</td></tr>';
    echo '</tbody></table></div>';
}

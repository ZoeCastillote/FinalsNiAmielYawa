<?php
require 'includes/init.php';
page_head('Home');
echo '<div class="card"><h1>' . e(setting('library_name')) . '</h1><p>' . e(setting('tagline')) . '</p><p>' . nl2br(e(setting('about'))) . '</p>';
echo $user ? '<a class="btn" href="dashboard.php">Go to dashboard</a>' : '<a class="btn" href="login.php">Log in to borrow</a>';
echo '</div><h2>Announcements</h2>';
$news = all('SELECT * FROM announcements WHERE is_published = 1 ORDER BY id DESC LIMIT 5');
foreach ($news as $n)
    echo '<div class="card"><strong>' . e($n['title']) . '</strong><div class="muted">' . fdate($n['created_at']) . '</div><p>' . nl2br(e($n['body'])) . '</p></div>';
if (!$news) echo '<p class="muted">No announcements yet.</p>';
echo '<h2>Visit us</h2><p>' . e(setting('address')) . '<br>' . e(setting('contact_email')) . '<br>Open ' . e(setting('open_time')) . ' to ' . e(setting('close_time')) . '</p>';
page_foot();

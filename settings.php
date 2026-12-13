<?php
require 'includes/init.php';
require_admin();

$fields = [
    'library_name' => ['Library name', 'text'], 'tagline' => ['Homepage tagline', 'text'], 'about' => ['About the library', 'textarea'],
    'address' => ['Address', 'text'], 'contact_email' => ['Contact email', 'email'],
    'loan_days' => ['Loan period (days)', 'number'], 'max_books' => ['Max books per student', 'number'],
    'fine_per_day' => ['Fine per overdue day (₱)', 'number'], 'reservation_days' => ['Days to claim a reservation', 'number'],
    'open_time' => ['Opening time', 'time'], 'close_time' => ['Closing time', 'time'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    if ($action === 'settings') {
        $error = '';
        foreach ($fields as $k => [$label, $type]) {
            if ($type === 'number' && (!is_numeric(post($k)) || post($k) < ($k === 'fine_per_day' ? 0 : 1))) $error = "$label is not valid.";
            if ($type === 'time' && !preg_match('/^\d{2}:\d{2}$/', post($k))) $error = "$label is not valid.";
        }
        if (post('library_name') === '') $error = 'Library name is required.';
        if (!$error && post('open_time') >= post('close_time')) $error = 'Closing time must be after opening time.';
        if ($error) flash($error, 'error');
        else {
            foreach ($fields as $k => $_) q('REPLACE INTO settings (name, value) VALUES (?, ?)', [$k, post($k)]);
            log_activity('Updated system settings');
            flash('Settings saved.');
        }
    } elseif ($action === 'announce') {
        if (post('title') === '' || post('body') === '') flash('Enter a title and message.', 'error');
        else {
            $vals = [mb_substr(post('title'), 0, 150), post('body'), isset($_POST['is_published']) ? 1 : 0];
            if ((int)post('id')) q('UPDATE announcements SET title=?, body=?, is_published=? WHERE id=?', [...$vals, (int)post('id')]);
            else q('INSERT INTO announcements (title, body, is_published) VALUES (?,?,?)', $vals);
            log_activity('Saved an announcement');
            flash('Announcement saved.');
        }
    } elseif ($action === 'delete') {
        q('DELETE FROM announcements WHERE id = ?', [(int)post('id')]);
        flash('Announcement deleted.');
    }
    redirect('settings.php');
}

page_head('Settings / CMS');
echo '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="action" value="settings"><strong>System settings and website content</strong><div class="grid">';
foreach ($fields as $k => [$label, $type]) {
    if ($type === 'textarea') continue;
    echo '<label>' . e($label) . '<input type="' . $type . '" name="' . $k . '" value="' . e(setting($k)) . '"' . ($k === 'fine_per_day' ? ' step="0.01" min="0"' : '') . '></label>';
}
echo '</div><p><label>About the library<textarea name="about" rows="3">' . e(setting('about')) . '</textarea></label></p><button class="btn">Save settings</button></form>';

$edit = one('SELECT * FROM announcements WHERE id = ?', [(int)($_GET['edit'] ?? 0)]);
echo '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="action" value="announce"><input type="hidden" name="id" value="' . (int)($edit['id'] ?? 0) . '">'
    . '<strong>' . ($edit ? 'Edit' : 'New') . ' announcement</strong><p><label>Title<input name="title" maxlength="150" value="' . e($edit['title'] ?? '') . '" required></label></p>'
    . '<p><label>Message<textarea name="body" rows="3" required>' . e($edit['body'] ?? '') . '</textarea></label></p>'
    . '<label><input type="checkbox" name="is_published"' . (!$edit || $edit['is_published'] ? ' checked' : '') . '> Show on the website</label>'
    . '<div class="form-actions"><button class="btn">Save announcement</button>' . ($edit ? '<a href="settings.php">Cancel</a>' : '') . '</div></form>';

$rows = [];
foreach (all('SELECT * FROM announcements ORDER BY id DESC') as $a)
    $rows[] = [e($a['title']), fdate($a['created_at']), $a['is_published'] ? 'Published' : 'Hidden',
        '<a class="btn small ghost" href="settings.php?edit=' . $a['id'] . '">Edit</a> ' . action_button('delete', $a['id'], 'Delete', 'danger', 'Delete this announcement?')];
table(['Title', 'Date', 'Visibility', 'Actions'], $rows);
page_foot();

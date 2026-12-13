<?php
function q(string $sql, array $params = []): PDOStatement {
    global $pdo;
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st;
}
function one(string $sql, array $p = []): ?array { return q($sql, $p)->fetch() ?: null; }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function val(string $sql, array $p = []) { return q($sql, $p)->fetchColumn(); }

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
/** Read a trimmed string from POST or GET, ignoring array input. */
function post(string $k): string { return is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : ''; }
function get(string $k): string { return is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : ''; }

function setting(string $name): string {
    static $cache = null;
    if ($cache === null) $cache = q('SELECT name, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    return $cache[$name] ?? '';
}

function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }

function redirect(string $to): never { header('Location: ' . $to); exit; }
function flash(string $msg, string $type = 'success'): void { $_SESSION['flash'][] = [$type, $msg]; }

function is_admin(): bool { global $user; return $user && $user['role'] === 'admin'; }
function require_login(): void { global $user; if (!$user) redirect('login.php'); }
function require_admin(): void {
    require_login();
    if (!is_admin()) { http_response_code(403); exit('Access denied.'); }
}

function log_activity(string $action, ?int $uid = null): void {
    global $user;
    q('INSERT INTO activity_log (user_id, action) VALUES (?, ?)', [$uid ?? ($user['id'] ?? null), mb_substr($action, 0, 255)]);
}

function money($n): string { return '₱' . number_format((float)$n, 2); }
function fdate(?string $d, bool $time = false): string {
    return $d ? date($time ? 'M j, Y g:i A' : 'M j, Y', strtotime($d)) : '—';
}
function badge(string $s): string { return '<span class="badge ' . e($s) . '">' . e(ucfirst($s)) . '</span>'; }

/** One-button form for a row action. */
function action_button(string $action, int $id, string $label, string $class = '', string $confirm = ''): string {
    return '<form method="post" class="inline"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="id" value="' . $id . '">'
        . '<button class="btn small ' . e($class) . '">' . e($label) . '</button></form>';
}

function password_error(string $p): ?string {
    if (strlen($p) < 8) return 'Password must be at least 8 characters.';
    if (strlen($p) > 72) return 'Password must be 72 characters or fewer.';
    return null;
}

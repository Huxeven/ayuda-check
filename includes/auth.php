<?php
/**
 * Sessions, authentication, role-based access control and CSRF protection.
 */
declare(strict_types=1);

const ROLES = ['resident', 'secretary', 'captain'];

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('AYUDASESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_path() === '' ? '/' : base_path() . '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();

    // Idle timeout
    $idle = (int)config('session_idle_minutes', 30) * 60;
    if (isset($_SESSION['user_id'], $_SESSION['last_activity']) && time() - (int)$_SESSION['last_activity'] > $idle) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['_flash'][] = ['type' => 'info', 'message' => 'You were signed out after a period of inactivity.'];
    }
    $_SESSION['last_activity'] = time();

    // Bind the session to the browser that created it
    $agent = substr(hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 16);
    if (isset($_SESSION['user_id']) && ($_SESSION['agent'] ?? '') !== $agent) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['agent'] = $agent;
}

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $id = $_SESSION['user_id'] ?? null;
    if (!$id) {
        return $user = null;
    }
    $row = q_one('SELECT * FROM users WHERE user_id = ? AND is_active = 1', [(int)$id]);
    if (!$row) {
        $_SESSION = [];
        return $user = null;
    }
    return $user = $row;
}

function user_id(): int
{
    return (int)(current_user()['user_id'] ?? 0);
}

function user_role(): ?string
{
    return current_user()['role'] ?? null;
}

function home_for_role(string $role): string
{
    return match ($role) {
        'secretary' => 'secretary/dashboard.php',
        'captain'   => 'captain/dashboard.php',
        default     => 'resident/dashboard.php',
    };
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        if (!is_post()) {
            $_SESSION['_intended'] = $_SERVER['REQUEST_URI'] ?? null;
        }
        flash('info', 'Please sign in to continue.');
        redirect('login.php');
    }
    return $u;
}

/**
 * Allow only the given roles. Anyone else gets a 403 page (and the attempt is logged).
 */
function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        log_activity('access_denied', 'page', null, ($_SERVER['REQUEST_URI'] ?? '') . ' as ' . $u['role']);
        forbidden();
    }
    return $u;
}

function forbidden(string $message = 'Your role does not have access to this page.'): void
{
    http_response_code(403);
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        json_error($message, 403);
    }
    $title = 'Access denied';
    require __DIR__ . '/error_page.php';
    exit;
}

function not_found(string $message = 'The record you are looking for does not exist.'): void
{
    http_response_code(404);
    if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        json_error($message, 404);
    }
    $title = 'Not found';
    require __DIR__ . '/error_page.php';
    exit;
}

/* ---------------------------------------------------------------- login */

function login_locked(string $username): bool
{
    $since = date('Y-m-d H:i:s', time() - (int)config('login_window_minutes', 15) * 60);
    $max = (int)config('login_max_attempts', 5);
    $byUser = (int)q_val(
        'SELECT COUNT(*) FROM login_attempts WHERE username = ? AND success = 0 AND attempted_at >= ?',
        [mb_strtolower($username), $since]
    );
    $byIp = (int)q_val(
        'SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND success = 0 AND attempted_at >= ?',
        [client_ip(), $since]
    );
    return $byUser >= $max || $byIp >= $max * 4;
}

function record_login_attempt(string $username, bool $success): void
{
    q(
        'INSERT INTO login_attempts (username, ip_address, success, attempted_at) VALUES (?, ?, ?, ?)',
        [mb_strtolower(str_limit($username, 50)), client_ip(), $success ? 1 : 0, now()]
    );
    if ($success) {
        q('DELETE FROM login_attempts WHERE username = ? AND success = 0', [mb_strtolower($username)]);
    }
}

/**
 * @return array{ok:bool, error?:string, user?:array}
 */
function attempt_login(string $username, string $password): array
{
    $username = trim($username);
    if ($username === '' || $password === '') {
        return ['ok' => false, 'error' => 'Enter your username and password.'];
    }
    if (login_locked($username)) {
        return ['ok' => false, 'error' => 'Too many failed sign-in attempts. Try again in ' . (int)config('login_window_minutes', 15) . ' minutes.'];
    }
    $user = q_one('SELECT * FROM users WHERE username = ?', [$username]);
    // Always run password_verify to keep timing similar for unknown users
    $hash = $user['password_hash'] ?? '$2y$10$LV0bMhoT2bHvJ8UwsHlkOOHx4T0r31RzEygcclumMVVD0V/XpLwyu';
    $valid = password_verify($password, $hash);
    if (!$user || !$valid) {
        record_login_attempt($username, false);
        return ['ok' => false, 'error' => 'The username or password is incorrect.'];
    }
    if ((int)$user['is_active'] !== 1) {
        return ['ok' => false, 'error' => 'This account is deactivated. Please contact the Barangay Secretary.'];
    }
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE users SET password_hash = ? WHERE user_id = ?', [password_hash($password, PASSWORD_DEFAULT), (int)$user['user_id']]);
    }
    record_login_attempt($username, true);
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['user_id'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['last_activity'] = time();
    unset($_SESSION['csrf']);
    q('UPDATE users SET last_login_at = ? WHERE user_id = ?', [now(), (int)$user['user_id']]);
    log_activity('login', 'user', (int)$user['user_id']);
    return ['ok' => true, 'user' => $user];
}

function logout_user(): void
{
    if (isset($_SESSION['user_id'])) {
        log_activity('logout', 'user', (int)$_SESSION['user_id']);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool)$p['secure'], (bool)$p['httponly']);
    }
    session_destroy();
}

function password_problem(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Use at least 8 characters for the password.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Use both letters and numbers in the password.';
    }
    return null;
}

/* ----------------------------------------------------------------- CSRF */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(419);
        if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/') || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            json_error('Your session expired. Reload the page and try again.', 419, ['csrf' => csrf_token()]);
        }
        flash('error', 'Your session expired or the form was already submitted. Please try again.');
        $back = (string)($_SERVER['HTTP_REFERER'] ?? '');
        $host = (string)($_SERVER['HTTP_HOST'] ?? '');
        if ($back === '' || $host === '' || parse_url($back, PHP_URL_HOST) . (parse_url($back, PHP_URL_PORT) ? ':' . parse_url($back, PHP_URL_PORT) : '') !== $host) {
            $back = url('index.php');
        }
        header('Location: ' . $back);
        exit;
    }
}

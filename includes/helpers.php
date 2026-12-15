<?php
/**
 * General helpers: escaping, URLs, formatting, flash messages, labels.
 */
declare(strict_types=1);

function config(?string $key = null, mixed $default = null): mixed
{
    $cfg = $GLOBALS['AYUDA_CONFIG'] ?? [];
    if ($key === null) {
        return $cfg;
    }
    $node = $cfg;
    foreach (explode('.', $key) as $part) {
        if (!is_array($node) || !array_key_exists($part, $node)) {
            return $default;
        }
        $node = $node[$part];
    }
    return $node;
}

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $configured = rtrim((string)config('base_url', ''), '/');
    if ($configured !== '') {
        return $base = $configured;
    }
    $appRoot = str_replace('\\', '/', (string)realpath(__DIR__ . '/..'));
    $script = str_replace('\\', '/', (string)realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $rel = ($appRoot !== '' && str_starts_with($script, $appRoot)) ? substr($script, strlen($appRoot)) : '';
    $base = ($rel !== '' && str_ends_with($scriptName, $rel))
        ? substr($scriptName, 0, strlen($scriptName) - strlen($rel))
        : '';
    return $base = rtrim($base, '/');
}

function url(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $file = __DIR__ . '/../assets/' . ltrim($path, '/');
    $v = is_file($file) ? (string)filemtime($file) : '1';
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

function redirect(string $path): void
{
    $target = preg_match('#^https?://#', $path) ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, mixed $default = ''): mixed
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function input_int(string $key, int $default = 0): int
{
    $v = $_POST[$key] ?? $_GET[$key] ?? null;
    return (is_numeric($v) && (int)$v == $v) ? (int)$v : $default;
}

function str_limit(string $s, int $max): string
{
    return mb_strlen($s) > $max ? mb_substr($s, 0, $max) : $s;
}

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/* ---------------------------------------------------------------- flash */

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

function remember_old(array $data): void
{
    $_SESSION['_old'] = $data;
}

function old(string $key, mixed $default = ''): mixed
{
    return $_SESSION['_old'][$key] ?? $default;
}

function clear_old(): void
{
    unset($_SESSION['_old']);
}

/* ----------------------------------------------------------- formatting */

function money(mixed $amount, bool $symbol = true): string
{
    return ($symbol ? '₱' : '') . number_format((float)$amount, 2);
}

function fmt_date(?string $date, string $format = 'M j, Y'): string
{
    if (!$date) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date($format, $ts) : '—';
}

function fmt_datetime(?string $dt): string
{
    return fmt_date($dt, 'M j, Y, g:i A');
}

function fmt_period(?string $start, ?string $end): string
{
    if (!$start || !$end) {
        return 'Not set';
    }
    $s = strtotime($start);
    $e = strtotime($end);
    if (date('Y', $s) === date('Y', $e)) {
        return date('M j', $s) . ' – ' . date('M j, Y', $e);
    }
    return date('M j, Y', $s) . ' – ' . date('M j, Y', $e);
}

function time_ago(?string $dt): string
{
    if (!$dt) {
        return '';
    }
    $diff = time() - strtotime($dt);
    if ($diff < 60) {
        return 'just now';
    }
    if ($diff < 3600) {
        $m = intdiv($diff, 60);
        return $m . ' min ago';
    }
    if ($diff < 86400) {
        $h = intdiv($diff, 3600);
        return $h . ($h === 1 ? ' hour ago' : ' hours ago');
    }
    if ($diff < 86400 * 7) {
        $d = intdiv($diff, 86400);
        return $d . ($d === 1 ? ' day ago' : ' days ago');
    }
    return fmt_date($dt);
}

function pct(mixed $value): string
{
    $v = (float)$value;
    return (floor($v) == $v ? number_format($v, 0) : number_format($v, 1)) . '%';
}

function age_on(?string $birthdate, ?string $onDate = null): ?int
{
    if (!$birthdate) {
        return null;
    }
    try {
        $b = new DateTimeImmutable($birthdate);
        $o = new DateTimeImmutable($onDate ?? today());
        return $b > $o ? null : $b->diff($o)->y;
    } catch (Throwable) {
        return null;
    }
}

function valid_date(string $value): bool
{
    $d = DateTimeImmutable::createFromFormat('Y-m-d', $value);
    return $d !== false && $d->format('Y-m-d') === $value;
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = $parts[0] ?? '';
    $last = count($parts) > 1 ? end($parts) : '';
    return mb_strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
}

function full_name_of(array $row): string
{
    $mid = trim((string)($row['middle_name'] ?? ''));
    $mi = $mid !== '' ? ' ' . mb_strtoupper(mb_substr($mid, 0, 1)) . '.' : '';
    return trim(($row['first_name'] ?? '') . $mi . ' ' . ($row['last_name'] ?? ''));
}

function format_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1) . ' MB';
    }
    return number_format(max(1, $bytes / 1024), 0) . ' KB';
}

/* ------------------------------------------------------- status labels */

function app_status_meta(string $status): array
{
    return [
        'draft'             => ['Draft', 'neutral'],
        'needs_correction'  => ['Needs correction', 'warning'],
        'in_queue'          => ['In FCFS queue', 'info'],
        'approved'          => ['Approved', 'success'],
        'waitlisted'        => ['Waitlisted', 'warning'],
        'not_endorsed'      => ['Not endorsed', 'danger'],
        'closed_incomplete' => ['Closed – incomplete', 'muted'],
    ][$status] ?? [ucfirst($status), 'neutral'];
}

function app_status_badge(string $status): string
{
    [$label, $tone] = app_status_meta($status);
    return '<span class="badge badge-' . $tone . '">' . e($label) . '</span>';
}

function program_status_meta(string $status): array
{
    return [
        'draft'            => ['Draft', 'neutral'],
        'pending_approval' => ['Pending approval', 'warning'],
        'returned'         => ['Returned for revision', 'danger'],
        'published'        => ['Published', 'success'],
    ][$status] ?? [ucfirst($status), 'neutral'];
}

function program_status_badge(string $status): string
{
    [$label, $tone] = program_status_meta($status);
    return '<span class="badge badge-' . $tone . '">' . e($label) . '</span>';
}

/** Application-period state of a program: open | upcoming | closed | unset */
function program_period_state(array $p): string
{
    if (empty($p['start_date']) || empty($p['end_date'])) {
        return 'unset';
    }
    $t = today();
    if ($t < $p['start_date']) {
        return 'upcoming';
    }
    if ($t > $p['end_date']) {
        return 'closed';
    }
    return 'open';
}

function program_period_badge(array $p): string
{
    $state = program_period_state($p);
    if ($state === 'open') {
        $daysLeft = (int)((strtotime($p['end_date']) - strtotime(today())) / 86400);
        if ($daysLeft <= 3) {
            $label = $daysLeft === 0 ? 'Closes today' : 'Closing soon';
            return '<span class="badge badge-warning">' . $label . '</span>';
        }
        return '<span class="badge badge-success">Open</span>';
    }
    if ($state === 'upcoming') {
        return '<span class="badge badge-info">Opens ' . e(fmt_date($p['start_date'], 'M j')) . '</span>';
    }
    if ($state === 'closed') {
        return '<span class="badge badge-muted">Closed</span>';
    }
    return '<span class="badge badge-neutral">Period not set</span>';
}

function check_status_meta(string $status): array
{
    return [
        'verified'         => ['Verified by automated checks', 'success', 'check-circle'],
        'possible_match'   => ['Possible name match: Secretary confirms', 'warning', 'alert-triangle'],
        'confirm_details'  => ['Details to confirm: Secretary checks', 'warning', 'alert-triangle'],
        'missing'          => ['Missing requirement', 'danger', 'x-circle'],
        'unreadable'       => ['Unreadable document', 'warning', 'alert-triangle'],
        'mismatch'         => ['Information mismatch', 'danger', 'alert-circle'],
        'needs_correction' => ['Needs correction', 'warning', 'alert-triangle'],
        'wrong_document'   => ['Wrong document uploaded', 'danger', 'alert-circle'],
        'not_met'          => ['Requirement not met', 'danger', 'x-circle'],
    ][$status] ?? [ucfirst($status), 'neutral', 'info'];
}

function check_status_badge(string $status, bool $short = false): string
{
    [$label, $tone, $ic] = check_status_meta($status);
    if ($short && $status === 'verified') {
        $label = 'Verified';
    } elseif ($short && $status === 'possible_match') {
        $label = 'Possible match';
    } elseif ($short && $status === 'confirm_details') {
        $label = 'Confirm details';
    }
    return '<span class="badge badge-' . $tone . '">' . icon($ic, 14) . e($label) . '</span>';
}

function decision_label(string $d): string
{
    return $d === 'endorsed' ? 'Endorsed for approval' : 'Not endorsed';
}

function result_badge(?string $r): string
{
    return match ($r) {
        'approved'     => '<span class="badge badge-success">Approved</span>',
        'waitlisted'   => '<span class="badge badge-warning">Waitlisted</span>',
        'not_approved' => '<span class="badge badge-danger">Not approved</span>',
        default        => '<span class="badge badge-neutral">Pending</span>',
    };
}

/* --------------------------------------------------- notifications/log */

function notify(int $userId, string $title, string $message, ?string $link = null, string $type = 'info'): void
{
    q(
        'INSERT INTO notifications (user_id, title, message, link, type, is_read, created_at) VALUES (?, ?, ?, ?, ?, 0, ?)',
        [$userId, str_limit($title, 150), str_limit($message, 500), $link, $type, now()]
    );
}

function notify_role(string $role, string $title, string $message, ?string $link = null, string $type = 'info'): void
{
    foreach (q_all('SELECT user_id FROM users WHERE role = ? AND is_active = 1', [$role]) as $u) {
        notify((int)$u['user_id'], $title, $message, $link, $type);
    }
}

function log_activity(string $action, ?string $entityType = null, ?int $entityId = null, ?string $details = null): void
{
    $uid = $_SESSION['user_id'] ?? null;
    q(
        'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$uid ? (int)$uid : null, $action, $entityType, $entityId, $details !== null ? str_limit($details, 500) : null, client_ip(), now()]
    );
}

/* ------------------------------------------------------------- JSON */

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_error(string $message, int $code = 400, array $extra = []): void
{
    json_out(['ok' => false, 'error' => $message] + $extra, $code);
}

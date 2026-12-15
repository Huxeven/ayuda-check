<?php
/**
 * Page chrome: <head> with theme, role menus, section tabs, topbar, toasts,
 * and the shared popup/drawer containers.
 */
declare(strict_types=1);

function role_label(string $role): string
{
    return ['resident' => 'Resident', 'secretary' => 'Barangay Secretary', 'captain' => 'Barangay Captain'][$role] ?? ucfirst($role);
}

/** Saved theme from the cookie ('' = follow the device). */
function saved_theme(): string
{
    $t = (string)($_COOKIE['ayuda_theme'] ?? '');
    return in_array($t, ['light', 'dark'], true) ? $t : '';
}

/** Which sidebar item a page belongs to (sub-pages are reached through section tabs). */
function nav_section(string $role, string $active): string
{
    $map = [
        'resident' => ['tracking' => 'applications', 'history' => 'applications'],
        'secretary' => ['encode' => 'programs', 'approval-status' => 'programs', 'validation' => 'applications', 'records' => 'applications',
                        'endorsements' => 'verify', 'residents' => 'settings', 'profile' => 'settings', 'notifications' => 'settings'],
        'captain' => ['approved' => 'programs', 'published' => 'programs', 'results' => 'beneficiaries', 'notifications' => 'profile'],
    ];
    return $map[$role][$active] ?? $active;
}

function nav_items(array $user): array
{
    $uid = (int)$user['user_id'];
    $unread = (int)q_val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$uid]);
    if ($user['role'] === 'resident') {
        $active = (int)q_val("SELECT COUNT(*) FROM applications WHERE resident_id = ? AND status IN ('draft','needs_correction','in_queue')", [$uid]);
        return [
            ['section' => 'Menu'],
            ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard', 'href' => 'resident/dashboard.php'],
            ['key' => 'programs', 'label' => 'Assistance Programs', 'icon' => 'megaphone', 'href' => 'resident/programs.php'],
            ['key' => 'applications', 'label' => 'My Applications', 'icon' => 'route', 'href' => 'resident/tracking.php', 'badge' => $active],
            ['key' => 'notifications', 'label' => 'Notifications', 'icon' => 'bell', 'href' => 'notifications.php', 'badge' => $unread],
            ['section' => 'General'],
            ['key' => 'profile', 'label' => 'Profile', 'icon' => 'user', 'href' => 'profile.php'],
        ];
    }
    if ($user['role'] === 'secretary') {
        $waiting = count(queue_waiting());
        $returned = (int)q_val("SELECT COUNT(*) FROM programs WHERE status = 'returned'");
        return [
            ['section' => 'Menu'],
            ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard', 'href' => 'secretary/dashboard.php'],
            ['key' => 'programs', 'label' => 'Programs', 'icon' => 'folder', 'href' => 'secretary/programs.php', 'badge' => $returned, 'badge_tone' => 'danger', 'tip' => 'Returned for revision'],
            ['key' => 'applications', 'label' => 'Applications', 'icon' => 'clipboard-list', 'href' => 'secretary/applications.php'],
            ['key' => 'queue', 'label' => 'FCFS Queue', 'icon' => 'list-ordered', 'href' => 'secretary/queue.php', 'badge' => $waiting],
            ['key' => 'verify', 'label' => 'Verification', 'icon' => 'user-check', 'href' => 'secretary/verify.php'],
            ['key' => 'reports', 'label' => 'Reports', 'icon' => 'bar-chart', 'href' => 'reports.php'],
            ['section' => 'General'],
            ['key' => 'settings', 'label' => 'Settings', 'icon' => 'settings', 'href' => 'profile.php', 'badge' => $unread],
        ];
    }
    $pending = (int)q_val("SELECT COUNT(*) FROM programs WHERE status = 'pending_approval'");
    return [
        ['section' => 'Menu'],
        ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard', 'href' => 'captain/dashboard.php'],
        ['key' => 'approvals', 'label' => 'Program Approvals', 'icon' => 'stamp', 'href' => 'captain/approvals.php', 'badge' => $pending, 'badge_tone' => 'warning'],
        ['key' => 'programs', 'label' => 'Programs', 'icon' => 'megaphone', 'href' => 'captain/published.php'],
        ['key' => 'beneficiaries', 'label' => 'Beneficiary Lists', 'icon' => 'award', 'href' => 'captain/beneficiaries.php'],
        ['key' => 'reports', 'label' => 'Reports', 'icon' => 'bar-chart', 'href' => 'reports.php'],
        ['section' => 'General'],
        ['key' => 'organization', 'label' => 'Organization Settings', 'icon' => 'building', 'href' => 'captain/organization.php'],
        ['key' => 'profile', 'label' => 'Profile', 'icon' => 'user', 'href' => 'profile.php', 'badge' => $unread],
    ];
}

/** Sub-pages shown as pill tabs under the page title. */
function section_tabs(string $role, string $section): array
{
    $t = [
        'resident' => [
            'applications' => [['tracking', 'Active', 'resident/tracking.php'], ['history', 'History', 'resident/history.php']],
        ],
        'secretary' => [
            'programs' => [['programs', 'All programs', 'secretary/programs.php'], ['approval-status', 'Approval status', 'secretary/approval-status.php'], ['encode', 'Encode', 'secretary/program-form.php']],
            'applications' => [['applications', 'All', 'secretary/applications.php'], ['validation', 'Validation', 'secretary/validation.php'], ['records', 'Records', 'secretary/records.php']],
            'verify' => [['verify', 'Verify next', 'secretary/verify.php'], ['endorsements', 'Endorsements', 'secretary/endorsements.php']],
            'settings' => [['profile', 'Profile', 'profile.php'], ['residents', 'Resident accounts', 'secretary/residents.php'], ['notifications', 'Notifications', 'notifications.php']],
        ],
        'captain' => [
            'programs' => [['published', 'Published', 'captain/published.php'], ['approved', 'Approval history', 'captain/approved.php']],
            'beneficiaries' => [['beneficiaries', 'Beneficiaries', 'captain/beneficiaries.php'], ['results', 'Application results', 'captain/results.php']],
            'profile' => [['profile', 'Profile', 'profile.php'], ['notifications', 'Notifications', 'notifications.php']],
        ],
    ];
    return $t[$role][$section] ?? [];
}

function search_target(string $role): array
{
    return match ($role) {
        'resident' => ['resident/programs.php', 'Search programs'],
        'captain' => ['captain/results.php', 'Search applicants'],
        default => ['secretary/applications.php', 'Search applicants'],
    };
}

function html_head(string $title, string $bodyClass = ''): void
{
    $theme = saved_theme();
    ?><!doctype html>
<html lang="en" data-theme="<?= e($theme ?: 'light') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="base-url" content="<?= e(base_path()) ?>">
<title><?= e($title) ?> | AYUDA-CHECK</title>
<script>(function(){try{var t=localStorage.getItem('ayuda-theme');if(t!=='light'&&t!=='dark'){t=<?= $theme ? json_encode($theme) : "window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'" ?>;}document.documentElement.setAttribute('data-theme',t);}catch(e){}})();</script>
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="<?= e($bodyClass) ?>">
<?php
}

function theme_toggle(): string
{
    return '<button class="icon-btn theme-toggle" type="button" data-theme-toggle data-tip="Switch light / dark" data-tip-pos="bottom" aria-label="Switch light or dark mode">'
        . icon('sun', 19, 'icon-sun') . icon('moon', 19, 'icon-moon') . '</button>';
}

/**
 * @param array{title:string, subtitle?:string, active?:string, actions?:string, back?:array{0:string,1:string}, body_class?:string, tab_counts?:array} $o
 */
function page_start(array $o): void
{
    $user = current_user();
    html_head($o['title'], 'app role-' . ($user['role'] ?? 'guest') . ' ' . ($o['body_class'] ?? ''));
    $active = $o['active'] ?? '';
    $section = nav_section($user['role'], $active);
    $notes = q_all('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, notification_id DESC LIMIT 6', [(int)$user['user_id']]);
    $unreadCount = (int)q_val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [(int)$user['user_id']]);
    [$searchUrl, $searchLabel] = search_target($user['role']);
    $tabs = section_tabs($user['role'], $section);
    ?>
<a class="skip-link" href="#main">Skip to content</a>
<div class="app-shell">
  <aside class="sidebar" id="sidebar" aria-label="Main navigation">
    <div class="sidebar-brand">
      <?= brand_mark(38) ?>
      <div><strong>AYUDA-CHECK</strong><span title="<?= e(org_full()) ?>"><?= e(org_configured() ? org_name() : role_label($user['role'])) ?></span></div>
    </div>
    <nav class="sidebar-nav">
      <?php foreach (nav_items($user) as $item): ?>
        <?php if (isset($item['section'])): ?>
          <div class="nav-section"><?= e($item['section']) ?></div>
        <?php else: $on = $item['key'] === $section; ?>
          <a class="nav-link<?= $on ? ' is-active' : '' ?>" href="<?= e(url($item['href'])) ?>"<?= $on ? ' aria-current="page"' : '' ?>>
            <?= icon($item['icon'], 19) ?><span><?= e($item['label']) ?></span>
            <?php if (!empty($item['badge'])): ?><span class="nav-badge<?= isset($item['badge_tone']) ? ' tone-' . e($item['badge_tone']) : '' ?>"<?= isset($item['tip']) ? ' title="' . e($item['tip']) . '"' : '' ?>><?= (int)$item['badge'] ?></span><?php endif; ?>
          </a>
        <?php endif; ?>
      <?php endforeach; ?>
      <form method="post" action="<?= e(url('logout.php')) ?>">
        <?= csrf_field() ?>
        <button class="nav-link" type="submit"><?= icon('log-out', 19) ?><span>Logout</span></button>
      </form>
    </nav>
  </aside>
  <div class="sidebar-scrim" data-sidebar-close></div>

  <div class="main">
    <header class="topbar">
      <button class="icon-btn ghost menu-toggle" type="button" data-sidebar-toggle aria-label="Open menu" aria-controls="sidebar"><?= icon('menu', 20) ?></button>
      <form class="topbar-search" method="get" action="<?= e(url($searchUrl)) ?>" role="search">
        <?= icon('search', 17) ?>
        <input class="input" type="search" name="q" placeholder="<?= e($searchLabel) ?>" aria-label="<?= e($searchLabel) ?>" data-search value="<?= e((string)($_GET['q'] ?? '')) ?>">
        <kbd>/</kbd>
      </form>
      <div class="topbar-spacer"></div>
      <div class="topbar-actions">
        <?= theme_toggle() ?>
        <div class="dropdown" data-dropdown>
          <button class="icon-btn bell<?= $unreadCount ? ' has-unread' : '' ?>" type="button" data-dropdown-toggle aria-label="Notifications (<?= $unreadCount ?> unread)" aria-expanded="false">
            <?= icon('bell', 19) ?><?php if ($unreadCount): ?><span class="bell-dot"><?= $unreadCount > 9 ? '9+' : $unreadCount ?></span><?php endif; ?>
          </button>
          <div class="dropdown-menu notif-menu" role="menu">
            <div class="dropdown-head"><strong>Notifications</strong>
              <?php if ($unreadCount): ?><form method="post" action="<?= e(url('notifications.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="link-btn" type="submit">Mark all read</button></form><?php endif; ?>
            </div>
            <?php if (!$notes): ?><div class="dropdown-empty"><?= icon('inbox', 20) ?><span>No notifications</span></div><?php endif; ?>
            <?php foreach ($notes as $n): ?>
              <a class="notif-item<?= (int)$n['is_read'] ? '' : ' is-unread' ?>" href="<?= e(url('notifications.php?open=' . (int)$n['notification_id'])) ?>">
                <span class="notif-dot tone-<?= e($n['type']) ?>"></span>
                <span><strong><?= e($n['title']) ?></strong><small><?= e(str_limit($n['message'], 100)) ?></small><em><?= e(time_ago($n['created_at'])) ?></em></span>
              </a>
            <?php endforeach; ?>
            <a class="dropdown-foot" href="<?= e(url('notifications.php')) ?>">View all</a>
          </div>
        </div>
        <div class="dropdown" data-dropdown>
          <button class="user-chip" type="button" data-dropdown-toggle aria-expanded="false" aria-label="Account menu">
            <span class="avatar sm"><?= e(initials($user['full_name'])) ?></span>
            <span class="user-chip-text"><strong><?= e($user['full_name']) ?></strong><small><?= e(role_label($user['role'])) ?></small></span>
          </button>
          <div class="dropdown-menu" role="menu">
            <a class="dropdown-item" href="<?= e(url('profile.php')) ?>"><?= icon('user', 16) ?>Profile</a>
            <?php if ($user['role'] === 'captain'): ?><a class="dropdown-item" href="<?= e(url('captain/organization.php')) ?>"><?= icon('building', 16) ?>Organization Settings</a><?php endif; ?>
            <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button class="dropdown-item" type="submit"><?= icon('log-out', 16) ?>Logout</button></form>
          </div>
        </div>
      </div>
    </header>

    <main class="content" id="main" tabindex="-1">
      <div class="page-head">
        <div>
          <?php if (!empty($o['back'])): ?><a class="back-link" href="<?= e(url($o['back'][0])) ?>"><?= icon('arrow-left', 16) ?><?= e($o['back'][1]) ?></a><?php endif; ?>
          <h1><?= e($o['title']) ?></h1>
          <?php if (!empty($o['subtitle'])): ?><p class="page-sub"><?= e($o['subtitle']) ?></p><?php endif; ?>
        </div>
        <?php if (!empty($o['actions'])): ?><div class="page-actions"><?= $o['actions'] ?></div><?php endif; ?>
      </div>
      <?php if ($tabs && empty($o['back'])): ?>
        <nav class="section-tabs" aria-label="Section">
          <?php foreach ($tabs as [$key, $label, $href]): ?>
            <a class="<?= $key === $active ? 'is-active' : '' ?>" href="<?= e(url($href)) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= e($label) ?><?php if (isset($o['tab_counts'][$key])): ?><span class="count"><?= (int)$o['tab_counts'][$key] ?></span><?php endif; ?></a>
          <?php endforeach; ?>
        </nav>
      <?php endif; ?>
      <?php if ($user['role'] === 'captain' && $active !== 'organization' && !org_table_missing() && !org_configured()): ?>
        <div class="alert alert-warning mb-3 setup-banner"><?= icon('building', 18) ?><span style="flex:1"><strong>Set up your organization</strong>Name and service coverage are needed for residency checks and reports.</span><a class="btn btn-primary btn-sm" href="<?= e(url('captain/organization.php')) ?>">Set up</a></div>
      <?php endif; ?>
      <?php if (org_table_missing() && in_array($user['role'], ['captain', 'secretary'], true)): ?>
        <div class="alert alert-danger mb-3"><?= icon('alert-triangle', 18) ?><span><strong>Database upgrade needed</strong>Import <code>database/upgrade_v2.sql</code> in phpMyAdmin.</span></div>
      <?php endif; ?>
<?php
}

function page_end(array $scripts = []): void
{
    ?>
    </main>
  </div>
</div>
<div class="modal" id="remoteModal" aria-hidden="true" role="dialog"><div class="modal-panel wide" data-remote-body></div></div>
<div class="modal drawer" id="remoteDrawer" aria-hidden="true" role="dialog"><div class="modal-panel" data-remote-body></div></div>
<?php render_toasts(); ?>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach ($scripts as $s): ?>
<script src="<?= e(asset($s)) ?>"<?= str_ends_with($s, '.mjs') ? ' type="module"' : '' ?>></script>
<?php endforeach; ?>
</body>
</html>
<?php
    clear_old();
}

/** Is this request asking only for popup content? */
function is_partial(): bool
{
    return input('partial') === '1';
}

/** Header for popup content loaded into #remoteModal / #remoteDrawer. */
function partial_head(string $title, string $sub = ''): void
{
    echo '<div class="modal-head"><div><h2>' . e($title) . '</h2>' . ($sub !== '' ? '<p>' . e($sub) . '</p>' : '') . '</div><button class="icon-btn" type="button" data-modal-close aria-label="Close">' . icon('x', 18) . '</button></div>';
}

function render_toasts(): void
{
    $flashes = take_flashes();
    echo '<div class="toast-stack" id="toasts" aria-live="polite">';
    foreach ($flashes as $f) {
        $tone = in_array($f['type'], ['success', 'error', 'warning', 'info'], true) ? $f['type'] : 'info';
        $ic = ['success' => 'check-circle', 'error' => 'alert-circle', 'warning' => 'alert-triangle', 'info' => 'info'][$tone];
        echo '<div class="toast toast-' . $tone . '" role="status">' . icon($ic, 18) . '<span>' . e($f['message']) . '</span><button type="button" class="toast-close" aria-label="Dismiss">' . icon('x', 14) . '</button></div>';
    }
    echo '</div>';
}

/* ------------------------------------------------- small components */

/** Stat card in the reference style. $tone 'hero' renders the gradient card. */
function stat_card(string $label, int|float|string $value, string $icon, string $tone = 'brand', ?string $foot = null, ?string $href = null): string
{
    $num = is_numeric($value)
        ? '<span class="stat-value" data-count="' . e($value) . '">' . e(is_float($value) ? number_format($value, 1) : number_format((float)$value)) . '</span>'
        : '<span class="stat-value">' . e($value) . '</span>';
    $cls = 'stat-card' . ($tone === 'hero' ? ' is-hero' : ' tone-' . $tone);
    $open = $href ? '<a class="' . $cls . '" href="' . e(url($href)) . '">' : '<div class="' . $cls . '">';
    $arrow = $href ? '<span class="stat-arrow" aria-hidden="true">' . icon('arrow-up-right', 16) . '</span>' : '';
    return $open . '<div class="stat-top"><span class="stat-label">' . e($label) . '</span>' . $arrow . '</div>' . $num
        . '<span class="stat-foot"><span class="chip">' . icon($icon, 12) . '</span>' . ($foot ?? '') . '</span>' . ($href ? '</a>' : '</div>');
}

function empty_state(string $title, string $text, string $icon = 'inbox', string $action = ''): string
{
    return '<div class="empty-state"><div class="empty-icon">' . icon($icon, 26) . '</div><h3>' . e($title) . '</h3>' . ($text !== '' ? '<p>' . e($text) . '</p>' : '') . $action . '</div>';
}

function progress_bar(float $value, string $tone = 'auto', bool $label = false): string
{
    $v = max(0, min(100, $value));
    if ($tone === 'auto') {
        $tone = $v >= 100 ? 'success' : ($v >= 50 ? 'warning' : 'danger');
    }
    return '<div class="progress tone-' . e($tone) . '" role="progressbar" aria-valuenow="' . e($v) . '" aria-valuemin="0" aria-valuemax="100"><span style="--w:' . e($v) . '%"></span></div>'
        . ($label ? '<span class="progress-label">' . e(pct($v)) . '</span>' : '');
}

function pagination(int $total, int $page, int $perPage, array $query = []): string
{
    $pages = (int)ceil($total / max(1, $perPage));
    if ($pages <= 1) {
        return '<div class="table-foot"><span>' . $total . ' ' . ($total === 1 ? 'record' : 'records') . '</span></div>';
    }
    $from = ($page - 1) * $perPage + 1;
    $to = min($total, $page * $perPage);
    $html = '<div class="table-foot"><span>' . $from . '–' . $to . ' of ' . $total . '</span><nav class="pager" aria-label="Pages">';
    for ($i = 1; $i <= $pages; $i++) {
        $qs = http_build_query(array_merge($query, ['page' => $i]));
        $html .= '<a class="' . ($i === $page ? 'is-current' : '') . '" href="?' . e($qs) . '">' . $i . '</a>';
    }
    return $html . '</nav></div>';
}

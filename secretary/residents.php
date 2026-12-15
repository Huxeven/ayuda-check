<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('secretary');

$temp = null;
if (is_post() && input('action') === 'reset') {
    verify_csrf();
    $rid = input_int('user_id');
    $resident = q_one("SELECT * FROM users WHERE user_id = ? AND role = 'resident'", [$rid]);
    if (!$resident) {
        flash('error', 'Resident account not found.');
        redirect('secretary/residents.php');
    }
    // Temporary password shown once; the resident changes it after signing in
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $temp = '';
    for ($i = 0; $i < 10; $i++) $temp .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    $temp .= random_int(10, 99);
    q('UPDATE users SET password_hash = ?, updated_at = ? WHERE user_id = ?', [password_hash($temp, PASSWORD_DEFAULT), now(), $rid]);
    q('DELETE FROM login_attempts WHERE username = ?', [mb_strtolower($resident['username'])]);
    notify($rid, 'Password reset', 'Your password was reset at the Barangay Hall. Change it in Profile settings.', 'profile.php', 'warning');
    log_activity('password_reset', 'user', $rid, 'by secretary');
    $tempFor = $resident;
}

$search = str_limit((string)input('q'), 80);
$params = [];
$where = "u.role = 'resident'";
if ($search !== '') { $where .= ' AND (u.full_name LIKE ? OR u.username LIKE ?)'; array_push($params, "%$search%", "%$search%"); }
$rows = q_all(
    "SELECT u.*, (SELECT COUNT(*) FROM applications a WHERE a.resident_id = u.user_id) AS app_count
       FROM users u WHERE $where ORDER BY u.full_name",
    $params
);

page_start([
    'title' => 'Resident accounts',
    'subtitle' => 'Look up resident accounts and reset a password for a resident who visits the Barangay Hall with a valid ID.',
    'active' => 'residents',
]);
?>
<?php if ($temp): ?>
  <div class="alert alert-success mb-3"><?= icon('key', 18) ?><div><strong>Temporary password for <?= e($tempFor['full_name']) ?> (<?= e($tempFor['username']) ?>)</strong>Give this to the resident in person: <code style="font-size:15px;background:#fff;padding:2px 8px;border-radius:6px"><?= e($temp) ?></code>. It is shown only once.</div></div>
<?php endif; ?>
<form class="toolbar" method="get"><label class="search"><?= icon('search', 16) ?><span class="sr-only">Search</span><input class="input" type="search" name="q" value="<?= e($search) ?>" placeholder="Search name or username"></label><button class="btn btn-outline btn-sm" type="submit">Search</button></form>
<div class="card card-flush">
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th>Resident</th><th>Username</th><th>Address</th><th>Contact</th><th class="t-center">Applications</th><th>Last sign-in</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr>
        <td data-label="Resident" class="cell-title"><?= e($r['full_name']) ?></td>
        <td data-label="Username"><?= e($r['username']) ?></td>
        <td data-label="Address"><?= e($r['address']) ?>, <?= e($r['barangay']) ?></td>
        <td data-label="Contact"><?= e($r['contact_no'] ?: '—') ?></td>
        <td data-label="Applications" class="t-center num"><?= (int)$r['app_count'] ?></td>
        <td data-label="Last sign-in"><?= e($r['last_login_at'] ? time_ago($r['last_login_at']) : 'Never') ?></td>
        <td data-label="" class="t-right">
          <form method="post" data-confirm="confirmReset" data-name="<?= e($r['full_name']) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="user_id" value="<?= (int)$r['user_id'] ?>"><button class="btn btn-outline btn-sm" type="submit"><?= icon('key', 14) ?>Reset password</button></form>
        </td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
</div>
<div class="modal" id="confirmReset" aria-hidden="true" role="dialog">
  <div class="modal-panel">
    <div class="modal-head"><div><h2>Reset this resident’s password?</h2><p>Only do this after checking the resident’s valid ID in person. A temporary password will be shown once.</p></div><button class="icon-btn" type="button" data-modal-close aria-label="Close"><?= icon('x', 18) ?></button></div>
    <div class="modal-foot"><button class="btn btn-outline" type="button" data-modal-close>Cancel</button><button class="btn btn-primary" type="button" data-confirm-submit><?= icon('key', 16) ?>Reset password</button></div>
  </div>
</div>
<?php page_end();

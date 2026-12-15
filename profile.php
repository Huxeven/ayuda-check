<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$uid = (int)$user['user_id'];
$errors = [];

if (is_post()) {
    verify_csrf();
    $action = (string)input('action');
    if ($action === 'profile') {
        $d = [
            'first_name' => str_limit((string)input('first_name'), 60),
            'middle_name' => str_limit((string)input('middle_name'), 60),
            'last_name' => str_limit((string)input('last_name'), 60),
            'email' => str_limit((string)input('email'), 120),
            'contact_no' => str_limit((string)input('contact_no'), 20),
            'address' => str_limit((string)input('address'), 255),
            'barangay' => str_limit((string)input('barangay'), 100),
            'municipality' => str_limit((string)input('municipality'), 100),
            'province' => str_limit((string)input('province'), 100),
            'birthdate' => (string)input('birthdate'),
            'gender' => (string)input('gender'),
            'civil_status' => (string)input('civil_status'),
        ];
        if ($d['first_name'] === '') $errors['first_name'] = 'Enter your first name.';
        if ($d['last_name'] === '') $errors['last_name'] = 'Enter your last name.';
        if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
        if ($d['contact_no'] !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $d['contact_no'])) $errors['contact_no'] = 'Enter a valid contact number.';
        if ($d['birthdate'] !== '' && (!valid_date($d['birthdate']) || $d['birthdate'] >= today())) $errors['birthdate'] = 'Enter a valid date of birth.';
        if ($d['gender'] !== '' && !in_array($d['gender'], criteria_fields()['gender']['options'], true)) $errors['gender'] = 'Select a gender.';
        if ($d['civil_status'] !== '' && !in_array($d['civil_status'], criteria_fields()['civil_status']['options'], true)) $errors['civil_status'] = 'Select a civil status.';
        if (!$errors) {
            $full = trim($d['first_name'] . ' ' . ($d['middle_name'] !== '' ? $d['middle_name'] . ' ' : '') . $d['last_name']);
            q(
                'UPDATE users SET full_name = ?, first_name = ?, middle_name = ?, last_name = ?, email = ?, contact_no = ?, address = ?, barangay = ?, municipality = ?, province = ?, birthdate = ?, gender = ?, civil_status = ?, updated_at = ? WHERE user_id = ?',
                [$full, $d['first_name'], $d['middle_name'] ?: null, $d['last_name'], $d['email'] ?: null, $d['contact_no'] ?: null, $d['address'] ?: null, $d['barangay'] ?: null, $d['municipality'] ?: null, $d['province'] ?: null, $d['birthdate'] ?: null, $d['gender'] ?: null, $d['civil_status'] ?: null, now(), $uid]
            );
            log_activity('profile_updated', 'user', $uid);
            flash('success', 'Profile saved.');
            redirect('profile.php');
        }
        remember_old($d);
    } elseif ($action === 'password') {
        $current = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if (!password_verify($current, $user['password_hash'])) $errors['current_password'] = 'Your current password is incorrect.';
        elseif ($p = password_problem($new)) $errors['new_password'] = $p;
        elseif ($new !== $confirm) $errors['confirm_password'] = 'The new passwords do not match.';
        elseif (password_verify($new, $user['password_hash'])) $errors['new_password'] = 'Choose a password different from your current one.';
        if (!$errors) {
            q('UPDATE users SET password_hash = ?, updated_at = ? WHERE user_id = ?', [password_hash($new, PASSWORD_DEFAULT), now(), $uid]);
            session_regenerate_id(true);
            log_activity('password_changed', 'user', $uid);
            flash('success', 'Password changed.');
            redirect('profile.php');
        }
    }
}
$val = fn(string $k) => old($k, null) ?? ($user[$k] ?? '');
$err = fn(string $k) => isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
$cls = fn(string $k) => isset($errors[$k]) ? ' has-error' : '';
$fields = criteria_fields();

page_start([
    'title' => 'Profile',
    'subtitle' => $user['role'] === 'resident' ? 'Pre-fills your next application.' : null,
    'active' => 'profile',
]);
?>
<div class="grid grid-main">
  <form class="card" method="post" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="profile">
    <div class="row" style="gap:14px"><div class="avatar" style="width:56px;height:56px;font-size:18px"><?= e(initials($user['full_name'])) ?></div><div><h2><?= e($user['full_name']) ?></h2><p class="muted tiny"><?= e(role_label($user['role'])) ?>, username <?= e($user['username']) ?></p></div></div>
    <div class="form-grid mt-3">
      <div class="field<?= $cls('first_name') ?>"><label for="first_name">First name</label><input class="input" id="first_name" name="first_name" value="<?= e($val('first_name')) ?>"><?= $err('first_name') ?></div>
      <div class="field"><label for="middle_name">Middle name</label><input class="input" id="middle_name" name="middle_name" value="<?= e($val('middle_name')) ?>"></div>
      <div class="field<?= $cls('last_name') ?>"><label for="last_name">Last name</label><input class="input" id="last_name" name="last_name" value="<?= e($val('last_name')) ?>"><?= $err('last_name') ?></div>
      <div class="field<?= $cls('birthdate') ?>"><label for="birthdate">Date of birth</label><input class="input" type="date" id="birthdate" name="birthdate" value="<?= e($val('birthdate')) ?>"><?= $err('birthdate') ?></div>
      <div class="field<?= $cls('gender') ?>"><label for="gender">Gender</label><select class="select" id="gender" name="gender"><option value="">Not set</option><?php foreach ($fields['gender']['options'] as $o): ?><option<?= $val('gender') === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select><?= $err('gender') ?></div>
      <div class="field<?= $cls('civil_status') ?>"><label for="civil_status">Civil status</label><select class="select" id="civil_status" name="civil_status"><option value="">Not set</option><?php foreach ($fields['civil_status']['options'] as $o): ?><option<?= $val('civil_status') === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select><?= $err('civil_status') ?></div>
      <div class="field<?= $cls('contact_no') ?>"><label for="contact_no">Contact number</label><input class="input" id="contact_no" name="contact_no" value="<?= e($val('contact_no')) ?>"><?= $err('contact_no') ?></div>
      <div class="field<?= $cls('email') ?>"><label for="email">Email</label><input class="input" type="email" id="email" name="email" value="<?= e($val('email')) ?>"><?= $err('email') ?></div>
      <div class="field span-2"><label for="address">House no., street, purok</label><input class="input" id="address" name="address" value="<?= e($val('address')) ?>"></div>
      <div class="field"><label for="barangay">Barangay</label><input class="input" id="barangay" name="barangay" value="<?= e($val('barangay')) ?>" list="covList" autocomplete="off"><datalist id="covList"><?php foreach (org_coverage() as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist></div>
      <div class="field"><label for="municipality">Municipality / city</label><input class="input" id="municipality" name="municipality" value="<?= e($val('municipality')) ?>"></div>
      <div class="field"><label for="province">Province</label><input class="input" id="province" name="province" value="<?= e($val('province')) ?>"></div>
    </div>
    <div class="form-actions"><span class="tiny muted">Member since <?= e(fmt_date($user['created_at'])) ?></span><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?>Save Changes</button></div>
  </form>

  <div class="stack">
  <?php if ($user['role'] === 'resident'):
      $inCov = address_in_coverage($user['barangay'] ?? null, $user['municipality'] ?? null, $user['province'] ?? null);
      $lastRes = latest_residency_for_user($uid);
      ?>
    <div class="card">
      <div class="row-between"><h2>Residency</h2>
        <?php if ($lastRes && $lastRes['result'] === 'verified'): ?><span class="badge badge-success"><?= icon('badge-check', 12) ?>Verified</span>
        <?php elseif ($lastRes): ?><span class="badge badge-danger">Not verified</span>
        <?php else: ?><span class="badge badge-muted" data-tip="Personnel verify residency when they review an application">Declared, not verified</span><?php endif; ?></div>
      <div class="list-row mt-2"><span class="list-ic"><?= icon('map-pin', 16) ?></span><span class="grow"><strong><?= e(declared_address($user) ?: 'No address yet') ?></strong>
        <small><?= $inCov === null ? 'Complete your address' : ($inCov ? 'Within ' . e(org_name()) . ' coverage' : 'Outside the service coverage') ?></small></span></div>
      <?php if ($lastRes): ?><p class="tiny muted mt-2">Last checked <?= e(fmt_datetime($lastRes['verified_at'])) ?> on <?= e($lastRes['reference_no']) ?></p><?php endif; ?>
    </div>
  <?php endif; ?>

  <form class="card" method="post" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="password">
    <div class="row-between"><h2>Password</h2><span class="tiny muted">8+ characters, letters and numbers</span></div>
    <div class="stack mt-3" style="gap:14px">
      <div class="field<?= $cls('current_password') ?>"><label for="current_password">Current password</label><input class="input" type="password" id="current_password" name="current_password" autocomplete="current-password"><?= $err('current_password') ?></div>
      <div class="field<?= $cls('new_password') ?>"><label for="new_password">New password</label><input class="input" type="password" id="new_password" name="new_password" autocomplete="new-password"><?= $err('new_password') ?></div>
      <div class="field<?= $cls('confirm_password') ?>"><label for="confirm_password">Confirm new password</label><input class="input" type="password" id="confirm_password" name="confirm_password" autocomplete="new-password"><?= $err('confirm_password') ?></div>
    </div>
    <div class="form-actions"><span></span><button class="btn btn-dark" type="submit"><?= icon('lock', 16) ?>Change Password</button></div>
  </form>
  </div>
</div>
<?php page_end();

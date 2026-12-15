<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/auth_layout.php';

if ($u = current_user()) {
    redirect(home_for_role($u['role']));
}

$errors = [];
if (is_post()) {
    verify_csrf();
    $d = [
        'first_name'   => str_limit((string)input('first_name'), 60),
        'middle_name'  => str_limit((string)input('middle_name'), 60),
        'last_name'    => str_limit((string)input('last_name'), 60),
        'username'     => mb_strtolower(str_limit((string)input('username'), 50)),
        'email'        => str_limit((string)input('email'), 120),
        'contact_no'   => str_limit((string)input('contact_no'), 20),
        'birthdate'    => (string)input('birthdate'),
        'gender'       => (string)input('gender'),
        'civil_status' => (string)input('civil_status'),
        'address'      => str_limit((string)input('address'), 255),
        'barangay'     => str_limit((string)input('barangay'), 100),
        'municipality' => str_limit((string)input('municipality'), 100),
        'province'     => str_limit((string)input('province'), 100),
    ];
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['password_confirm'] ?? '');

    if ($d['first_name'] === '') $errors['first_name'] = 'Enter your first name.';
    if ($d['last_name'] === '') $errors['last_name'] = 'Enter your last name.';
    if (!preg_match('/^[a-z0-9._]{4,50}$/', $d['username'])) $errors['username'] = 'Use 4–50 letters, numbers, dots or underscores.';
    elseif (q_val('SELECT 1 FROM users WHERE username = ?', [$d['username']])) $errors['username'] = 'This username is already taken.';
    if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address or leave it blank.';
    if ($d['contact_no'] !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $d['contact_no'])) $errors['contact_no'] = 'Enter a valid contact number.';
    if ($d['birthdate'] === '' || !valid_date($d['birthdate']) || $d['birthdate'] > today()) $errors['birthdate'] = 'Enter a valid date of birth.';
    if (!in_array($d['gender'], criteria_fields()['gender']['options'], true)) $errors['gender'] = 'Select your gender.';
    if (!in_array($d['civil_status'], criteria_fields()['civil_status']['options'], true)) $errors['civil_status'] = 'Select your civil status.';
    if ($d['address'] === '') $errors['address'] = 'Enter your house no., purok or sitio.';
    if ($d['barangay'] === '') $errors['barangay'] = 'Enter your barangay.';
    if ($d['municipality'] === '') $errors['municipality'] = 'Enter your municipality or city.';
    if ($d['province'] === '') $errors['province'] = 'Enter your province.';
    if ($p = password_problem($password)) $errors['password'] = $p;
    elseif ($password !== $confirm) $errors['password_confirm'] = 'The passwords do not match.';

    if (!$errors) {
        $full = trim($d['first_name'] . ' ' . ($d['middle_name'] !== '' ? $d['middle_name'] . ' ' : '') . $d['last_name']);
        try {
            q(
                "INSERT INTO users (full_name, first_name, middle_name, last_name, username, email, password_hash, role, address, barangay, municipality, province, contact_no, birthdate, gender, civil_status, is_active, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'resident', ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)",
                [$full, $d['first_name'], $d['middle_name'] ?: null, $d['last_name'], $d['username'], $d['email'] ?: null,
                 password_hash($password, PASSWORD_DEFAULT), $d['address'], $d['barangay'], $d['municipality'], $d['province'], $d['contact_no'] ?: null,
                 $d['birthdate'], $d['gender'], $d['civil_status'], now()]
            );
            $_SESSION['user_id'] = null;
            log_activity('register', 'user', last_id());
            flash('success', 'Your account was created. Sign in to continue.');
            redirect('login.php');
        } catch (PDOException $e) {
            if (!is_duplicate_key($e)) throw $e;
            $errors['username'] = 'This username is already taken.';
        }
    }
    remember_old($d);
}

function ferr(array $errors, string $k): string
{
    return isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
}
function fcls(array $errors, string $k): string
{
    return isset($errors[$k]) ? ' has-error' : '';
}

auth_start('Create an account', true, 'Apply once. <span class="underline">Track it all.<svg viewBox="0 0 120 14" preserveAspectRatio="none"><path d="M2 10 C 30 2, 70 2, 118 9"/></svg></span>', 'Use your name exactly as it appears on your valid ID.');
$cov = org_coverage();
?>
<h2>Create account</h2>
<p class="auth-sub">For residents</p>
<?php if ($errors): ?>
  <div class="alert alert-danger shake mb-2" role="alert"><?= icon('alert-circle', 18) ?><span>Check the highlighted fields.</span></div>
<?php endif; ?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <div class="form-grid stagger">
    <div class="field<?= fcls($errors, 'first_name') ?>"><label for="first_name">First name<span class="req">*</span></label><input class="input" id="first_name" name="first_name" value="<?= e(old('first_name')) ?>" required><?= ferr($errors, 'first_name') ?></div>
    <div class="field<?= fcls($errors, 'last_name') ?>"><label for="last_name">Last name<span class="req">*</span></label><input class="input" id="last_name" name="last_name" value="<?= e(old('last_name')) ?>" required><?= ferr($errors, 'last_name') ?></div>
    <div class="field"><label for="middle_name">Middle name</label><input class="input" id="middle_name" name="middle_name" value="<?= e(old('middle_name')) ?>"></div>
    <div class="field<?= fcls($errors, 'birthdate') ?>"><label for="birthdate">Date of birth<span class="req">*</span></label><input class="input" type="date" id="birthdate" name="birthdate" max="<?= e(today()) ?>" value="<?= e(old('birthdate')) ?>" required><?= ferr($errors, 'birthdate') ?></div>
    <div class="field<?= fcls($errors, 'gender') ?>"><label for="gender">Gender<span class="req">*</span></label>
      <select class="select" id="gender" name="gender" required><option value="">Select</option><?php foreach (criteria_fields()['gender']['options'] as $o): ?><option<?= old('gender') === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select><?= ferr($errors, 'gender') ?></div>
    <div class="field<?= fcls($errors, 'civil_status') ?>"><label for="civil_status">Civil status<span class="req">*</span></label>
      <select class="select" id="civil_status" name="civil_status" required><option value="">Select</option><?php foreach (criteria_fields()['civil_status']['options'] as $o): ?><option<?= old('civil_status') === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select><?= ferr($errors, 'civil_status') ?></div>
    <div class="field span-2<?= fcls($errors, 'address') ?>"><label for="address">House no., street, purok or sitio<span class="req">*</span></label><input class="input" id="address" name="address" value="<?= e(old('address')) ?>" required><?= ferr($errors, 'address') ?></div>
    <div class="field<?= fcls($errors, 'barangay') ?>"><label for="barangay">Barangay<span class="req">*</span></label><input class="input" id="barangay" name="barangay" list="covList" value="<?= e(old('barangay', $cov[0] ?? '')) ?>" required data-addr><?= ferr($errors, 'barangay') ?></div>
    <div class="field<?= fcls($errors, 'municipality') ?>"><label for="municipality">Municipality / city<span class="req">*</span></label><input class="input" id="municipality" name="municipality" value="<?= e(old('municipality', org()['municipality'])) ?>" required data-addr><?= ferr($errors, 'municipality') ?></div>
    <div class="field<?= fcls($errors, 'province') ?>"><label for="province">Province<span class="req">*</span></label><input class="input" id="province" name="province" value="<?= e(old('province', org()['province'])) ?>" required data-addr><?= ferr($errors, 'province') ?></div>
    <div class="field" style="justify-content:flex-end"><span class="badge" id="covBadge" hidden></span></div>
    <div class="field<?= fcls($errors, 'contact_no') ?>"><label for="contact_no">Contact number</label><input class="input" id="contact_no" name="contact_no" value="<?= e(old('contact_no')) ?>" placeholder="+63 9XX XXX XXXX"><?= ferr($errors, 'contact_no') ?></div>
    <div class="field<?= fcls($errors, 'email') ?>"><label for="email">Email</label><input class="input" type="email" id="email" name="email" value="<?= e(old('email')) ?>"><?= ferr($errors, 'email') ?></div>
    <div class="field span-2<?= fcls($errors, 'username') ?>"><label for="username">Username<span class="req">*</span></label><input class="input" id="username" name="username" value="<?= e(old('username')) ?>" autocomplete="username" required><?= ferr($errors, 'username') ?></div>
    <div class="field<?= fcls($errors, 'password') ?>"><label for="password">Password<span class="req">*</span></label><input class="input" type="password" id="password" name="password" autocomplete="new-password" required><?= ferr($errors, 'password') ?: '<span class="field-hint">8+ characters, letters and numbers</span>' ?></div>
    <div class="field<?= fcls($errors, 'password_confirm') ?>"><label for="password_confirm">Confirm password<span class="req">*</span></label><input class="input" type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required><?= ferr($errors, 'password_confirm') ?></div>
    <button class="btn btn-primary btn-lg btn-block span-2" type="submit">Create account</button>
    <p class="auth-alt span-2">Have an account? <a href="<?= e(url('login.php')) ?>">Sign in</a></p>
  </div>
  <datalist id="covList"><?php foreach ($cov as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>
</form>
<?php if (org_configured()): ?>
<script>
(function () {
  var cov = <?= json_encode(['b' => array_map('place_norm', $cov), 'm' => place_norm(org()['municipality']), 'p' => place_norm(org()['province']), 'name' => org_name()]) ?>;
  var norm = function (s) { return String(s || '').toUpperCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^A-Z0-9]+/g, ' ').trim().replace(/^(BARANGAY|BRGY|BGY|MUNICIPALITY OF|CITY OF|PROVINCE OF) /, '').replace(/ (CITY|MUNICIPALITY|PROVINCE)$/, ''); };
  var badge = document.getElementById('covBadge');
  function check() {
    var b = norm(document.getElementById('barangay').value), m = norm(document.getElementById('municipality').value), p = norm(document.getElementById('province').value);
    if (!b || !m || !p) { badge.hidden = true; return; }
    var ok = cov.b.indexOf(b) !== -1 && m === cov.m && p === cov.p;
    badge.hidden = false;
    badge.className = 'badge ' + (ok ? 'badge-success' : 'badge-warning');
    badge.textContent = ok ? 'Inside ' + cov.name + ' coverage' : 'Outside ' + cov.name + ' coverage';
  }
  document.querySelectorAll('[data-addr]').forEach(function (i) { i.addEventListener('input', check); });
  check();
})();
</script>
<?php endif; ?>
<?php auth_end();

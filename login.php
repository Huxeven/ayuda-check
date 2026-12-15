<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/auth_layout.php';

if ($u = current_user()) {
    redirect(home_for_role($u['role']));
}
$wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

$error = null;
if (is_post()) {
    verify_csrf();
    $username = (string)input('username');
    $res = attempt_login($username, (string)($_POST['password'] ?? ''));
    if ($res['ok']) {
        $intended = $_SESSION['_intended'] ?? null;
        unset($_SESSION['_intended']);
        $home = home_for_role($res['user']['role']);
        $area = explode('/', $home)[0];
        $target = url($home);
        if (is_string($intended) && $intended !== '' && str_starts_with($intended, base_path() . '/') && (str_contains($intended, '/' . $area . '/') || preg_match('#/(profile|notifications|reports)\.php#', $intended))) {
            $target = $intended;
        }
        if ($wantsJson) {
            json_out(['ok' => true, 'redirect' => $target]);
        }
        header('Location: ' . $target);
        exit;
    }
    if ($wantsJson) {
        json_out(['ok' => false, 'error' => $res['error'], 'csrf' => csrf_token()], 200);
    }
    $error = $res['error'];
    remember_old(['username' => $username]);
}

auth_start('Sign in');
?>
<h2>Welcome back</h2>
<p class="auth-sub">Sign in to your account</p>
<form method="post" data-ajax-login novalidate>
  <div class="stagger" style="display:grid;gap:14px">
    <div class="alert alert-danger" id="loginError" role="alert"<?= $error ? '' : ' hidden' ?>><?= icon('alert-circle', 18) ?><span><?= e($error ?? '') ?></span></div>
    <?= csrf_field() ?>
    <div class="input-group">
      <span class="prefix"><?= icon('user', 18) ?></span>
      <input class="input" id="username" name="username" autocomplete="username" required value="<?= e(old('username')) ?>" placeholder="Username" aria-label="Username" autofocus>
    </div>
    <div class="input-group">
      <span class="prefix"><?= icon('lock', 18) ?></span>
      <input class="input" type="password" id="password" name="password" autocomplete="current-password" required placeholder="Password" aria-label="Password">
      <button type="button" class="icon-btn suffix-btn" data-toggle-password="password" aria-label="Show password" data-tip="Show / hide"><?= icon('eye', 18) ?></button>
    </div>
    <div class="auth-forgot"><a href="<?= e(url('forgot-password.php')) ?>">Forgot password?</a></div>
    <button class="btn btn-primary btn-lg btn-block" type="submit">Sign in</button>
    <div class="auth-divider">New here?</div>
    <a class="btn btn-outline btn-lg btn-block" href="<?= e(url('register.php')) ?>"><?= icon('user', 18) ?>Create resident account</a>
    <details class="demo-pop">
      <summary><?= icon('key', 14) ?>Demo accounts</summary>
      <div class="demo-list">
        <?php foreach ([['captain', 'Captain@2026', 'Captain'], ['secretary', 'Secretary@2026', 'Secretary'], ['juan', 'Resident@2026', 'Resident']] as [$un, $pw, $label]): ?>
          <button type="button" data-demo-user="<?= e($un) ?>" data-demo-pass="<?= e($pw) ?>"><?= e($label) ?>: <code><?= e($un) ?></code> / <code><?= e($pw) ?></code></button>
        <?php endforeach; ?>
        <span>Other residents: maria, pedro, ana, jose, liza</span>
      </div>
    </details>
  </div>
</form>
<script>
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-demo-user]');
  if (!b) return;
  document.getElementById('username').value = b.dataset.demoUser;
  document.getElementById('password').value = b.dataset.demoPass;
  document.getElementById('password').focus();
});
</script>
<?php auth_end();

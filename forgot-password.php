<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/auth_layout.php';

$o = org();
auth_start('Forgot password');
?>
<h2>Reset password</h2>
<p class="auth-sub">Done in person, for your security</p>
<div class="stagger" style="display:grid;gap:12px">
  <div class="list-row"><span class="list-ic"><?= icon('building', 18) ?></span><div class="grow"><strong>Visit <?= e(org_name() === 'AYUDA-CHECK' ? 'the barangay office' : org_name()) ?></strong><small><?= e($o['office_address'] ?: 'Bring one valid ID') ?></small></div></div>
  <div class="list-row"><span class="list-ic"><?= icon('key', 18) ?></span><div class="grow"><strong>Ask the Secretary to reset it</strong><small>You get a temporary password</small></div></div>
  <div class="list-row"><span class="list-ic"><?= icon('lock', 18) ?></span><div class="grow"><strong>Change it after signing in</strong><small>Profile, then Change password</small></div></div>
  <?php if ($o['contact_phone'] || $o['contact_email']): ?>
    <p class="auth-alt"><?= e(implode(' · ', array_filter([$o['contact_phone'], $o['contact_email']]))) ?></p>
  <?php endif; ?>
  <a class="btn btn-outline btn-lg btn-block" href="<?= e(url('login.php')) ?>"><?= icon('arrow-left', 16) ?>Back to sign in</a>
</div>
<?php auth_end();

<?php
/**
 * Organization Settings (Barangay Captain only).
 * The identity of THIS installation: name, municipality, province, official
 * service coverage, contacts and accepted residency documents. Changes are
 * written to activity_logs (audit log) with before/after values.
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('captain');

if (org_table_missing()) {
    page_start(['title' => 'Organization Settings', 'active' => 'organization']);
    echo '<div class="card">' . empty_state('Database upgrade needed', 'Import database/upgrade_v2.sql in phpMyAdmin, then reload.', 'alert-triangle') . '</div>';
    page_end();
    exit;
}

$labels = [
    'org_name' => 'Organization name', 'municipality' => 'Municipality / city', 'province' => 'Province',
    'service_coverage' => 'Service coverage', 'office_address' => 'Office address', 'contact_phone' => 'Phone',
    'contact_email' => 'Email', 'accepted_residency_documents' => 'Residency documents',
];
$current = org(true);
$data = $current;
$errors = [];

if (is_post()) {
    verify_csrf();
    $data = [
        'org_name' => str_limit((string)input('org_name'), 150),
        'municipality' => str_limit((string)input('municipality'), 100),
        'province' => str_limit((string)input('province'), 100),
        'service_coverage' => implode("\n", array_map(fn($x) => str_limit($x, 100), split_list((string)input('service_coverage'), true))),
        'office_address' => str_limit((string)input('office_address'), 255),
        'contact_phone' => str_limit((string)input('contact_phone'), 40),
        'contact_email' => str_limit((string)input('contact_email'), 120),
        'accepted_residency_documents' => implode("\n", array_map(fn($x) => str_limit($x, 120), split_list((string)input('accepted_residency_documents')))),
    ];
    if ($data['org_name'] === '') $errors['org_name'] = 'Enter the organization name.';
    if ($data['municipality'] === '') $errors['municipality'] = 'Enter the municipality or city.';
    if ($data['province'] === '') $errors['province'] = 'Enter the province.';
    if ($data['service_coverage'] === '') $errors['service_coverage'] = 'Add at least one barangay.';
    if ($data['contact_email'] !== '' && !filter_var($data['contact_email'], FILTER_VALIDATE_EMAIL)) $errors['contact_email'] = 'Enter a valid email.';
    if ($data['contact_phone'] !== '' && !preg_match('/^[0-9+\-\s()]{7,40}$/', $data['contact_phone'])) $errors['contact_phone'] = 'Enter a valid phone number.';

    if (!$errors) {
        $changes = [];
        foreach ($labels as $k => $label) {
            $old = trim(str_replace('\\n', "\n", (string)$current[$k]));
            if ($old !== $data[$k]) {
                $changes[] = $label . ': "' . str_limit(str_replace("\n", ', ', $old), 80) . '" → "' . str_limit(str_replace("\n", ', ', $data[$k]), 80) . '"';
            }
        }
        if (!$changes) {
            flash('info', 'No changes to save.');
            redirect('captain/organization.php');
        }
        tx(function () use ($data, $user, $changes) {
            $exists = q_val('SELECT setting_id FROM organization_settings WHERE setting_id = 1' . DB::forUpdate());
            $vals = [$data['org_name'], $data['municipality'], $data['province'], $data['service_coverage'], $data['office_address'] ?: null,
                     $data['contact_phone'] ?: null, $data['contact_email'] ?: null, $data['accepted_residency_documents'] ?: null, (int)$user['user_id'], now()];
            if ($exists) {
                q('UPDATE organization_settings SET org_name = ?, municipality = ?, province = ?, service_coverage = ?, office_address = ?, contact_phone = ?, contact_email = ?, accepted_residency_documents = ?, updated_by = ?, updated_at = ? WHERE setting_id = 1', $vals);
            } else {
                q('INSERT INTO organization_settings (org_name, municipality, province, service_coverage, office_address, contact_phone, contact_email, accepted_residency_documents, updated_by, updated_at, setting_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)', $vals);
            }
            log_activity('organization_updated', 'organization', 1, implode('; ', $changes));
        });
        flash('success', 'Organization settings saved.');
        redirect('captain/organization.php');
    }
}

$history = q_all("SELECT l.*, u.full_name FROM activity_logs l LEFT JOIN users u ON u.user_id = l.user_id WHERE l.action = 'organization_updated' ORDER BY l.created_at DESC, l.log_id DESC LIMIT 8");
$err = fn(string $k) => isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
$cls = fn(string $k) => isset($errors[$k]) ? ' has-error' : '';
$v = fn(string $k) => str_replace('\\n', "\n", (string)$data[$k]);

page_start([
    'title' => 'Organization Settings',
    'subtitle' => 'This installation serves one organization.',
    'active' => 'organization',
]);
?>
<div class="grid grid-main">
  <form class="card" method="post" novalidate>
    <?= csrf_field() ?>
    <?php if ($errors): ?><div class="alert alert-danger shake mb-3"><?= icon('alert-circle', 18) ?><span>Check the highlighted fields.</span></div><?php endif; ?>
    <section class="form-section">
      <h2 class="mb-2">Identity</h2>
      <div class="form-grid">
        <div class="field span-2<?= $cls('org_name') ?>"><label for="org_name">Organization or barangay name<span class="req">*</span></label><input class="input" id="org_name" name="org_name" value="<?= e($v('org_name')) ?>" placeholder="e.g. Barangay San Isidro" data-preview="name"><?= $err('org_name') ?></div>
        <div class="field<?= $cls('municipality') ?>"><label for="municipality">Municipality / city<span class="req">*</span></label><input class="input" id="municipality" name="municipality" value="<?= e($v('municipality')) ?>" data-preview="loc"><?= $err('municipality') ?></div>
        <div class="field<?= $cls('province') ?>"><label for="province">Province<span class="req">*</span></label><input class="input" id="province" name="province" value="<?= e($v('province')) ?>" data-preview="loc"><?= $err('province') ?></div>
      </div>
    </section>
    <section class="form-section">
      <h2 class="mb-2">Service coverage</h2>
      <div class="form-grid">
        <div class="field<?= $cls('service_coverage') ?>"><label for="service_coverage">Barangays served<span class="req">*</span></label><textarea class="textarea" id="service_coverage" name="service_coverage" rows="4" placeholder="One per line" data-preview="cov"><?= e($v('service_coverage')) ?></textarea><?= $err('service_coverage') ?: '<span class="field-hint">Residency checks compare addresses with this list.</span>' ?></div>
        <div class="field"><label for="accepted_residency_documents">Accepted residency documents</label><textarea class="textarea" id="accepted_residency_documents" name="accepted_residency_documents" rows="4" placeholder="One per line"><?= e($v('accepted_residency_documents')) ?></textarea><span class="field-hint">Offered as quick-add when encoding programs.</span></div>
      </div>
    </section>
    <section class="form-section">
      <h2 class="mb-2">Contact</h2>
      <div class="form-grid">
        <div class="field span-2"><label for="office_address">Office address</label><input class="input" id="office_address" name="office_address" value="<?= e($v('office_address')) ?>"></div>
        <div class="field<?= $cls('contact_phone') ?>"><label for="contact_phone">Phone</label><input class="input" id="contact_phone" name="contact_phone" value="<?= e($v('contact_phone')) ?>"><?= $err('contact_phone') ?></div>
        <div class="field<?= $cls('contact_email') ?>"><label for="contact_email">Email</label><input class="input" type="email" id="contact_email" name="contact_email" value="<?= e($v('contact_email')) ?>"><?= $err('contact_email') ?></div>
      </div>
    </section>
    <div class="form-actions"><span class="notice-lock"><?= icon('history', 14) ?>Every change is logged</span><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?>Save Settings</button></div>
  </form>

  <div class="stack">
    <div class="card hero">
      <h3 style="opacity:.85;font-weight:600">Shown on reports and pages</h3>
      <h2 class="mt-2" style="font-size:24px" id="pvName"><?= e(org_name()) ?></h2>
      <p id="pvLoc"><?= e(org_location() ?: 'Municipality, Province') ?></p>
      <div class="row mt-3" id="pvCov"><?php foreach (org_coverage() as $c): ?><span class="badge" style="background:rgba(255,255,255,.16);color:#fff"><?= e($c) ?></span><?php endforeach; ?></div>
    </div>
    <div class="card">
      <h2 class="mb-2">Change history</h2>
      <?php if (!$history): ?><p class="muted">No changes yet.</p><?php endif; ?>
      <?php foreach ($history as $h): ?>
        <div class="list-row"><span class="list-ic"><?= icon('history', 16) ?></span><span class="grow"><strong><?= e($h['full_name'] ?? 'System') ?></strong><small><?= e(fmt_datetime($h['created_at'])) ?></small><small style="white-space:normal"><?= e(str_limit((string)$h['details'], 260)) ?></small></span></div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<script>
(function () {
  var name = document.getElementById('org_name'), mun = document.getElementById('municipality'), prov = document.getElementById('province'), cov = document.getElementById('service_coverage');
  function upd() {
    document.getElementById('pvName').textContent = name.value || 'AYUDA-CHECK';
    document.getElementById('pvLoc').textContent = [mun.value, prov.value].filter(Boolean).join(', ') || 'Municipality, Province';
    var box = document.getElementById('pvCov'); box.innerHTML = '';
    cov.value.split(/[\n,;]+/).map(function (s) { return s.trim(); }).filter(Boolean).forEach(function (c) {
      var b = document.createElement('span'); b.className = 'badge'; b.style.background = 'rgba(255,255,255,.16)'; b.style.color = '#fff'; b.textContent = c; box.appendChild(b);
    });
  }
  [name, mun, prov, cov].forEach(function (i) { i.addEventListener('input', upd); });
})();
</script>
<?php page_end();

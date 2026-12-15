<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('resident');

$id = input_int('id');
$program = find_program($id);
if (!$program || $program['status'] !== 'published') {
    not_found('This program is not available.'); // unapproved programs are never shown to residents
}
$criteria = program_criteria($id);
$docs = program_documents($id);
$state = program_period_state($program);
$mine = q_one('SELECT application_id, status FROM applications WHERE resident_id = ? AND program_id = ?', [(int)$user['user_id'], $id]);

if (is_partial()) {
    partial_head($program['title'], $program['category']);
    echo '<div class="modal-body">';
    echo '<div class="detail-hero mb-3"><div><div class="big-amount">' . e(money($program['amount'])) . '</div><p class="muted tiny">per beneficiary' . ($program['slots'] ? ', ' . (int)$program['slots'] . ' slots' : '') . '</p></div>'
        . '<div style="text-align:right"><p class="muted tiny">Application period</p><strong>' . e(fmt_period($program['start_date'], $program['end_date'])) . '</strong><div class="mt-1">' . program_period_badge($program) . '</div></div></div>';
    echo '<p>' . nl2br(e($program['description'])) . '</p>';
    if ($program['residency_requirement'] !== 'none') {
        echo '<div class="info-note mt-2">' . icon('home-check', 16) . '<span>Residents of ' . e(coverage_text()) . ' only.</span></div>';
    }
    echo '<div class="mt-3">' . render_requirements($criteria, $docs, (string)($program['residency_requirement'] ?? 'none')) . '</div></div>';
    echo '<div class="modal-foot"><button class="btn btn-outline" type="button" data-modal-close>Close</button>';
    if ($mine) {
        echo '<a class="btn btn-primary" href="' . e(url('resident/application.php?id=' . (int)$mine['application_id'])) . '">' . icon('route', 16) . 'Track Application</a>';
    } elseif ($state === 'open') {
        echo '<a class="btn btn-primary" href="' . e(url('resident/apply.php?program=' . $id)) . '">' . icon('send', 16) . 'Apply Now</a>';
    }
    echo '</div>';
    exit;
}

$action = '';
if ($mine) {
    $action = '<a class="btn btn-outline" href="' . e(url('resident/application.php?id=' . (int)$mine['application_id'])) . '">View my application</a>';
} elseif ($state === 'open') {
    $action = '<a class="btn btn-primary" href="' . e(url('resident/apply.php?program=' . $id)) . '">' . icon('send', 16) . 'Apply now</a>';
}

page_start([
    'title' => $program['title'],
    'subtitle' => $program['category'],
    'active' => 'programs',
    'back' => ['resident/programs.php', 'Available programs'],
    'actions' => $action,
]);
?>
<div class="grid grid-main">
  <div class="card">
    <div class="detail-hero">
      <div><div class="row mb-2"><?= program_period_badge($program) ?><?php if ($mine) echo app_status_badge($mine['status']); ?></div><div class="big-amount"><?= e(money($program['amount'])) ?></div><p class="muted">cash assistance per qualified beneficiary</p></div>
      <div style="text-align:right"><p class="muted tiny">Application period</p><strong><?= e(fmt_period($program['start_date'], $program['end_date'])) ?></strong></div>
    </div>
    <hr>
    <h3 class="mb-2">Program description</h3>
    <p><?= nl2br(e($program['description'])) ?></p>
    <?php if ($program['assistance_details']): ?><h3 class="mt-3 mb-2">Assistance details</h3><p><?= nl2br(e($program['assistance_details'])) ?></p><?php endif; ?>
    <h3 class="mt-3 mb-2">Eligibility requirements</h3>
    <?= render_requirements($criteria, $docs, (string)($program['residency_requirement'] ?? 'none')) ?>
    <p class="tiny muted mt-2">Applications are accepted only within the application period.</p>
  </div>
  <aside class="stack">
    <div class="card">
      <h3>How your application is processed</h3>
      <ol class="timeline mt-2">
        <li><span class="tl-dot" style="background:var(--accent);border-color:var(--accent);color:var(--primary);font-size:12px;font-weight:800">1</span><div><strong>Submit and upload</strong><span>Fill in the form and upload clear photos of each document.</span></div></li>
        <li><span class="tl-dot" style="background:var(--accent);border-color:var(--accent);color:var(--primary);font-size:12px;font-weight:800">2</span><div><strong>Automated checks</strong><span>OCR reads your documents. Missing or unclear items are flagged for you to correct.</span></div></li>
        <li><span class="tl-dot" style="background:var(--accent);border-color:var(--accent);color:var(--primary);font-size:12px;font-weight:800">3</span><div><strong>FCFS queue</strong><span>At 100% compliance you get a queue number based on when you first reached 100%.</span></div></li>
        <li><span class="tl-dot" style="background:var(--accent);border-color:var(--accent);color:var(--primary);font-size:12px;font-weight:800">4</span><div><strong>Human verification</strong><span>The Barangay Secretary verifies applications in queue order and endorses qualified ones.</span></div></li>
      </ol>
    </div>
    <?php if ($program['slots']): ?>
      <div class="card tint"><h3><?= (int)$program['slots'] ?> beneficiary slots</h3><p class="muted tiny mt-1">Slots are filled in FCFS order by endorsed applications. Completing your requirements early keeps your place in line.</p></div>
    <?php endif; ?>
  </aside>
</div>
<?php page_end();

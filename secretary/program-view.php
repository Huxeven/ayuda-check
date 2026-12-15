<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('secretary');

$id = input_int('id');
$program = find_program($id) ?? not_found('Program not found.');
$criteria = program_criteria($id);
$docs = program_documents($id);

if (is_post() && input('action') === 'submit') {
    verify_csrf();
    $problems = program_submit_problems($program, $criteria, $docs);
    if (!in_array($program['status'], ['draft', 'returned'], true)) {
        flash('error', 'Only draft or returned programs can be submitted.');
    } elseif ($problems) {
        $_SESSION['_submit_problems'] = $problems;
        flash('warning', 'This program cannot be submitted yet.');
        redirect('secretary/program-form.php?id=' . $id);
    } else {
        tx(function () use ($id, $user, $program) {
            $ts = now();
            q("UPDATE programs SET status = 'pending_approval', submitted_at = ?, updated_at = ? WHERE program_id = ? AND status IN ('draft','returned')", [$ts, $ts, $id]);
            q("INSERT INTO program_reviews (program_id, user_id, action, remarks, created_at) VALUES (?, ?, 'submitted', NULL, ?)", [$id, (int)$user['user_id'], $ts]);
            notify_role('captain', 'Program awaiting your approval', '“' . $program['title'] . '” was submitted by ' . $user['full_name'] . ' for review.', 'captain/review.php?id=' . $id, 'warning');
            log_activity('program_submitted', 'program', $id, $program['title']);
        });
        flash('success', 'Program submitted to the Barangay Captain for approval.');
    }
    redirect('secretary/program-view.php?id=' . $id);
}

$stats = q_one(
    "SELECT COUNT(*) AS total,
            SUM(CASE WHEN status = 'needs_correction' THEN 1 ELSE 0 END) AS correction,
            SUM(CASE WHEN status = 'in_queue' THEN 1 ELSE 0 END) AS queued,
            SUM(CASE WHEN final_result = 'approved' THEN 1 ELSE 0 END) AS approved,
            SUM(CASE WHEN final_result = 'waitlisted' THEN 1 ELSE 0 END) AS waitlisted
       FROM applications WHERE program_id = ?",
    [$id]
);
$editable = in_array($program['status'], ['draft', 'returned'], true);
$actions = '';
if ($editable) {
    $actions .= '<a class="btn btn-outline" href="' . e(url('secretary/program-form.php?id=' . $id)) . '">' . icon('pencil', 16) . 'Edit</a>';
    $actions .= '<form method="post" data-confirm="confirmSubmit">' . csrf_field() . '<input type="hidden" name="action" value="submit"><button class="btn btn-primary" type="submit">' . icon('send', 16) . 'Submit for approval</button></form>';
}

page_start([
    'title' => $program['title'],
    'subtitle' => $program['category'] . ' program encoded by ' . $program['encoded_by_name'] . ' on ' . fmt_date($program['created_at']) . '.',
    'active' => 'programs',
    'back' => ['secretary/programs.php', 'Program management'],
    'actions' => $actions,
]);
?>
<?php if ($program['status'] === 'returned' && $program['captain_remarks']): ?>
  <div class="alert alert-danger mb-3"><?= icon('undo', 18) ?><div><strong>Returned for revision</strong><?= e($program['captain_remarks']) ?></div></div>
<?php elseif ($program['status'] === 'pending_approval'): ?>
  <div class="alert alert-warning mb-3"><?= icon('clock', 18) ?><div><strong>Waiting for the Barangay Captain</strong>Submitted on <?= e(fmt_datetime($program['submitted_at'])) ?>. The program is locked while it is under review.</div></div>
<?php endif; ?>

<div class="grid grid-main">
  <div class="stack">
    <div class="card">
      <div class="detail-hero">
        <div>
          <div class="row mb-2"><?= program_status_badge($program['status']) ?><?php if ($program['status'] === 'published') echo program_period_badge($program); ?></div>
          <div class="big-amount"><?= e(money($program['amount'])) ?></div>
          <p class="muted">per beneficiary<?= $program['slots'] ? ', ' . (int)$program['slots'] . ' slots' : ', no slot limit' ?></p>
        </div>
        <dl class="kv" style="min-width:260px">
          <dt>Application period</dt><dd><?= e(fmt_period($program['start_date'], $program['end_date'])) ?></dd>
          <dt>Approved by</dt><dd><?= e($program['approved_by_name'] ?: '—') ?></dd>
          <dt>Approved on</dt><dd><?= e(fmt_date($program['approved_at'])) ?></dd>
        </dl>
      </div>
      <hr>
      <h3 class="mb-2">Program description</h3>
      <p><?= nl2br(e($program['description'])) ?></p>
      <?php if ($program['assistance_details']): ?><h3 class="mt-3 mb-2">Assistance details</h3><p><?= nl2br(e($program['assistance_details'])) ?></p><?php endif; ?>
      <h3 class="mt-3 mb-2">Eligibility requirements</h3>
      <?= render_requirements($criteria, $docs, (string)($program['residency_requirement'] ?? 'none')) ?>
    </div>
    <?php if ($docs): ?>
    <div class="card card-flush">
      <div class="card-head"><div><h2>OCR checks per document</h2><p>What the automated validation looks for in each upload.</p></div></div>
      <div class="table-wrap"><table class="table stack-sm">
        <thead><tr><th>Document</th><th>Keywords (any one)</th><th>Applicant name must appear</th><th>Details checked</th></tr></thead>
        <tbody><?php foreach ($docs as $d): ?><tr><td data-label="Document" class="cell-title"><?= e($d['document_name']) ?></td><td data-label="Keywords"><?= e($d['keywords'] ?: 'None') ?></td><td data-label="Name check"><?= (int)$d['check_name'] ? '<span class="badge badge-success">Yes</span>' : '<span class="badge badge-neutral">No</span>' ?></td><td data-label="Details checked"><?= ($must = document_detail_requirements($d)) ? e(implode(' · ', $must)) : '<span class="muted">None</span>' ?></td></tr><?php endforeach; ?></tbody>
      </table></div>
    </div>
    <?php endif; ?>
  </div>
  <div class="stack">
    <div class="card">
      <h2 class="mb-2">Approval history</h2>
      <?= render_review_history($id) ?>
    </div>
    <?php if ($program['status'] === 'published'): ?>
    <div class="card">
      <h2 class="mb-2">Applications</h2>
      <dl class="kv">
        <dt>Total received</dt><dd class="num"><?= (int)$stats['total'] ?></dd>
        <dt>Needs correction</dt><dd class="num"><?= (int)$stats['correction'] ?></dd>
        <dt>In FCFS queue</dt><dd class="num"><?= (int)$stats['queued'] ?></dd>
        <dt>Approved beneficiaries</dt><dd class="num"><?= (int)$stats['approved'] ?><?= $program['slots'] ? ' of ' . (int)$program['slots'] : '' ?></dd>
        <dt>Waitlisted</dt><dd class="num"><?= (int)$stats['waitlisted'] ?></dd>
      </dl>
      <a class="btn btn-outline btn-block mt-3" href="<?= e(url('secretary/applications.php?program=' . $id)) ?>"><?= icon('clipboard-list', 16) ?>View applications</a>
    </div>
    <?php endif; ?>
    <?php if ($editable && (int)$stats['total'] === 0): ?>
    <div class="card">
      <h3>Delete this program</h3>
      <p class="muted tiny mt-1">Drafts and returned programs without applications can be deleted.</p>
      <form method="post" action="<?= e(url('secretary/programs.php')) ?>" data-confirm="confirmDelete" class="mt-2">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="program_id" value="<?= $id ?>">
        <button class="btn btn-danger-outline btn-block" type="submit"><?= icon('trash', 16) ?>Delete program</button>
      </form>
    </div>
    <?php endif; ?>
  </div>
</div>

<div class="modal" id="confirmSubmit" aria-hidden="true" role="dialog">
  <div class="modal-panel">
    <div class="modal-head"><div><h2>Submit for Captain approval?</h2><p>The program is locked from editing while under review.</p></div><button class="icon-btn" type="button" data-modal-close aria-label="Close"><?= icon('x', 18) ?></button></div>
    <div class="modal-foot"><button class="btn btn-outline" type="button" data-modal-close>Cancel</button><button class="btn btn-primary" type="button" data-confirm-submit><?= icon('send', 16) ?>Submit for approval</button></div>
  </div>
</div>
<div class="modal" id="confirmDelete" aria-hidden="true" role="dialog">
  <div class="modal-panel">
    <div class="modal-head"><div><h2>Delete “<?= e($program['title']) ?>”?</h2><p>This removes the program, its criteria and its required documents.</p></div><button class="icon-btn" type="button" data-modal-close aria-label="Close"><?= icon('x', 18) ?></button></div>
    <div class="modal-foot"><button class="btn btn-outline" type="button" data-modal-close>Keep program</button><button class="btn btn-danger" type="button" data-confirm-submit><?= icon('trash', 16) ?>Delete program</button></div>
  </div>
</div>
<?php page_end();

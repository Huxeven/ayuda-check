<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('secretary');

// Delete a draft (only drafts/returned programs without applications)
if (is_post() && input('action') === 'delete') {
    verify_csrf();
    $id = input_int('program_id');
    $p = q_one('SELECT * FROM programs WHERE program_id = ?', [$id]);
    if (!$p || !in_array($p['status'], ['draft', 'returned'], true)) {
        flash('error', 'Only draft or returned programs can be deleted.');
    } elseif ((int)q_val('SELECT COUNT(*) FROM applications WHERE program_id = ?', [$id]) > 0) {
        flash('error', 'This program already has applications and cannot be deleted.');
    } else {
        q('DELETE FROM programs WHERE program_id = ?', [$id]);
        log_activity('program_deleted', 'program', $id, $p['title']);
        flash('success', 'Program “' . $p['title'] . '” was deleted.');
    }
    redirect('secretary/programs.php');
}

$search = str_limit((string)input('q'), 80);
$status = (string)input('status');
$where = ['1=1'];
$params = [];
if ($search !== '') {
    $where[] = '(p.title LIKE ? OR p.category LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if (in_array($status, ['draft', 'pending_approval', 'returned', 'published'], true)) {
    $where[] = 'p.status = ?';
    $params[] = $status;
}
$programs = q_all(
    "SELECT p.*,
            (SELECT COUNT(*) FROM eligibility_criteria c WHERE c.program_id = p.program_id) AS criteria_count,
            (SELECT COUNT(*) FROM required_documents d WHERE d.program_id = p.program_id) AS doc_count,
            (SELECT COUNT(*) FROM applications a WHERE a.program_id = p.program_id) AS app_count
       FROM programs p WHERE " . implode(' AND ', $where) . "
      ORDER BY CASE p.status WHEN 'returned' THEN 1 WHEN 'draft' THEN 2 WHEN 'pending_approval' THEN 3 ELSE 4 END,
               COALESCE(p.updated_at, p.created_at) DESC",
    $params
);

page_start([
    'title'    => 'Program management',
    'subtitle' => 'Encode cash assistance programs and submit them to the Barangay Captain for approval. Only approved programs are published to residents.',
    'active'   => 'programs',
    'actions'  => '<a class="btn btn-primary" href="' . e(url('secretary/program-form.php')) . '">' . icon('plus', 18) . 'Encode program</a>',
]);
?>
<form class="toolbar" method="get">
  <label class="search"><?= icon('search', 16) ?><span class="sr-only">Search programs</span><input class="input" type="search" name="q" value="<?= e($search) ?>" placeholder="Search programs"></label>
  <select class="select" name="status" data-autosubmit aria-label="Filter by status">
    <option value="">All statuses</option>
    <?php foreach (['draft' => 'Draft', 'pending_approval' => 'Pending approval', 'returned' => 'Returned for revision', 'published' => 'Published'] as $k => $v): ?>
      <option value="<?= $k ?>"<?= $status === $k ? ' selected' : '' ?>><?= $v ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-outline btn-sm" type="submit">Apply</button>
</form>

<div class="card card-flush">
  <?php if (!$programs): ?>
    <?= empty_state('No programs found', $search || $status ? 'Try a different search or status.' : 'Encode your first cash assistance program to get started.', 'folder', '<a class="btn btn-primary" href="' . e(url('secretary/program-form.php')) . '">' . icon('plus', 16) . 'Encode program</a>') ?>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table stack-sm">
      <thead><tr><th>Program</th><th>Amount</th><th>Application period</th><th class="t-center">Criteria</th><th class="t-center">Documents</th><th>Status</th><th class="t-right">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($programs as $p): ?>
        <tr>
          <td data-label="Program"><span class="cell-title"><?= e($p['title']) ?></span><span class="cell-sub"><?= e($p['category']) ?><?= (int)$p['app_count'] ? ' · ' . (int)$p['app_count'] . ' applications' : '' ?></span></td>
          <td data-label="Amount" class="num"><?= e(money($p['amount'])) ?></td>
          <td data-label="Period"><?= e(fmt_period($p['start_date'], $p['end_date'])) ?><?php if ($p['status'] === 'published'): ?><br><?= program_period_badge($p) ?><?php endif; ?></td>
          <td data-label="Criteria" class="t-center num"><?= (int)$p['criteria_count'] ?></td>
          <td data-label="Documents" class="t-center num"><?= (int)$p['doc_count'] ?></td>
          <td data-label="Status"><?= program_status_badge($p['status']) ?></td>
          <td data-label="" class="t-right">
            <div class="row" style="justify-content:flex-end">
              <a class="btn btn-outline btn-sm" href="<?= e(url('secretary/program-view.php?id=' . (int)$p['program_id'])) ?>"><?= icon('eye', 15) ?>View</a>
              <?php if (in_array($p['status'], ['draft', 'returned'], true)): ?>
                <a class="btn btn-outline btn-sm" href="<?= e(url('secretary/program-form.php?id=' . (int)$p['program_id'])) ?>"><?= icon('pencil', 15) ?>Edit</a>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="table-foot"><span>Showing <?= count($programs) ?> <?= count($programs) === 1 ? 'program' : 'programs' ?></span><span class="notice-lock"><?= icon('lock', 14) ?>Pending and published programs are locked from editing.</span></div>
  <?php endif; ?>
</div>
<?php page_end();

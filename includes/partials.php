<?php
/** Reusable view fragments shared by several role pages. */
declare(strict_types=1);

function program_categories(): array
{
    return ['Financial Assistance', 'Livelihood Assistance', 'Educational Assistance', 'Medical Assistance', 'Social Pension Support', 'Calamity Relief'];
}

/** Common documents offered as one-click presets in the encoder. */
function document_presets(): array
{
    return [
        ['name' => 'Valid ID', 'keywords' => 'republic, philippines, identification, license, card, id no', 'check_name' => 1],
        ['name' => 'Certificate of Indigency', 'keywords' => 'indigency, indigent', 'check_name' => 1, 'details' => [['type' => 'issued_within', 'value' => '180', 'label' => '']]],
        ['name' => 'Proof of Residency', 'keywords' => 'residency, resident, residing', 'check_name' => 1, 'is_residency_proof' => 1],
        ['name' => 'Barangay Clearance', 'keywords' => 'clearance', 'check_name' => 1, 'details' => [['type' => 'issued_within', 'value' => '180', 'label' => '']]],
        ['name' => 'Certificate of Registration', 'keywords' => 'registration, enrolled, semester', 'check_name' => 1, 'details' => [['type' => 'school_year', 'value' => current_school_year(), 'label' => '']]],
        ['name' => 'Certificate of Enrollment', 'keywords' => 'enrollment, enrolment, enrolled', 'check_name' => 1, 'details' => [['type' => 'school_year', 'value' => current_school_year(), 'label' => '']]],
        ['name' => 'Senior Citizen ID', 'keywords' => 'senior, osca, citizen', 'check_name' => 1],
        ['name' => 'PWD ID', 'keywords' => 'pwd, disability, disabled', 'check_name' => 1],
        ['name' => 'Solo Parent ID', 'keywords' => 'solo parent, solo', 'check_name' => 1],
    ];
}

/** Presets plus the accepted residency documents set in Organization Settings. */
function document_presets_with_org(): array
{
    $list = document_presets();
    $names = array_map(fn($p) => mb_strtolower($p['name']), $list);
    foreach (org_residency_documents() as $doc) {
        $i = array_search(mb_strtolower($doc), $names, true);
        if ($i !== false) {
            $list[$i]['is_residency_proof'] = 1;
            continue;
        }
        $words = array_slice(array_filter(preg_split('/[^a-z]+/', mb_strtolower($doc)) ?: [], fn($w) => strlen($w) > 3 && !in_array($w, ['with', 'from', 'current', 'certificate'], true)), 0, 3);
        $list[] = ['name' => $doc, 'keywords' => implode(', ', $words), 'check_name' => 1, 'is_residency_proof' => 1];
        $names[] = mb_strtolower($doc);
    }
    return $list;
}

function render_requirements(array $criteria, array $docs, string $residency = 'none'): string
{
    ob_start(); ?>
    <div class="req-columns">
      <div>
        <h4>Eligibility criteria</h4>
        <?php if (!$criteria && $residency === 'none'): ?><p class="muted tiny">No eligibility criteria were set.</p><?php endif; ?>
        <ul class="check-list">
          <?php foreach ($criteria as $c): ?><li><?= icon('check-circle', 16) ?><span><?= e(criterion_sentence($c)) ?></span></li><?php endforeach; ?>
          <?php if ($residency !== 'none'): ?><li><?= icon('home-check', 16) ?><span>Resident of <?= e(org_configured() ? coverage_text() : 'the service coverage') ?><small class="muted" style="display:block"><?= e(residency_modes()[$residency][0] ?? '') ?>, verified by the Secretary</small></span></li><?php endif; ?>
        </ul>
      </div>
      <div>
        <h4>Required documents</h4>
        <?php if (!$docs): ?><p class="muted tiny">No documents were set.</p><?php endif; ?>
        <ul class="check-list">
          <?php foreach ($docs as $d): ?><li><?= icon('file-text', 16) ?><span><?= e($d['document_name']) ?><?php if (!empty($d['is_residency_proof']) && $residency === 'document'): ?> <span class="badge badge-brand" style="font-size:11px">Residency proof</span><?php endif; ?><?php if (!empty($d['description'])): ?><small class="muted" style="display:block"><?= e($d['description']) ?></small><?php endif; ?><?php if ($must = document_detail_requirements($d)): ?><small class="req-details"><strong>Must show:</strong> <?= e(implode(' · ', $must)) ?></small><?php endif; ?></span></li><?php endforeach; ?>
        </ul>
      </div>
    </div>
    <?php return (string)ob_get_clean();
}

function render_review_history(int $programId): string
{
    $rows = q_all('SELECT r.*, u.full_name, u.role FROM program_reviews r JOIN users u ON u.user_id = r.user_id WHERE r.program_id = ? ORDER BY r.created_at, r.review_id', [$programId]);
    if (!$rows) {
        return '<p class="muted">This program has not been submitted for approval yet.</p>';
    }
    ob_start(); ?>
    <ol class="timeline">
      <?php foreach ($rows as $r):
          $cls = $r['action'] === 'approved' ? 'is-done' : ($r['action'] === 'returned' ? 'is-fail' : 'is-done');
          $label = ['submitted' => 'Submitted for approval', 'approved' => 'Approved and published', 'returned' => 'Returned for revision'][$r['action']];
          ?>
        <li class="<?= $cls ?>">
          <span class="tl-dot"><?= icon($r['action'] === 'returned' ? 'undo' : 'check', 14) ?></span>
          <div>
            <strong><?= e($label) ?></strong>
            <span><?= e($r['full_name']) ?>, <?= e(role_label($r['role'])) ?> · <?= e(fmt_datetime($r['created_at'])) ?></span>
            <?php if ($r['remarks']): ?><p class="mt-1" style="font-size:14px">“<?= e($r['remarks']) ?>”</p><?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ol>
    <?php return (string)ob_get_clean();
}

/** Validation checks table (from recorded rows or a live preview). */
function render_checks_table(array $checks, bool $live = false): string
{
    if (!$checks) {
        return empty_state('No validation results yet', 'Results appear after the application is submitted for automated validation.', 'scan-text');
    }
    ob_start(); ?>
    <div class="table-wrap">
      <table class="table stack-sm">
        <thead><tr><th>Requirement</th><th>What the system found</th><th class="t-right">OCR confidence</th><th>Result</th></tr></thead>
        <tbody>
        <?php foreach ($checks as $c):
            $status = check_display_status($c);
            $label = $live ? $c['label'] : $c['requirement_label'];
            $found = $live ? $c['found'] : $c['found_value'];
            $conf = $live ? $c['confidence'] : $c['ocr_confidence'];
            ?>
          <tr>
            <td data-label="Requirement"><span class="cell-title"><?= e($label) ?></span><span class="cell-sub"><?= ['document' => 'Required document', 'residency' => 'Residency', 'criterion' => 'Eligibility criterion'][$c['check_type']] ?? 'Requirement' ?></span></td>
            <td data-label="Found"><?= e($found ?: '—') ?><span class="cell-sub"><?= e($c['remarks']) ?></span></td>
            <td data-label="OCR confidence" class="t-right num"><?= $conf !== null ? e(pct($conf)) : '<span class="muted">—</span>' ?></td>
            <td data-label="Result"><?= check_status_badge($status, true) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="tiny muted mt-1">“Verified” means verified by automated checks. “Possible match” names are confirmed by the Secretary. Final results always require human verification.</p>
    <?php return (string)ob_get_clean();
}

/** Resident-facing progress timeline for one application. */
function render_app_timeline(array $app): string
{
    $s = $app['status'];
    $submitted = !empty($app['submitted_at']);
    $inQueue = !empty($app['queue_no']);
    $verified = in_array($s, ['approved', 'waitlisted', 'not_endorsed'], true);
    $ver = $verified ? q_one('SELECT * FROM verifications WHERE application_id = ?', [(int)$app['application_id']]) : null;

    $steps = [];
    $steps[] = [$submitted ? 'is-done' : 'is-current', 'Application submitted', $submitted ? fmt_datetime($app['submitted_at']) : 'Complete the form and upload your documents'];
    if ($s === 'needs_correction') {
        $steps[] = ['is-warn', 'Automated compliance check', pct($app['compliance_pct']) . ' of requirements satisfied. Correct the flagged items and resubmit.'];
    } elseif ($s === 'closed_incomplete') {
        $steps[] = ['is-fail', 'Automated compliance check', 'The application period ended before all requirements were satisfied.'];
    } else {
        $steps[] = [$inQueue ? 'is-done' : 'is-pending', 'Automated compliance check', $inQueue ? '100% of requirements satisfied on ' . fmt_datetime($app['compliant_at']) : 'Runs when you submit'];
    }
    $pos = $inQueue && $s === 'in_queue' ? queue_position((int)$app['application_id']) : null;
    $steps[] = [$inQueue ? ($s === 'in_queue' ? 'is-current' : 'is-done') : 'is-pending', 'FCFS verification queue', $inQueue ? 'Queue No. ' . $app['queue_no'] . ($pos ? ', position ' . $pos . ' in line' : '') : 'Only 100% compliant applications enter the queue'];
    $steps[] = [$verified ? ($s === 'not_endorsed' ? 'is-fail' : 'is-done') : 'is-pending', 'Secretary verification', $ver ? 'Verified on ' . fmt_datetime($ver['verified_at']) : 'Human review of your documents'];
    $steps[] = [$verified ? ($s === 'not_endorsed' ? 'is-fail' : 'is-done') : 'is-pending', 'Endorsement', $ver ? decision_label($ver['decision']) : 'Recommendation for approval'];
    $final = match ($s) {
        'approved' => ['is-done', 'Final result: Approved', 'You are on the final beneficiary list.'],
        'waitlisted' => ['is-warn', 'Final result: Waitlisted', 'Endorsed, but all beneficiary slots were filled in FCFS order.'],
        'not_endorsed' => ['is-fail', 'Final result: Not approved', 'See the Secretary’s remarks below.'],
        default => ['is-pending', 'Final result', 'Released after verification'],
    };
    $steps[] = $final;

    ob_start(); ?>
    <ol class="timeline">
      <?php foreach ($steps as [$cls, $title, $sub]): ?>
        <li class="<?= $cls ?>">
          <span class="tl-dot"><?php if (in_array($cls, ['is-done'], true)) echo icon('check', 14); elseif ($cls === 'is-fail') echo icon('x', 14); elseif ($cls === 'is-warn') echo icon('alert-triangle', 13); ?></span>
          <div><strong><?= e($title) ?></strong><span><?= e($sub) ?></span></div>
        </li>
      <?php endforeach; ?>
    </ol>
    <?php return (string)ob_get_clean();
}

/** Document preview modal content for staff and residents. */
function render_document_viewer(array $doc, string $docName, bool $canSee = true, ?array $nameMatch = null, ?array $details = null, ?array $address = null): string
{
    // Name, address and details read from this document, then the full OCR text
    $fieldRows = document_field_rows($nameMatch, $address, $details);
    [$nameLines, $detailLines] = document_field_lines($fieldRows);
    $isPdf = $doc['mime_type'] === 'application/pdf';
    $src = url('file.php?id=' . (int)$doc['app_doc_id']);
    $lines = json_decode((string)$doc['ocr_lines'], true) ?: [];
    $minConf = (float)config('validation.min_confidence', 80);
    ob_start(); ?>
    <div class="grid grid-2" style="gap:18px">
      <div>
        <?php if ($isPdf): ?>
          <iframe src="<?= e($src) ?>" title="<?= e($docName) ?>" style="width:100%;height:420px;border:1px solid var(--border);border-radius:12px"></iframe>
        <?php else: ?>
          <a href="<?= e($src) ?>" target="_blank" rel="noopener"><img src="<?= e($src) ?>" alt="<?= e($docName) ?>" style="width:100%;max-height:440px;object-fit:contain;border:1px solid var(--border);border-radius:12px;background:#F5F8F7"></a>
        <?php endif; ?>
        <p class="tiny muted mt-1"><?= e($doc['original_name']) ?> · <?= e(format_bytes((int)$doc['file_size'])) ?> · SHA-256 <?= e(substr($doc['file_hash'], 0, 12)) ?>…</p>
      </div>
      <div>
        <?= render_document_fields($fieldRows) ?>
        <div class="row-between"><h4>Full text read (OCR)</h4>
          <?php if ($doc['ocr_status'] === 'completed'): ?><span class="badge badge-success">OCR completed</span>
          <?php elseif ($doc['ocr_status'] === 'failed'): ?><span class="badge badge-danger">OCR failed</span>
          <?php else: ?><span class="badge badge-neutral">Not scanned</span><?php endif; ?>
        </div>
        <?php if ($lines): ?>
          <div class="ocr-text mt-1"><?php foreach ($lines as $l): $low = ((float)($l['score'] ?? 0) * 100) < $minConf; $isName = in_array(trim((string)($l['text'] ?? '')), $nameLines, true); $isDetail = !$isName && in_array(trim((string)($l['text'] ?? '')), $detailLines, true); ?><span class="<?= trim(($low ? 'ocr-line-low ' : '') . ($isName ? 'ocr-line-name' : '') . ($isDetail ? 'ocr-line-detail' : '')) ?>" title="Confidence <?= e(number_format((float)($l['score'] ?? 0) * 100, 1)) ?>%"><?= e($l['text'] ?? '') ?></span>
<?php endforeach; ?></div>
          <p class="tiny muted mt-1">Lines highlighted in amber were read with less than <?= e(pct($minConf)) ?> confidence.<?= $nameLines ? ' Green: the name.' : '' ?><?= $detailLines ? ' Blue: the address and details checked.' : '' ?></p>
        <?php elseif ($doc['ocr_status'] === 'failed'): ?>
          <div class="alert alert-warning mt-1"><?= icon('alert-triangle', 16) ?><span><?= e($doc['ocr_error'] ?: 'Text could not be extracted.') ?></span></div>
        <?php else: ?>
          <p class="muted mt-1">No text was extracted yet.</p>
        <?php endif; ?>
        <?php if ($doc['ocr_status'] === 'completed'): ?>
          <div class="mt-2">
            <div class="row-between tiny"><span class="strong">Recognition confidence</span><span class="strong num"><?= e(pct($doc['ocr_confidence'])) ?></span></div>
            <div class="mt-1"><?= progress_bar((float)$doc['ocr_confidence'], (float)$doc['ocr_confidence'] >= $minConf ? 'success' : 'warning') ?></div>
            <dl class="kv mt-2 tiny">
              <dt>Lines recognized</dt><dd><?= (int)$doc['ocr_line_count'] ?></dd>
              <dt>Engine</dt><dd><?= e($doc['ocr_engine'] ?: '—') ?></dd>
              <dt>Processing time</dt><dd><?= $doc['ocr_ms'] ? e(number_format((int)$doc['ocr_ms'] / 1000, 2)) . ' s' : '—' ?></dd>
              <dt>Scanned</dt><dd><?= e(fmt_datetime($doc['ocr_at'])) ?></dd>
            </dl>
          </div>
        <?php endif; ?>
        <div class="info-note mt-2"><?= icon('info', 16) ?><span>OCR only assists reading. It does not approve or reject an application.</span></div>
      </div>
    </div>
    <?php return (string)ob_get_clean();
}

/**
 * Client configuration for the PaddleOCR.js scanner. A local copy under
 * assets/vendor/ (made with tools/vendor-ocr) is preferred, so the demo can
 * run without internet; otherwise the CDN sources from config.php are used.
 */
function ocr_client_config(): array
{
    $c = (array)config('ocr');
    $vendor = __DIR__ . '/../assets/vendor';
    $sources = [];
    if (is_file($vendor . '/paddleocr/paddleocr.bundle.mjs')) {
        $sources[] = asset('vendor/paddleocr/paddleocr.bundle.mjs');
    }
    $sources = array_merge($sources, (array)($c['cdn_sources'] ?? []));
    $models = null;
    if (is_file($vendor . '/models/PP-OCRv5_mobile_det_onnx_infer.tar') && is_file($vendor . '/models/PP-OCRv5_mobile_rec_onnx_infer.tar')) {
        $models = [
            'det' => ['name' => 'PP-OCRv5_mobile_det', 'url' => url('assets/vendor/models/PP-OCRv5_mobile_det_onnx_infer.tar')],
            'rec' => ['name' => 'PP-OCRv5_mobile_rec', 'url' => url('assets/vendor/models/PP-OCRv5_mobile_rec_onnx_infer.tar')],
        ];
    }
    $localPdf = is_file($vendor . '/pdfjs/pdf.min.mjs');
    return [
        'sdkVersion' => $c['sdk_version'] ?? '',
        'sources' => $sources,
        'ortWasm' => is_dir($vendor . '/ort') ? url('assets/vendor/ort/') : ($c['ort_wasm_cdn'] ?? ''),
        'lang' => $c['lang'] ?? 'en',
        'ocrVersion' => $c['ocr_version'] ?? 'PP-OCRv5',
        'models' => $models,
        'pdfjs' => $localPdf ? url('assets/vendor/pdfjs/pdf.min.mjs') : ($c['pdfjs_cdn'] ?? ''),
        'pdfjsWorker' => $localPdf ? url('assets/vendor/pdfjs/pdf.worker.min.mjs') : ($c['pdfjs_worker'] ?? ''),
        'maxPdfPages' => (int)($c['max_pdf_pages'] ?? 2),
        'maxBytes' => (int)config('upload.max_bytes'),
        'minConfidence' => (float)config('validation.min_confidence'),
        'accept' => array_keys((array)config('upload.allowed')),
    ];
}

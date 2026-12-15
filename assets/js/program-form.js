/* Program encoder: dynamic criteria + document rows */
(function () {
  'use strict';
  const FIELDS = window.CRITERIA_FIELDS || {};
  const OPS = window.CRITERIA_OPERATORS || {};
  const BYTYPE = window.OPS_BY_TYPE || {};
  const form = document.getElementById('programForm');
  if (!form) return;
  const critList = document.getElementById('criteriaList');
  const docList = document.getElementById('docList');
  let counter = 1000;

  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function fillOps(select, field, current) {
    const type = (FIELDS[field] || {}).type || 'text';
    const allowed = BYTYPE[type] || [];
    select.innerHTML = allowed.map((k) => '<option value="' + k + '"' + (k === current ? ' selected' : '') + '>' + esc(OPS[k]) + '</option>').join('');
  }
  function valueHint(input, field) {
    const def = FIELDS[field] || {};
    input.type = 'text';
    input.inputMode = (def.type === 'number' || def.type === 'money') ? 'decimal' : 'text';
    input.placeholder = def.type === 'money' ? 'e.g. 10000' : def.type === 'number' ? 'e.g. 18' : (def.options ? def.options.slice(0, 2).join(', ') : 'Value');
    if (def.options) {
      const id = 'opts_' + field;
      if (!document.getElementById(id)) {
        const dl = document.createElement('datalist');
        dl.id = id;
        dl.innerHTML = def.options.map((o) => '<option value="' + esc(o) + '">').join('');
        document.body.appendChild(dl);
      }
      input.setAttribute('list', id);
    } else {
      input.removeAttribute('list');
    }
  }
  function wireCritRow(row) {
    const f = row.querySelector('[data-crit-field]');
    const op = row.querySelector('[data-crit-op]');
    const val = row.querySelector('[data-crit-value]');
    fillOps(op, f.value, op.dataset.current);
    valueHint(val, f.value);
    f.addEventListener('change', () => {
      fillOps(op, f.value);
      valueHint(val, f.value);
      if (f.value === 'barangay' && !val.value) val.value = window.DEFAULT_BARANGAY || '';
    });
  }
  function toggleEmpty() {
    document.getElementById('criteriaEmpty').hidden = critList.querySelectorAll('[data-row]').length > 0;
    document.getElementById('docEmpty').hidden = docList.querySelectorAll('[data-row]').length > 0;
  }
  function addCritRow(field, operator, value) {
    const i = counter++;
    const row = document.createElement('div');
    row.className = 'crit-row';
    row.setAttribute('data-row', '');
    row.innerHTML =
      '<select class="select" name="criteria[' + i + '][field]" data-crit-field aria-label="Field">' +
      Object.keys(FIELDS).map((k) => '<option value="' + k + '"' + (k === field ? ' selected' : '') + '>' + esc(FIELDS[k].label) + '</option>').join('') +
      '</select><select class="select" name="criteria[' + i + '][operator]" data-crit-op data-current="' + esc(operator) + '" aria-label="Operator"></select>' +
      '<input class="input" name="criteria[' + i + '][value]" value="' + esc(value) + '" data-crit-value aria-label="Required value">' +
      '<button class="icon-btn" type="button" data-remove-row aria-label="Remove criterion"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg></button>';
    critList.appendChild(row);
    wireCritRow(row);
    toggleEmpty();
  }
  /* Details to check per document (school year, semester, issue date, expiry, text) */
  const DETAIL_TYPES = window.DETAIL_TYPES || {};
  const detailTpl = document.getElementById('detailRowTpl');
  const docDetailsTpl = document.getElementById('docDetailsTpl');
  const semesterText = { '1': '1st Semester', '2': '2nd Semester', summer: 'Summer' };

  function syncDetailRow(row, fresh) {
    const type = row.querySelector('[data-detail-type]').value;
    const val = row.querySelector('[data-detail-value]');
    const label = row.querySelector('[data-detail-label]');
    val.placeholder = (DETAIL_TYPES[type] || [])[1] || '';
    val.hidden = type === 'not_expired';
    label.hidden = type !== 'text';
    val.inputMode = type === 'issued_within' ? 'numeric' : 'text';
    if (type === 'semester') val.setAttribute('list', 'semesterOptions'); else val.removeAttribute('list');
    if (fresh) {
      val.value = type === 'school_year' ? (window.CURRENT_SCHOOL_YEAR || '') : type === 'issued_within' ? '180' : '';
    }
  }
  function addDetailRow(box, detail) {
    if (!detailTpl || !box) return null;
    const list = box.querySelector('[data-detail-list]');
    if (list.querySelectorAll('[data-detail-row]').length >= 6) { window.Ayuda.toast('Up to 6 details per document.', 'info'); return null; }
    const html = detailTpl.innerHTML.replace(/__I__/g, box.dataset.index).replace(/__J__/g, String(counter++));
    list.insertAdjacentHTML('beforeend', html);
    const row = list.lastElementChild;
    const d = detail || { type: 'school_year' };
    row.querySelector('[data-detail-type]').value = d.type;
    syncDetailRow(row, !detail);
    if (detail) {
      row.querySelector('[data-detail-value]').value = d.type === 'semester' ? (semesterText[d.value] || d.value || '') : (d.value || '');
      row.querySelector('[data-detail-label]').value = d.label || '';
    }
    return row;
  }

  function addDocRow(name, keywords, checkName, proof, details) {
    const i = counter++;
    const row = document.createElement('div');
    row.className = 'doc-row';
    row.setAttribute('data-row', '');
    row.innerHTML =
      '<div class="field"><input class="input" name="docs[' + i + '][name]" value="' + esc(name) + '" placeholder="Document name" aria-label="Document name"></div>' +
      '<input class="input" name="docs[' + i + '][keywords]" value="' + esc(keywords) + '" placeholder="OCR keywords, comma-separated" aria-label="OCR keywords">' +
      '<label class="check tiny" data-tip="Applicant’s name must appear on the file"><input type="checkbox" name="docs[' + i + '][check_name]" value="1"' + (checkName ? ' checked' : '') + '>Name must match</label>' +
      '<label class="check tiny" data-tip="Address on this file is compared with the declared address"><input type="checkbox" name="docs[' + i + '][is_residency_proof]" value="1"' + (proof ? ' checked' : '') + '>Residency proof</label>' +
      '<button class="icon-btn" type="button" data-remove-row aria-label="Remove document"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg></button>' +
      '<input type="hidden" name="docs[' + i + '][description]" value="">' +
      (docDetailsTpl ? docDetailsTpl.innerHTML.replace(/__I__/g, String(i)) : '');
    docList.appendChild(row);
    const box = row.querySelector('[data-doc-details]');
    (details || []).forEach((d) => addDetailRow(box, d));
    toggleEmpty();
    const first = row.querySelector('input');
    if (!name && first) first.focus();
  }

  critList.querySelectorAll('[data-row]').forEach(wireCritRow);
  form.addEventListener('change', (e) => {
    const t = e.target.closest('[data-detail-type]');
    if (t) syncDetailRow(t.closest('[data-detail-row]'), true);
  });

  form.addEventListener('click', (e) => {
    const rm = e.target.closest('[data-remove-row]');
    if (rm) {
      const row = rm.closest('[data-row]');
      row.style.transition = 'opacity .2s, transform .2s';
      row.style.opacity = '0';
      row.style.transform = 'translateX(8px)';
      setTimeout(() => { row.remove(); toggleEmpty(); }, 200);
    }
    if (e.target.closest('[data-add-doc]')) addDocRow('', '', true, false);
    const addDetail = e.target.closest('[data-add-detail]');
    if (addDetail) {
      const row = addDetailRow(addDetail.closest('[data-doc-details]'));
      if (row) row.querySelector('[data-detail-type]').focus();
    }
    const rmDetail = e.target.closest('[data-remove-detail]');
    if (rmDetail) rmDetail.closest('[data-detail-row]').remove();
    const preset = e.target.closest('[data-preset]');
    if (preset) {
      const p = JSON.parse(preset.dataset.preset);
      const exists = Array.from(docList.querySelectorAll('input[name$="[name]"]')).some((i) => i.value.trim().toLowerCase() === p.name.toLowerCase());
      if (exists) { window.Ayuda.toast(p.name + ' is already listed.', 'info'); return; }
      addDocRow(p.name, p.keywords, !!p.check_name, !!p.is_residency_proof, p.details || []);
      window.Ayuda.toast(p.name + ' added.', 'success');
    }
  });

  // "Add criterion" modal
  const mField = document.getElementById('m_field');
  const mOp = document.getElementById('m_op');
  const mVal = document.getElementById('m_val');
  const mHint = document.getElementById('m_hint');
  const mOpts = document.getElementById('m_opts');
  mField.addEventListener('change', () => {
    fillOps(mOp, mField.value);
    const def = FIELDS[mField.value] || {};
    mHint.textContent = def.hint || 'Checked against application entries and OCR-read text.';
    mOpts.innerHTML = (def.options || []).map((o) => '<option value="' + esc(o) + '">').join('');
    mVal.value = mField.value === 'barangay' ? (window.DEFAULT_BARANGAY || '') : '';
    mVal.placeholder = def.type === 'money' ? 'e.g. 10000' : def.type === 'number' ? 'e.g. 18' : 'Enter value';
  });
  document.getElementById('m_add').addEventListener('click', () => {
    if (!mField.value) { mField.focus(); window.Ayuda.toast('Select a field first.', 'warning'); return; }
    if (!mVal.value.trim()) { mVal.focus(); window.Ayuda.toast('Enter the required value.', 'warning'); return; }
    addCritRow(mField.value, mOp.value, mVal.value.trim());
    window.Ayuda.closeModal(document.getElementById('criterionModal'));
    mField.value = ''; mOp.innerHTML = '<option value="">Select operator</option>'; mVal.value = '';
  });

  // Submit for approval (confirmed in modal)
  document.getElementById('confirmSubmitBtn').addEventListener('click', (e) => {
    form.querySelector('input[name="action"]').value = 'submit';
    e.currentTarget.classList.add('is-loading');
    form.submit();
  });
})();

/* Residency requirement: show the proof hint and preset the proof flag */
(function () {
  'use strict';
  const hint = document.getElementById('resDocHint');
  const radios = document.querySelectorAll('input[name="residency_requirement"]');
  if (!hint || !radios.length) return;
  radios.forEach((r) => r.addEventListener('change', () => { hint.hidden = r.value !== 'document' || !r.checked; }));
})();

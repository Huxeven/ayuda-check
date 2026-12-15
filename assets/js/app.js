/* =====================================================================
   AYUDA-CHECK shared UI behaviors (no dependencies)
   ===================================================================== */
(function () {
  'use strict';

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  const baseUrl = () => (document.querySelector('meta[name="base-url"]') || {}).content || '';

  /* ------------------------------------------------------------ API */
  async function api(path, options = {}) {
    const opts = Object.assign({ method: 'GET', headers: {} }, options);
    opts.headers['X-CSRF-Token'] = csrf();
    opts.headers['Accept'] = 'application/json';
    opts.credentials = 'same-origin';
    if (opts.json !== undefined) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(opts.json);
      delete opts.json;
    }
    const res = await fetch(baseUrl() + '/' + path.replace(/^\//, ''), opts);
    let data = null;
    try { data = await res.json(); } catch (e) { /* non-JSON */ }
    if (!res.ok || !data || data.ok === false) {
      const msg = (data && data.error) || ('Request failed (' + res.status + ')');
      const err = new Error(msg);
      err.status = res.status;
      err.data = data;
      throw err;
    }
    return data;
  }

  /* --------------------------------------------------------- toasts */
  function toast(message, type = 'info', timeout = 5200) {
    const stack = $('#toasts');
    if (!stack) return;
    const icons = { success: 'M20 6 9 17l-5-5', error: 'M12 8v4M12 16h.01', warning: 'M12 9v4M12 17h.01', info: 'M12 16v-4M12 8h.01' };
    const el = document.createElement('div');
    el.className = 'toast toast-' + type;
    el.setAttribute('role', 'status');
    el.innerHTML = '<svg class="icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><path d="' + (icons[type] || icons.info) + '"/></svg><span></span><button type="button" class="toast-close" aria-label="Dismiss"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg></button>';
    el.querySelector('span').textContent = message;
    stack.appendChild(el);
    wireToast(el, timeout);
  }
  function wireToast(el, timeout = 5200) {
    const close = () => { el.classList.add('is-leaving'); setTimeout(() => el.remove(), 300); };
    const btn = el.querySelector('.toast-close');
    if (btn) btn.addEventListener('click', close);
    if (timeout) setTimeout(close, timeout);
  }
  $$('#toasts .toast').forEach((t) => wireToast(t));

  /* ------------------------------------------------------- sidebar */
  document.addEventListener('click', (e) => {
    if (e.target.closest('[data-sidebar-toggle]')) document.body.classList.toggle('sidebar-open');
    if (e.target.closest('[data-sidebar-close]')) document.body.classList.remove('sidebar-open');
  });

  /* ----------------------------------------------------- dropdowns */
  document.addEventListener('click', (e) => {
    const toggle = e.target.closest('[data-dropdown-toggle]');
    $$('[data-dropdown].is-open').forEach((d) => {
      if (!toggle || d !== toggle.closest('[data-dropdown]')) {
        d.classList.remove('is-open');
        const t = d.querySelector('[data-dropdown-toggle]');
        if (t) t.setAttribute('aria-expanded', 'false');
      }
    });
    if (toggle) {
      const dd = toggle.closest('[data-dropdown]');
      const open = dd.classList.toggle('is-open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
  });

  /* --------------------------------------------------------- modals */
  let lastFocus = null;
  function openModal(id) {
    const m = document.getElementById(id);
    if (!m) return null;
    lastFocus = document.activeElement;
    m.classList.add('is-open');
    m.setAttribute('aria-hidden', 'false');
    document.body.classList.add('has-modal');
    const f = m.querySelector('[autofocus], input:not([type=hidden]), select, textarea, button');
    if (f) setTimeout(() => f.focus(), 60);
    m.dispatchEvent(new CustomEvent('modal:open'));
    return m;
  }
  function closeModal(m) {
    if (!m) return;
    if (m.dataset.locked === '1') return;
    m.classList.remove('is-open');
    m.setAttribute('aria-hidden', 'true');
    if (!$('.modal.is-open')) document.body.classList.remove('has-modal');
    m.dispatchEvent(new CustomEvent('modal:close'));
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }
  document.addEventListener('click', (e) => {
    const opener = e.target.closest('[data-modal-open]');
    if (opener) {
      e.preventDefault();
      openModal(opener.getAttribute('data-modal-open'));
      return;
    }
    const closer = e.target.closest('[data-modal-close]');
    if (closer) {
      closeModal(closer.closest('.modal'));
      return;
    }
    if (e.target.classList && e.target.classList.contains('modal')) closeModal(e.target);
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      const open = $$('.modal.is-open').pop();
      if (open) closeModal(open);
      $$('[data-dropdown].is-open').forEach((d) => d.classList.remove('is-open'));
    }
  });

  /* Confirm-before-submit: <form data-confirm="modalId"> ... the modal's
     [data-confirm-submit] button submits the form. */
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (form.dataset.confirm && form.dataset.confirmed !== '1') {
      e.preventDefault();
      if (typeof form.reportValidity === 'function' && !form.reportValidity()) return;
      const m = openModal(form.dataset.confirm);
      if (m) {
        m._form = form;
        m.dispatchEvent(new CustomEvent('confirm:prepare', { detail: { form } }));
      }
      return;
    }
    // Prevent double submissions and show loading feedback
    if (form.dataset.submitting === '1') { e.preventDefault(); return; }
    form.dataset.submitting = '1';
    const btn = e.submitter && e.submitter.classList.contains('btn') ? e.submitter : form.querySelector('button[type=submit].btn');
    if (btn) {
      if (btn.name) {
        const hidden = document.createElement('input');
        hidden.type = 'hidden'; hidden.name = btn.name; hidden.value = btn.value;
        form.appendChild(hidden);
      }
      btn.classList.add('is-loading');
    }
  }, true);
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-confirm-submit]');
    if (!b) return;
    const m = b.closest('.modal');
    if (m && m._form) {
      m._form.dataset.confirmed = '1';
      b.classList.add('is-loading');
      if (b.dataset.action && m._form.querySelector('[name="action"]')) {
        m._form.querySelector('[name="action"]').value = b.dataset.action;
      }
      m._form.requestSubmit ? m._form.requestSubmit() : m._form.submit();
    }
  });

  /* --------------------------------------------------------- ripple */
  document.addEventListener('pointerdown', (e) => {
    const btn = e.target.closest('.btn');
    if (!btn || reduceMotion || btn.disabled) return;
    const r = btn.getBoundingClientRect();
    const size = Math.max(r.width, r.height);
    const s = document.createElement('span');
    s.className = 'ripple';
    s.style.width = s.style.height = size + 'px';
    s.style.left = (e.clientX - r.left - size / 2) + 'px';
    s.style.top = (e.clientY - r.top - size / 2) + 'px';
    btn.appendChild(s);
    setTimeout(() => s.remove(), 600);
  });

  /* ----------------------------------------------------- count-up */
  function countUp(el) {
    const target = parseFloat(el.dataset.count);
    if (!isFinite(target)) return;
    const decimals = (el.dataset.count.split('.')[1] || '').length;
    if (reduceMotion || target === 0) { el.textContent = target.toLocaleString(undefined, { minimumFractionDigits: decimals, maximumFractionDigits: decimals }); return; }
    const dur = 900;
    const start = performance.now();
    const step = (t) => {
      const p = Math.min(1, (t - start) / dur);
      const eased = 1 - Math.pow(1 - p, 3);
      el.textContent = (target * eased).toLocaleString(undefined, { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
      if (p < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
  }
  $$('[data-count]').forEach(countUp);

  /* ------------------------------------------------- misc helpers */
  document.addEventListener('change', (e) => {
    const el = e.target.closest('[data-autosubmit]');
    if (el && el.form) el.form.submit();
  });
  document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-toggle-password]');
    if (!t) return;
    const input = document.getElementById(t.getAttribute('data-toggle-password'));
    if (!input) return;
    input.type = input.type === 'password' ? 'text' : 'password';
    t.setAttribute('aria-label', input.type === 'password' ? 'Show password' : 'Hide password');
  });
  document.addEventListener('click', (e) => {
    const p = e.target.closest('[data-print]');
    if (p) { e.preventDefault(); window.print(); }
  });

  /* ---------------------------------------------------------- charts
     <div class="chart" data-chart='{"labels":[...],"values":[...],"unit":"..."}'>
     Pill columns on a hatched full-height track; the peak is darker and
     labelled. Hover/focus tooltips and a table view keep every value reachable. */
  let chartSeq = 0;
  function niceMax(v) {
    if (v <= 4) return Math.max(1, Math.ceil(v));
    const p = Math.pow(10, Math.floor(Math.log10(v)));
    const n = v / p;
    return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * p;
  }
  function svgEl(tag, attrs) {
    const el = document.createElementNS('http://www.w3.org/2000/svg', tag);
    Object.keys(attrs || {}).forEach((k) => el.setAttribute(k, attrs[k]));
    return el;
  }
  function hatchDefs(svg, id) {
    const defs = svgEl('defs');
    const pat = svgEl('pattern', { id, width: 8, height: 8, patternUnits: 'userSpaceOnUse', patternTransform: 'rotate(45)' });
    pat.appendChild(svgEl('rect', { width: 8, height: 8, fill: 'var(--surface)' }));
    pat.appendChild(svgEl('line', { x1: 0, y1: 0, x2: 0, y2: 8, stroke: 'var(--hatch)', 'stroke-width': 3 }));
    defs.appendChild(pat);
    svg.appendChild(defs);
  }
  function renderChart(el) {
    let cfg;
    try { cfg = JSON.parse(el.dataset.chart); } catch (e) { return; }
    const labels = cfg.labels || [];
    const values = (cfg.values || []).map(Number);
    const unit = cfg.unit || '';
    const W = Math.max(300, el.clientWidth || 600);
    const H = cfg.height || 230;
    const pad = { t: 26, r: 4, b: 28, l: 4 };
    const iw = W - pad.l - pad.r;
    const ih = H - pad.t - pad.b;
    const max = niceMax(Math.max(1, ...values));
    const band = iw / Math.max(1, values.length);
    const bw = Math.min(42, Math.max(10, band * 0.62));
    const svg = svgEl('svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'img', 'aria-label': cfg.title || 'Chart' });
    const hid = 'hatch' + (++chartSeq);
    hatchDefs(svg, hid);
    const tip = document.createElement('div');
    tip.className = 'chart-tip';
    const every = Math.ceil(labels.length / Math.max(1, Math.floor(iw / 52)));
    const peak = values.indexOf(Math.max(...values));
    values.forEach((v, i) => {
      const cx = pad.l + band * i + band / 2;
      const x = cx - bw / 2;
      const h = v > 0 ? Math.max(bw, (v / max) * ih) : 0;
      const y = pad.t + ih - h;
      const g = svgEl('g');
      g.appendChild(svgEl('rect', { x, y: pad.t, width: bw, height: ih, rx: bw / 2, fill: 'url(#' + hid + ')' }));
      const bar = svgEl('rect', { x, y, width: bw, height: h, rx: bw / 2, class: 'bar' + (i === peak && v > 0 ? ' is-peak' : '') });
      if (!reduceMotion && h > 0) {
        bar.style.transformOrigin = cx + 'px ' + (pad.t + ih) + 'px';
        bar.animate([{ transform: 'scaleY(0)' }, { transform: 'scaleY(1)' }], { duration: 750, delay: i * 30, easing: 'cubic-bezier(.2,.7,.2,1)', fill: 'backwards' });
      }
      g.appendChild(bar);
      const hit = svgEl('rect', { x: pad.l + band * i, y: pad.t, width: band, height: ih, class: 'bar-hit', tabindex: 0, 'aria-label': labels[i] + ': ' + v + ' ' + unit });
      g.appendChild(hit);
      if (i % every === 0 || i === labels.length - 1) {
        const t = svgEl('text', { x: cx, y: H - 6, 'text-anchor': 'middle', class: 'axis-text' });
        t.textContent = labels[i];
        g.appendChild(t);
      }
      if (i === peak && v > 0) {
        const tw = String(v).length * 7 + 14;
        g.appendChild(svgEl('rect', { x: cx - tw / 2, y: Math.max(0, y - 22), width: tw, height: 18, rx: 9, class: 'peak-tag' }));
        const lab = svgEl('text', { x: cx, y: Math.max(0, y - 22) + 13, 'text-anchor': 'middle', class: 'bar-label' });
        lab.textContent = v.toLocaleString();
        g.appendChild(lab);
      }
      const show = () => {
        bar.classList.add('is-hover');
        tip.innerHTML = '';
        const s = document.createElement('strong'); s.textContent = v.toLocaleString() + (unit ? ' ' + unit : '');
        const l = document.createElement('span'); l.textContent = labels[i];
        tip.appendChild(s); tip.appendChild(l);
        tip.style.left = (cx / W * 100) + '%';
        tip.style.top = (((h > 0 ? y : pad.t + ih) / H) * 100) + '%';
        tip.classList.add('is-visible');
      };
      const hide = () => { bar.classList.remove('is-hover'); tip.classList.remove('is-visible'); };
      hit.addEventListener('pointerenter', show); hit.addEventListener('pointerleave', hide);
      hit.addEventListener('focus', show); hit.addEventListener('blur', hide);
      svg.appendChild(g);
    });
    el.innerHTML = '';
    el.appendChild(svg);
    el.appendChild(tip);
    const det = document.createElement('details');
    det.className = 'chart-table';
    const sum = document.createElement('summary'); sum.textContent = 'View as table';
    const tbl = document.createElement('table'); tbl.className = 'table';
    const thead = document.createElement('thead'); const hr = document.createElement('tr');
    [cfg.xLabel || 'Category', cfg.yLabel || 'Value'].forEach((h) => { const th = document.createElement('th'); th.textContent = h; hr.appendChild(th); });
    thead.appendChild(hr); tbl.appendChild(thead);
    const tb = document.createElement('tbody');
    labels.forEach((l, i) => { const tr = document.createElement('tr'); const a = document.createElement('td'); a.textContent = l; const b = document.createElement('td'); b.textContent = values[i].toLocaleString(); tr.appendChild(a); tr.appendChild(b); tb.appendChild(tr); });
    tbl.appendChild(tb); det.appendChild(sum); det.appendChild(tbl);
    el.appendChild(det);
  }

  /* Half-circle gauge: data-gauge='{"total":10,"parts":[{"value":4,"name":"Approved","cls":"g-fill-2"},...],"center":"41%","caption":"..."}' */
  function renderGauge(el) {
    let cfg;
    try { cfg = JSON.parse(el.dataset.gauge); } catch (e) { return; }
    const W = 280, R = 108, SW = 34, cx = W / 2, cy = 128;
    const svg = svgEl('svg', { viewBox: '0 0 ' + W + ' 150', role: 'img', 'aria-label': cfg.caption || 'Gauge' });
    const hid = 'ghatch' + (++chartSeq);
    hatchDefs(svg, hid);
    const d = 'M ' + (cx - R) + ' ' + cy + ' A ' + R + ' ' + R + ' 0 0 1 ' + (cx + R) + ' ' + cy;
    const len = Math.PI * R;
    svg.appendChild(svgEl('path', { d, fill: 'none', stroke: 'url(#' + hid + ')', 'stroke-width': SW, 'stroke-linecap': 'round' }));
    const total = Math.max(1, Number(cfg.total) || 0);
    let start = 0;
    (cfg.parts || []).forEach((p, i) => {
      const frac = Math.max(0, Number(p.value) || 0) / total;
      if (frac <= 0) return;
      const seg = Math.max(0, frac * len - (i ? 6 : 0));
      const path = svgEl('path', { d, fill: 'none', 'stroke-width': SW, 'stroke-linecap': 'round', class: p.cls || 'g-fill', 'stroke-dasharray': seg + ' ' + (len * 2), 'stroke-dashoffset': -(start + (i ? 6 : 0)) });
      const t = svgEl('title'); t.textContent = (p.name || '') + ': ' + p.value; path.appendChild(t);
      if (!reduceMotion) path.animate([{ strokeDasharray: '0 ' + (len * 2) }, { strokeDasharray: seg + ' ' + (len * 2) }], { duration: 1000, delay: 150 + i * 200, easing: 'cubic-bezier(.2,.7,.2,1)', fill: 'backwards' });
      svg.appendChild(path);
      start += frac * len;
    });
    el.innerHTML = '';
    el.appendChild(svg);
    const c = document.createElement('div');
    c.className = 'gauge-center';
    const s = document.createElement('strong'); s.textContent = cfg.center || '';
    const sp = document.createElement('span'); sp.textContent = cfg.caption || '';
    c.appendChild(s); c.appendChild(sp);
    el.appendChild(c);
  }

  function initCharts() {
    $$('[data-chart]').forEach((el) => requestAnimationFrame(() => renderChart(el)));
    $$('[data-gauge]').forEach((el) => requestAnimationFrame(() => renderGauge(el)));
  }
  let resizeTimer;
  window.addEventListener('resize', () => {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(() => $$('[data-chart]').forEach(renderChart), 200);
  });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initCharts); else initCharts();

  /* --------------------------------------------------------- theme */
  function setTheme(t) {
    document.documentElement.setAttribute('data-theme', t);
    try { localStorage.setItem('ayuda-theme', t); } catch (e) { /* private mode */ }
    document.cookie = 'ayuda_theme=' + t + ';path=/;max-age=31536000;SameSite=Lax';
  }
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-theme-toggle]');
    if (!b) return;
    const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    setTheme(next);
    toast(next === 'dark' ? 'Dark mode on' : 'Light mode on', 'info', 1800);
  });

  /* "/" focuses the search box */
  document.addEventListener('keydown', (e) => {
    if (e.key !== '/' || e.ctrlKey || e.metaKey) return;
    const tag = (document.activeElement && document.activeElement.tagName) || '';
    if (/INPUT|TEXTAREA|SELECT/.test(tag) || (document.activeElement && document.activeElement.isContentEditable)) return;
    const s = $('[data-search]');
    if (s && s.offsetParent !== null) { e.preventDefault(); s.focus(); }
  });

  /* ------------------------------------------- remote popups/drawers
     <a href="page.php?id=1" data-remote="modal|drawer">  loads page.php?id=1&partial=1 */
  document.addEventListener('click', async (e) => {
    const a = e.target.closest('[data-remote]');
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    const box = document.getElementById(a.dataset.remote === 'drawer' ? 'remoteDrawer' : 'remoteModal');
    if (!box) { window.location = a.href; return; }
    const body = box.querySelector('[data-remote-body]');
    body.innerHTML = '<div class="remote-loading"><div class="skeleton skeleton-line" style="width:55%;height:20px"></div><div class="skeleton skeleton-line" style="width:90%"></div><div class="skeleton skeleton-line" style="width:75%"></div><div class="skeleton" style="height:140px;margin-top:16px"></div></div>';
    openModal(box.id);
    try {
      const u = new URL(a.href, window.location.href);
      u.searchParams.set('partial', '1');
      const res = await fetch(u.toString(), { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      body.innerHTML = await res.text();
      $$('[data-count]', body).forEach(countUp);
      $$('[data-tabs]', body).forEach(initTabs);
      const f = body.querySelector('[autofocus]');
      if (f) f.focus();
    } catch (err) {
      body.innerHTML = '<div class="modal-body"><div class="alert alert-danger"><span>Could not open this. Please try again.</span></div></div>';
    }
  });

  /* ------------------------------------------------- inline tabs */
  function initTabs(root) {
    const tabs = $$('[role="tab"]', root);
    tabs.forEach((t) => t.addEventListener('click', () => {
      tabs.forEach((o) => {
        o.setAttribute('aria-selected', o === t ? 'true' : 'false');
        const p = document.getElementById(o.getAttribute('aria-controls'));
        if (p) p.hidden = o !== t;
      });
    }));
  }
  $$('[data-tabs]').forEach(initTabs);

  /* ---------------------------------- AJAX sign-in with a smooth exit */
  const loginForm = $('form[data-ajax-login]');
  if (loginForm) {
    loginForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (loginForm._busy) return;
      loginForm._busy = true;
      const btn = loginForm.querySelector('button[type=submit]');
      const box = $('#loginError');
      btn.classList.add('is-loading');
      try {
        const res = await fetch(loginForm.action || window.location.href, { method: 'POST', body: new FormData(loginForm), credentials: 'same-origin', headers: { Accept: 'application/json' } });
        const data = await res.json();
        if (data.ok) {
          const shell = $('.auth-shell');
          if (shell && !reduceMotion) shell.classList.add('is-leaving');
          setTimeout(() => { window.location = data.redirect; }, reduceMotion ? 0 : 420);
          return;
        }
        if (data.csrf) { $$('input[name="_csrf"]', loginForm).forEach((i) => { i.value = data.csrf; }); }
        box.hidden = false;
        box.querySelector('span').textContent = data.error || 'Sign-in failed.';
        box.classList.remove('shake'); void box.offsetWidth; box.classList.add('shake');
        btn.classList.remove('is-loading');
        loginForm.dataset.submitting = '0';
        loginForm._busy = false;
        const pw = loginForm.querySelector('input[type=password], input[name=password]');
        if (pw) { pw.value = ''; pw.focus(); }
      } catch (err) {
        loginForm.removeAttribute('data-ajax-login');
        loginForm.submit();
      }
    });
  }

  window.Ayuda = { api, toast, openModal, closeModal, csrf, baseUrl, countUp, renderChart };
})();

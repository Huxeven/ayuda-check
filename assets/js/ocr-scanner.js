/* =====================================================================
   AYUDA-CHECK document scanner (PaddleOCR.js)

   Every stage below is tied to a real event - there are no timers:
     1 Uploading document ............ XHR upload progress (bytes sent)
     2 Preparing document ............ OCR model download (bytes) + image/PDF decode
     3 Scanning document ............. image quality analysis + SHA-256 integrity check
     4 Extracting text (PaddleOCR.js)  ocr.predict() on the document
     5 Checking extracted information  confidence computed, result saved to the server
     6 Validating requirements ....... server-side requirement validation (pre-check)
     7 Displaying results ............ results rendered
   Inside a stage with no measurable sub-progress (e.g. predict) the bar
   holds at the stage boundary and only shimmers; it never invents numbers.
   ===================================================================== */
(function () {
  'use strict';
  const CFG = window.AYUDA_OCR || {};
  const APP = window.AYUDA_APP || {};
  const A = window.Ayuda;
  const $ = (id) => document.getElementById(id);
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const svg = (d, s = 16) => '<svg class="icon" width="' + s + '" height="' + s + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + d + '</svg>';
  const IC = {
    check: '<path d="M20 6 9 17l-5-5"/>',
    x: '<path d="M18 6 6 18M6 6l12 12"/>',
    file: '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v5h5"/>',
    upload: '<path d="M4 14.9A7 7 0 1 1 15.7 8h1.8a4.5 4.5 0 0 1 2.5 8.2"/><path d="M12 12v9"/><path d="m16 16-4-4-4 4"/>',
    eye: '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
    refresh: '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
    scan: '<path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M7 12h10"/>',
    alert: '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
    checkCircle: '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
  };

  const STAGES = [
    { key: 'upload', name: 'Uploading', msg: 'Sending your file securely.' },
    { key: 'prepare', name: 'Preparing', msg: 'Loading the OCR engine and the page.' },
    { key: 'scan', name: 'Scanning', msg: 'Checking image quality and the file fingerprint.' },
    { key: 'extract', name: 'Extracting Text', msg: 'PaddleOCR.js is reading the text.' },
    { key: 'check', name: 'Checking Information', msg: 'Saving and checking what was read.' },
    { key: 'validate', name: 'Validating Requirements', msg: 'Comparing with the program requirements.' },
    { key: 'display', name: 'Completed', msg: 'Showing the result.' },
  ];

  /* ============================================================ SHA-256 */
  async function sha256Hex(blob) {
    const buf = await blob.arrayBuffer();
    if (window.crypto && crypto.subtle && window.isSecureContext) {
      const h = await crypto.subtle.digest('SHA-256', buf);
      return Array.from(new Uint8Array(h)).map((b) => b.toString(16).padStart(2, '0')).join('');
    }
    return sha256Fallback(new Uint8Array(buf)); // plain-HTTP LAN access has no crypto.subtle
  }
  function sha256Fallback(bytes) {
    const K = new Uint32Array([0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5, 0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174, 0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da, 0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967, 0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85, 0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070, 0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3, 0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2]);
    const H = new Uint32Array([0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19]);
    const len = bytes.length;
    const padded = new Uint8Array(((len + 9 + 63) >> 6) << 6);
    padded.set(bytes);
    padded[len] = 0x80;
    const bits = len * 8;
    const dv = new DataView(padded.buffer);
    dv.setUint32(padded.length - 4, bits >>> 0);
    dv.setUint32(padded.length - 8, Math.floor(bits / 0x100000000));
    const W = new Uint32Array(64);
    const rotr = (x, n) => (x >>> n) | (x << (32 - n));
    for (let off = 0; off < padded.length; off += 64) {
      for (let i = 0; i < 16; i++) W[i] = dv.getUint32(off + i * 4);
      for (let i = 16; i < 64; i++) {
        const s0 = rotr(W[i - 15], 7) ^ rotr(W[i - 15], 18) ^ (W[i - 15] >>> 3);
        const s1 = rotr(W[i - 2], 17) ^ rotr(W[i - 2], 19) ^ (W[i - 2] >>> 10);
        W[i] = (W[i - 16] + s0 + W[i - 7] + s1) >>> 0;
      }
      let [a, b, c, d, e, f, g, h] = H;
      for (let i = 0; i < 64; i++) {
        const S1 = rotr(e, 6) ^ rotr(e, 11) ^ rotr(e, 25);
        const ch = (e & f) ^ (~e & g);
        const t1 = (h + S1 + ch + K[i] + W[i]) >>> 0;
        const S0 = rotr(a, 2) ^ rotr(a, 13) ^ rotr(a, 22);
        const mj = (a & b) ^ (a & c) ^ (b & c);
        const t2 = (S0 + mj) >>> 0;
        h = g; g = f; f = e; e = (d + t1) >>> 0; d = c; c = b; b = a; a = (t1 + t2) >>> 0;
      }
      H[0] += a; H[1] += b; H[2] += c; H[3] += d; H[4] += e; H[5] += f; H[6] += g; H[7] += h;
    }
    return Array.from(H).map((x) => (x >>> 0).toString(16).padStart(8, '0')).join('');
  }

  /* ========================================================= OCR engine */
  const Engine = {
    instance: null,
    promise: null,
    label: '',
    progressFns: new Set(),
    line(state, text) {
      const el = $('engineLine');
      if (!el) return;
      el.className = 'engine-line is-' + state;
      el.lastElementChild.textContent = text;
    },
    async importSdk() {
      let lastErr = null;
      for (const src of CFG.sources || []) {
        try {
          const mod = await import(src);
          const P = mod.PaddleOCR || (mod.default && mod.default.PaddleOCR);
          if (P) return { P, src };
        } catch (e) {
          lastErr = e;
          console.warn('[AYUDA-CHECK OCR] Could not load', src, e);
        }
      }
      throw new Error('PaddleOCR.js could not be loaded' + (lastErr ? ' (' + lastErr.message + ')' : '') + '. Check the internet connection, or install the offline copy described in tools/README-OCR.md.');
    },
    load(onProgress) {
      if (onProgress) this.progressFns.add(onProgress);
      if (this.instance) return Promise.resolve(this.instance);
      if (this.promise) return this.promise;
      const transfers = new Map();
      const report = () => {
        let loaded = 0, total = 0;
        transfers.forEach((t) => { loaded += t.loaded; total += t.total; });
        this.line('loading', 'Downloading OCR model ' + (loaded / 1048576).toFixed(1) + (total ? ' of ' + (total / 1048576).toFixed(1) : '') + ' MB');
        this.progressFns.forEach((fn) => fn({ loaded, total }));
      };
      // Wrap fetch so model downloads report real byte progress
      const progressFetch = async (input, init) => {
        const res = await fetch(input, init);
        const url = typeof input === 'string' ? input : (input && input.url) || String(input);
        const total = Number(res.headers.get('content-length')) || 0;
        if (!res.ok || !res.body || typeof res.body.getReader !== 'function') return res;
        const reader = res.body.getReader();
        const chunks = [];
        const t = { loaded: 0, total };
        transfers.set(url, t);
        for (;;) {
          const { done, value } = await reader.read();
          if (done) break;
          chunks.push(value);
          t.loaded += value.length;
          report();
        }
        return new Response(new Blob(chunks), { status: res.status, statusText: res.statusText, headers: res.headers });
      };
      this.line('loading', 'Loading PaddleOCR.js...');
      this.promise = (async () => {
        const { P, src } = await this.importSdk();
        const base = { ortOptions: { backend: 'wasm', numThreads: 1 } };
        if (CFG.ortWasm) base.ortOptions.wasmPaths = CFG.ortWasm;
        if (CFG.models) {
          base.textDetectionModelName = CFG.models.det.name;
          base.textDetectionModelAsset = { url: CFG.models.det.url };
          base.textRecognitionModelName = CFG.models.rec.name;
          base.textRecognitionModelAsset = { url: CFG.models.rec.url };
        } else {
          base.lang = CFG.lang || 'en';
          base.ocrVersion = CFG.ocrVersion || 'PP-OCRv5';
        }
        let inst;
        try {
          inst = await P.create(Object.assign({ fetch: progressFetch }, base));
        } catch (e) {
          console.warn('[AYUDA-CHECK OCR] create() with progress fetch failed, retrying with defaults', e);
          const alt = Object.assign({}, base);
          if (!CFG.models) { delete alt.lang; delete alt.ocrVersion; alt.textDetectionModelName = 'PP-OCRv5_mobile_det'; alt.textRecognitionModelName = 'PP-OCRv5_mobile_rec'; }
          inst = await P.create(alt);
        }
        this.instance = inst;
        this.label = 'PaddleOCR.js ' + (CFG.sdkVersion || '') + ', PP-OCRv5 mobile' + (src.startsWith('http') ? '' : ' (local)');
        this.line('ready', 'OCR engine ready');
        return inst;
      })().catch((e) => {
        this.promise = null;
        this.line('error', 'OCR engine unavailable');
        throw e;
      });
      return this.promise;
    },
  };

  /* ======================================================= image input */
  function loadImage(blob) {
    return new Promise((resolve, reject) => {
      const url = URL.createObjectURL(blob);
      const img = new Image();
      img.onload = () => { resolve(img); setTimeout(() => URL.revokeObjectURL(url), 1000); };
      img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('The image could not be opened. It may be damaged or in an unsupported format.')); };
      img.src = url;
    });
  }
  async function toCanvases(file) {
    if (file.type === 'application/pdf') {
      let pdfjs;
      try {
        pdfjs = await import(CFG.pdfjs);
        pdfjs.GlobalWorkerOptions.workerSrc = CFG.pdfjsWorker;
      } catch (e) {
        throw new Error('The PDF reader could not be loaded. Upload a JPG or PNG photo of the document instead.');
      }
      const pdf = await pdfjs.getDocument({ data: await file.arrayBuffer() }).promise;
      const n = Math.min(pdf.numPages, CFG.maxPdfPages || 2);
      const canvases = [];
      for (let i = 1; i <= n; i++) {
        const page = await pdf.getPage(i);
        const v1 = page.getViewport({ scale: 1 });
        const vp = page.getViewport({ scale: Math.min(2.5, 1600 / v1.width) });
        const c = document.createElement('canvas');
        c.width = Math.round(vp.width); c.height = Math.round(vp.height);
        const ctx = c.getContext('2d');
        ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
        await page.render({ canvasContext: ctx, viewport: vp }).promise;
        canvases.push(c);
      }
      return { canvases, pages: pdf.numPages };
    }
    const img = await loadImage(file);
    const max = 2000;
    const s = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
    const c = document.createElement('canvas');
    c.width = Math.round(img.naturalWidth * s); c.height = Math.round(img.naturalHeight * s);
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
    ctx.drawImage(img, 0, 0, c.width, c.height);
    return { canvases: [c], pages: 1 };
  }
  /* Brightness, contrast and sharpness (variance of the Laplacian) */
  function analyzeQuality(canvas) {
    const s = Math.min(1, 640 / Math.max(canvas.width, canvas.height));
    const w = Math.max(8, Math.round(canvas.width * s)), h = Math.max(8, Math.round(canvas.height * s));
    const c = document.createElement('canvas'); c.width = w; c.height = h;
    const ctx = c.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(canvas, 0, 0, w, h);
    const d = ctx.getImageData(0, 0, w, h).data;
    const g = new Float32Array(w * h);
    let sum = 0;
    for (let i = 0, p = 0; i < d.length; i += 4, p++) { const v = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2]; g[p] = v; sum += v; }
    const mean = sum / g.length;
    let varSum = 0;
    for (let p = 0; p < g.length; p++) varSum += (g[p] - mean) * (g[p] - mean);
    let lapSum = 0, lapSq = 0, n = 0;
    for (let y = 1; y < h - 1; y++) {
      for (let x = 1; x < w - 1; x++) {
        const i = y * w + x;
        const l = g[i - w] + g[i + w] + g[i - 1] + g[i + 1] - 4 * g[i];
        lapSum += l; lapSq += l * l; n++;
      }
    }
    const lapMean = lapSum / n;
    return { brightness: mean, contrast: Math.sqrt(varSum / g.length), sharpness: lapSq / n - lapMean * lapMean, width: canvas.width, height: canvas.height };
  }
  function qualityNotes(q) {
    const notes = [];
    if (q.brightness < 70) notes.push('The photo looks dark. Take it in better light.');
    if (q.brightness > 235) notes.push('The photo looks overexposed. Avoid glare and flash.');
    if (q.contrast < 25) notes.push('The text has low contrast against the background.');
    if (q.sharpness < 60) notes.push('The photo looks blurry. Hold the camera steady and focus on the text.');
    return notes;
  }

  /* ========================================================= scanner UI */
  const UI = {
    modal: $('scannerModal'), root: $('scanner'), startTimes: [],
    open(fileName, meta) {
      this.root.className = 'scanner';
      $('scanFileName').textContent = fileName;
      $('scanFileMeta').textContent = meta;
      $('scanBoxes').innerHTML = '';
      $('scanResult').innerHTML = '';
      $('stageList').innerHTML = STAGES.map((s, i) => '<li data-stage="' + i + '"><span class="st-icon">' + svg(IC.check, 13) + '</span><span>' + esc(s.name) + '</span><span class="st-time"></span></li>').join('');
      this.setProgress(0, 'Not started', null, null);
      $('scanStage').textContent = 'Starting';
      $('scanMessage').textContent = '';
      $('scanBadge').textContent = 'Ready';
      this.startTimes = [];
      A.openModal('scannerModal');
    },
    busy(on) {
      this.root.classList.toggle('is-busy', on);
      this.modal.dataset.locked = on ? '1' : '0';
      $('scanClose').disabled = on;
    },
    scanning(on) {
      const doc = $('scanDoc');
      this.root.style.setProperty('--scan-h', Math.max(40, doc.offsetHeight - 4) + 'px');
      this.root.classList.toggle('is-scanning', on);
    },
    preview(node) {
      const doc = $('scanDoc');
      const boxes = $('scanBoxes'), line = $('scanLine');
      doc.innerHTML = '';
      doc.appendChild(node);
      doc.appendChild(boxes);
      doc.appendChild(line);
      requestAnimationFrame(() => this.root.style.setProperty('--scan-h', Math.max(40, doc.offsetHeight - 4) + 'px'));
    },
    /** sub: measured fraction of this stage, or null when it cannot be measured (then no % is shown) */
    stage(i, sub = null, detail) {
      const li = $('stageList').children;
      for (let k = 0; k < li.length; k++) {
        if (k < i) { if (!li[k].classList.contains('is-done')) this.finish(k); }
        else if (k === i) { li[k].classList.add('is-active'); }
      }
      if (!this.startTimes[i]) this.startTimes[i] = performance.now();
      $('scanStage').textContent = STAGES[i].name;
      $('scanMessage').textContent = detail || STAGES[i].msg;
      $('scanBadge').textContent = STAGES[i].name;
      const measured = typeof sub === 'number' && isFinite(sub);
      const f = measured ? Math.max(0, Math.min(1, sub)) : 0;
      this.setProgress((i + f) / STAGES.length, 'Stage ' + (i + 1) + ' of ' + STAGES.length, measured ? Math.round(f * 100) + '%' : null, i);
    },
    finish(i) {
      const li = $('stageList').children[i];
      if (!li) return;
      li.classList.remove('is-active');
      li.classList.add('is-done');
      if (this.startTimes[i]) li.querySelector('.st-time').textContent = ((performance.now() - this.startTimes[i]) / 1000).toFixed(1) + 's';
    },
    fail(i, message) {
      const li = $('stageList').children[i];
      if (li) { li.classList.remove('is-active'); li.classList.add('is-failed'); li.querySelector('.st-icon').innerHTML = svg(IC.x, 13); }
      $('scanStage').textContent = STAGES[i].name + ' stopped';
      $('scanMessage').textContent = message;
      $('scanBadge').textContent = 'Stopped';
      this.root.classList.add('is-failed');
      this.busy(false);
      this.scanning(false);
    },
    /** The bar/ring fill by finished stages; a % appears only for measured work (upload, model download). */
    setProgress(frac, label, measuredText, stageIndex) {
      const pct = Math.round(frac * 100);
      $('scanBar').style.width = pct + '%';
      $('scanBarLabel').textContent = label;
      $('scanBarPct').textContent = measuredText || '';
      $('scanBarWrap').setAttribute('aria-valuenow', String(pct));
      $('scanBarWrap').setAttribute('aria-valuetext', label + (measuredText ? ', ' + measuredText : ''));
      $('ringText').textContent = measuredText || (stageIndex == null ? '' : (stageIndex + 1) + '/' + STAGES.length);
      $('ringFill').style.strokeDashoffset = String(226.2 * (1 - frac));
    },
    boxes(items, w, h) {
      const wrap = $('scanBoxes');
      wrap.innerHTML = '';
      items.slice(0, 120).forEach((it, k) => {
        const poly = it.poly || it.box || [];
        if (!poly.length) return;
        const xs = poly.map((p) => p[0]), ys = poly.map((p) => p[1]);
        const x0 = Math.min(...xs), y0 = Math.min(...ys), x1 = Math.max(...xs), y1 = Math.max(...ys);
        const s = document.createElement('span');
        s.style.left = (x0 / w * 100) + '%'; s.style.top = (y0 / h * 100) + '%';
        s.style.width = ((x1 - x0) / w * 100) + '%'; s.style.height = ((y1 - y0) / h * 100) + '%';
        s.style.animationDelay = (k * 12) + 'ms';
        s.title = it.text + ' (' + (it.score * 100).toFixed(1) + '%)';
        wrap.appendChild(s);
      });
    },
  };
  $('scanClose').addEventListener('click', () => A.closeModal(UI.modal));

  /* ============================================================= cards */
  const cards = Array.from(document.querySelectorAll('[data-doc-card]'));
  const state = new Map();
  cards.forEach((card) => {
    let doc = null;
    try { doc = JSON.parse(card.dataset.doc || 'null'); } catch (e) { /* ignore */ }
    state.set(card, { doc, check: null, file: null });
    renderCard(card);
    wireCard(card);
  });

  function renderCard(card) {
    const st = state.get(card);
    const d = st.doc;
    const badge = card.querySelector('[data-doc-badge]');
    const body = card.querySelector('[data-doc-body]');
    badge.innerHTML = d ? '<span class="badge badge-brand">Uploaded</span>' : '<span class="badge badge-neutral">Missing</span>';
    if (!d) {
      body.innerHTML = '<label class="dropzone" data-browse>' + svg(IC.upload, 26) + '<span><strong>Choose a file</strong> or drag it here</span><small>Clear photo or scan, max ' + (CFG.maxBytes / 1048576).toFixed(0) + ' MB</small></label>';
      return;
    }
    let status = '';
    if (d.ocr_status === 'completed') {
      status = '<span class="badge badge-success">' + svg(IC.check, 13) + 'OCR complete</span><span class="conf-chip">Confidence <b>' + Number(d.confidence).toFixed(1) + '%</b></span>';
    } else if (d.ocr_status === 'failed') {
      status = '<span class="badge badge-danger">' + svg(IC.x, 13) + 'Text not extracted</span>';
    } else {
      status = '<span class="badge badge-warning">' + svg(IC.alert, 13) + 'Not scanned yet</span>';
    }
    if (st.check) {
      status += '<span class="badge badge-' + esc(st.check.tone) + '">' + esc(st.check.status === 'verified' ? 'Verified' : st.check.status_label || st.check.label) + '</span>';
    }
    const thumb = d.mime && d.mime.indexOf('image/') === 0 ? '<img src="' + esc(d.url) + '" alt="">' : svg(IC.file, 22);
    body.innerHTML =
      '<div class="file-row"><div class="file-thumb">' + thumb + '</div><div class="file-info"><strong title="' + esc(d.name) + '">' + esc(d.name) + '</strong><small>' + esc((d.mime || '').replace('image/', '').replace('application/', '').toUpperCase()) + ', ' + esc(d.size_label || '') + '</small></div>' +
      '<a class="icon-btn" href="' + esc(d.url) + '" target="_blank" rel="noopener" aria-label="Preview file">' + svg(IC.eye, 18) + '</a></div>' +
      '<div class="doc-status">' + status + '</div>' +
      (st.check && st.check.status !== 'verified' ? '<p class="tiny muted mt-1">' + esc(st.check.remarks) + '</p>' : '') +
      '<div class="doc-actions">' +
      (d.ocr_status !== 'completed' ? '<button class="btn btn-primary btn-sm" type="button" data-rescan>' + svg(IC.scan, 15) + (d.ocr_status === 'failed' ? 'Scan again' : 'Scan now') + '</button>' : '') +
      '<button class="btn btn-outline btn-sm" type="button" data-browse>' + svg(IC.refresh, 15) + 'Replace</button></div>';
  }

  function wireCard(card) {
    const input = card.querySelector('[data-file-input]');
    card.addEventListener('click', (e) => {
      if (e.target.closest('[data-browse]')) { e.preventDefault(); input.click(); }
      if (e.target.closest('[data-rescan]')) rescan(card);
    });
    input.addEventListener('change', () => {
      if (input.files && input.files[0]) start(card, input.files[0]);
      input.value = '';
    });
    ['dragenter', 'dragover'].forEach((ev) => card.addEventListener(ev, (e) => { e.preventDefault(); card.classList.add('is-drag'); }));
    ['dragleave', 'drop'].forEach((ev) => card.addEventListener(ev, (e) => { e.preventDefault(); card.classList.remove('is-drag'); }));
    card.addEventListener('drop', (e) => {
      const f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
      if (f) start(card, f);
    });
  }

  function validateFile(file) {
    if ((CFG.accept || []).indexOf(file.type) === -1) return 'Only JPG, PNG, WEBP images and PDF files are accepted.';
    if (file.size > CFG.maxBytes) return 'This file is ' + (file.size / 1048576).toFixed(1) + ' MB. The limit is ' + (CFG.maxBytes / 1048576).toFixed(0) + ' MB.';
    if (file.size === 0) return 'The file is empty.';
    return null;
  }
  function fileMeta(file) {
    const type = (file.type || 'file').replace('image/', '').replace('application/', '').toUpperCase();
    const size = file.size >= 1048576 ? (file.size / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(file.size / 1024)) + ' KB';
    return type + ', ' + size;
  }

  let running = false;
  function start(card, file) {
    if (running) { A.toast('Please wait for the current document to finish scanning.', 'warning'); return; }
    const problem = validateFile(file);
    if (problem) { A.toast(problem, 'error'); return; }
    process(card, file, false);
  }
  async function rescan(card) {
    if (running) return;
    const d = state.get(card).doc;
    if (!d) return;
    let file = state.get(card).file;
    if (!file) {
      try {
        const res = await fetch(d.url, { credentials: 'same-origin' });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const blob = await res.blob();
        file = new File([blob], d.name, { type: d.mime });
      } catch (e) {
        A.toast('The stored file could not be opened. Upload it again.', 'error');
        return;
      }
    }
    process(card, file, true);
  }

  /* ============================================================ pipeline */
  async function process(card, file, alreadyUploaded) {
    running = true;
    activeCard = card;
    const st = state.get(card);
    st.file = file;
    const docName = card.dataset.name;
    UI.open(file.name, docName + ', ' + fileMeta(file));
    UI.busy(true);
    let i = 0;
    let doc = st.doc;
    let localUrl = null;
    try {
      // Show the original right away (images) while uploading
      if (file.type.indexOf('image/') === 0) {
        localUrl = URL.createObjectURL(file);
        const img = new Image(); img.src = localUrl; img.alt = docName;
        UI.preview(img);
      }

      /* 1. Upload ------------------------------------------------- */
      i = 0;
      if (alreadyUploaded && doc) {
        UI.stage(0, null, 'Using the file you already uploaded.');
      } else {
        UI.stage(0, null);
        doc = await uploadFile(file, card.dataset.req, (f) => UI.stage(0, f, 'Sending your file securely.'));
        doc.ocr_status = 'pending';
        st.doc = doc; st.check = null;
        renderCard(card);
      }
      UI.finish(0);

      /* 2. Prepare: OCR engine + decode --------------------------- */
      i = 1;
      UI.stage(1, null);
      const engine = await Engine.load(({ loaded, total }) => {
        if (total) UI.stage(1, loaded / total, 'Downloading the OCR model: ' + (loaded / 1048576).toFixed(1) + ' of ' + (total / 1048576).toFixed(1) + ' MB (first time only)');
        else UI.stage(1, null, 'Downloading the OCR model: ' + (loaded / 1048576).toFixed(1) + ' MB (first time only)');
      });
      UI.stage(1, null, file.type === 'application/pdf' ? 'Rendering the PDF pages.' : 'Preparing the page.');
      const { canvases, pages } = await toCanvases(file);
      const shown = canvases[0];
      shown.style.maxWidth = '100%'; shown.style.maxHeight = '400px';
      UI.preview(shown);
      UI.finish(1);

      /* 3. Scan: quality analysis + integrity --------------------- */
      i = 2;
      UI.stage(2, null);
      UI.scanning(true);
      const quality = analyzeQuality(canvases[0]);
      quality.pages = pages;
      UI.stage(2, null, 'Checking the file fingerprint.');
      const hash = await sha256Hex(file);
      if (hash !== doc.sha256) throw new Error('The scanned file does not match the uploaded file. Upload it again.');
      UI.finish(2);

      /* 4. Extract text with PaddleOCR.js ------------------------- */
      i = 3;
      UI.stage(3, null, 'PaddleOCR.js is reading the text' + (canvases.length > 1 ? ' (' + canvases.length + ' pages)' : '') + '.');
      await new Promise((r) => requestAnimationFrame(() => setTimeout(r, 0))); // let the UI paint before inference
      const t0 = performance.now();
      const results = await engine.predict(canvases.length === 1 ? canvases[0] : canvases, { textRecScoreThresh: 0 });
      const ms = Math.round(performance.now() - t0);
      const pageResults = Array.isArray(results) ? results : [results];
      const items = [];
      pageResults.forEach((r) => (r && r.items ? r.items : []).forEach((it) => {
        const text = String(it.text != null ? it.text : (it.rec_text || '')).trim();
        const score = Number(it.score != null ? it.score : it.rec_score);
        if (text && isFinite(score)) items.push({ text, score, poly: it.poly });
      }));
      const runtime = pageResults[0] && pageResults[0].runtime;
      if (pageResults[0] && pageResults[0].items) {
        UI.boxes(pageResults[0].items.map((it) => ({ text: String(it.text || ''), score: Number(it.score) || 0, poly: it.poly })), canvases[0].width, canvases[0].height);
      }
      UI.scanning(false);
      UI.finish(3);

      /* 5. Check extracted information + save --------------------- */
      i = 4;
      UI.stage(4, null);
      let chars = 0, weighted = 0;
      items.forEach((it) => { chars += it.text.length; weighted += it.score * it.text.length; });
      const confidence = chars ? (weighted / chars) * 100 : 0;
      UI.stage(4, null, items.length ? 'Read ' + items.length + ' lines (' + chars + ' characters). Saving.' : 'No text was detected. Saving the result.');
      const engineLabel = Engine.label + (runtime && runtime.recProvider ? ', ' + runtime.recProvider : '');
      const payload = {
        doc_id: doc.id,
        sha256: hash,
        status: items.length ? 'completed' : 'failed',
        lines: items.map((it) => ({ text: it.text, score: Math.round(it.score * 10000) / 10000 })),
        engine: engineLabel,
        ms,
        quality,
        error: items.length ? null : 'No text was detected on the document.',
      };
      const saved = await A.api('api/save-ocr.php', { method: 'POST', json: payload });
      doc.ocr_status = saved.ocr.status;
      doc.confidence = saved.ocr.confidence;
      st.check = { status: saved.check.status, label: saved.check.label, status_label: saved.check.label, tone: saved.check.tone, remarks: saved.check.remarks };
      renderCard(card);
      UI.finish(4);

      /* 6. Validate requirements (server) ------------------------- */
      i = 5;
      UI.stage(5, null);
      const pre = await refreshSummary();
      UI.finish(5);

      /* 7. Display results ---------------------------------------- */
      i = 6;
      UI.stage(6, null);
      showResult({ saved, items, confidence, ms, quality, pre, docName });
      UI.finish(6);
      UI.setProgress(1, 'Completed', null, null);
      $('ringText').innerHTML = svg(saved.ocr.status === 'completed' ? IC.check : IC.alert, 22);
      $('scanStage').textContent = saved.ocr.status === 'completed' ? 'Completed' : 'Text could not be read';
      $('scanMessage').textContent = saved.ocr.status === 'completed' ? (ms / 1000).toFixed(1) + ' s, ' + confidence.toFixed(1) + '% average confidence' : 'Upload a clearer photo or scan.';
      $('scanBadge').textContent = saved.check.passed ? 'Verified' : 'Needs attention';
      UI.root.classList.add(saved.ocr.status === 'completed' ? 'is-complete' : 'is-failed');
      UI.busy(false);
    } catch (err) {
      console.error('[AYUDA-CHECK OCR]', err);
      const msg = err && err.message ? err.message : String(err);
      UI.fail(i, msg);
      // Record a genuine OCR failure (engine error / unreadable input) on the server
      if (i >= 1 && i <= 3 && doc && doc.id && st.file) {
        try {
          const hash = await sha256Hex(st.file);
          if (hash === doc.sha256 && i === 3) {
            await A.api('api/save-ocr.php', { method: 'POST', json: { doc_id: doc.id, sha256: hash, status: 'failed', lines: [], engine: Engine.label || 'PaddleOCR.js', ms: 0, quality: {}, error: 'OCR processing failed: ' + msg.slice(0, 180) } });
            doc.ocr_status = 'failed';
            renderCard(card);
            refreshSummary();
          }
        } catch (e) { /* the warning below still explains what happened */ }
      }
      showFailure(i, msg, card);
    } finally {
      running = false;
      if (localUrl) setTimeout(() => URL.revokeObjectURL(localUrl), 4000);
    }
  }

  function uploadFile(file, reqId, onProgress) {
    return new Promise((resolve, reject) => {
      const fd = new FormData();
      fd.append('application_id', APP.id);
      fd.append('req_doc_id', reqId);
      fd.append('file', file, file.name);
      const xhr = new XMLHttpRequest();
      xhr.open('POST', A.baseUrl() + '/api/upload.php');
      xhr.setRequestHeader('X-CSRF-Token', A.csrf());
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.upload.onprogress = (e) => { if (e.lengthComputable) onProgress(e.loaded / e.total); };
      xhr.onload = () => {
        let data = null;
        try { data = JSON.parse(xhr.responseText); } catch (e) { /* ignore */ }
        if (xhr.status >= 200 && xhr.status < 300 && data && data.ok) resolve(data.document);
        else reject(new Error((data && data.error) || 'Upload failed (HTTP ' + xhr.status + ').'));
      };
      xhr.onerror = () => reject(new Error('Network error while uploading. Check your connection and try again.'));
      xhr.send(fd);
    });
  }

  function showResult({ saved, items, confidence, ms, quality, docName }) {
    const ok = saved.check.passed;
    const read = saved.ocr.status === 'completed';
    const minConf = CFG.minConfidence || 80;
    const notes = qualityNotes(quality);
    let html = '';
    if (read && ok) {
      html += '<div class="success-burst"><svg class="success-check" viewBox="0 0 52 52"><circle cx="26" cy="26" r="24"/><path d="m15 27 7 7 15-15"/></svg><div><strong>' + esc(docName) + ' passed</strong><p class="tiny muted">' + confirmNote(saved) + '</p></div></div>';
    } else {
      html += '<div class="alert alert-warning">' + svg(IC.alert, 18) + '<div><strong>' + (read ? 'Needs attention' : 'Could not read this document') + '</strong>' + esc(saved.check.remarks) + '</div></div>';
    }
    html += '<ul class="result-list">';
    html += '<li>' + svg(read ? IC.checkCircle : IC.x, 16) + (read ? items.length + ' lines read' : 'No text found') + '</li>';
    if (read) html += '<li>' + svg(confidence >= minConf ? IC.checkCircle : IC.alert, 16) + 'Confidence <b>&nbsp;' + confidence.toFixed(1) + '%</b>&nbsp;<span class="muted">(min ' + minConf + '%)</span></li>';
    html += '<li>' + svg(ok ? IC.checkCircle : IC.alert, 16) + esc(saved.check.label) + '</li>';
    html += '</ul>';
    // Name, address and details read from the document (rendered by the server, same as the Secretary's view)
    if (read && saved.fields_html) html += saved.fields_html;
    if (notes.length && !ok) html += '<div class="info-note mt-2">' + svg(IC.alert, 16) + '<span>' + notes.map(esc).join(' ') + '</span></div>';
    if (read) {
      const nameLines = (saved.field_lines && saved.field_lines[0]) || [];
      const detailLines = (saved.field_lines && saved.field_lines[1]) || [];
      html += '<details class="mt-2"' + (saved.fields_html ? '' : ' open') + '><summary class="tiny strong" style="cursor:pointer;color:var(--text-2)">Full text read (OCR)</summary><div class="ocr-text mt-1">' +
        items.map((it) => '<span class="' + [it.score * 100 < minConf ? 'ocr-line-low' : '', nameLines.indexOf(it.text.trim()) !== -1 ? 'ocr-line-name' : (detailLines.indexOf(it.text.trim()) !== -1 ? 'ocr-line-detail' : '')].join(' ').trim() + '" title="' + (it.score * 100).toFixed(1) + '%">' + esc(it.text) + '</span>').join('\n') + '</div></details>';
    }
    html += '<p class="tiny muted mt-2">OCR assists validation only. It never approves.</p>';
    html += '<div class="row mt-2" style="justify-content:flex-end">' + (!ok ? '<button class="btn btn-outline btn-sm" type="button" data-scan-replace>' + svg(IC.upload, 15) + 'Replace File</button>' : '') + '<button class="btn btn-primary btn-sm" type="button" data-scan-done>Done</button></div>';
    $('scanResult').innerHTML = html;
    wireResultButtons();
  }

  /** Subtitle under "… passed": what the Secretary still has to confirm, if anything. */
  function confirmNote(saved) {
    const n = saved.name && saved.name.status === 'possible';
    const d = saved.details && saved.details.status === 'possible';
    return n && d ? 'The Secretary will confirm the name and details' : n ? 'The Secretary will confirm the name' : d ? 'The Secretary will confirm the details' : 'Automated document check';
  }

  function showFailure(stageIndex, msg, card) {
    const canRetry = stageIndex >= 1;
    $('scanResult').innerHTML =
      '<div class="alert alert-warning">' + svg(IC.alert, 18) + '<div><strong>' + esc(STAGES[stageIndex].name) + ' stopped</strong>' + esc(msg) + '</div></div>' +
      '<p class="tiny muted mt-2">Nothing was marked as verified.' + (stageIndex >= 1 ? ' Your file is saved.' : '') + '</p>' +
      '<div class="row mt-2" style="justify-content:flex-end"><button class="btn btn-outline btn-sm" type="button" data-scan-replace>' + svg(IC.upload, 15) + 'Replace File</button>' +
      (canRetry ? '<button class="btn btn-primary btn-sm" type="button" data-scan-retry>' + svg(IC.refresh, 15) + 'Retry Scan</button>' : '<button class="btn btn-primary btn-sm" type="button" data-scan-done>Close</button>') + '</div>';
    wireResultButtons(card);
  }

  let activeCard = null;
  function wireResultButtons(card) {
    const r = $('scanResult');
    r.querySelectorAll('[data-scan-done]').forEach((b) => b.addEventListener('click', () => A.closeModal(UI.modal)));
    r.querySelectorAll('[data-scan-replace]').forEach((b) => b.addEventListener('click', () => {
      A.closeModal(UI.modal);
      if (activeCard) activeCard.querySelector('[data-file-input]').click();
    }));
    r.querySelectorAll('[data-scan-retry]').forEach((b) => b.addEventListener('click', () => { if (activeCard) rescan(activeCard); }));
  }
  document.addEventListener('click', (e) => {
    const c = e.target.closest('[data-doc-card]');
    if (c) activeCard = c;
  }, true);

  /* =========================================================== summary */
  async function refreshSummary() {
    const body = $('summaryBody');
    let data;
    try {
      data = await A.api('api/precheck.php?id=' + encodeURIComponent(APP.id));
    } catch (e) {
      body.innerHTML = '<div class="alert alert-warning">' + svg(IC.alert, 16) + '<span>' + esc(e.message) + '</span></div>';
      throw e;
    }
    const d = data.documents;
    const tone = data.full ? 'success' : data.pct >= 50 ? 'warning' : 'danger';
    let html = '<dl class="kv">' +
      '<dt>Documents uploaded</dt><dd>' + d.uploaded + ' of ' + d.required + '</dd>' +
      '<dt>Missing documents</dt><dd>' + d.missing + '</dd>' +
      '<dt>OCR processed</dt><dd>' + d.ocr_processed + ' of ' + d.required + '</dd>' +
      '<dt>Average OCR confidence</dt><dd>' + (d.avg_confidence != null ? d.avg_confidence.toFixed(1) + '%' : '—') + '</dd></dl>' +
      '<div class="row-between mt-3"><span class="strong">Requirements satisfied</span><span class="strong num">' + Number(data.pct).toFixed(data.pct % 1 ? 1 : 0) + '% (' + data.passed + ' of ' + data.total + ')</span></div>' +
      '<div class="progress tone-' + tone + ' mt-1"><span style="--w:' + data.pct + '%"></span></div>' +
      '<div class="divider-label">Requirement checks</div><div class="stack" style="gap:8px">';
    data.checks.forEach((c) => {
      html += '<div class="row-between" style="gap:8px;align-items:flex-start"><span class="tiny" style="flex:1;min-width:0">' + esc(c.label) + (c.passed ? '' : '<span class="muted" style="display:block">' + esc(c.remarks) + '</span>') + '</span><span class="badge badge-' + esc(c.tone) + '">' + esc(c.passed ? 'Verified' : c.status_label) + '</span></div>';
    });
    html += '</div><p class="tiny muted mt-3">' + (data.full ? 'Everything checks out. Submit to enter the FCFS verification queue.' : 'Only applications with exactly 100% compliance enter the FCFS queue.') + '</p>';
    body.innerHTML = html;
    // Push document checks back into the cards
    data.checks.filter((c) => c.type === 'document').forEach((c) => {
      const card = cards.find((k) => String(k.dataset.req) === String(c.req_doc_id));
      if (!card) return;
      const st = state.get(card);
      if (st.doc) { st.check = c; renderCard(card); }
    });
    window.__AYUDA_PRECHECK = data;
    return data;
  }

  // Confirmation modal summary
  const confirmModal = $('confirmSubmission');
  if (confirmModal) {
    confirmModal.addEventListener('confirm:prepare', async () => {
      $('csDocs').textContent = '...'; $('csPct').textContent = '...';
      try {
        const data = await refreshSummary();
        $('csDocs').textContent = data.documents.uploaded + ' of ' + data.documents.required;
        $('csPct').textContent = Number(data.pct).toFixed(data.pct % 1 ? 1 : 0) + '%';
        $('csNote').textContent = data.full
          ? 'All requirements are satisfied. Submitting records the time you first reached 100%, which sets your FCFS order.'
          : 'Not all requirements are satisfied yet. You can still submit; the application will be marked “needs correction” and stay outside the FCFS queue until you fix it.';
      } catch (e) { $('csNote').textContent = e.message; }
    });
  }

  refreshSummary().catch(() => {});
  // Warm up: if any document still needs scanning, start loading the engine in the background
  if (Array.from(state.values()).some((s) => s.doc && s.doc.ocr_status !== 'completed')) {
    Engine.line('idle', 'Some documents still need scanning');
  }
})();

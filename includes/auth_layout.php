<?php
/** Split-card layout for sign-in, registration and password help. */

function auth_illustration(): string
{
    // Original artwork: a document being scanned, a verified check and a queue ticket.
    return <<<SVG
<svg class="auth-illus" viewBox="0 0 380 270" fill="none" aria-hidden="true">
  <ellipse cx="190" cy="252" rx="150" ry="12" fill="rgba(2,30,22,.28)"/>
  <g class="float-a">
    <rect x="18" y="120" width="104" height="70" rx="16" fill="#fff" opacity=".96"/>
    <text x="34" y="146" font-family="Plus Jakarta Sans, sans-serif" font-size="11" font-weight="700" fill="#77827D">QUEUE NO.</text>
    <text x="34" y="176" font-family="Plus Jakarta Sans, sans-serif" font-size="28" font-weight="800" fill="#075C45">#01</text>
    <circle cx="104" cy="134" r="6" fill="#22966B"/>
  </g>
  <g class="float-b">
    <rect x="112" y="16" width="168" height="222" rx="20" fill="#fff"/>
    <rect x="112" y="16" width="168" height="44" rx="20" fill="#0B7653"/>
    <rect x="112" y="40" width="168" height="20" fill="#0B7653"/>
    <rect x="128" y="30" width="78" height="10" rx="5" fill="#BFF5DA"/>
    <rect x="128" y="78" width="132" height="9" rx="4.5" fill="#E2F3EA"/>
    <rect x="128" y="98" width="108" height="9" rx="4.5" fill="#E2F3EA"/>
    <rect x="128" y="118" width="124" height="9" rx="4.5" fill="#E2F3EA"/>
    <rect x="128" y="138" width="90" height="9" rx="4.5" fill="#E2F3EA"/>
    <rect x="128" y="158" width="118" height="9" rx="4.5" fill="#E2F3EA"/>
    <rect x="128" y="190" width="60" height="26" rx="13" fill="#064E3B"/>
    <g class="scanline"><rect x="118" y="72" width="156" height="3" rx="1.5" fill="#36D399"/><rect x="118" y="52" width="156" height="20" fill="url(#scanfade)"/></g>
  </g>
  <g class="float-c">
    <circle cx="300" cy="196" r="34" fill="#fff"/>
    <circle cx="300" cy="196" r="24" fill="#22966B"/>
    <path d="m289 196 8 8 15-16" stroke="#fff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
  </g>
  <g class="float-a">
    <circle cx="318" cy="64" r="24" fill="rgba(255,255,255,.16)"/>
    <text x="318" y="72" text-anchor="middle" font-family="Plus Jakarta Sans, sans-serif" font-size="22" font-weight="800" fill="#fff">₱</text>
  </g>
  <defs><linearGradient id="scanfade" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#36D399" stop-opacity="0"/><stop offset="1" stop-color="#36D399" stop-opacity=".35"/></linearGradient></defs>
</svg>
SVG;
}

function auth_start(string $title, bool $wide = false, string $headline = '', string $sub = ''): void
{
    html_head($title, 'auth-page');
    $headline = $headline ?: 'Cash assistance, checked <span class="underline">fairly.<svg viewBox="0 0 120 14" preserveAspectRatio="none"><path d="M2 10 C 30 2, 70 2, 118 9"/></svg></span>';
    $sub = $sub ?: 'Apply, upload your documents and track every step.';
    ?>
<div class="auth-tools"><?= theme_toggle() ?></div>
<main class="auth-shell<?= $wide ? ' is-wide' : '' ?>">
  <section class="auth-art" aria-hidden="true">
    <div>
      <h1><?= $headline ?></h1>
      <p><?= e($sub) ?></p>
    </div>
    <?= auth_illustration() ?>
  </section>
  <section class="auth-form">
    <div class="auth-logo"><?= brand_mark(40) ?><span>AYUDA-CHECK</span></div>
<?php
}

function auth_end(): void
{
    echo '</section></main>';
    render_toasts();
    echo '<script src="' . e(asset('js/app.js')) . '"></script></body></html>';
    clear_old();
}

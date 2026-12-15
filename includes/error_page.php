<?php
/** Minimal standalone error page (403 / 404 / 500). Expects $title and optional $message. */
$message = $message ?? 'Something went wrong.';
$home = function_exists('current_user') && current_user() ? url(home_for_role(current_user()['role'])) : url('login.php');
$theme = function_exists('saved_theme') ? saved_theme() : '';
?><!doctype html>
<html lang="en" data-theme="<?= e($theme ?: 'light') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Error') ?> · AYUDA-CHECK</title>
<script>(function(){try{var t=localStorage.getItem('ayuda-theme');if(t==='light'||t==='dark')document.documentElement.setAttribute('data-theme',t);}catch(e){}})();</script>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="error-body">
  <main class="error-card card">
    <div class="error-icon"><?= icon('shield-alert', 32) ?></div>
    <h1><?= e($title ?? 'Error') ?></h1>
    <p class="muted"><?= e($message) ?></p>
    <a class="btn btn-primary" href="<?= e($home) ?>"><?= icon('arrow-left', 16) ?>Back to Dashboard</a>
  </main>
</body>
</html>

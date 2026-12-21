<?php
declare(strict_types=1);

$pageTitle    = $pageTitle ?? 'Dashboard';
$pageSubtitle = $pageSubtitle ?? 'Smart Gym Workout Management System';
$activeNav    = $activeNav ?? 'dashboard';
$extraHead    = $extraHead ?? '';
$topbarActions = $topbarActions ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/muscle-map.css')) ?>">
  <?= $extraHead ?>
</head>
<body>
<div class="gf-backdrop" id="gfBackdrop"></div>
<div class="gf-shell">
  <?php require __DIR__ . '/sidebar.php'; ?>
  <div class="gf-main">
    <header class="gf-topbar">
      <div class="gf-topbar-left">
        <button class="gf-mobile-btn" id="gfSidebarToggle" aria-label="Toggle Menu">
          <i class="fa-solid fa-bars"></i>
        </button>
        <div>
          <h1 class="gf-page-title"><?= e($pageTitle) ?></h1>
          <div class="gf-page-sub"><?= e($pageSubtitle) ?></div>
        </div>
      </div>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <?= $topbarActions ?>
      </div>
    </header>
    <main class="gf-content">
      <?php foreach (gf_consume_flashes() as $flash): ?>
        <div class="gf-alert gf-alert-<?= e($flash['type']) ?>">
          <i class="fa-solid <?= $flash['type'] === 'error' ? 'fa-circle-exclamation' : ($flash['type'] === 'info' ? 'fa-circle-info' : 'fa-circle-check') ?>"></i>
          <span><?= e($flash['message']) ?></span>
        </div>
      <?php endforeach; ?>

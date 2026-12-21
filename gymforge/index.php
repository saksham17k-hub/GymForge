<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
gf_start_session();

$dbOnline = true;
$stats = ['exercises' => 0, 'members' => 0, 'trainers' => 0, 'plans' => 0];
$featuredExercises = [];
try {
    gf_ensure_seed_data();
    $pdo = gf_db();
    $stats['exercises'] = (int) $pdo->query('SELECT COUNT(*) FROM exercises')->fetchColumn();
    $stats['members']   = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'member'")->fetchColumn();
    $stats['trainers']  = (int) $pdo->query('SELECT COUNT(*) FROM trainers')->fetchColumn();
    $stats['plans']     = (int) $pdo->query('SELECT COUNT(*) FROM workout_plans')->fetchColumn();

    $featuredExercises = $pdo->query(
        "SELECT id, name, category, primary_muscle, equipment, difficulty, image_url
         FROM exercises WHERE id IN (1, 7, 14, 34) ORDER BY FIELD(id, 1, 7, 14, 34)"
    )->fetchAll();
} catch (Throwable $e) {
    $dbOnline = false;
    error_log('[gymforge-index] ' . $e->getMessage());
}

$user = gf_user();
$mmId = 'heroAnatomyMap';
$mmPrimary = ['chest'];
$mmSecondary = ['triceps', 'anterior_delts'];
$mmInteractive = false;
$mmCaption = 'Bench Press — Primary: Pectoralis Major | Secondary: Triceps & Anterior Deltoids';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e(APP_NAME) ?> — <?= e(APP_TAGLINE) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/muscle-map.css')) ?>">
</head>
<body>
<header class="gf-hero-nav">
  <div class="container py-3 d-flex align-items-center justify-content-between gap-3">
    <a href="<?= e(url('index.php')) ?>" class="gf-brand p-0">
      <span class="gf-brand-mark"><i class="fa-solid fa-dumbbell"></i></span>
      <div>
        <div class="gf-brand-title">GYM<span>FORGE</span></div>
        <div class="gf-brand-sub">Smart Workout System</div>
      </div>
    </a>
    <div class="d-flex align-items-center gap-2">
      <?php if ($user): ?>
        <a href="<?= e(gf_home_for_role($user['role'])) ?>" class="btn-gf">
          <i class="fa-solid fa-gauge-high"></i> Open Dashboard
        </a>
      <?php else: ?>
        <a href="<?= e(url('login.php')) ?>" class="btn-gf-outline">Sign In</a>
        <a href="<?= e(url('register.php')) ?>" class="btn-gf">Start Training</a>
      <?php endif; ?>
    </div>
  </div>
</header>

<section class="gf-hero">
  <div class="container">
    <?php if (!$dbOnline): ?>
      <div class="gf-alert gf-alert-error">
        <i class="fa-solid fa-triangle-exclamation"></i>
        <span>Database connection unavailable. Please import <code>database/database.sql</code> and verify credentials in <code>includes/config.php</code>.</span>
      </div>
    <?php endif; ?>

    <div class="row g-5 align-items-center">
      <div class="col-lg-6">
        <span class="gf-badge badge-orange mb-3"><i class="fa-solid fa-bolt"></i> PHP 8.2 &middot; MySQL 8 &middot; AWS EC2 READY</span>
        <h1>Forge Your <span>Strongest</span> Physique.</h1>
        <p class="mt-3 mb-4" style="color:var(--gf-muted);font-size:1.05rem;max-width:520px;">
          Complete workout management platform featuring an interactive front &amp; back muscle anatomy visualizer,
          <?= $stats['exercises'] ?: 54 ?>+ guided exercises, customizable 7-day splits, live session tracking, and dedicated Trainer &amp; Admin portals.
        </p>
        <div class="d-flex flex-wrap gap-3 mb-5">
          <a href="<?= e(url('register.php')) ?>" class="btn-gf px-4 py-2"><i class="fa-solid fa-fire"></i> Create Free Account</a>
          <a href="<?= e(url('login.php')) ?>" class="btn-gf-outline px-4 py-2"><i class="fa-solid fa-right-to-bracket"></i> Demo Login</a>
        </div>

        <div class="row g-3">
          <div class="col-6 col-sm-3">
            <div class="gf-card p-3 text-center">
              <div class="gf-kpi-value" style="font-size:1.9rem;color:var(--gf-accent);"><?= $stats['exercises'] ?></div>
              <div class="small" style="color:var(--gf-muted);">Exercises</div>
            </div>
          </div>
          <div class="col-6 col-sm-3">
            <div class="gf-card p-3 text-center">
              <div class="gf-kpi-value" style="font-size:1.9rem;"><?= $stats['members'] ?></div>
              <div class="small" style="color:var(--gf-muted);">Members</div>
            </div>
          </div>
          <div class="col-6 col-sm-3">
            <div class="gf-card p-3 text-center">
              <div class="gf-kpi-value" style="font-size:1.9rem;"><?= $stats['trainers'] ?></div>
              <div class="small" style="color:var(--gf-muted);">Coaches</div>
            </div>
          </div>
          <div class="col-6 col-sm-3">
            <div class="gf-card p-3 text-center">
              <div class="gf-kpi-value" style="font-size:1.9rem;"><?= $stats['plans'] ?></div>
              <div class="small" style="color:var(--gf-muted);">Active Plans</div>
            </div>
          </div>
        </div>
      </div>

      <div class="col-lg-6">
        <div class="gf-card">
          <div class="gf-card-head">
            <h2 class="gf-card-title"><i class="fa-solid fa-person"></i> Interactive Muscle Preview</h2>
            <span class="gf-badge badge-muted">Click a lift below</span>
          </div>
          <?php require __DIR__ . '/includes/muscle-map.php'; ?>
          <div class="d-flex flex-wrap gap-2 mt-3 justify-content-center">
            <button type="button" class="btn-gf-outline btn-gf-sm preview-ex-btn"
              data-p='["chest"]' data-s='["triceps","anterior_delts"]'
              data-c="Bench Press — Primary: Pectoralis Major | Secondary: Triceps &amp; Anterior Deltoids">Bench Press</button>
            <button type="button" class="btn-gf-outline btn-gf-sm preview-ex-btn"
              data-p='["lats"]' data-s='["biceps","rhomboids","rear_delts"]'
              data-c="Lat Pulldown — Primary: Latissimus Dorsi | Secondary: Biceps &amp; Rhomboids">Lat Pulldown</button>
            <button type="button" class="btn-gf-outline btn-gf-sm preview-ex-btn"
              data-p='["quadriceps"]' data-s='["glutes","hamstrings","lower_back"]'
              data-c="Squats — Primary: Quadriceps | Secondary: Glutes &amp; Hamstrings">Squats</button>
            <button type="button" class="btn-gf-outline btn-gf-sm preview-ex-btn"
              data-p='["lateral_delts"]' data-s='["traps"]'
              data-c="Lateral Raises — Primary: Lateral Deltoids | Secondary: Upper Trapezius">Lateral Raises</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="py-5" style="border-top:1px solid var(--gf-border);">
  <div class="container">
    <div class="row g-4">
      <div class="col-md-4">
        <div class="gf-card gf-card-hover h-100">
          <div class="gf-kpi-icon mb-3"><i class="fa-solid fa-layer-group"></i></div>
          <h3>Smart 7-Day Split Scheduler</h3>
          <p class="small mb-0" style="color:var(--gf-muted);">Build custom weekly schedules across all 7 days with sets, reps, rest timers, rest days, and instant completion toggles.</p>
        </div>
      </div>
      <div class="col-md-4">
        <div class="gf-card gf-card-hover h-100">
          <div class="gf-kpi-icon mb-3"><i class="fa-solid fa-chart-line"></i></div>
          <h3>Live Tracker &amp; PR Records</h3>
          <p class="small mb-0" style="color:var(--gf-muted);">Log sets, reps, and weights in real time. Automatically calculate session volume, completion percentage, streaks, and personal records.</p>
        </div>
      </div>
      <div class="col-md-4">
        <div class="gf-card gf-card-hover h-100">
          <div class="gf-kpi-icon mb-3"><i class="fa-solid fa-user-shield"></i></div>
          <h3>Role-Based Portals</h3>
          <p class="small mb-0" style="color:var(--gf-muted);">Dedicated workflows for Members, Trainers (assigned member plans), and Admins (full CRUD over users, exercises &amp; workouts).</p>
        </div>
      </div>
    </div>

    <?php if (!empty($featuredExercises)): ?>
    <div class="mt-5">
      <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h2>Featured From The Library</h2>
        <a href="<?= e(url('login.php')) ?>" class="btn-gf-outline btn-gf-sm">Sign in to browse all <?= $stats['exercises'] ?> &rarr;</a>
      </div>
      <div class="gf-ex-grid">
        <?php foreach ($featuredExercises as $ex): ?>
          <article class="gf-ex-card">
            <img src="<?= e(exercise_image_url($ex['image_url'])) ?>"
                 data-fallback="<?= e(url('assets/images/exercise-fallback.svg')) ?>"
                 alt="<?= e($ex['name']) ?>" class="gf-ex-thumb">
            <div class="gf-ex-body">
              <div class="d-flex justify-content-between align-items-center gap-2">
                <span class="gf-badge badge-orange"><?= e($ex['category']) ?></span>
                <span class="gf-badge <?= e(gf_difficulty_badge($ex['difficulty'])) ?>"><?= e($ex['difficulty']) ?></span>
              </div>
              <h3 class="gf-ex-name"><?= e($ex['name']) ?></h3>
              <div class="gf-ex-meta">
                <span><i class="fa-solid fa-bullseye me-1"></i><?= e($ex['primary_muscle']) ?></span>
                <span><i class="fa-solid fa-wrench me-1"></i><?= e($ex['equipment']) ?></span>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</section>

<footer class="py-4" style="border-top:1px solid var(--gf-border);color:var(--gf-muted);font-size:0.84rem;">
  <div class="container d-flex justify-content-between flex-wrap gap-2">
    <span>&copy; <?= date('Y') ?> <strong>GYMFORGE</strong> &middot; Smart Gym Workout Management System</span>
    <span>PHP 8.2 &middot; MySQL 8 &middot; Apache2 &middot; AWS EC2 Ready</span>
  </div>
</footer>

<script src="<?= e(url('assets/js/muscle-map.js')) ?>"></script>
<script>
  document.querySelectorAll('.preview-ex-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      window.gfHighlightMuscles('heroAnatomyMap', JSON.parse(btn.dataset.p), JSON.parse(btn.dataset.s), btn.dataset.c);
    });
  });
</script>
</body>
</html>

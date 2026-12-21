<?php
declare(strict_types=1);

$u = gf_user();
$role = $u['role'] ?? 'member';
$initials = strtoupper(substr(trim((string) ($u['full_name'] ?? 'U')), 0, 1));
?>
<aside class="gf-sidebar" id="gfSidebar">
  <a href="<?= e(gf_home_for_role($role)) ?>" class="gf-brand">
    <span class="gf-brand-mark"><i class="fa-solid fa-dumbbell"></i></span>
    <div>
      <div class="gf-brand-title">GYM<span>FORGE</span></div>
      <div class="gf-brand-sub">Workout Intelligence</div>
    </div>
  </a>

  <div>
    <div class="gf-nav-group-label">Training</div>
    <nav class="gf-nav">
      <a class="gf-nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>" href="<?= e(url('dashboard/index.php')) ?>">
        <i class="fa-solid fa-gauge-high"></i> Dashboard
      </a>
      <a class="gf-nav-link <?= $activeNav === 'exercises' ? 'active' : '' ?>" href="<?= e(url('dashboard/exercises.php')) ?>">
        <i class="fa-solid fa-book-open"></i> Exercise Library
      </a>
      <a class="gf-nav-link <?= $activeNav === 'plans' ? 'active' : '' ?>" href="<?= e(url('dashboard/workout-plans.php')) ?>">
        <i class="fa-solid fa-clipboard-list"></i> Workout Plans
      </a>
      <a class="gf-nav-link <?= $activeNav === 'calendar' ? 'active' : '' ?>" href="<?= e(url('dashboard/workout-calendar.php')) ?>">
        <i class="fa-solid fa-calendar-week"></i> Weekly Calendar
      </a>
      <a class="gf-nav-link <?= $activeNav === 'tracker' ? 'active' : '' ?>" href="<?= e(url('dashboard/workout-tracker.php')) ?>">
        <i class="fa-solid fa-stopwatch"></i> Workout Tracker
      </a>
      <a class="gf-nav-link <?= $activeNav === 'progress' ? 'active' : '' ?>" href="<?= e(url('dashboard/progress.php')) ?>">
        <i class="fa-solid fa-chart-line"></i> Progress &amp; PRs
      </a>
    </nav>
  </div>

  <?php if ($role === 'trainer' || $role === 'admin'): ?>
  <div>
    <div class="gf-nav-group-label">Coach Panel</div>
    <nav class="gf-nav">
      <a class="gf-nav-link <?= $activeNav === 'trainer-dash' ? 'active' : '' ?>" href="<?= e(url('trainer/dashboard.php')) ?>">
        <i class="fa-solid fa-user-ninja"></i> Trainer Hub
      </a>
      <a class="gf-nav-link <?= $activeNav === 'trainer-members' ? 'active' : '' ?>" href="<?= e(url('trainer/members.php')) ?>">
        <i class="fa-solid fa-users-line"></i> Assigned Members
      </a>
    </nav>
  </div>
  <?php endif; ?>

  <?php if ($role === 'admin'): ?>
  <div>
    <div class="gf-nav-group-label">Administration</div>
    <nav class="gf-nav">
      <a class="gf-nav-link <?= $activeNav === 'admin-dash' ? 'active' : '' ?>" href="<?= e(url('admin/dashboard.php')) ?>">
        <i class="fa-solid fa-shield-halved"></i> Admin Dashboard
      </a>
      <a class="gf-nav-link <?= $activeNav === 'admin-users' ? 'active' : '' ?>" href="<?= e(url('admin/users.php')) ?>">
        <i class="fa-solid fa-users-gear"></i> Users &amp; Trainers
      </a>
      <a class="gf-nav-link <?= $activeNav === 'admin-exercises' ? 'active' : '' ?>" href="<?= e(url('admin/exercises.php')) ?>">
        <i class="fa-solid fa-dumbbell"></i> Manage Exercises
      </a>
      <a class="gf-nav-link <?= $activeNav === 'admin-workouts' ? 'active' : '' ?>" href="<?= e(url('admin/workouts.php')) ?>">
        <i class="fa-solid fa-layer-group"></i> Manage Workouts
      </a>
    </nav>
  </div>
  <?php endif; ?>

  <div class="gf-user-box">
    <div class="gf-avatar"><?= e($initials) ?></div>
    <div style="min-width:0;flex:1;">
      <div class="gf-user-name"><?= e($u['full_name'] ?? 'Guest') ?></div>
      <div class="gf-user-role"><?= e($role) ?></div>
    </div>
    <a href="<?= e(url('logout.php')) ?>" class="gf-logout-icon" title="Sign Out" aria-label="Sign Out">
      <i class="fa-solid fa-right-from-bracket"></i>
    </a>
  </div>
</aside>

<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$admin = gf_require_role(['admin']);
$pdo = gf_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_plan') {
    gf_require_csrf();
    $planId = (int) ($_POST['plan_id'] ?? 0);
    $pdo->prepare('DELETE FROM workout_plans WHERE id = ?')->execute([$planId]);
    gf_flash('success', 'Workout plan deleted.');
    gf_redirect(url('admin/workouts.php'));
}

$plans = $pdo->query(
    'SELECT wp.*, u.full_name AS owner_name, u.email AS owner_email,
            (SELECT COUNT(*) FROM workout_days wd WHERE wd.plan_id = wp.id AND wd.is_rest_day = 0) AS training_days,
            (SELECT COUNT(*) FROM workout_exercises we INNER JOIN workout_days wd ON wd.id = we.workout_day_id WHERE wd.plan_id = wp.id) AS total_exercises
     FROM workout_plans wp
     INNER JOIN users u ON u.id = wp.user_id
     ORDER BY wp.updated_at DESC'
)->fetchAll();

$recentLogs = $pdo->query(
    'SELECT wl.*, u.full_name FROM workout_logs wl
     INNER JOIN users u ON u.id = wl.user_id
     ORDER BY wl.started_at DESC LIMIT 20'
)->fetchAll();

$pageTitle = 'Manage Workouts & Plans';
$pageSubtitle = 'Oversee member workout plans and platform training logs';
$activeNav = 'admin-workouts';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="gf-card mb-4">
  <div class="gf-card-head">
    <h2 class="gf-card-title"><i class="fa-solid fa-layer-group"></i> All Workout Plans (<?= count($plans) ?>)</h2>
  </div>
  <div class="gf-table-wrap">
    <table class="gf-table">
      <thead><tr><th>Plan</th><th>Member</th><th>Goal</th><th>Days / Exercises</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if (empty($plans)): ?>
          <tr><td colspan="6" class="text-center" style="color:var(--gf-muted);">No workout plans created yet.</td></tr>
        <?php else: foreach ($plans as $p): ?>
          <tr>
            <td><strong><?= e($p['title']) ?></strong></td>
            <td><?= e($p['owner_name']) ?><div class="small" style="color:var(--gf-muted);"><?= e($p['owner_email']) ?></div></td>
            <td class="small"><?= e($p['goal']) ?></td>
            <td class="small"><?= (int) $p['training_days'] ?> days &middot; <?= (int) $p['total_exercises'] ?> lifts</td>
            <td><span class="gf-badge <?= (int) $p['is_active'] === 1 ? 'badge-easy' : 'badge-muted' ?>"><?= (int) $p['is_active'] === 1 ? 'Active' : 'Archived' ?></span></td>
            <td>
              <div class="d-flex gap-1">
                <a href="<?= e(url('dashboard/workout-plans.php?member_id=' . (int) $p['user_id'] . '&plan_id=' . (int) $p['id'])) ?>" class="btn-gf-outline btn-gf-sm">Edit</a>
                <form method="post" class="m-0">
                  <?= gf_csrf_field() ?>
                  <input type="hidden" name="action" value="delete_plan">
                  <input type="hidden" name="plan_id" value="<?= (int) $p['id'] ?>">
                  <button type="submit" class="btn-gf-danger btn-gf-sm" data-confirm="Delete this workout plan?"><i class="fa-solid fa-trash"></i></button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="gf-card">
  <div class="gf-card-head">
    <h2 class="gf-card-title"><i class="fa-solid fa-clock-rotate-left"></i> Recent Platform Workout Logs</h2>
  </div>
  <div class="gf-table-wrap">
    <table class="gf-table">
      <thead><tr><th>Member</th><th>Workout</th><th>Date</th><th>Duration</th><th>Volume</th><th>Completion</th></tr></thead>
      <tbody>
        <?php foreach ($recentLogs as $l): ?>
          <tr>
            <td><strong><?= e($l['full_name']) ?></strong></td>
            <td><?= e($l['workout_title']) ?></td>
            <td class="small"><?= e(date('M j, Y H:i', strtotime((string) $l['started_at']))) ?></td>
            <td><?= (int) $l['duration_minutes'] ?> min</td>
            <td><?= number_format((float) $l['total_volume'], 0) ?> kg</td>
            <td><span class="gf-badge <?= $l['status'] === 'completed' ? 'badge-easy' : 'badge-mid' ?>"><?= (int) round((float) $l['completion_pct']) ?>%</span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php';

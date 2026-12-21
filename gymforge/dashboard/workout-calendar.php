<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = gf_require_auth();
$pdo = gf_db();
$userId = (int) $user['id'];

// Toggle individual exercise completion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_done') {
    gf_require_csrf();
    $wexId = (int) ($_POST['workout_exercise_id'] ?? 0);
    $chk = $pdo->prepare(
        'SELECT we.is_completed, p.user_id, p.created_by FROM workout_exercises we
         INNER JOIN workout_days d ON d.id = we.workout_day_id
         INNER JOIN workout_plans p ON p.id = d.plan_id WHERE we.id = ?'
    );
    $chk->execute([$wexId]);
    $row = $chk->fetch();
    if ($row && gf_can_manage_plan($user, (int) $row['user_id'], $row['created_by'] !== null ? (int) $row['created_by'] : null)) {
        $next = (int) $row['is_completed'] === 1 ? 0 : 1;
        $pdo->prepare('UPDATE workout_exercises SET is_completed = ? WHERE id = ?')->execute([$next, $wexId]);
    }
    gf_redirect(url('dashboard/workout-calendar.php'));
}

// Reset weekly checkmarks
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_week') {
    gf_require_csrf();
    $plan = gf_get_member_active_plan($pdo, $userId);
    if ($plan) {
        $pdo->prepare(
            'UPDATE workout_exercises we
             INNER JOIN workout_days d ON d.id = we.workout_day_id
             SET we.is_completed = 0 WHERE d.plan_id = ?'
        )->execute([(int) $plan['id']]);
        gf_flash('info', 'All weekly exercise checkboxes reset for a fresh week!');
    }
    gf_redirect(url('dashboard/workout-calendar.php'));
}

$plan = gf_get_member_active_plan($pdo, $userId);
$todayDow = date('l');
$dayExercises = [];
if ($plan && !empty($plan['days'])) {
    $dIds = array_column($plan['days'], 'id');
    $ph = implode(',', array_fill(0, count($dIds), '?'));
    $stmt = $pdo->prepare(
        "SELECT we.*, ex.name, ex.category FROM workout_exercises we
         INNER JOIN exercises ex ON ex.id = we.exercise_id
         WHERE we.workout_day_id IN ($ph)
         ORDER BY we.sort_order ASC"
    );
    $stmt->execute($dIds);
    foreach ($stmt->fetchAll() as $it) {
        $dayExercises[(int) $it['workout_day_id']][] = $it;
    }
}

$pageTitle = 'Weekly Workout Calendar';
$pageSubtitle = $plan ? $plan['title'] . ' — Click exercises to mark complete or launch tracker' : 'No active workout plan';
$activeNav = 'calendar';
$topbarActions = '<form method="post" class="m-0">' . gf_csrf_field()
    . '<input type="hidden" name="action" value="reset_week">'
    . '<button type="submit" class="btn-gf-outline btn-gf-sm" data-confirm="Reset all completion marks for the new week?"><i class="fa-solid fa-rotate-left"></i> Reset Week</button></form>'
    . '<a href="' . e(url('dashboard/workout-plans.php')) . '" class="btn-gf btn-gf-sm"><i class="fa-solid fa-sliders"></i> Edit Schedule</a>';

require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!$plan): ?>
  <div class="gf-card text-center py-5">
    <i class="fa-solid fa-calendar-xmark fa-3x mb-3" style="color:var(--gf-muted);"></i>
    <h2>No Active Workout Split</h2>
    <p style="color:var(--gf-muted);">Create a plan or load the built-in 6-day GymForge split to populate your weekly calendar.</p>
    <a href="<?= e(url('dashboard/workout-plans.php')) ?>" class="btn-gf">Go to Workout Plans</a>
  </div>
<?php else: ?>
  <div class="gf-cal-grid">
    <?php foreach ($plan['days'] as $day):
      $dId = (int) $day['id'];
      $items = $dayExercises[$dId] ?? [];
      $isToday = $day['day_of_week'] === $todayDow;
      $isRest = (int) $day['is_rest_day'] === 1;
      $doneCnt = (int) $day['completed_count'];
      $totCnt = (int) $day['exercise_count'];
      $pct = $totCnt > 0 ? round(($doneCnt / $totCnt) * 100) : 0;
    ?>
      <div class="gf-day-card <?= $isToday ? 'today' : '' ?> <?= $isRest ? 'rest' : '' ?>">
        <div class="d-flex justify-content-between align-items-center">
          <strong style="color:var(--gf-accent-2);text-transform:uppercase;letter-spacing:0.06em;font-size:0.84rem;">
            <?= e($day['day_of_week']) ?>
            <?php if ($isToday): ?><span class="gf-badge badge-orange ms-1">TODAY</span><?php endif; ?>
          </strong>
          <span class="gf-badge <?= $isRest ? 'badge-muted' : ($pct >= 100 ? 'badge-easy' : 'badge-mid') ?>">
            <?= $isRest ? 'REST' : $doneCnt . '/' . $totCnt ?>
          </span>
        </div>

        <h3 style="font-size:1.3rem;"><?= e($day['day_title']) ?></h3>

        <?php if ($isRest): ?>
          <div class="p-3 text-center" style="background:#121212;border-radius:10px;color:var(--gf-muted);font-size:0.85rem;">
            <i class="fa-solid fa-moon mb-1 d-block"></i> Active Recovery &amp; Mobility
          </div>
        <?php else: ?>
          <div class="gf-progress mb-1">
            <div class="gf-progress-fill" style="width:<?= $pct ?>%;<?= $pct >= 100 ? 'background:var(--gf-green);' : '' ?>"></div>
          </div>
          <div class="d-grid gap-2">
            <?php foreach ($items as $it): ?>
              <div class="gf-day-item <?= (int) $it['is_completed'] === 1 ? 'done' : '' ?>">
                <div class="d-flex align-items-center gap-2" style="min-width:0;">
                  <form method="post" class="m-0">
                    <?= gf_csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_done">
                    <input type="hidden" name="workout_exercise_id" value="<?= (int) $it['id'] ?>">
                    <button type="submit" class="btn-gf-outline py-0 px-1" style="border-radius:6px;" title="Toggle Completed">
                      <i class="fa-solid <?= (int) $it['is_completed'] === 1 ? 'fa-check text-success' : 'fa-circle fa-2xs' ?>"></i>
                    </button>
                  </form>
                  <div style="min-width:0;">
                    <a href="<?= e(url('dashboard/exercise-details.php?id=' . (int) $it['exercise_id'])) ?>" class="gf-day-ex-title fw-semibold text-white d-block text-truncate">
                      <?= e($it['name']) ?>
                    </a>
                    <div class="small" style="color:var(--gf-muted);"><?= (int) $it['target_sets'] ?> &times; <?= e($it['target_reps']) ?> &middot; <?= e(gf_format_rest((int) $it['rest_seconds'])) ?></div>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
          <a href="<?= e(url('dashboard/workout-tracker.php?day_id=' . $dId)) ?>" class="btn-gf btn-gf-sm mt-auto w-100">
            <i class="fa-solid fa-stopwatch"></i> Launch Session
          </a>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php';

<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = gf_require_auth();
$pdo = gf_db();
$userId = (int) $user['id'];

// Allow trainers/admins to manage a specific member's plans via ?member_id=
$targetUserId = $userId;
if (!empty($_GET['member_id']) && in_array($user['role'], ['trainer', 'admin'], true)) {
    $candId = (int) $_GET['member_id'];
    if ($user['role'] === 'admin' || gf_can_manage_plan($user, $candId)) {
        $targetUserId = $candId;
    }
}

// POST actions: create_plan, load_template, set_active, delete_plan, update_day, add_exercise, remove_exercise
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    gf_require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $redirectUrl = url('dashboard/workout-plans.php' . ($targetUserId !== $userId ? '?member_id=' . $targetUserId : ''));

    try {
        if ($action === 'create_plan' || $action === 'load_template') {
            $title = trim((string) ($_POST['title'] ?? ''));
            $goal  = trim((string) ($_POST['goal'] ?? 'Strength & Muscle Growth'));
            $desc  = trim((string) ($_POST['description'] ?? ''));
            $owner = (int) ($_POST['target_user_id'] ?? $targetUserId);
            if (!gf_can_manage_plan($user, $owner)) {
                throw new RuntimeException('Unauthorized member target.');
            }
            if ($action === 'load_template') {
                $title = $title !== '' ? $title : 'GymForge 6-Day Split';
                $desc  = 'Customizable 6-day push/pull/legs/upper/cardio split with Sunday recovery.';
            }
            if ($title === '') {
                throw new RuntimeException('Plan title is required.');
            }

            $pdo->beginTransaction();
            $pdo->prepare('UPDATE workout_plans SET is_active = 0 WHERE user_id = ?')->execute([$owner]);
            $ins = $pdo->prepare('INSERT INTO workout_plans (user_id, created_by, title, description, goal, is_active) VALUES (?, ?, ?, ?, ?, 1)');
            $ins->execute([$owner, $userId, $title, $desc, $goal]);
            $newPlanId = (int) $pdo->lastInsertId();

            $insDay = $pdo->prepare('INSERT INTO workout_days (plan_id, day_of_week, day_title, is_rest_day, estimated_minutes) VALUES (?, ?, ?, ?, ?)');
            if ($action === 'load_template') {
                $exMap = [];
                foreach ($pdo->query('SELECT id, name FROM exercises')->fetchAll() as $r) {
                    $exMap[$r['name']] = (int) $r['id'];
                }
                $tpl = [
                    ['Monday',    'Chest + Triceps', 0, 65, [['Bench Press',4,'6-10',120],['Incline Dumbbell Press',4,'8-12',90],['Cable Fly',3,'12-15',60],['Triceps Pushdown',3,'12-15',60],['Overhead Triceps Extension',3,'10-12',60]]],
                    ['Tuesday',   'Back + Biceps',   0, 60, [['Lat Pulldown',4,'10-12',75],['Seated Cable Row',3,'10-12',75],['Dumbbell Curl',3,'10-12',60],['Hammer Curl',3,'10-12',60]]],
                    ['Wednesday', 'Legs',            0, 70, [['Squats',4,'6-10',150],['Leg Press',4,'10-12',90],['Leg Extension',3,'12-15',60],['Leg Curl',3,'12-15',60],['Calf Raises',4,'15-20',45]]],
                    ['Thursday',  'Shoulders + Abs', 0, 55, [['Shoulder Press',4,'8-12',90],['Lateral Raises',4,'12-15',60],['Reverse Pec Deck',3,'12-15',60],['Plank',3,'45-60s',45],['Crunches',3,'15-20',45]]],
                    ['Friday',    'Upper Body',      0, 65, [['Bench Press',3,'8-10',120],['Pull-ups',4,'6-10',90],['Shoulder Press',3,'8-12',90],['Dumbbell Curl',3,'10-12',60]]],
                    ['Saturday',  'Cardio + Core',   0, 50, [['Treadmill',1,'20-30 min',0],['Cycling',1,'20 min',0],['Leg Raises',3,'12-15',45],['Plank',3,'60s',45]]],
                    ['Sunday',    'Rest Day',        1, 0,  []],
                ];
                $insWex = $pdo->prepare('INSERT INTO workout_exercises (workout_day_id, exercise_id, sort_order, target_sets, target_reps, rest_seconds) VALUES (?, ?, ?, ?, ?, ?)');
                foreach ($tpl as [$dow, $dt, $rest, $mins, $list]) {
                    $insDay->execute([$newPlanId, $dow, $dt, $rest, $mins]);
                    $dId = (int) $pdo->lastInsertId();
                    foreach ($list as $idx => [$en, $s, $r, $rs]) {
                        if (isset($exMap[$en])) {
                            $insWex->execute([$dId, $exMap[$en], $idx + 1, $s, $r, $rs]);
                        }
                    }
                }
            } else {
                foreach (DAYS_OF_WEEK as $dow) {
                    $isRest = $dow === 'Sunday' ? 1 : 0;
                    $insDay->execute([$newPlanId, $dow, $isRest ? 'Rest Day' : $dow . ' Session', $isRest, $isRest ? 0 : 60]);
                }
            }
            $pdo->commit();
            gf_flash('success', 'Workout plan "' . $title . '" created and activated!');
            gf_redirect($redirectUrl . ($targetUserId !== $userId ? '&' : '?') . 'plan_id=' . $newPlanId);
        }

        if ($action === 'set_active') {
            $planId = (int) ($_POST['plan_id'] ?? 0);
            $p = $pdo->prepare('SELECT * FROM workout_plans WHERE id = ? LIMIT 1');
            $p->execute([$planId]);
            $row = $p->fetch();
            if ($row && gf_can_manage_plan($user, (int) $row['user_id'], $row['created_by'] !== null ? (int) $row['created_by'] : null)) {
                $pdo->prepare('UPDATE workout_plans SET is_active = 0 WHERE user_id = ?')->execute([(int) $row['user_id']]);
                $pdo->prepare('UPDATE workout_plans SET is_active = 1 WHERE id = ?')->execute([$planId]);
                gf_flash('success', 'Active workout plan updated.');
            }
            gf_redirect($redirectUrl);
        }

        if ($action === 'delete_plan') {
            $planId = (int) ($_POST['plan_id'] ?? 0);
            $p = $pdo->prepare('SELECT * FROM workout_plans WHERE id = ? LIMIT 1');
            $p->execute([$planId]);
            $row = $p->fetch();
            if ($row && gf_can_manage_plan($user, (int) $row['user_id'], $row['created_by'] !== null ? (int) $row['created_by'] : null)) {
                $pdo->prepare('DELETE FROM workout_plans WHERE id = ?')->execute([$planId]);
                gf_flash('success', 'Workout plan deleted.');
            }
            gf_redirect($redirectUrl);
        }

        if ($action === 'update_day') {
            $dayId = (int) ($_POST['workout_day_id'] ?? 0);
            $dayTitle = trim((string) ($_POST['day_title'] ?? 'Workout Session'));
            $isRest = isset($_POST['is_rest_day']) ? 1 : 0;
            $mins = max(0, min(240, (int) ($_POST['estimated_minutes'] ?? 60)));

            $chk = $pdo->prepare('SELECT d.plan_id, p.user_id, p.created_by FROM workout_days d INNER JOIN workout_plans p ON p.id = d.plan_id WHERE d.id = ?');
            $chk->execute([$dayId]);
            $row = $chk->fetch();
            if ($row && gf_can_manage_plan($user, (int) $row['user_id'], $row['created_by'] !== null ? (int) $row['created_by'] : null)) {
                $pdo->prepare('UPDATE workout_days SET day_title = ?, is_rest_day = ?, estimated_minutes = ? WHERE id = ?')
                    ->execute([$dayTitle !== '' ? $dayTitle : 'Workout Session', $isRest, $isRest ? 0 : $mins, $dayId]);
                gf_flash('success', 'Day updated.');
                gf_redirect($redirectUrl . ($targetUserId !== $userId ? '&' : '?') . 'plan_id=' . (int) $row['plan_id']);
            }
        }

        if ($action === 'add_exercise') {
            $dayId = (int) ($_POST['workout_day_id'] ?? 0);
            $exId  = (int) ($_POST['exercise_id'] ?? 0);
            $sets  = max(1, min(12, (int) ($_POST['target_sets'] ?? 3)));
            $reps  = trim((string) ($_POST['target_reps'] ?? '10-12'));
            $rest  = max(0, min(600, (int) ($_POST['rest_seconds'] ?? 60)));

            $chk = $pdo->prepare('SELECT d.plan_id, p.user_id, p.created_by FROM workout_days d INNER JOIN workout_plans p ON p.id = d.plan_id WHERE d.id = ?');
            $chk->execute([$dayId]);
            $row = $chk->fetch();
            if ($row && $exId > 0 && gf_can_manage_plan($user, (int) $row['user_id'], $row['created_by'] !== null ? (int) $row['created_by'] : null)) {
                $maxOrder = (int) $pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM workout_exercises WHERE workout_day_id = {$dayId}")->fetchColumn();
                $pdo->prepare('INSERT INTO workout_exercises (workout_day_id, exercise_id, sort_order, target_sets, target_reps, rest_seconds) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$dayId, $exId, $maxOrder + 1, $sets, $reps !== '' ? $reps : '10-12', $rest]);
                $pdo->prepare('UPDATE workout_days SET is_rest_day = 0 WHERE id = ?')->execute([$dayId]);
                gf_flash('success', 'Exercise added to day.');
                gf_redirect($redirectUrl . ($targetUserId !== $userId ? '&' : '?') . 'plan_id=' . (int) $row['plan_id']);
            }
        }

        if ($action === 'remove_exercise') {
            $wexId = (int) ($_POST['workout_exercise_id'] ?? 0);
            $chk = $pdo->prepare(
                'SELECT d.plan_id, p.user_id, p.created_by FROM workout_exercises we
                 INNER JOIN workout_days d ON d.id = we.workout_day_id
                 INNER JOIN workout_plans p ON p.id = d.plan_id WHERE we.id = ?'
            );
            $chk->execute([$wexId]);
            $row = $chk->fetch();
            if ($row && gf_can_manage_plan($user, (int) $row['user_id'], $row['created_by'] !== null ? (int) $row['created_by'] : null)) {
                $pdo->prepare('DELETE FROM workout_exercises WHERE id = ?')->execute([$wexId]);
                gf_flash('success', 'Exercise removed from day.');
                gf_redirect($redirectUrl . ($targetUserId !== $userId ? '&' : '?') . 'plan_id=' . (int) $row['plan_id']);
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        gf_flash('error', $e->getMessage());
    }
    gf_redirect($redirectUrl);
}

$targetName = $user['full_name'];
if ($targetUserId !== $userId) {
    $tStmt = $pdo->prepare('SELECT full_name FROM users WHERE id = ?');
    $tStmt->execute([$targetUserId]);
    $targetName = (string) ($tStmt->fetchColumn() ?: 'Member');
}

$plansStmt = $pdo->prepare('SELECT * FROM workout_plans WHERE user_id = ? ORDER BY is_active DESC, id DESC');
$plansStmt->execute([$targetUserId]);
$plans = $plansStmt->fetchAll();

$selectedPlanId = (int) ($_GET['plan_id'] ?? ($plans[0]['id'] ?? 0));
$selectedPlan = null;
foreach ($plans as $p) {
    if ((int) $p['id'] === $selectedPlanId) {
        $selectedPlan = $p;
        break;
    }
}
if (!$selectedPlan && !empty($plans)) {
    $selectedPlan = $plans[0];
    $selectedPlanId = (int) $selectedPlan['id'];
}

$planDays = [];
$dayExercises = [];
if ($selectedPlan) {
    $dStmt = $pdo->prepare(
        "SELECT * FROM workout_days WHERE plan_id = ?
         ORDER BY FIELD(day_of_week, 'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday')"
    );
    $dStmt->execute([$selectedPlanId]);
    $planDays = $dStmt->fetchAll();

    if ($planDays) {
        $dIds = array_column($planDays, 'id');
        $ph = implode(',', array_fill(0, count($dIds), '?'));
        $weStmt = $pdo->prepare(
            "SELECT we.*, ex.name, ex.category FROM workout_exercises we
             INNER JOIN exercises ex ON ex.id = we.exercise_id
             WHERE we.workout_day_id IN ($ph)
             ORDER BY we.sort_order ASC"
        );
        $weStmt->execute($dIds);
        foreach ($weStmt->fetchAll() as $item) {
            $dayExercises[(int) $item['workout_day_id']][] = $item;
        }
    }
}

$allExercises = $pdo->query('SELECT id, name, category FROM exercises ORDER BY category, name')->fetchAll();

$pageTitle = $targetUserId !== $userId ? 'Plans for ' . $targetName : 'Workout Plans & Scheduler';
$pageSubtitle = 'Create, customize, and edit weekly training splits';
$activeNav = 'plans';
$topbarActions = '<a href="' . e(url('dashboard/workout-calendar.php')) . '" class="btn-gf-outline btn-gf-sm"><i class="fa-solid fa-calendar-week"></i> Weekly Calendar</a>';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-4 mb-4">
  <div class="col-lg-6">
    <div class="gf-card h-100">
      <div class="gf-card-head">
        <h2 class="gf-card-title"><i class="fa-solid fa-plus-circle"></i> Create Custom Plan</h2>
        <form method="post" class="m-0">
          <?= gf_csrf_field() ?>
          <input type="hidden" name="action" value="load_template">
          <input type="hidden" name="target_user_id" value="<?= $targetUserId ?>">
          <button type="submit" class="btn-gf-outline btn-gf-sm"><i class="fa-solid fa-wand-magic-sparkles"></i> Load 6-Day Template</button>
        </form>
      </div>
      <form method="post" class="row g-3">
        <?= gf_csrf_field() ?>
        <input type="hidden" name="action" value="create_plan">
        <input type="hidden" name="target_user_id" value="<?= $targetUserId ?>">
        <div class="col-md-7">
          <label class="gf-label">Plan Title</label>
          <input type="text" name="title" class="gf-input" required placeholder="e.g. Hypertrophy PPL Split">
        </div>
        <div class="col-md-5">
          <label class="gf-label">Goal</label>
          <select name="goal" class="gf-select">
            <option>Strength &amp; Hypertrophy</option>
            <option>Fat Loss &amp; Conditioning</option>
            <option>Raw Strength</option>
            <option>General Fitness</option>
          </select>
        </div>
        <div class="col-12">
          <label class="gf-label">Description</label>
          <input type="text" name="description" class="gf-input" placeholder="Short note about this training block">
        </div>
        <div class="col-12">
          <button type="submit" class="btn-gf"><i class="fa-solid fa-check"></i> Create &amp; Activate Plan</button>
        </div>
      </form>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="gf-card h-100">
      <div class="gf-card-head">
        <h2 class="gf-card-title"><i class="fa-solid fa-folder-open"></i> Saved Plans (<?= count($plans) ?>)</h2>
      </div>
      <?php if (empty($plans)): ?>
        <p class="small" style="color:var(--gf-muted);">No workout plans yet. Create one or load the 6-day template.</p>
      <?php else: ?>
        <div class="d-grid gap-2">
          <?php foreach ($plans as $p): ?>
            <div class="gf-day-item" style="<?= (int) $p['id'] === $selectedPlanId ? 'border-color:var(--gf-accent);' : '' ?>">
              <div>
                <a href="<?= e(url('dashboard/workout-plans.php?' . ($targetUserId !== $userId ? 'member_id=' . $targetUserId . '&' : '') . 'plan_id=' . (int) $p['id'])) ?>" class="text-white fw-semibold">
                  <?= e($p['title']) ?>
                </a>
                <?php if ((int) $p['is_active'] === 1): ?>
                  <span class="gf-badge badge-easy ms-1">Active</span>
                <?php endif; ?>
                <div class="small" style="color:var(--gf-muted);"><?= e($p['goal']) ?></div>
              </div>
              <div class="d-flex gap-2">
                <?php if ((int) $p['is_active'] === 0): ?>
                  <form method="post" class="m-0">
                    <?= gf_csrf_field() ?>
                    <input type="hidden" name="action" value="set_active">
                    <input type="hidden" name="plan_id" value="<?= (int) $p['id'] ?>">
                    <button type="submit" class="btn-gf-outline btn-gf-sm">Activate</button>
                  </form>
                <?php endif; ?>
                <form method="post" class="m-0">
                  <?= gf_csrf_field() ?>
                  <input type="hidden" name="action" value="delete_plan">
                  <input type="hidden" name="plan_id" value="<?= (int) $p['id'] ?>">
                  <button type="submit" class="btn-gf-danger btn-gf-sm" data-confirm="Delete this entire workout plan?"><i class="fa-solid fa-trash"></i></button>
                </form>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($selectedPlan): ?>
  <div class="gf-card">
    <div class="gf-card-head">
      <div>
        <h2 class="gf-card-title"><i class="fa-solid fa-sliders"></i> Customize: <?= e($selectedPlan['title']) ?></h2>
        <div class="small" style="color:var(--gf-muted);"><?= e($selectedPlan['description'] ?: $selectedPlan['goal']) ?></div>
      </div>
      <span class="gf-badge badge-orange">7-Day Schedule Editor</span>
    </div>

    <div class="gf-cal-grid">
      <?php foreach ($planDays as $day):
        $dId = (int) $day['id'];
        $items = $dayExercises[$dId] ?? [];
      ?>
        <div class="gf-day-card <?= (int) $day['is_rest_day'] === 1 ? 'rest' : '' ?>">
          <div class="d-flex justify-content-between align-items-center">
            <strong style="color:var(--gf-accent-2);text-transform:uppercase;letter-spacing:0.06em;font-size:0.84rem;"><?= e($day['day_of_week']) ?></strong>
            <span class="gf-badge badge-muted"><?= (int) $day['is_rest_day'] === 1 ? 'Rest Day' : (int) $day['estimated_minutes'] . ' min' ?></span>
          </div>

          <form method="post" class="d-grid gap-2 pb-2" style="border-bottom:1px solid #242424;">
            <?= gf_csrf_field() ?>
            <input type="hidden" name="action" value="update_day">
            <input type="hidden" name="workout_day_id" value="<?= $dId ?>">
            <input type="text" name="day_title" class="gf-input py-1" value="<?= e($day['day_title']) ?>" placeholder="Day title">
            <div class="d-flex align-items-center justify-content-between gap-2">
              <label class="small d-flex align-items-center gap-1" style="color:var(--gf-muted);cursor:pointer;">
                <input type="checkbox" name="is_rest_day" value="1" <?= (int) $day['is_rest_day'] === 1 ? 'checked' : '' ?>> Rest
              </label>
              <input type="number" name="estimated_minutes" min="0" max="240" class="gf-input py-1" style="width:82px;" value="<?= (int) $day['estimated_minutes'] ?>" title="Duration (min)">
              <button type="submit" class="btn-gf-outline btn-gf-sm">Save</button>
            </div>
          </form>

          <div class="d-grid gap-2">
            <?php if (empty($items)): ?>
              <div class="small text-center py-2" style="color:var(--gf-muted);">No exercises assigned.</div>
            <?php else: foreach ($items as $it): ?>
              <div class="gf-day-item">
                <div style="min-width:0;">
                  <div class="fw-semibold text-truncate"><?= e($it['name']) ?></div>
                  <div class="small" style="color:var(--gf-muted);"><?= (int) $it['target_sets'] ?> &times; <?= e($it['target_reps']) ?> &middot; <?= e(gf_format_rest((int) $it['rest_seconds'])) ?></div>
                </div>
                <form method="post" class="m-0">
                  <?= gf_csrf_field() ?>
                  <input type="hidden" name="action" value="remove_exercise">
                  <input type="hidden" name="workout_exercise_id" value="<?= (int) $it['id'] ?>">
                  <button type="submit" class="btn-gf-danger py-1 px-2" title="Remove"><i class="fa-solid fa-xmark"></i></button>
                </form>
              </div>
            <?php endforeach; endif; ?>
          </div>

          <form method="post" class="mt-auto pt-2" style="border-top:1px solid #242424;">
            <?= gf_csrf_field() ?>
            <input type="hidden" name="action" value="add_exercise">
            <input type="hidden" name="workout_day_id" value="<?= $dId ?>">
            <select name="exercise_id" class="gf-select py-1 mb-2" required>
              <option value="">+ Add exercise...</option>
              <?php foreach ($allExercises as $ae): ?>
                <option value="<?= (int) $ae['id'] ?>">[<?= e($ae['category']) ?>] <?= e($ae['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="d-flex gap-1">
              <input type="number" name="target_sets" min="1" max="12" value="3" class="gf-input py-1" style="width:54px;" title="Sets">
              <input type="text" name="target_reps" value="10-12" class="gf-input py-1" style="width:76px;" title="Reps">
              <input type="number" name="rest_seconds" min="0" max="600" value="60" class="gf-input py-1" style="width:62px;" title="Rest (s)">
              <button type="submit" class="btn-gf btn-gf-sm flex-grow-1">Add</button>
            </div>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php';

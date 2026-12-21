<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = gf_require_auth();
$pdo = gf_db();

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM exercises WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$ex = $stmt->fetch();

if (!$ex) {
    gf_flash('error', 'Exercise not found.');
    gf_redirect(url('dashboard/exercises.php'));
}

// Mapped muscles for SVG highlighting
$mStmt = $pdo->prepare(
    'SELECT mg.slug, mg.name, em.role
     FROM exercise_muscles em
     INNER JOIN muscle_groups mg ON mg.id = em.muscle_group_id
     WHERE em.exercise_id = ?
     ORDER BY em.role ASC, mg.name ASC'
);
$mStmt->execute([$id]);
$muscles = $mStmt->fetchAll();

$primarySlugs = [];
$secondarySlugs = [];
$primaryNames = [];
$secondaryNames = [];
foreach ($muscles as $m) {
    if ($m['role'] === 'primary') {
        $primarySlugs[] = $m['slug'];
        $primaryNames[] = $m['name'];
    } else {
        $secondarySlugs[] = $m['slug'];
        $secondaryNames[] = $m['name'];
    }
}

// Quick-add to member's active workout plan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_to_plan') {
    gf_require_csrf();
    $dayId = (int) ($_POST['workout_day_id'] ?? 0);
    $sets  = max(1, min(12, (int) ($_POST['target_sets'] ?? $ex['recommended_sets'])));
    $reps  = trim((string) ($_POST['target_reps'] ?? $ex['recommended_reps']));
    $rest  = max(0, min(600, (int) ($_POST['rest_seconds'] ?? $ex['rest_seconds'])));

    $chk = $pdo->prepare(
        'SELECT d.id, p.user_id, p.created_by FROM workout_days d
         INNER JOIN workout_plans p ON p.id = d.plan_id WHERE d.id = ? LIMIT 1'
    );
    $chk->execute([$dayId]);
    $dayRow = $chk->fetch();
    if ($dayRow && gf_can_manage_plan($user, (int) $dayRow['user_id'], $dayRow['created_by'] !== null ? (int) $dayRow['created_by'] : null)) {
        $nextOrder = ((int) $pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM workout_exercises WHERE workout_day_id = {$dayId}")->fetchColumn()) + 1;
        $ins = $pdo->prepare(
            'INSERT INTO workout_exercises (workout_day_id, exercise_id, sort_order, target_sets, target_reps, rest_seconds)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([$dayId, $id, $nextOrder, $sets, $reps !== '' ? $reps : '10-12', $rest]);
        $pdo->prepare('UPDATE workout_days SET is_rest_day = 0 WHERE id = ?')->execute([$dayId]);
        gf_flash('success', $ex['name'] . ' added to your schedule!');
    } else {
        gf_flash('error', 'Unable to add to that workout day.');
    }
    gf_redirect(url('dashboard/exercise-details.php?id=' . $id));
}

$activePlan = gf_get_member_active_plan($pdo, (int) $user['id']);
$steps = array_values(array_filter(array_map('trim', explode("\n", (string) $ex['instructions']))));

// Personal best for this user on this exercise
$prStmt = $pdo->prepare(
    'SELECT MAX(el.weight_kg) AS best_weight, MAX(el.reps_completed) AS best_reps
     FROM exercise_logs el
     INNER JOIN workout_logs wl ON wl.id = el.workout_log_id
     WHERE el.exercise_id = ? AND wl.user_id = ?'
);
$prStmt->execute([$id, (int) $user['id']]);
$pr = $prStmt->fetch();

$pageTitle = $ex['name'];
$pageSubtitle = $ex['category'] . ' • ' . $ex['equipment'] . ' • ' . $ex['difficulty'];
$activeNav = 'exercises';
$topbarActions = '<a href="' . e(url('dashboard/exercises.php')) . '" class="btn-gf-outline btn-gf-sm">&larr; Back to Library</a>';

$mmId = 'detailAnatomyMap';
$mmPrimary = $primarySlugs;
$mmSecondary = $secondarySlugs;
$mmInteractive = false;
$mmCaption = $ex['name'] . ' — Primary: ' . ($primaryNames ? implode(', ', $primaryNames) : $ex['primary_muscle']);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="gf-card mb-4">
      <img src="<?= e(exercise_image_url($ex['image_url'])) ?>"
           data-fallback="<?= e(url('assets/images/exercise-fallback.svg')) ?>"
           alt="<?= e($ex['name']) ?>"
           style="width:100%;max-height:320px;object-fit:cover;border-radius:12px;border:1px solid var(--gf-border);background:#121212;">

      <div class="d-flex flex-wrap gap-2 mt-3">
        <span class="gf-badge badge-orange"><?= e($ex['category']) ?></span>
        <span class="gf-badge <?= e(gf_difficulty_badge($ex['difficulty'])) ?>"><?= e($ex['difficulty']) ?></span>
        <span class="gf-badge badge-muted"><i class="fa-solid fa-wrench"></i> <?= e($ex['equipment']) ?></span>
        <span class="gf-badge badge-muted"><i class="fa-solid fa-repeat"></i> <?= (int) $ex['recommended_sets'] ?> sets &times; <?= e($ex['recommended_reps']) ?></span>
        <span class="gf-badge badge-muted"><i class="fa-solid fa-clock"></i> Rest <?= e(gf_format_rest((int) $ex['rest_seconds'])) ?></span>
      </div>

      <p class="mt-3 mb-0" style="color:#d4d4d4;font-size:0.96rem;"><?= e($ex['description']) ?></p>

      <?php if (!empty($pr['best_weight']) && (float) $pr['best_weight'] > 0): ?>
        <div class="mt-3 p-3" style="background:rgba(255,87,34,0.1);border:1px solid rgba(255,87,34,0.35);border-radius:10px;">
          <strong style="color:var(--gf-accent-2);"><i class="fa-solid fa-trophy me-1"></i> Your Personal Best:</strong>
          <?= number_format((float) $pr['best_weight'], 1) ?> kg &times; <?= (int) $pr['best_reps'] ?> reps
        </div>
      <?php endif; ?>
    </div>

    <div class="gf-card mb-4">
      <h2 class="gf-card-title mb-3"><i class="fa-solid fa-list-ol"></i> Execution Guide</h2>
      <div class="mb-3">
        <div class="gf-label">Starting Position</div>
        <p class="mb-0 small" style="color:#e5e5e5;"><?= e($ex['starting_position']) ?></p>
      </div>
      <div class="mb-3">
        <div class="gf-label">Step-by-Step Movement</div>
        <div class="d-grid gap-2">
          <?php foreach ($steps as $step): ?>
            <div class="p-2 px-3" style="background:#121212;border:1px solid #242424;border-radius:9px;font-size:0.89rem;"><?= e($step) ?></div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="row g-3">
        <div class="col-md-6">
          <div class="p-3 h-100" style="background:#121212;border:1px solid #242424;border-radius:10px;">
            <div class="gf-label" style="color:var(--gf-accent-2);"><i class="fa-solid fa-lungs me-1"></i> Breathing</div>
            <p class="small mb-0"><?= e($ex['breathing_tips']) ?></p>
          </div>
        </div>
        <div class="col-md-6">
          <div class="p-3 h-100" style="background:#121212;border:1px solid #242424;border-radius:10px;">
            <div class="gf-label" style="color:#fca5a5;"><i class="fa-solid fa-triangle-exclamation me-1"></i> Common Mistakes</div>
            <p class="small mb-0"><?= e($ex['common_mistakes']) ?></p>
          </div>
        </div>
      </div>
      <div class="mt-3 p-3" style="background:rgba(250,204,21,0.08);border:1px solid rgba(250,204,21,0.3);border-radius:10px;">
        <div class="gf-label" style="color:var(--gf-yellow);"><i class="fa-solid fa-shield-heart me-1"></i> Safety Precautions</div>
        <p class="small mb-0"><?= e($ex['precautions']) ?></p>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="gf-card mb-4">
      <div class="gf-card-head">
        <h2 class="gf-card-title"><i class="fa-solid fa-person"></i> Muscles Worked</h2>
      </div>
      <?php require __DIR__ . '/../includes/muscle-map.php'; ?>
      <div class="mt-3">
        <div class="gf-label">Primary Target (Orange)</div>
        <div class="d-flex flex-wrap gap-2 mb-3">
          <?php if ($primaryNames): foreach ($primaryNames as $pn): ?>
            <span class="gf-badge badge-orange"><?= e($pn) ?></span>
          <?php endforeach; else: ?>
            <span class="gf-badge badge-orange"><?= e($ex['primary_muscle']) ?></span>
          <?php endif; ?>
        </div>
        <div class="gf-label">Secondary Muscles (Yellow)</div>
        <div class="d-flex flex-wrap gap-2">
          <?php if ($secondaryNames): foreach ($secondaryNames as $sn): ?>
            <span class="gf-badge badge-yellow"><?= e($sn) ?></span>
          <?php endforeach; else: ?>
            <span class="gf-badge badge-muted">Minimal secondary activation</span>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="gf-card">
      <h2 class="gf-card-title mb-3"><i class="fa-solid fa-calendar-plus"></i> Add to My Schedule</h2>
      <?php if ($activePlan && !empty($activePlan['days'])): ?>
        <form method="post" action="<?= e(url('dashboard/exercise-details.php?id=' . $id)) ?>">
          <?= gf_csrf_field() ?>
          <input type="hidden" name="action" value="add_to_plan">
          <div class="mb-3">
            <label class="gf-label" for="workout_day_id">Select Day (<?= e($activePlan['title']) ?>)</label>
            <select name="workout_day_id" id="workout_day_id" class="gf-select" required>
              <?php foreach ($activePlan['days'] as $d): ?>
                <option value="<?= (int) $d['id'] ?>"><?= e($d['day_of_week']) ?> — <?= e($d['day_title']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-4">
              <label class="gf-label">Sets</label>
              <input type="number" name="target_sets" min="1" max="12" class="gf-input" value="<?= (int) $ex['recommended_sets'] ?>">
            </div>
            <div class="col-4">
              <label class="gf-label">Reps</label>
              <input type="text" name="target_reps" class="gf-input" value="<?= e($ex['recommended_reps']) ?>">
            </div>
            <div class="col-4">
              <label class="gf-label">Rest (s)</label>
              <input type="number" name="rest_seconds" min="0" max="600" class="gf-input" value="<?= (int) $ex['rest_seconds'] ?>">
            </div>
          </div>
          <button type="submit" class="btn-gf w-100"><i class="fa-solid fa-plus"></i> Add to Workout Day</button>
        </form>
      <?php else: ?>
        <p class="small" style="color:var(--gf-muted);">Create a workout plan first to schedule this exercise.</p>
        <a href="<?= e(url('dashboard/workout-plans.php')) ?>" class="btn-gf w-100">Create Workout Plan</a>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php';

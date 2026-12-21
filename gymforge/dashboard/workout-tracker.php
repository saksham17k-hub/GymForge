<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = gf_require_auth();
$pdo = gf_db();
$userId = (int) $user['id'];

$plan = gf_get_member_active_plan($pdo, $userId);
$requestedDayId = (int) ($_GET['day_id'] ?? 0);

// Handle Start Session or Finish/Log Session
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    gf_require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'start_session') {
        $dayId = (int) ($_POST['workout_day_id'] ?? 0);
        $title = trim((string) ($_POST['workout_title'] ?? 'Custom Workout Session'));
        $planId = $plan ? (int) $plan['id'] : null;

        $stmt = $pdo->prepare(
            "INSERT INTO workout_logs (user_id, plan_id, workout_day_id, workout_title, status, started_at)
             VALUES (?, ?, ?, ?, 'in_progress', NOW())"
        );
        $stmt->execute([$userId, $planId, $dayId > 0 ? $dayId : null, $title]);
        $logId = (int) $pdo->lastInsertId();
        gf_flash('info', 'Workout started! Log your sets, reps, and weights below.');
        gf_redirect(url('dashboard/workout-tracker.php?log_id=' . $logId));
    }

    if ($action === 'finish_session') {
        $logId = (int) ($_POST['workout_log_id'] ?? 0);
        $notes = trim((string) ($_POST['notes'] ?? ''));
        $duration = max(1, (int) ($_POST['duration_minutes'] ?? 45));
        $setsPayload = $_POST['sets'] ?? [];

        $own = $pdo->prepare('SELECT * FROM workout_logs WHERE id = ? AND user_id = ? LIMIT 1');
        $own->execute([$logId, $userId]);
        $logRow = $own->fetch();
        if (!$logRow) {
            gf_flash('error', 'Workout session not found.');
            gf_redirect(url('dashboard/workout-tracker.php'));
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM exercise_logs WHERE workout_log_id = ?')->execute([$logId]);
            $insExLog = $pdo->prepare(
                'INSERT INTO exercise_logs (workout_log_id, exercise_id, set_number, reps_completed, weight_kg, is_completed)
                 VALUES (?, ?, ?, ?, ?, 1)'
            );

            $totalPlanned = 0;
            $completedExCount = 0;
            $totalVolume = 0.0;
            $completedExIds = [];

            foreach ($setsPayload as $exIdStr => $setRows) {
                $exId = (int) $exIdStr;
                if ($exId <= 0 || !is_array($setRows)) {
                    continue;
                }
                $totalPlanned++;
                $exDoneAny = false;
                $setNum = 1;
                foreach ($setRows as $sr) {
                    $done = !empty($sr['done']);
                    $reps = max(0, (int) ($sr['reps'] ?? 0));
                    $weight = max(0.0, (float) ($sr['weight'] ?? 0));
                    if ($done && $reps > 0) {
                        $insExLog->execute([$logId, $exId, $setNum, $reps, $weight]);
                        $totalVolume += ($weight > 0 ? $weight : 1.0) * $reps;
                        $exDoneAny = true;
                    }
                    $setNum++;
                }
                if ($exDoneAny) {
                    $completedExCount++;
                    $completedExIds[] = $exId;
                }
            }

            $pct = $totalPlanned > 0 ? round(($completedExCount / $totalPlanned) * 100, 2) : 100.0;
            $pdo->prepare(
                "UPDATE workout_logs
                 SET status = 'completed', finished_at = NOW(), duration_minutes = ?,
                     completion_pct = ?, total_volume = ?, notes = ?
                 WHERE id = ?"
            )->execute([$duration, $pct, $totalVolume, $notes, $logId]);

            // Sync checkmarks back onto workout_exercises
            if (!empty($logRow['workout_day_id']) && !empty($completedExIds)) {
                $ph = implode(',', array_fill(0, count($completedExIds), '?'));
                $uStmt = $pdo->prepare(
                    "UPDATE workout_exercises SET is_completed = 1
                     WHERE workout_day_id = ? AND exercise_id IN ($ph)"
                );
                $uStmt->execute(array_merge([(int) $logRow['workout_day_id']], $completedExIds));
            }

            $pdo->commit();
            gf_flash('success', sprintf('Workout saved! %d%% completed • %.0f kg total volume.', (int) round($pct), $totalVolume));
            gf_redirect(url('dashboard/progress.php'));
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            gf_flash('error', 'Failed to save workout log: ' . $e->getMessage());
        }
    }
}

// Check for active in_progress log
$activeLogId = (int) ($_GET['log_id'] ?? 0);
$activeLog = null;
if ($activeLogId > 0) {
    $st = $pdo->prepare('SELECT * FROM workout_logs WHERE id = ? AND user_id = ? LIMIT 1');
    $st->execute([$activeLogId, $userId]);
    $activeLog = $st->fetch() ?: null;
}
if (!$activeLog) {
    $st = $pdo->prepare("SELECT * FROM workout_logs WHERE user_id = ? AND status = 'in_progress' ORDER BY id DESC LIMIT 1");
    $st->execute([$userId]);
    $activeLog = $st->fetch() ?: null;
}

$sessionExercises = [];
if ($activeLog && !empty($activeLog['workout_day_id'])) {
    $sStmt = $pdo->prepare(
        'SELECT we.*, ex.name, ex.category, ex.primary_muscle
         FROM workout_exercises we
         INNER JOIN exercises ex ON ex.id = we.exercise_id
         WHERE we.workout_day_id = ?
         ORDER BY we.sort_order ASC'
    );
    $sStmt->execute([(int) $activeLog['workout_day_id']]);
    $sessionExercises = $sStmt->fetchAll();
} elseif ($activeLog) {
    // Custom freeform session uses 4 popular compound lifts
    $sessionExercises = $pdo->query(
        'SELECT id AS exercise_id, name, category, primary_muscle, recommended_sets AS target_sets, recommended_reps AS target_reps, rest_seconds
         FROM exercises WHERE id IN (1, 7, 13, 34)'
    )->fetchAll();
}

$pageTitle = 'Live Workout Tracker';
$pageSubtitle = $activeLog ? 'Session in progress: ' . $activeLog['workout_title'] : 'Start a scheduled workout day or custom session';
$activeNav = 'tracker';

require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!$activeLog): ?>
  <div class="gf-card">
    <h2 class="gf-card-title mb-3"><i class="fa-solid fa-play-circle"></i> Choose A Session To Start</h2>
    <?php if ($plan && !empty($plan['days'])): ?>
      <div class="gf-cal-grid">
        <?php foreach ($plan['days'] as $d):
          if ((int) $d['is_rest_day'] === 1) continue;
          $isTarget = $requestedDayId === (int) $d['id'];
        ?>
          <div class="gf-day-card <?= $isTarget ? 'today' : '' ?>">
            <div class="d-flex justify-content-between align-items-center">
              <strong style="color:var(--gf-accent-2);text-transform:uppercase;font-size:0.82rem;"><?= e($d['day_of_week']) ?></strong>
              <span class="gf-badge badge-muted"><?= (int) $d['exercise_count'] ?> exercises</span>
            </div>
            <h3><?= e($d['day_title']) ?></h3>
            <div class="small" style="color:var(--gf-muted);">Est. <?= (int) $d['estimated_minutes'] ?> min</div>
            <form method="post" class="mt-auto">
              <?= gf_csrf_field() ?>
              <input type="hidden" name="action" value="start_session">
              <input type="hidden" name="workout_day_id" value="<?= (int) $d['id'] ?>">
              <input type="hidden" name="workout_title" value="<?= e($d['day_title']) ?>">
              <button type="submit" class="btn-gf w-100"><i class="fa-solid fa-play"></i> Start Workout</button>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p style="color:var(--gf-muted);">No workout plan found yet. Start a quick custom session or build a plan first.</p>
      <div class="d-flex gap-2 flex-wrap">
        <form method="post">
          <?= gf_csrf_field() ?>
          <input type="hidden" name="action" value="start_session">
          <input type="hidden" name="workout_day_id" value="0">
          <input type="hidden" name="workout_title" value="Quick Full-Body Session">
          <button type="submit" class="btn-gf"><i class="fa-solid fa-bolt"></i> Start Quick Session</button>
        </form>
        <a href="<?= e(url('dashboard/workout-plans.php')) ?>" class="btn-gf-outline">Create Workout Plan</a>
      </div>
    <?php endif; ?>
  </div>
<?php else: ?>
  <form method="post" id="trackerForm">
    <?= gf_csrf_field() ?>
    <input type="hidden" name="action" value="finish_session">
    <input type="hidden" name="workout_log_id" value="<?= (int) $activeLog['id'] ?>">

    <div class="gf-card mb-4">
      <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
          <span class="gf-badge badge-orange mb-1"><i class="fa-solid fa-circle fa-beat-fade"></i> LIVE SESSION</span>
          <h2 style="font-size:1.7rem;"><?= e($activeLog['workout_title']) ?></h2>
          <div class="small" style="color:var(--gf-muted);">Started <?= e(date('H:i', strtotime((string) $activeLog['started_at']))) ?> &middot; Complete sets and press Finish to save to MySQL.</div>
        </div>
        <div class="d-flex align-items-center gap-3">
          <div class="text-end">
            <div class="gf-label mb-0">Completion</div>
            <div class="gf-kpi-value" style="font-size:1.8rem;color:var(--gf-accent);" id="livePct">0%</div>
          </div>
          <div class="text-end">
            <div class="gf-label mb-0">Timer</div>
            <div class="gf-kpi-value" style="font-size:1.8rem;" id="liveTimer">00:00</div>
          </div>
        </div>
      </div>
      <div class="gf-progress mt-3"><div class="gf-progress-fill" id="liveBar" style="width:0%;"></div></div>
    </div>

    <div class="d-grid gap-3 mb-4">
      <?php foreach ($sessionExercises as $ex):
        $exId = (int) $ex['exercise_id'];
        $setsCount = max(1, min(8, (int) ($ex['target_sets'] ?? 3)));
      ?>
        <div class="gf-card">
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
              <h3 style="font-size:1.3rem;">
                <a href="<?= e(url('dashboard/exercise-details.php?id=' . $exId)) ?>" target="_blank" class="text-white"><?= e($ex['name']) ?></a>
              </h3>
              <div class="small" style="color:var(--gf-muted);">
                <?= e($ex['category']) ?> &middot; Target: <?= $setsCount ?> &times; <?= e($ex['target_reps']) ?> &middot; Rest <?= e(gf_format_rest((int) $ex['rest_seconds'])) ?>
              </div>
            </div>
            <span class="gf-badge badge-muted"><?= e($ex['primary_muscle']) ?></span>
          </div>

          <div class="gf-table-wrap">
            <table class="gf-table">
              <thead><tr><th style="width:65px;">Set</th><th>Weight (kg)</th><th>Reps</th><th style="width:90px;">Done</th></tr></thead>
              <tbody>
                <?php for ($s = 1; $s <= $setsCount; $s++): ?>
                  <tr>
                    <td><strong>#<?= $s ?></strong></td>
                    <td><input type="number" step="0.5" min="0" name="sets[<?= $exId ?>][<?= $s ?>][weight]" class="gf-input py-1" style="max-width:130px;" placeholder="0"></td>
                    <td><input type="number" min="0" name="sets[<?= $exId ?>][<?= $s ?>][reps]" class="gf-input py-1" style="max-width:110px;" value="10"></td>
                    <td><input type="checkbox" name="sets[<?= $exId ?>][<?= $s ?>][done]" value="1" class="form-check-input js-set-done" style="width:20px;height:20px;accent-color:#FF5722;"></td>
                  </tr>
                <?php endfor; ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="gf-card">
      <div class="row g-3 align-items-end">
        <div class="col-md-3">
          <label class="gf-label">Duration (minutes)</label>
          <input type="number" name="duration_minutes" id="durationInput" min="1" max="300" class="gf-input" value="45">
        </div>
        <div class="col-md-6">
          <label class="gf-label">Session Notes</label>
          <input type="text" name="notes" class="gf-input" placeholder="e.g. Felt strong on top set, increase 2.5kg next week">
        </div>
        <div class="col-md-3">
          <button type="submit" class="btn-gf w-100 py-2"><i class="fa-solid fa-flag-checkered"></i> Finish &amp; Save</button>
        </div>
      </div>
    </div>
  </form>

  <?php
  $extraScripts = <<<'HTML'
<script>
const checkboxes = Array.from(document.querySelectorAll('.js-set-done'));
const livePct = document.getElementById('livePct');
const liveBar = document.getElementById('liveBar');
function updatePct() {
  const done = checkboxes.filter(c => c.checked).length;
  const pct = checkboxes.length ? Math.round((done / checkboxes.length) * 100) : 0;
  if (livePct) livePct.textContent = `${pct}%`;
  if (liveBar) liveBar.style.width = `${pct}%`;
}
checkboxes.forEach(c => c.addEventListener('change', updatePct));

// Elapsed timer
let secs = 0;
const timerEl = document.getElementById('liveTimer');
const durInput = document.getElementById('durationInput');
setInterval(() => {
  secs++;
  const m = String(Math.floor(secs / 60)).padStart(2, '0');
  const s = String(secs % 60).padStart(2, '0');
  if (timerEl) timerEl.textContent = `${m}:${s}`;
  if (durInput && secs >= 60) durInput.value = String(Math.floor(secs / 60));
}, 1000);
</script>
HTML;
  ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php';

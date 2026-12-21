<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = gf_require_auth();
$pdo = gf_db();
$userId = (int) $user['id'];

$totalsStmt = $pdo->prepare(
    "SELECT COUNT(*) AS sessions,
            COALESCE(SUM(duration_minutes), 0) AS total_mins,
            COALESCE(SUM(total_volume), 0) AS total_vol,
            COALESCE(AVG(completion_pct), 0) AS avg_pct
     FROM workout_logs WHERE user_id = ? AND status = 'completed'"
);
$totalsStmt->execute([$userId]);
$totals = $totalsStmt->fetch();
$streak = gf_compute_streak($pdo, $userId);

// Personal Records per exercise
$prStmt = $pdo->prepare(
    'SELECT ex.id, ex.name, ex.category,
            MAX(el.weight_kg) AS max_weight,
            MAX(el.reps_completed) AS max_reps,
            MAX(el.created_at) AS achieved_at
     FROM exercise_logs el
     INNER JOIN workout_logs wl ON wl.id = el.workout_log_id
     INNER JOIN exercises ex ON ex.id = el.exercise_id
     WHERE wl.user_id = ? AND el.weight_kg > 0
     GROUP BY ex.id, ex.name, ex.category
     ORDER BY max_weight DESC
     LIMIT 12'
);
$prStmt->execute([$userId]);
$prs = $prStmt->fetchAll();

// Workout History
$histStmt = $pdo->prepare(
    "SELECT * FROM workout_logs WHERE user_id = ? AND status = 'completed' ORDER BY started_at DESC LIMIT 30"
);
$histStmt->execute([$userId]);
$history = $histStmt->fetchAll();

// Chart data (last 10 completed workouts)
$chartRows = array_reverse(array_slice($history, 0, 10));
$labels = array_map(fn($r) => date('M j', strtotime((string) $r['started_at'])), $chartRows);
$volumes = array_map(fn($r) => (float) $r['total_volume'], $chartRows);

$pageTitle = 'Progress, PRs & History';
$pageSubtitle = 'Track strength progression, total volume, streaks, and personal records';
$activeNav = 'progress';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="gf-kpi-grid">
  <div class="gf-kpi">
    <div><div class="gf-kpi-label">Completed Sessions</div><div class="gf-kpi-value"><?= (int) $totals['sessions'] ?></div><div class="gf-kpi-sub">Logged in MySQL</div></div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-dumbbell"></i></span>
  </div>
  <div class="gf-kpi">
    <div><div class="gf-kpi-label">Total Volume Lifted</div><div class="gf-kpi-value" style="color:var(--gf-accent);"><?= number_format((float) $totals['total_vol'], 0) ?> <span style="font-size:1rem;">kg</span></div><div class="gf-kpi-sub">Weight &times; reps</div></div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-weight-hanging"></i></span>
  </div>
  <div class="gf-kpi">
    <div><div class="gf-kpi-label">Avg Completion</div><div class="gf-kpi-value" style="color:var(--gf-green);"><?= (int) round((float) $totals['avg_pct']) ?>%</div><div class="gf-kpi-sub"><?= (int) $totals['total_mins'] ?> total minutes</div></div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-bullseye"></i></span>
  </div>
  <div class="gf-kpi">
    <div><div class="gf-kpi-label">Active Streak</div><div class="gf-kpi-value"><?= $streak ?> <span style="font-size:1rem;">days</span></div><div class="gf-kpi-sub">Keep it burning</div></div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-fire"></i></span>
  </div>
</div>

<div class="row g-4 mb-4">
  <div class="col-lg-7">
    <div class="gf-card h-100">
      <div class="gf-card-head">
        <h2 class="gf-card-title"><i class="fa-solid fa-chart-line"></i> Volume Trend (Last 10 Workouts)</h2>
      </div>
      <div style="position:relative;height:280px;"><canvas id="volumeTrendChart"></canvas></div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="gf-card h-100">
      <div class="gf-card-head">
        <h2 class="gf-card-title"><i class="fa-solid fa-trophy"></i> Personal Records (PRs)</h2>
      </div>
      <?php if (empty($prs)): ?>
        <p class="small" style="color:var(--gf-muted);">Log weighted sets in the Workout Tracker to unlock personal records.</p>
      <?php else: ?>
        <div class="d-grid gap-2">
          <?php foreach ($prs as $pr): ?>
            <div class="gf-day-item">
              <div>
                <a href="<?= e(url('dashboard/exercise-details.php?id=' . (int) $pr['id'])) ?>" class="text-white fw-semibold"><?= e($pr['name']) ?></a>
                <div class="small" style="color:var(--gf-muted);"><?= e($pr['category']) ?> &middot; <?= e(date('M j', strtotime((string) $pr['achieved_at']))) ?></div>
              </div>
              <span class="gf-badge badge-orange"><?= number_format((float) $pr['max_weight'], 1) ?> kg</span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="gf-card">
  <div class="gf-card-head">
    <h2 class="gf-card-title"><i class="fa-solid fa-clock-rotate-left"></i> Completed Workout History</h2>
  </div>
  <div class="gf-table-wrap">
    <table class="gf-table">
      <thead><tr><th>Workout</th><th>Date</th><th>Duration</th><th>Volume</th><th>Completion</th><th>Notes</th></tr></thead>
      <tbody>
        <?php if (empty($history)): ?>
          <tr><td colspan="6" class="text-center" style="color:var(--gf-muted);">No completed workouts yet.</td></tr>
        <?php else: foreach ($history as $h): ?>
          <tr>
            <td><strong><?= e($h['workout_title']) ?></strong></td>
            <td><?= e(date('M j, Y H:i', strtotime((string) $h['started_at']))) ?></td>
            <td><?= (int) $h['duration_minutes'] ?> min</td>
            <td><?= number_format((float) $h['total_volume'], 0) ?> kg</td>
            <td><span class="gf-badge badge-easy"><?= (int) round((float) $h['completion_pct']) ?>%</span></td>
            <td style="color:var(--gf-muted);"><?= e($h['notes'] ?: '—') ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php
$lJson = json_encode($labels);
$vJson = json_encode($volumes);
$extraScripts = <<<HTML
<script>
const c = document.getElementById('volumeTrendChart');
if (c) {
  new Chart(c, {
    type: 'line',
    data: {
      labels: {$lJson},
      datasets: [{
        label: 'Session Volume (kg)',
        data: {$vJson},
        borderColor: '#FF5722',
        backgroundColor: 'rgba(255,87,34,0.16)',
        fill: true,
        tension: 0.35,
        pointBackgroundColor: '#FF8C42',
        pointRadius: 4
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { labels: { color: '#cfcfcf' } } },
      scales: {
        x: { ticks: { color: '#a0a0a0' }, grid: { color: '#242424' } },
        y: { beginAtZero: true, ticks: { color: '#a0a0a0' }, grid: { color: '#242424' } }
      }
    }
  });
}
</script>
HTML;
require_once __DIR__ . '/../includes/footer.php';

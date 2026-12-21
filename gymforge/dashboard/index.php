<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = gf_require_auth();
$pdo = gf_db();
$userId = (int) $user['id'];

$totalExercises = (int) $pdo->query('SELECT COUNT(*) FROM exercises')->fetchColumn();
$plan = gf_get_member_active_plan($pdo, $userId);

$todayDow = date('l');
$todayWorkout = null;
$totalWeekly = 0;
$upcomingDays = [];

if ($plan && !empty($plan['days'])) {
    $dayIndex = array_search($todayDow, DAYS_OF_WEEK, true);
    foreach ($plan['days'] as $d) {
        if ((int) $d['is_rest_day'] === 0) {
            $totalWeekly++;
        }
        if ($d['day_of_week'] === $todayDow) {
            $todayWorkout = $d;
        }
    }
    // Sort upcoming starting from today
    foreach ($plan['days'] as $d) {
        $idx = array_search($d['day_of_week'], DAYS_OF_WEEK, true);
        if ($idx !== false && $idx >= $dayIndex) {
            $upcomingDays[] = $d;
        }
    }
    foreach ($plan['days'] as $d) {
        $idx = array_search($d['day_of_week'], DAYS_OF_WEEK, true);
        if ($idx !== false && $idx < $dayIndex) {
            $upcomingDays[] = $d;
        }
    }
}

$weekStart = date('Y-m-d 00:00:00', strtotime('monday this week'));
$completedThisWeekStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM workout_logs WHERE user_id = ? AND status = 'completed' AND started_at >= ?"
);
$completedThisWeekStmt->execute([$userId, $weekStart]);
$completedWeekly = (int) $completedThisWeekStmt->fetchColumn();
$remainingWeekly = max(0, $totalWeekly - $completedWeekly);
$streak = gf_compute_streak($pdo, $userId);

// Last 7 days activity chart data
$chartLabels = [];
$chartVolumes = [];
$chartDurations = [];
$activityStmt = $pdo->prepare(
    "SELECT DATE(started_at) AS d, COALESCE(SUM(total_volume), 0) AS vol, COALESCE(SUM(duration_minutes), 0) AS mins
     FROM workout_logs
     WHERE user_id = ? AND status = 'completed' AND started_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
     GROUP BY DATE(started_at)"
);
$activityStmt->execute([$userId]);
$actMap = [];
foreach ($activityStmt->fetchAll() as $row) {
    $actMap[$row['d']] = $row;
}
for ($i = 6; $i >= 0; $i--) {
    $dateKey = date('Y-m-d', strtotime("-{$i} days"));
    $chartLabels[] = date('D', strtotime($dateKey));
    $chartVolumes[] = (float) ($actMap[$dateKey]['vol'] ?? 0);
    $chartDurations[] = (int) ($actMap[$dateKey]['mins'] ?? 0);
}

$recentStmt = $pdo->prepare(
    "SELECT id, workout_title, status, started_at, duration_minutes, completion_pct, total_volume
     FROM workout_logs
     WHERE user_id = ?
     ORDER BY started_at DESC
     LIMIT 6"
);
$recentStmt->execute([$userId]);
$recentLogs = $recentStmt->fetchAll();

$todayExercises = [];
if ($todayWorkout && (int) $todayWorkout['is_rest_day'] === 0) {
    $teStmt = $pdo->prepare(
        "SELECT we.*, ex.name, ex.category, ex.primary_muscle
         FROM workout_exercises we
         INNER JOIN exercises ex ON ex.id = we.exercise_id
         WHERE we.workout_day_id = ?
         ORDER BY we.sort_order ASC"
    );
    $teStmt->execute([(int) $todayWorkout['id']]);
    $todayExercises = $teStmt->fetchAll();
}

$pageTitle = 'Welcome, ' . $user['full_name'];
$pageSubtitle = date('l, F j, Y') . ' — Your live training overview';
$activeNav = 'dashboard';
$topbarActions = '<a href="' . e(url('dashboard/workout-tracker.php')) . '" class="btn-gf btn-gf-sm"><i class="fa-solid fa-play"></i> Start Workout</a>'
               . '<a href="' . e(url('dashboard/workout-plans.php')) . '" class="btn-gf-outline btn-gf-sm"><i class="fa-solid fa-plus"></i> Manage Plan</a>';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="gf-kpi-grid">
  <div class="gf-kpi">
    <div>
      <div class="gf-kpi-label">Weekly Workouts</div>
      <div class="gf-kpi-value"><?= $totalWeekly ?></div>
      <div class="gf-kpi-sub"><?= $plan ? e($plan['title']) : 'No active plan yet' ?></div>
    </div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-calendar-check"></i></span>
  </div>
  <div class="gf-kpi">
    <div>
      <div class="gf-kpi-label">Completed This Week</div>
      <div class="gf-kpi-value" style="color:var(--gf-green);"><?= $completedWeekly ?></div>
      <div class="gf-kpi-sub"><?= $remainingWeekly ?> remaining this week</div>
    </div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-circle-check"></i></span>
  </div>
  <div class="gf-kpi">
    <div>
      <div class="gf-kpi-label">Current Streak</div>
      <div class="gf-kpi-value" style="color:var(--gf-accent);"><?= $streak ?> <span style="font-size:1.1rem;">days</span></div>
      <div class="gf-kpi-sub">Consecutive training days</div>
    </div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-fire"></i></span>
  </div>
  <div class="gf-kpi">
    <div>
      <div class="gf-kpi-label">Exercise Library</div>
      <div class="gf-kpi-value"><?= $totalExercises ?></div>
      <div class="gf-kpi-sub">With SVG muscle maps</div>
    </div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-dumbbell"></i></span>
  </div>
</div>

<div class="row g-4 mb-4">
  <div class="col-lg-5">
    <div class="gf-card h-100">
      <div class="gf-card-head">
        <h2 class="gf-card-title"><i class="fa-solid fa-bolt"></i> Today: <?= e($todayDow) ?></h2>
        <?php if ($todayWorkout && (int) $todayWorkout['is_rest_day'] === 0): ?>
          <span class="gf-badge badge-orange"><?= (int) $todayWorkout['estimated_minutes'] ?> min</span>
        <?php endif; ?>
      </div>

      <?php if (!$plan): ?>
        <p style="color:var(--gf-muted);">You don't have an active workout plan yet. Create your custom weekly split to see today's session here.</p>
        <a href="<?= e(url('dashboard/workout-plans.php')) ?>" class="btn-gf"><i class="fa-solid fa-plus"></i> Create Workout Plan</a>
      <?php elseif (!$todayWorkout || (int) $todayWorkout['is_rest_day'] === 1): ?>
        <div class="p-4 text-center" style="background:#121212;border:1px dashed var(--gf-border);border-radius:12px;">
          <i class="fa-solid fa-bed fa-2x mb-2" style="color:var(--gf-accent-2);"></i>
          <h3>Active Recovery &amp; Rest Day</h3>
          <p class="small mb-3" style="color:var(--gf-muted);">Hydrate, hit 8,000 steps, stretch tight areas, and prepare for tomorrow's session.</p>
          <a href="<?= e(url('dashboard/workout-calendar.php')) ?>" class="btn-gf-outline btn-gf-sm">View Full Week</a>
        </div>
      <?php else: ?>
        <h3 class="mb-2" style="color:var(--gf-accent-2);"><?= e($todayWorkout['day_title']) ?></h3>
        <div class="d-grid gap-2 mb-3">
          <?php foreach ($todayExercises as $te): ?>
            <div class="gf-day-item <?= (int) $te['is_completed'] === 1 ? 'done' : '' ?>">
              <div>
                <a href="<?= e(url('dashboard/exercise-details.php?id=' . (int) $te['exercise_id'])) ?>" class="gf-day-ex-title fw-semibold text-white">
                  <?= e($te['name']) ?>
                </a>
                <div class="small" style="color:var(--gf-muted);"><?= (int) $te['target_sets'] ?> sets &times; <?= e($te['target_reps']) ?> &middot; Rest <?= e(gf_format_rest((int) $te['rest_seconds'])) ?></div>
              </div>
              <span class="gf-badge badge-muted"><?= e($te['category']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
        <a href="<?= e(url('dashboard/workout-tracker.php?day_id=' . (int) $todayWorkout['id'])) ?>" class="btn-gf w-100">
          <i class="fa-solid fa-stopwatch"></i> Start Today's Session
        </a>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="gf-card h-100">
      <div class="gf-card-head">
        <h2 class="gf-card-title"><i class="fa-solid fa-chart-column"></i> Weekly Workout Activity (Last 7 Days)</h2>
        <span class="gf-badge badge-orange">Volume (kg)</span>
      </div>
      <div style="position:relative;height:270px;">
        <canvas id="weeklyActivityChart"></canvas>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="gf-card h-100">
      <div class="gf-card-head">
        <h2 class="gf-card-title"><i class="fa-solid fa-calendar-days"></i> Upcoming Schedule</h2>
        <a href="<?= e(url('dashboard/workout-calendar.php')) ?>" class="small">Full Calendar &rarr;</a>
      </div>
      <?php if (empty($upcomingDays)): ?>
        <p class="small" style="color:var(--gf-muted);">No scheduled days yet.</p>
      <?php else: ?>
        <div class="d-grid gap-2">
          <?php foreach (array_slice($upcomingDays, 0, 5) as $d): ?>
            <div class="gf-day-item" style="<?= $d['day_of_week'] === $todayDow ? 'border-color:var(--gf-accent);' : '' ?>">
              <div>
                <strong><?= e($d['day_of_week']) ?></strong>
                <?php if ($d['day_of_week'] === $todayDow): ?>
                  <span class="gf-badge badge-orange ms-1">Today</span>
                <?php endif; ?>
                <div class="small" style="color:var(--gf-muted);"><?= e($d['day_title']) ?></div>
              </div>
              <span class="gf-badge <?= (int) $d['is_rest_day'] === 1 ? 'badge-muted' : 'badge-easy' ?>">
                <?= (int) $d['is_rest_day'] === 1 ? 'Rest' : (int) $d['exercise_count'] . ' lifts' ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="gf-card h-100">
      <div class="gf-card-head">
        <h2 class="gf-card-title"><i class="fa-solid fa-clock-rotate-left"></i> Recent Workout History</h2>
        <a href="<?= e(url('dashboard/progress.php')) ?>" class="small">View All Progress &rarr;</a>
      </div>
      <div class="gf-table-wrap">
        <table class="gf-table">
          <thead>
            <tr><th>Workout</th><th>Date</th><th>Duration</th><th>Volume</th><th>Completion</th></tr>
          </thead>
          <tbody>
            <?php if (empty($recentLogs)): ?>
              <tr><td colspan="5" class="text-center" style="color:var(--gf-muted);">No workouts logged yet. Start your first session!</td></tr>
            <?php else: ?>
              <?php foreach ($recentLogs as $log): ?>
                <tr>
                  <td><strong><?= e($log['workout_title']) ?></strong></td>
                  <td><?= e(date('M j, Y', strtotime((string) $log['started_at']))) ?></td>
                  <td><?= (int) $log['duration_minutes'] ?> min</td>
                  <td><?= number_format((float) $log['total_volume'], 0) ?> kg</td>
                  <td>
                    <span class="gf-badge <?= $log['status'] === 'completed' ? 'badge-easy' : 'badge-mid' ?>">
                      <?= (int) round((float) $log['completion_pct']) ?>%
                    </span>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php
$chartLabelsJson = json_encode($chartLabels);
$chartVolumesJson = json_encode($chartVolumes);
$chartDurationsJson = json_encode($chartDurations);
$extraScripts = <<<HTML
<script>
const ctx = document.getElementById('weeklyActivityChart');
if (ctx) {
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: {$chartLabelsJson},
      datasets: [
        {
          label: 'Total Volume (kg)',
          data: {$chartVolumesJson},
          backgroundColor: 'rgba(255, 87, 34, 0.78)',
          borderColor: '#FF5722',
          borderWidth: 1,
          borderRadius: 6,
          yAxisID: 'y'
        },
        {
          label: 'Duration (min)',
          data: {$chartDurationsJson},
          type: 'line',
          borderColor: '#FF8C42',
          backgroundColor: '#FF8C42',
          tension: 0.35,
          yAxisID: 'y1'
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { labels: { color: '#cfcfcf' } } },
      scales: {
        x: { ticks: { color: '#a0a0a0' }, grid: { color: '#242424' } },
        y: { beginAtZero: true, ticks: { color: '#a0a0a0' }, grid: { color: '#242424' }, position: 'left' },
        y1: { beginAtZero: true, ticks: { color: '#ff8c42' }, grid: { drawOnChartArea: false }, position: 'right' }
      }
    }
  });
}
</script>
HTML;
require_once __DIR__ . '/../includes/footer.php';

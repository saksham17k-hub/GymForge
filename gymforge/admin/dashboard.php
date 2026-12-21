<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = gf_require_role(['admin']);
$pdo = gf_db();

$totalMembers   = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'member'")->fetchColumn();
$activeMembers  = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'member' AND status = 'active'")->fetchColumn();
$totalTrainers  = (int) $pdo->query('SELECT COUNT(*) FROM trainers')->fetchColumn();
$totalExercises = (int) $pdo->query('SELECT COUNT(*) FROM exercises')->fetchColumn();
$totalPlans     = (int) $pdo->query('SELECT COUNT(*) FROM workout_plans')->fetchColumn();
$totalLogs      = (int) $pdo->query("SELECT COUNT(*) FROM workout_logs WHERE status = 'completed'")->fetchColumn();

$catBreakdown = $pdo->query(
    'SELECT category, COUNT(*) AS cnt FROM exercises GROUP BY category ORDER BY cnt DESC'
)->fetchAll();

$recentUsers = $pdo->query(
    'SELECT id, full_name, email, role, status, created_at FROM users ORDER BY id DESC LIMIT 8'
)->fetchAll();

$pageTitle = 'Admin Control Center';
$pageSubtitle = 'System-wide metrics, user governance, exercises, and workout management';
$activeNav = 'admin-dash';
$topbarActions = '<a href="' . e(url('admin/exercises.php')) . '" class="btn-gf btn-gf-sm"><i class="fa-solid fa-plus"></i> Add Exercise</a>'
               . '<a href="' . e(url('admin/users.php')) . '" class="btn-gf-outline btn-gf-sm"><i class="fa-solid fa-users-gear"></i> Manage Users</a>';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="gf-kpi-grid">
  <div class="gf-kpi">
    <div><div class="gf-kpi-label">Total Members</div><div class="gf-kpi-value"><?= $totalMembers ?></div><div class="gf-kpi-sub"><?= $activeMembers ?> active accounts</div></div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-users"></i></span>
  </div>
  <div class="gf-kpi">
    <div><div class="gf-kpi-label">Trainers</div><div class="gf-kpi-value"><?= $totalTrainers ?></div><div class="gf-kpi-sub">Active coaches</div></div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-user-ninja"></i></span>
  </div>
  <div class="gf-kpi">
    <div><div class="gf-kpi-label">Exercises</div><div class="gf-kpi-value" style="color:var(--gf-accent);"><?= $totalExercises ?></div><div class="gf-kpi-sub">13 muscle categories</div></div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-dumbbell"></i></span>
  </div>
  <div class="gf-kpi">
    <div><div class="gf-kpi-label">Workout Plans</div><div class="gf-kpi-value"><?= $totalPlans ?></div><div class="gf-kpi-sub"><?= $totalLogs ?> completed logs</div></div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-layer-group"></i></span>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="gf-card h-100">
      <div class="gf-card-head">
        <h2 class="gf-card-title"><i class="fa-solid fa-chart-pie"></i> Exercises by Category</h2>
        <a href="<?= e(url('admin/exercises.php')) ?>" class="small">Manage CRUD &rarr;</a>
      </div>
      <div style="position:relative;height:280px;"><canvas id="catChart"></canvas></div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="gf-card h-100">
      <div class="gf-card-head">
        <h2 class="gf-card-title"><i class="fa-solid fa-user-plus"></i> Latest Users</h2>
        <a href="<?= e(url('admin/users.php')) ?>" class="small">All Users &rarr;</a>
      </div>
      <div class="gf-table-wrap">
        <table class="gf-table">
          <thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Joined</th></tr></thead>
          <tbody>
            <?php foreach ($recentUsers as $ru): ?>
              <tr>
                <td><strong><?= e($ru['full_name']) ?></strong><div class="small" style="color:var(--gf-muted);"><?= e($ru['email']) ?></div></td>
                <td><span class="gf-badge <?= $ru['role'] === 'admin' ? 'badge-hard' : ($ru['role'] === 'trainer' ? 'badge-mid' : 'badge-easy') ?>"><?= e(ucfirst($ru['role'])) ?></span></td>
                <td><span class="gf-badge <?= $ru['status'] === 'active' ? 'badge-easy' : 'badge-muted' ?>"><?= e($ru['status']) ?></span></td>
                <td class="small"><?= e(date('M j, Y', strtotime((string) $ru['created_at']))) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php
$cLabels = json_encode(array_column($catBreakdown, 'category'));
$cCounts = json_encode(array_map('intval', array_column($catBreakdown, 'cnt')));
$extraScripts = <<<HTML
<script>
const el = document.getElementById('catChart');
if (el) {
  new Chart(el, {
    type: 'bar',
    data: {
      labels: {$cLabels},
      datasets: [{
        label: 'Exercises',
        data: {$cCounts},
        backgroundColor: 'rgba(255,87,34,0.8)',
        borderColor: '#FF5722',
        borderRadius: 5
      }]
    },
    options: {
      indexAxis: 'y',
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { beginAtZero: true, ticks: { color: '#a0a0a0', stepSize: 1 }, grid: { color: '#242424' } },
        y: { ticks: { color: '#d4d4d4' }, grid: { display: false } }
      }
    }
  });
}
</script>
HTML;
require_once __DIR__ . '/../includes/footer.php';

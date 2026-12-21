<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = gf_require_role(['trainer', 'admin']);
$pdo = gf_db();

$tStmt = $pdo->prepare('SELECT * FROM trainers WHERE user_id = ? LIMIT 1');
$tStmt->execute([(int) $user['id']]);
$trainer = $tStmt->fetch();

if ($user['role'] === 'admin' && !$trainer) {
    $assignedCount = (int) $pdo->query("SELECT COUNT(*) FROM trainer_assignments WHERE status = 'active'")->fetchColumn();
    $memberPlans = (int) $pdo->query('SELECT COUNT(*) FROM workout_plans')->fetchColumn();
    $recentSessions = $pdo->query(
        'SELECT wl.*, u.full_name FROM workout_logs wl INNER JOIN users u ON u.id = wl.user_id ORDER BY wl.started_at DESC LIMIT 8'
    )->fetchAll();
} else {
    $trainerId = (int) ($trainer['id'] ?? 0);
    $assignedCount = (int) $pdo->query("SELECT COUNT(*) FROM trainer_assignments WHERE trainer_id = {$trainerId} AND status = 'active'")->fetchColumn();
    $mpStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM workout_plans wp
         INNER JOIN trainer_assignments ta ON ta.member_id = wp.user_id
         WHERE ta.trainer_id = ?'
    );
    $mpStmt->execute([$trainerId]);
    $memberPlans = (int) $mpStmt->fetchColumn();

    $rsStmt = $pdo->prepare(
        'SELECT wl.*, u.full_name FROM workout_logs wl
         INNER JOIN users u ON u.id = wl.user_id
         INNER JOIN trainer_assignments ta ON ta.member_id = wl.user_id
         WHERE ta.trainer_id = ?
         ORDER BY wl.started_at DESC LIMIT 8'
    );
    $rsStmt->execute([$trainerId]);
    $recentSessions = $rsStmt->fetchAll();
}

$totalExercises = (int) $pdo->query('SELECT COUNT(*) FROM exercises')->fetchColumn();

$pageTitle = 'Trainer Command Hub';
$pageSubtitle = $trainer ? $trainer['specialty'] . ' • ' . $trainer['availability'] : 'Coaching oversight across all active members';
$activeNav = 'trainer-dash';
$topbarActions = '<a href="' . e(url('trainer/members.php')) . '" class="btn-gf btn-gf-sm"><i class="fa-solid fa-users-line"></i> Manage Assigned Members</a>';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="gf-kpi-grid">
  <div class="gf-kpi">
    <div><div class="gf-kpi-label">Assigned Members</div><div class="gf-kpi-value" style="color:var(--gf-accent);"><?= $assignedCount ?></div><div class="gf-kpi-sub">Active coaching roster</div></div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-users"></i></span>
  </div>
  <div class="gf-kpi">
    <div><div class="gf-kpi-label">Member Workout Plans</div><div class="gf-kpi-value"><?= $memberPlans ?></div><div class="gf-kpi-sub">Assigned splits</div></div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-clipboard-list"></i></span>
  </div>
  <div class="gf-kpi">
    <div><div class="gf-kpi-label">Exercise Database</div><div class="gf-kpi-value"><?= $totalExercises ?></div><div class="gf-kpi-sub">Available to prescribe</div></div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-dumbbell"></i></span>
  </div>
  <div class="gf-kpi">
    <div><div class="gf-kpi-label">Experience</div><div class="gf-kpi-value"><?= $trainer ? (int) $trainer['experience_years'] : 10 ?> <span style="font-size:1rem;">yrs</span></div><div class="gf-kpi-sub"><?= e($trainer['certifications'] ?? 'Admin Oversight') ?></div></div>
    <span class="gf-kpi-icon"><i class="fa-solid fa-award"></i></span>
  </div>
</div>

<div class="gf-card">
  <div class="gf-card-head">
    <h2 class="gf-card-title"><i class="fa-solid fa-bolt"></i> Recent Member Workout Activity</h2>
    <a href="<?= e(url('trainer/members.php')) ?>" class="small">View Roster &rarr;</a>
  </div>
  <div class="gf-table-wrap">
    <table class="gf-table">
      <thead><tr><th>Member</th><th>Workout</th><th>Date</th><th>Duration</th><th>Volume</th><th>Status</th></tr></thead>
      <tbody>
        <?php if (empty($recentSessions)): ?>
          <tr><td colspan="6" class="text-center" style="color:var(--gf-muted);">No recent workouts from assigned members yet.</td></tr>
        <?php else: foreach ($recentSessions as $s): ?>
          <tr>
            <td><strong><?= e($s['full_name']) ?></strong></td>
            <td><?= e($s['workout_title']) ?></td>
            <td><?= e(date('M j, Y', strtotime((string) $s['started_at']))) ?></td>
            <td><?= (int) $s['duration_minutes'] ?> min</td>
            <td><?= number_format((float) $s['total_volume'], 0) ?> kg</td>
            <td><span class="gf-badge <?= $s['status'] === 'completed' ? 'badge-easy' : 'badge-mid' ?>"><?= e($s['status']) ?></span></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php';

<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$user = gf_require_role(['trainer', 'admin']);
$pdo = gf_db();

$tStmt = $pdo->prepare('SELECT id FROM trainers WHERE user_id = ? LIMIT 1');
$tStmt->execute([(int) $user['id']]);
$trainerId = (int) ($tStmt->fetchColumn() ?: 0);

// Update trainer notes on an assigned member
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_note') {
    gf_require_csrf();
    $assignId = (int) ($_POST['assignment_id'] ?? 0);
    $notes = trim((string) ($_POST['notes'] ?? ''));
    if ($user['role'] === 'admin') {
        $pdo->prepare('UPDATE trainer_assignments SET notes = ? WHERE id = ?')->execute([$notes, $assignId]);
    } else {
        $pdo->prepare('UPDATE trainer_assignments SET notes = ? WHERE id = ? AND trainer_id = ?')->execute([$notes, $assignId, $trainerId]);
    }
    gf_flash('success', 'Coaching notes updated.');
    gf_redirect(url('trainer/members.php'));
}

if ($user['role'] === 'admin') {
    $members = $pdo->query(
        "SELECT ta.id AS assignment_id, ta.status AS assign_status, ta.notes,
                u.id AS member_id, u.full_name, u.email, u.phone, u.fitness_goal,
                tu.full_name AS trainer_name,
                (SELECT COUNT(*) FROM workout_plans wp WHERE wp.user_id = u.id) AS plan_count,
                (SELECT COUNT(*) FROM workout_logs wl WHERE wl.user_id = u.id AND wl.status = 'completed') AS completed_logs
         FROM trainer_assignments ta
         INNER JOIN users u ON u.id = ta.member_id
         INNER JOIN trainers t ON t.id = ta.trainer_id
         INNER JOIN users tu ON tu.id = t.user_id
         ORDER BY u.full_name ASC"
    )->fetchAll();
} else {
    $stmt = $pdo->prepare(
        "SELECT ta.id AS assignment_id, ta.status AS assign_status, ta.notes,
                u.id AS member_id, u.full_name, u.email, u.phone, u.fitness_goal,
                (SELECT COUNT(*) FROM workout_plans wp WHERE wp.user_id = u.id) AS plan_count,
                (SELECT COUNT(*) FROM workout_logs wl WHERE wl.user_id = u.id AND wl.status = 'completed') AS completed_logs
         FROM trainer_assignments ta
         INNER JOIN users u ON u.id = ta.member_id
         WHERE ta.trainer_id = ?
         ORDER BY u.full_name ASC"
    );
    $stmt->execute([$trainerId]);
    $members = $stmt->fetchAll();
}

$pageTitle = 'Assigned Members';
$pageSubtitle = 'Manage coaching notes and build personalized workout schedules for your athletes';
$activeNav = 'trainer-members';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="gf-card">
  <div class="gf-card-head">
    <h2 class="gf-card-title"><i class="fa-solid fa-users-line"></i> Member Roster (<?= count($members) ?>)</h2>
  </div>
  <div class="gf-table-wrap">
    <table class="gf-table">
      <thead>
        <tr>
          <th>Member</th>
          <th>Goal</th>
          <?php if ($user['role'] === 'admin'): ?><th>Trainer</th><?php endif; ?>
          <th>Stats</th>
          <th>Coaching Notes</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($members)): ?>
          <tr><td colspan="6" class="text-center" style="color:var(--gf-muted);">No members assigned yet. Ask an Admin to assign members in Users &amp; Trainers.</td></tr>
        <?php else: foreach ($members as $m): ?>
          <tr>
            <td>
              <strong><?= e($m['full_name']) ?></strong>
              <div class="small" style="color:var(--gf-muted);"><?= e($m['email']) ?></div>
            </td>
            <td><span class="gf-badge badge-orange"><?= e($m['fitness_goal'] ?: 'General Fitness') ?></span></td>
            <?php if ($user['role'] === 'admin'): ?>
              <td><?= e($m['trainer_name'] ?? '—') ?></td>
            <?php endif; ?>
            <td class="small">
              <div><?= (int) $m['plan_count'] ?> plans</div>
              <div style="color:var(--gf-green);"><?= (int) $m['completed_logs'] ?> logged sessions</div>
            </td>
            <td>
              <form method="post" class="d-flex gap-1 align-items-center m-0">
                <?= gf_csrf_field() ?>
                <input type="hidden" name="action" value="update_note">
                <input type="hidden" name="assignment_id" value="<?= (int) $m['assignment_id'] ?>">
                <input type="text" name="notes" class="gf-input py-1" style="min-width:190px;" value="<?= e($m['notes'] ?? '') ?>" placeholder="Add coaching note...">
                <button type="submit" class="btn-gf-outline btn-gf-sm">Save</button>
              </form>
            </td>
            <td>
              <a href="<?= e(url('dashboard/workout-plans.php?member_id=' . (int) $m['member_id'])) ?>" class="btn-gf btn-gf-sm">
                <i class="fa-solid fa-clipboard-list"></i> Manage Plan
              </a>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php';

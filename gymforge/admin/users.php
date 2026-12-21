<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$admin = gf_require_role(['admin']);
$pdo = gf_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    gf_require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create_user') {
            $name = trim((string) ($_POST['full_name'] ?? ''));
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $pass = (string) ($_POST['password'] ?? '');
            $role = in_array($_POST['role'] ?? 'member', ['admin', 'trainer', 'member'], true) ? $_POST['role'] : 'member';
            $goal = trim((string) ($_POST['fitness_goal'] ?? 'General Fitness'));
            $spec = trim((string) ($_POST['specialty'] ?? 'Strength & Conditioning'));

            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 6) {
                throw new RuntimeException('Name, valid email, and password (6+ chars) are required.');
            }
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, fitness_goal, status) VALUES (?, ?, ?, ?, ?, 'active')")
                ->execute([$name, $email, password_hash($pass, PASSWORD_BCRYPT), $role, $goal]);
            $uid = (int) $pdo->lastInsertId();
            if ($role === 'trainer') {
                $pdo->prepare('INSERT INTO trainers (user_id, specialty, experience_years) VALUES (?, ?, 3)')->execute([$uid, $spec]);
            }
            $pdo->commit();
            gf_flash('success', ucfirst($role) . ' account created for ' . $name . '.');
        } elseif ($action === 'update_role') {
            $uid = (int) ($_POST['user_id'] ?? 0);
            $role = in_array($_POST['role'] ?? 'member', ['admin', 'trainer', 'member'], true) ? $_POST['role'] : 'member';
            $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
            if ($uid === (int) $admin['id'] && ($role !== 'admin' || $status !== 'active')) {
                throw new RuntimeException('You cannot demote or deactivate your own admin account.');
            }
            $pdo->prepare('UPDATE users SET role = ?, status = ? WHERE id = ?')->execute([$role, $status, $uid]);
            if ($role === 'trainer') {
                $pdo->prepare('INSERT IGNORE INTO trainers (user_id, specialty) VALUES (?, ?)')->execute([$uid, 'Personal Training']);
            }
            gf_flash('success', 'User updated.');
        } elseif ($action === 'delete_user') {
            $uid = (int) ($_POST['user_id'] ?? 0);
            if ($uid === (int) $admin['id']) {
                throw new RuntimeException('You cannot delete your own account.');
            }
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
            gf_flash('success', 'User deleted.');
        } elseif ($action === 'assign_trainer') {
            $trainerId = (int) ($_POST['trainer_id'] ?? 0);
            $memberId = (int) ($_POST['member_id'] ?? 0);
            $notes = trim((string) ($_POST['notes'] ?? ''));
            if ($trainerId <= 0 || $memberId <= 0) {
                throw new RuntimeException('Select both a trainer and a member.');
            }
            $pdo->prepare(
                "INSERT INTO trainer_assignments (trainer_id, member_id, assigned_by, status, notes)
                 VALUES (?, ?, ?, 'active', ?)
                 ON DUPLICATE KEY UPDATE status = 'active', notes = VALUES(notes)"
            )->execute([$trainerId, $memberId, (int) $admin['id'], $notes]);
            gf_flash('success', 'Trainer assigned to member.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        gf_flash('error', $e->getMessage());
    }
    gf_redirect(url('admin/users.php'));
}

$users = $pdo->query('SELECT * FROM users ORDER BY role ASC, full_name ASC')->fetchAll();
$trainers = $pdo->query('SELECT t.id, u.full_name, t.specialty FROM trainers t INNER JOIN users u ON u.id = t.user_id ORDER BY u.full_name')->fetchAll();
$membersOnly = array_filter($users, fn($u) => $u['role'] === 'member');

$pageTitle = 'Users, Roles & Trainers';
$pageSubtitle = 'Full CRUD over admins, trainers, members, and coaching assignments';
$activeNav = 'admin-users';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-4 mb-4">
  <div class="col-lg-7">
    <div class="gf-card h-100">
      <h2 class="gf-card-title mb-3"><i class="fa-solid fa-user-plus"></i> Create User / Trainer</h2>
      <form method="post" class="row g-3">
        <?= gf_csrf_field() ?>
        <input type="hidden" name="action" value="create_user">
        <div class="col-sm-6">
          <label class="gf-label">Full Name</label>
          <input type="text" name="full_name" class="gf-input" required>
        </div>
        <div class="col-sm-6">
          <label class="gf-label">Email</label>
          <input type="email" name="email" class="gf-input" required>
        </div>
        <div class="col-sm-4">
          <label class="gf-label">Password</label>
          <input type="password" name="password" class="gf-input" minlength="6" required>
        </div>
        <div class="col-sm-4">
          <label class="gf-label">Role</label>
          <select name="role" class="gf-select">
            <option value="member">Member</option>
            <option value="trainer">Trainer</option>
            <option value="admin">Admin</option>
          </select>
        </div>
        <div class="col-sm-4">
          <label class="gf-label">Goal / Specialty</label>
          <input type="text" name="specialty" class="gf-input" placeholder="e.g. Hypertrophy">
        </div>
        <div class="col-12"><button type="submit" class="btn-gf">Create Account</button></div>
      </form>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="gf-card h-100">
      <h2 class="gf-card-title mb-3"><i class="fa-solid fa-link"></i> Assign Trainer to Member</h2>
      <form method="post" class="d-grid gap-3">
        <?= gf_csrf_field() ?>
        <input type="hidden" name="action" value="assign_trainer">
        <div>
          <label class="gf-label">Trainer</label>
          <select name="trainer_id" class="gf-select" required>
            <?php foreach ($trainers as $tr): ?>
              <option value="<?= (int) $tr['id'] ?>"><?= e($tr['full_name']) ?> (<?= e($tr['specialty']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="gf-label">Member</label>
          <select name="member_id" class="gf-select" required>
            <?php foreach ($membersOnly as $mb): ?>
              <option value="<?= (int) $mb['id'] ?>"><?= e($mb['full_name']) ?> (<?= e($mb['email']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="gf-label">Assignment Notes</label>
          <input type="text" name="notes" class="gf-input" placeholder="e.g. 12-week strength block">
        </div>
        <button type="submit" class="btn-gf">Assign Coach</button>
      </form>
    </div>
  </div>
</div>

<div class="gf-card">
  <div class="gf-card-head">
    <h2 class="gf-card-title"><i class="fa-solid fa-users-gear"></i> All Accounts (<?= count($users) ?>)</h2>
  </div>
  <div class="gf-table-wrap">
    <table class="gf-table">
      <thead><tr><th>User</th><th>Role &amp; Status</th><th>Goal</th><th>Last Login</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td><strong><?= e($u['full_name']) ?></strong><div class="small" style="color:var(--gf-muted);"><?= e($u['email']) ?></div></td>
            <td>
              <form method="post" class="d-flex gap-1 align-items-center m-0">
                <?= gf_csrf_field() ?>
                <input type="hidden" name="action" value="update_role">
                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                <select name="role" class="gf-select py-1" style="width:110px;">
                  <?php foreach (['member', 'trainer', 'admin'] as $r): ?>
                    <option value="<?= $r ?>" <?= $u['role'] === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
                  <?php endforeach; ?>
                </select>
                <select name="status" class="gf-select py-1" style="width:105px;">
                  <option value="active" <?= $u['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                  <option value="inactive" <?= $u['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
                <button type="submit" class="btn-gf-outline btn-gf-sm">Save</button>
              </form>
            </td>
            <td class="small"><?= e($u['fitness_goal'] ?: '—') ?></td>
            <td class="small" style="color:var(--gf-muted);"><?= $u['last_login_at'] ? e(date('M j, H:i', strtotime((string) $u['last_login_at']))) : 'Never' ?></td>
            <td>
              <?php if ((int) $u['id'] !== (int) $admin['id']): ?>
                <form method="post" class="m-0">
                  <?= gf_csrf_field() ?>
                  <input type="hidden" name="action" value="delete_user">
                  <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                  <button type="submit" class="btn-gf-danger btn-gf-sm" data-confirm="Delete user <?= e($u['full_name']) ?>?"><i class="fa-solid fa-trash"></i></button>
                </form>
              <?php else: ?>
                <span class="gf-badge badge-muted">You</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php';

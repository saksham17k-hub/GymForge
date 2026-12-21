<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
gf_start_session();

if (gf_is_logged_in()) {
    gf_redirect(gf_home_for_role(gf_user()['role']));
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    gf_require_csrf();
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone    = trim((string) ($_POST['phone'] ?? ''));
    $goal     = trim((string) ($_POST['fitness_goal'] ?? 'Strength & Muscle Growth'));
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['password_confirm'] ?? '');

    if (strlen($fullName) < 2) {
        $error = 'Please enter your full name (at least 2 characters).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters long.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        try {
            gf_ensure_seed_data();
            $pdo = gf_db();
            $exists = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $exists->execute([$email]);
            if ($exists->fetchColumn()) {
                $error = 'An account with this email already exists.';
            } else {
                // Public registration always assigns the least-privileged 'member' role
                $stmt = $pdo->prepare(
                    "INSERT INTO users (full_name, email, password_hash, role, phone, fitness_goal, status)
                     VALUES (?, ?, ?, 'member', ?, ?, 'active')"
                );
                $stmt->execute([
                    $fullName,
                    $email,
                    password_hash($password, PASSWORD_BCRYPT),
                    $phone !== '' ? $phone : null,
                    $goal !== '' ? $goal : 'General Fitness',
                ]);
                $newId = (int) $pdo->lastInsertId();
                gf_login_user([
                    'id'        => $newId,
                    'full_name' => $fullName,
                    'email'     => $email,
                    'role'      => 'member',
                    'status'    => 'active',
                ]);
                gf_flash('success', 'Account created! Welcome to GYMFORGE.');
                gf_redirect(url('dashboard/index.php'));
            }
        } catch (Throwable $e) {
            error_log('[gymforge-register] ' . $e->getMessage());
            $error = 'Registration failed. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Register — <?= e(APP_NAME) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="gf-auth-page">
  <div class="gf-auth-card">
    <a href="<?= e(url('index.php')) ?>" class="gf-brand p-0 mb-4">
      <span class="gf-brand-mark"><i class="fa-solid fa-dumbbell"></i></span>
      <div>
        <div class="gf-brand-title">GYM<span>FORGE</span></div>
        <div class="gf-brand-sub">Create Member Account</div>
      </div>
    </a>

    <h1 class="mb-1" style="font-size:2rem;">Join GymForge</h1>
    <p class="mb-4" style="color:var(--gf-muted);font-size:0.9rem;">Build custom workout plans, visualize target muscles, and track every PR.</p>

    <?php if ($error !== ''): ?>
      <div class="gf-alert gf-alert-error"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($error) ?></span></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('register.php')) ?>">
      <?= gf_csrf_field() ?>
      <div class="mb-3">
        <label class="gf-label" for="full_name">Full Name</label>
        <input type="text" id="full_name" name="full_name" class="gf-input" required value="<?= e($_POST['full_name'] ?? '') ?>" placeholder="Jordan Steele">
      </div>
      <div class="mb-3">
        <label class="gf-label" for="email">Email Address</label>
        <input type="email" id="email" name="email" class="gf-input" required value="<?= e($_POST['email'] ?? '') ?>" placeholder="you@example.com">
      </div>
      <div class="row g-2 mb-3">
        <div class="col-sm-6">
          <label class="gf-label" for="phone">Phone (Optional)</label>
          <input type="text" id="phone" name="phone" class="gf-input" value="<?= e($_POST['phone'] ?? '') ?>" placeholder="+1 555-0199">
        </div>
        <div class="col-sm-6">
          <label class="gf-label" for="fitness_goal">Primary Goal</label>
          <select id="fitness_goal" name="fitness_goal" class="gf-select">
            <option>Lean Muscle Gain</option>
            <option>Strength &amp; Powerlifting</option>
            <option>Fat Loss &amp; Endurance</option>
            <option>Athletic Conditioning</option>
          </select>
        </div>
      </div>
      <div class="row g-2 mb-4">
        <div class="col-sm-6">
          <label class="gf-label" for="password">Password (8+ chars)</label>
          <input type="password" id="password" name="password" class="gf-input" required minlength="8">
        </div>
        <div class="col-sm-6">
          <label class="gf-label" for="password_confirm">Confirm Password</label>
          <input type="password" id="password_confirm" name="password_confirm" class="gf-input" required minlength="8">
        </div>
      </div>
      <button type="submit" class="btn-gf w-100 py-2"><i class="fa-solid fa-user-plus"></i> Create Account</button>
    </form>

    <div class="d-flex justify-content-between mt-4" style="font-size:0.86rem;">
      <a href="<?= e(url('index.php')) ?>">&larr; Home</a>
      <a href="<?= e(url('login.php')) ?>">Already registered? Sign In &rarr;</a>
    </div>
  </div>
</body>
</html>

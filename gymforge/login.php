<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
gf_start_session();

if (gf_is_logged_in()) {
    gf_redirect(gf_home_for_role(gf_user()['role']));
}

$error = '';
try {
    gf_ensure_seed_data();
} catch (Throwable $e) {
    error_log('[gymforge-login-init] ' . $e->getMessage());
    $error = 'Database connection failed. Please ensure MySQL is running and database.sql is imported.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    gf_require_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Please enter a valid email address and password.';
    } else {
        try {
            $stmt = gf_db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, (string) $user['password_hash'])) {
                $error = 'Invalid email or password.';
            } elseif (($user['status'] ?? 'active') !== 'active') {
                $error = 'Your account is inactive. Please contact an administrator.';
            } else {
                gf_login_user($user);
                gf_flash('success', 'Welcome back, ' . $user['full_name'] . '!');
                gf_redirect(gf_home_for_role((string) $user['role']));
            }
        } catch (Throwable $e) {
            error_log('[gymforge-login] ' . $e->getMessage());
            $error = 'Sign in failed due to a server error.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In — <?= e(APP_NAME) ?></title>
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
        <div class="gf-brand-sub">Smart Gym Workout System</div>
      </div>
    </a>

    <h1 class="mb-1" style="font-size:2rem;">Sign In</h1>
    <p class="mb-4" style="color:var(--gf-muted);font-size:0.9rem;">Access your training dashboard, workout calendar, and progress logs.</p>

    <?php foreach (gf_consume_flashes() as $flash): ?>
      <div class="gf-alert gf-alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endforeach; ?>
    <?php if ($error !== ''): ?>
      <div class="gf-alert gf-alert-error"><i class="fa-solid fa-circle-exclamation"></i><span><?= e($error) ?></span></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('login.php')) ?>" autocomplete="on">
      <?= gf_csrf_field() ?>
      <div class="mb-3">
        <label class="gf-label" for="email">Email Address</label>
        <input type="email" id="email" name="email" class="gf-input" required value="<?= e($_POST['email'] ?? '') ?>" placeholder="you@example.com">
      </div>
      <div class="mb-4">
        <label class="gf-label" for="password">Password</label>
        <input type="password" id="password" name="password" class="gf-input" required placeholder="Enter password">
      </div>
      <button type="submit" class="btn-gf w-100 py-2"><i class="fa-solid fa-right-to-bracket"></i> Sign In</button>
    </form>

    <div class="gf-demo-grid">
      <div style="color:var(--gf-accent-2);font-weight:700;font-size:0.72rem;text-transform:uppercase;letter-spacing:0.08em;">
        Quick Fill Demo Accounts (Click to Fill)
      </div>
      <div class="gf-demo-row" data-email="member@gymforge.local" data-pass="Member@123">
        <span><span class="gf-badge badge-easy me-1">Member</span> member@gymforge.local</span>
        <code>Member@123</code>
      </div>
      <div class="gf-demo-row" data-email="trainer@gymforge.local" data-pass="Trainer@123">
        <span><span class="gf-badge badge-mid me-1">Trainer</span> trainer@gymforge.local</span>
        <code>Trainer@123</code>
      </div>
      <div class="gf-demo-row" data-email="admin@gymforge.local" data-pass="Admin@123">
        <span><span class="gf-badge badge-hard me-1">Admin</span> admin@gymforge.local</span>
        <code>Admin@123</code>
      </div>
    </div>

    <div class="d-flex justify-content-between mt-4" style="font-size:0.86rem;">
      <a href="<?= e(url('index.php')) ?>">&larr; Home</a>
      <a href="<?= e(url('register.php')) ?>">Create Member Account &rarr;</a>
    </div>
  </div>
<script>
  document.querySelectorAll('.gf-demo-row').forEach((row) => {
    row.addEventListener('click', () => {
      document.getElementById('email').value = row.dataset.email;
      document.getElementById('password').value = row.dataset.pass;
    });
  });
</script>
</body>
</html>

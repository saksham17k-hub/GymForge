<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/functions.php';

function gf_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_name('GYMFORGE_SESSID');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 8,
        'path'     => BASE_URL !== '' ? BASE_URL . '/' : '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $isHttps,
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

function gf_csrf_token(): string
{
    gf_start_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf_token'];
}

function gf_csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(gf_csrf_token()) . '">';
}

function gf_verify_csrf(?string $token = null): bool
{
    gf_start_session();
    $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
    $incoming = $token ?? (string) ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return $sessionToken !== '' && $incoming !== '' && hash_equals($sessionToken, $incoming);
}

function gf_require_csrf(): void
{
    if (!gf_verify_csrf()) {
        if (gf_is_json_request()) {
            gf_json(['error' => 'Invalid or expired CSRF token.'], 419);
        }
        gf_flash('error', 'Security check failed (expired form token). Please try again.');
        gf_redirect($_SERVER['REQUEST_URI'] ?? url('index.php'));
    }
}

function gf_user(): ?array
{
    gf_start_session();
    return $_SESSION['gf_user'] ?? null;
}

function gf_is_logged_in(): bool
{
    return gf_user() !== null;
}

function gf_login_user(array $user): void
{
    gf_start_session();
    session_regenerate_id(true);
    $_SESSION['gf_user'] = [
        'id'        => (int) $user['id'],
        'full_name' => (string) $user['full_name'],
        'email'     => (string) $user['email'],
        'role'      => (string) $user['role'],
        'status'    => (string) ($user['status'] ?? 'active'),
    ];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $stmt = gf_db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
    $stmt->execute([(int) $user['id']]);
}

function gf_logout_user(): void
{
    gf_start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function gf_home_for_role(string $role): string
{
    return match ($role) {
        'admin'   => url('admin/dashboard.php'),
        'trainer' => url('trainer/dashboard.php'),
        default   => url('dashboard/index.php'),
    };
}

function gf_require_auth(): array
{
    $user = gf_user();
    if (!$user) {
        gf_flash('error', 'Please sign in to continue.');
        gf_redirect(url('login.php'));
    }
    return $user;
}

/** @param array<int, string> $allowedRoles */
function gf_require_role(array $allowedRoles): array
{
    $user = gf_require_auth();
    if (!in_array($user['role'], $allowedRoles, true)) {
        if (gf_is_json_request()) {
            gf_json(['error' => 'Forbidden: insufficient permissions.'], 403);
        }
        http_response_code(403);
        gf_flash('error', 'You do not have permission to access that section.');
        gf_redirect(gf_home_for_role($user['role']));
    }
    return $user;
}

/**
 * Idempotently seeds demo accounts, trainer profiles, assignments, the 7-day
 * sample split, and workout logs using real PHP password_hash() BCrypt hashes.
 */
function gf_ensure_seed_data(): void
{
    $pdo = gf_db();
    if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
        return;
    }

    $pdo->beginTransaction();
    try {
        $insUser = $pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash, role, phone, fitness_goal, status)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        $insUser->execute(['Alex Mercer', 'admin@gymforge.local', password_hash('Admin@123', PASSWORD_BCRYPT), 'admin', '+1 555-1000', 'System Administration', 'active']);
        $adminId = (int) $pdo->lastInsertId();

        $insUser->execute(['Marcus Vance', 'trainer@gymforge.local', password_hash('Trainer@123', PASSWORD_BCRYPT), 'trainer', '+1 555-1010', 'Strength & Physique Coaching', 'active']);
        $trainerUserId = (int) $pdo->lastInsertId();

        $insUser->execute(['Priya Nair', 'priya.trainer@gymforge.local', password_hash('Trainer@123', PASSWORD_BCRYPT), 'trainer', '+1 555-1011', 'Functional & HIIT Coaching', 'active']);
        $trainer2UserId = (int) $pdo->lastInsertId();

        $insUser->execute(['Jordan Steele', 'member@gymforge.local', password_hash('Member@123', PASSWORD_BCRYPT), 'member', '+1 555-2020', 'Lean Muscle Gain', 'active']);
        $memberId = (int) $pdo->lastInsertId();

        $insUser->execute(['Rohan Sharma', 'rohan.member@gymforge.local', password_hash('Member@123', PASSWORD_BCRYPT), 'member', '+1 555-2021', 'Strength & Powerlifting', 'active']);
        $member2Id = (int) $pdo->lastInsertId();

        $insUser->execute(['Elena Brooks', 'elena.member@gymforge.local', password_hash('Member@123', PASSWORD_BCRYPT), 'member', '+1 555-2022', 'Fat Loss & Endurance', 'active']);
        $member3Id = (int) $pdo->lastInsertId();

        $insTrainer = $pdo->prepare(
            'INSERT INTO trainers (user_id, specialty, certifications, experience_years, bio, availability)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $insTrainer->execute([$trainerUserId, 'Strength & Hypertrophy', 'CSCS, NASM-CPT', 8, 'Former competitive powerlifter specializing in progressive overload splits and biomechanics.', 'Mon-Sat, 6AM-2PM']);
        $trainerId = (int) $pdo->lastInsertId();

        $insTrainer->execute([$trainer2UserId, 'HIIT & Conditioning', 'ACE-CPT, CrossFit L2', 6, 'Focuses on athletic performance, mobility drills, and metabolic conditioning.', 'Mon-Sat, 1PM-9PM']);
        $trainer2Id = (int) $pdo->lastInsertId();

        $insAssign = $pdo->prepare(
            'INSERT INTO trainer_assignments (trainer_id, member_id, assigned_by, status, notes)
             VALUES (?, ?, ?, ?, ?)'
        );
        $insAssign->execute([$trainerId, $memberId, $adminId, 'active', '6-day hypertrophy & conditioning split']);
        $insAssign->execute([$trainerId, $member2Id, $adminId, 'active', 'Focus on compound barbell progression']);
        $insAssign->execute([$trainer2Id, $member3Id, $adminId, 'active', 'Cardio endurance & core stability block']);

        $insPlan = $pdo->prepare(
            'INSERT INTO workout_plans (user_id, created_by, title, description, goal, is_active)
             VALUES (?, ?, ?, ?, ?, 1)'
        );
        $insPlan->execute([
            $memberId,
            $trainerUserId,
            'GymForge 6-Day Power Hypertrophy',
            'Balanced weekly split covering every major muscle group with dedicated cardio and recovery.',
            'Strength & Hypertrophy',
        ]);
        $planId = (int) $pdo->lastInsertId();

        $exMap = [];
        foreach ($pdo->query('SELECT id, name FROM exercises')->fetchAll() as $r) {
            $exMap[$r['name']] = (int) $r['id'];
        }

        $schedule = [
            ['Monday',    'Chest + Triceps', 0, 65, [
                ['Bench Press', 4, '6-10', 120],
                ['Incline Dumbbell Press', 4, '8-12', 90],
                ['Cable Fly', 3, '12-15', 60],
                ['Triceps Pushdown', 3, '12-15', 60],
                ['Overhead Triceps Extension', 3, '10-12', 60],
            ]],
            ['Tuesday',   'Back + Biceps', 0, 60, [
                ['Lat Pulldown', 4, '10-12', 75],
                ['Seated Cable Row', 3, '10-12', 75],
                ['Dumbbell Curl', 3, '10-12', 60],
                ['Hammer Curl', 3, '10-12', 60],
            ]],
            ['Wednesday', 'Legs (Quads, Hams & Calves)', 0, 70, [
                ['Squats', 4, '6-10', 150],
                ['Leg Press', 4, '10-12', 90],
                ['Leg Extension', 3, '12-15', 60],
                ['Leg Curl', 3, '12-15', 60],
                ['Calf Raises', 4, '15-20', 45],
            ]],
            ['Thursday',  'Shoulders + Abs', 0, 55, [
                ['Shoulder Press', 4, '8-12', 90],
                ['Lateral Raises', 4, '12-15', 60],
                ['Reverse Pec Deck', 3, '12-15', 60],
                ['Plank', 3, '45-60s', 45],
                ['Crunches', 3, '15-20', 45],
            ]],
            ['Friday',    'Upper Body Power', 0, 65, [
                ['Bench Press', 3, '8-10', 120],
                ['Pull-ups', 4, '6-10', 90],
                ['Shoulder Press', 3, '8-12', 90],
                ['Dumbbell Curl', 3, '10-12', 60],
            ]],
            ['Saturday',  'Cardio + Core', 0, 50, [
                ['Treadmill', 1, '20-30 min', 0],
                ['Cycling', 1, '20 min', 0],
                ['Leg Raises', 3, '12-15', 45],
                ['Plank', 3, '60s', 45],
            ]],
            ['Sunday',    'Active Recovery & Rest Day', 1, 0, []],
        ];

        $insDay = $pdo->prepare(
            'INSERT INTO workout_days (plan_id, day_of_week, day_title, is_rest_day, estimated_minutes)
             VALUES (?, ?, ?, ?, ?)'
        );
        $insWex = $pdo->prepare(
            'INSERT INTO workout_exercises (workout_day_id, exercise_id, sort_order, target_sets, target_reps, rest_seconds, is_completed)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        $dayIds = [];
        foreach ($schedule as [$dow, $title, $isRest, $mins, $items]) {
            $insDay->execute([$planId, $dow, $title, $isRest, $mins]);
            $dId = (int) $pdo->lastInsertId();
            $dayIds[$dow] = $dId;
            $order = 1;
            foreach ($items as [$exName, $sets, $reps, $rest]) {
                if (isset($exMap[$exName])) {
                    $insWex->execute([$dId, $exMap[$exName], $order++, $sets, $reps, $rest, 0]);
                }
            }
        }

        // Secondary member plan
        $insPlan->execute([
            $member2Id,
            $trainerUserId,
            'Strength Foundations 3-Day',
            'Compound-focused barbell progression for building total body strength.',
            'Raw Strength',
        ]);
        $p2 = (int) $pdo->lastInsertId();
        $insDay->execute([$p2, 'Monday', 'Squat & Press', 0, 60]);
        $d2a = (int) $pdo->lastInsertId();
        foreach (['Squats', 'Bench Press', 'Barbell Row'] as $i => $n) {
            if (isset($exMap[$n])) {
                $insWex->execute([$d2a, $exMap[$n], $i + 1, 4, '5-8', 150, 0]);
            }
        }
        $insDay->execute([$p2, 'Thursday', 'Hinge & Pull', 0, 60]);
        $d2b = (int) $pdo->lastInsertId();
        foreach (['Deadlift', 'Barbell Overhead Press', 'Pull-ups'] as $i => $n) {
            if (isset($exMap[$n])) {
                $insWex->execute([$d2b, $exMap[$n], $i + 1, 4, '5-8', 150, 0]);
            }
        }

        // Seed workout logs & exercise PRs
        $insLog = $pdo->prepare(
            'INSERT INTO workout_logs
               (user_id, plan_id, workout_day_id, workout_title, status, started_at, finished_at, duration_minutes, completion_pct, total_volume, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $insExLog = $pdo->prepare(
            'INSERT INTO exercise_logs (workout_log_id, exercise_id, set_number, reps_completed, weight_kg, is_completed)
             VALUES (?, ?, ?, ?, ?, 1)'
        );

        $history = [
            [9, 'Monday',    'Chest + Triceps', 62, 100, 4820, 'Strong flat bench progression.', 'Bench Press', 80.0, 8],
            [8, 'Tuesday',   'Back + Biceps',   58, 100, 3960, 'Clean lat squeeze on every rep.', 'Lat Pulldown', 65.0, 10],
            [7, 'Wednesday', 'Legs (Quads, Hams & Calves)', 68, 100, 6450, 'Deep squats felt crisp.', 'Squats', 100.0, 8],
            [6, 'Thursday',  'Shoulders + Abs', 52, 100, 2680, 'Strict lateral raises tempo.', 'Shoulder Press', 24.0, 10],
            [5, 'Friday',    'Upper Body Power', 60, 100, 4310, 'Solid pump before weekend.', 'Bench Press', 82.5, 8],
            [3, 'Monday',    'Chest + Triceps', 64, 100, 5140, 'New PR on Bench Press!', 'Bench Press', 85.0, 8],
            [2, 'Tuesday',   'Back + Biceps',   59, 100, 4120, 'Added weight on seated row.', 'Lat Pulldown', 70.0, 10],
            [1, 'Wednesday', 'Legs (Quads, Hams & Calves)', 71, 100, 6820, 'Hit PR squat set cleanly.', 'Squats', 105.0, 8],
        ];

        foreach ($history as [$daysAgo, $dow, $wTitle, $mins, $pct, $vol, $note, $prEx, $prWeight, $prReps]) {
            $start = date('Y-m-d 17:30:00', strtotime("-{$daysAgo} days"));
            $end   = date('Y-m-d H:i:s', strtotime($start . " +{$mins} minutes"));
            $insLog->execute([$memberId, $planId, $dayIds[$dow] ?? null, $wTitle, 'completed', $start, $end, $mins, $pct, $vol, $note]);
            $logId = (int) $pdo->lastInsertId();
            if (isset($exMap[$prEx])) {
                for ($s = 1; $s <= 3; $s++) {
                    $insExLog->execute([$logId, $exMap[$prEx], $s, $prReps, $prWeight]);
                }
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[gymforge-seed] ' . $e->getMessage());
    }
}

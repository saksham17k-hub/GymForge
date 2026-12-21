<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    if (BASE_URL === '') {
        return '/' . $clean;
    }
    return BASE_URL . ($clean !== '' ? '/' . $clean : '/');
}

function exercise_image_url(?string $imagePath): string
{
    $path = trim((string) ($imagePath ?? ''));
    if ($path === '') {
        return url('assets/images/exercise-fallback.svg');
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    return url(ltrim($path, '/'));
}

function gf_redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function gf_is_json_request(): bool
{
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $xhr = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
    return str_contains($accept, 'application/json') || $xhr === 'xmlhttprequest';
}

function gf_json(mixed $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function gf_flash(string $type, string $message): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        gf_start_session();
    }
    $_SESSION['gf_flashes'][] = ['type' => $type, 'message' => $message];
}

function gf_consume_flashes(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        gf_start_session();
    }
    $flashes = $_SESSION['gf_flashes'] ?? [];
    unset($_SESSION['gf_flashes']);
    return $flashes;
}

function gf_slugify(string $text): string
{
    $slug = strtolower(trim($text));
    $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
    return trim($slug, '-') ?: 'item-' . bin2hex(random_bytes(3));
}

function gf_category_svg(string $category): string
{
    return match ($category) {
        'Chest'      => 'assets/images/cat-chest.svg',
        'Back'       => 'assets/images/cat-back.svg',
        'Shoulders'  => 'assets/images/cat-shoulders.svg',
        'Biceps'     => 'assets/images/cat-biceps.svg',
        'Triceps'    => 'assets/images/cat-triceps.svg',
        'Forearms'   => 'assets/images/cat-forearms.svg',
        'Abs'        => 'assets/images/cat-abs.svg',
        'Quadriceps', 'Hamstrings', 'Glutes', 'Calves' => 'assets/images/cat-legs.svg',
        'Full Body'  => 'assets/images/cat-fullbody.svg',
        'Cardio'     => 'assets/images/cat-cardio.svg',
        default      => 'assets/images/exercise-fallback.svg',
    };
}

function gf_handle_exercise_upload(string $fieldName = 'image_file'): ?string
{
    if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $file = $_FILES[$fieldName];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('File upload failed (error code ' . (int) $file['error'] . ').');
    }
    if ((int) $file['size'] > UPLOAD_MAX_BYTES) {
        throw new RuntimeException('Uploaded file exceeds the 4 MB size limit.');
    }

    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($file['tmp_name']);
    if (!isset($allowedMime[$mime])) {
        throw new RuntimeException('Invalid file type. Only JPG, PNG, WEBP, and GIF images are allowed.');
    }

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true) && !is_dir(UPLOAD_DIR)) {
        throw new RuntimeException('Upload directory could not be created.');
    }

    $filename = 'ex_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $allowedMime[$mime];
    $dest = UPLOAD_DIR . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        throw new RuntimeException('Unable to save uploaded file.');
    }

    return 'uploads/exercises/' . $filename;
}

function gf_compute_streak(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare(
        "SELECT DISTINCT DATE(started_at) AS d
         FROM workout_logs
         WHERE user_id = ? AND status = 'completed'
         ORDER BY d DESC
         LIMIT 60"
    );
    $stmt->execute([$userId]);
    $dates = array_column($stmt->fetchAll(), 'd');
    if (empty($dates)) {
        return 0;
    }

    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    if ($dates[0] !== $today && $dates[0] !== $yesterday) {
        return 0;
    }

    $streak = 1;
    for ($i = 1, $n = count($dates); $i < $n; $i++) {
        $expected = date('Y-m-d', strtotime($dates[$i - 1] . ' -1 day'));
        if ($dates[$i] === $expected) {
            $streak++;
        } else {
            break;
        }
    }
    return $streak;
}

function gf_difficulty_badge(string $level): string
{
    return match ($level) {
        'Beginner'     => 'badge-easy',
        'Intermediate' => 'badge-mid',
        'Advanced'     => 'badge-hard',
        default        => 'badge-mid',
    };
}

function gf_get_member_active_plan(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT * FROM workout_plans WHERE user_id = ? AND is_active = 1 ORDER BY updated_at DESC, id DESC LIMIT 1'
    );
    $stmt->execute([$userId]);
    $plan = $stmt->fetch();
    if (!$plan) {
        return null;
    }

    $dayStmt = $pdo->prepare(
        "SELECT d.*, COUNT(we.id) AS exercise_count,
                COALESCE(SUM(CASE WHEN we.is_completed = 1 THEN 1 ELSE 0 END), 0) AS completed_count
         FROM workout_days d
         LEFT JOIN workout_exercises we ON we.workout_day_id = d.id
         WHERE d.plan_id = ?
         GROUP BY d.id
         ORDER BY FIELD(d.day_of_week, 'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday')"
    );
    $dayStmt->execute([(int) $plan['id']]);
    $plan['days'] = $dayStmt->fetchAll();
    return $plan;
}

function gf_format_rest(int $seconds): string
{
    if ($seconds <= 0) {
        return 'Continuous';
    }
    if ($seconds >= 60 && $seconds % 60 === 0) {
        return ($seconds / 60) . ' min';
    }
    return $seconds . 's';
}

function gf_can_manage_plan(array $user, int $planOwnerId, ?int $planCreatorId = null): bool
{
    if ($user['role'] === 'admin') {
        return true;
    }
    if ((int) $user['id'] === $planOwnerId || ($planCreatorId !== null && (int) $user['id'] === $planCreatorId)) {
        return true;
    }
    if ($user['role'] === 'trainer') {
        $stmt = gf_db()->prepare(
            "SELECT 1 FROM trainer_assignments ta
             INNER JOIN trainers t ON t.id = ta.trainer_id
             WHERE t.user_id = ? AND ta.member_id = ? AND ta.status = 'active' LIMIT 1"
        );
        $stmt->execute([(int) $user['id'], $planOwnerId]);
        return (bool) $stmt->fetchColumn();
    }
    return false;
}

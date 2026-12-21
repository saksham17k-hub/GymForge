<?php
declare(strict_types=1);

/**
 * GYMFORGE — Application Configuration
 * Database credentials can be overridden with environment variables in Apache
 * (SetEnv GF_DB_HOST ...) or server environment.
 */

if (!defined('GYMFORGE_APP')) {
    define('GYMFORGE_APP', true);
}

define('APP_NAME', 'GYMFORGE');
define('APP_TAGLINE', 'Smart Gym Workout Management System');
define('APP_VERSION', '1.0.0');

// Database configuration
define('DB_HOST', getenv('GF_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('GF_DB_PORT') ?: '3306');
define('DB_NAME', getenv('GF_DB_NAME') ?: 'gymforge_db');
define('DB_USER', getenv('GF_DB_USER') ?: 'gymforge_user');
define('DB_PASS', getenv('GF_DB_PASS') ?: 'GymForge@2026!');

// Filesystem paths
define('ROOT_DIR', dirname(__DIR__));
define('UPLOAD_DIR', ROOT_DIR . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'exercises');
define('UPLOAD_MAX_BYTES', 4 * 1024 * 1024); // 4 MB

// Auto-detect BASE_URL whether deployed under /gymforge or VirtualHost root /
$gfRootNorm = str_replace('\\', '/', realpath(ROOT_DIR) ?: ROOT_DIR);
$gfDocNorm  = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: ($_SERVER['DOCUMENT_ROOT'] ?? ''));
$gfBaseUrl  = '';
if ($gfDocNorm !== '' && str_starts_with(strtolower($gfRootNorm), strtolower($gfDocNorm))) {
    $gfBaseUrl = rtrim(substr($gfRootNorm, strlen($gfDocNorm)), '/');
}
define('BASE_URL', getenv('GF_BASE_URL') !== false ? rtrim((string) getenv('GF_BASE_URL'), '/') : $gfBaseUrl);

// Domain constants
define('EXERCISE_CATEGORIES', [
    'Chest', 'Back', 'Shoulders', 'Biceps', 'Triceps', 'Forearms',
    'Abs', 'Quadriceps', 'Hamstrings', 'Glutes', 'Calves', 'Full Body', 'Cardio',
]);
define('DIFFICULTY_LEVELS', ['Beginner', 'Intermediate', 'Advanced']);
define('DAYS_OF_WEEK', ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']);

// Runtime safety
ini_set('display_errors', getenv('GF_DEBUG') === '1' ? '1' : '0');
ini_set('log_errors', '1');
date_default_timezone_set(getenv('GF_TIMEZONE') ?: 'UTC');

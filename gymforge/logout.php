<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
gf_logout_user();
gf_redirect(url('login.php'));

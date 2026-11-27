<?php
// /var/www/lks/includes/config.php
define('APP_ROOT', __DIR__ . '/..');
define('DB_PATH', APP_ROOT . '/database/lomba.db');
define('MODULES_DIR', APP_ROOT . '/modules');
define('ENGINE_DIR', APP_ROOT . '/engine');
define('PYTHON_BIN', '/var/www/lks/venv/bin/python');
define('CRAWL_LOCK_FILE', APP_ROOT . '/database/crawl.lock');
define('PROCTOR_WEBHOOK_TOKEN', 'lks-proctor-2027-secret');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 86400,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

function json_response(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function require_admin(): void {
    if (empty($_SESSION['admin_id'])) {
        header('Location: index.php?role=admin');
        exit;
    }
}

function require_participant(): void {
    if (empty($_SESSION['participant_id'])) {
        header('Location: index.php');
        exit;
    }
}

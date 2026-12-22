<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

function ish_family_db(): PDO {
    $db = rng_db();
    $db->exec("CREATE TABLE IF NOT EXISTS ishpage_family_access (id TINYINT UNSIGNED NOT NULL PRIMARY KEY, password_hash VARCHAR(255) NOT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS ishpage_family_library (id TINYINT UNSIGNED NOT NULL PRIMARY KEY, data_json MEDIUMTEXT NOT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    return $db;
}

function ish_family_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('ISHFAMILYSESSID');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/ishStuff/ishSteamfamily/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
}

function ish_family_require_auth(): void {
    ish_family_session();
    if (empty($_SESSION['ish_family_authenticated'])) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Sign in to the family library first.']);
        exit;
    }
}

function ish_family_csrf(): string {
    if (empty($_SESSION['ish_family_csrf'])) $_SESSION['ish_family_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['ish_family_csrf'];
}

function ish_family_check_csrf(?string $token): bool {
    return is_string($token) && isset($_SESSION['ish_family_csrf']) && hash_equals($_SESSION['ish_family_csrf'], $token);
}

function ish_family_require_settings_auth(): void {
    ish_family_session();
    if (empty($_SESSION['ish_family_settings_authenticated'])) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Unlock Settings to continue.']);
        exit;
    }
}
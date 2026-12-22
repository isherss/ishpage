<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/rngmine/lib/family_gate.php';
ish_family_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"error":"POST required."}'; exit; }
$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body) || !ish_family_check_csrf($body['csrf'] ?? null)) { http_response_code(403); echo '{"error":"Invalid request token."}'; exit; }
$now = time();
$attempts = array_values(array_filter($_SESSION['ish_family_reauth_attempts'] ?? [], static fn($t) => is_int($t) && $t > $now - 600));
if (count($attempts) >= 8) { http_response_code(429); echo '{"error":"Too many attempts. Wait ten minutes and try again."}'; exit; }
$stmt = ish_family_db()->query('SELECT password_hash FROM ishpage_family_access WHERE id = 1');
$hash = $stmt->fetchColumn();
if (!is_string($hash) || !password_verify((string) ($body['password'] ?? ''), $hash)) {
    $attempts[] = $now;
    $_SESSION['ish_family_reauth_attempts'] = $attempts;
    usleep(350000);
    http_response_code(401);
    echo '{"error":"Password not accepted."}';
    exit;
}
unset($_SESSION['ish_family_reauth_attempts']);
$_SESSION['ish_family_settings_until'] = time() + 300;
echo '{"ok":true}';

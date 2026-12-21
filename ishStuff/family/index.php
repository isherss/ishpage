<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/rngmine/lib/family_gate.php';
ish_family_session();
$db = ish_family_db();
$stmt = $db->query('SELECT password_hash FROM ishpage_family_access WHERE id = 1');
$hash = $stmt->fetchColumn();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!ish_family_check_csrf($_POST['csrf'] ?? null)) { http_response_code(400); $error = 'Session expired. Reload and try again.'; }
    elseif (!$hash) { http_response_code(503); $error = 'Password is not configured. Open setup.php in this folder and complete the one-time browser setup. Do not edit this PHP file to set the password.'; }
    elseif (!password_verify((string)($_POST['password'] ?? ''), (string)$hash)) { usleep(350000); $error = 'Password not accepted.'; }
    else { session_regenerate_id(true); $_SESSION['ish_family_authenticated'] = true; $_SESSION['ish_family_csrf'] = bin2hex(random_bytes(32)); header('Location: ./'); exit; }
}
if (!empty($_SESSION['ish_family_authenticated']) && isset($_POST['logout'])) {
    if (ish_family_check_csrf($_POST['csrf'] ?? null)) { $_SESSION = []; session_destroy(); }
    header('Location: ./'); exit;
}
if (!empty($_SESSION['ish_family_authenticated'])) {
    $app = file_get_contents(__DIR__ . '/app.html');
    $boot = '<script>window.FAMILY_CSRF=' . json_encode(ish_family_csrf(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
    $logout = '<form method="post" action="./" style="float:right;margin-top:-20px"><input type="hidden" name="csrf" value="' . htmlspecialchars(ish_family_csrf(), ENT_QUOTES, 'UTF-8') . '"><button type="submit" name="logout" value="1">[ LOG OUT ]</button></form>';
    $app = str_replace('<!-- FAMILY_LOGOUT -->', $logout, $app);
    $app = str_replace('<script>', $boot . '<script>', $app);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo $app; exit;
}
$csrf = ish_family_csrf();
function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>STEAM FAMILY // ACCESS</title>
<style>*{box-sizing:border-box;border-radius:0!important}body{margin:0;min-height:100vh;display:grid;place-items:center;background:#050906;color:#55ff79;font:14px Consolas,"Courier New",monospace}.box{width:min(440px,calc(100% - 32px));padding:24px;border:1px solid #55ff79;background:#0a120c}h1{font-size:20px;margin:0 0 8px}p{color:#8bbd95}label{display:block;margin:20px 0 8px}input,button{width:100%;padding:12px;background:#050906;color:#55ff79;border:1px solid #1c4a29;font:inherit}button{margin-top:12px;cursor:pointer}input:focus,button:hover{outline:1px solid #55ff79}.error{color:#ff8b7c;min-height:1.4em}</style>
<div class="box"><h1>STEAM FAMILY // ACCESS</h1><p>Enter the family library password to continue.</p><div class="error"><?= e($error) ?></div><form method="post"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><label for="password">PASSWORD</label><input id="password" name="password" type="password" autocomplete="current-password" required autofocus><button type="submit">[ UNLOCK LIBRARY ]</button></form></div></html>

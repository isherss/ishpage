<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/rngmine/lib/family_gate.php';
$tokenPath = dirname(__DIR__, 2) . '/rngmine/private/family-setup-token.txt';
$db = ish_family_db();
$exists = (bool)$db->query('SELECT 1 FROM ishpage_family_access WHERE id = 1')->fetchColumn();
$message = '';
if ($exists) { http_response_code(410); $message = 'Setup is already complete. Remove this setup.php file from the website.'; }
elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $expected = is_file($tokenPath) ? trim((string)file_get_contents($tokenPath)) : '';
    $token = (string)($_POST['token'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm'] ?? '');
    if (strlen($expected) < 32) { http_response_code(503); $message = 'Setup token file is missing or too short. Create rngmine/private/family-setup-token.txt with a random token of at least 32 characters.'; }
    elseif (!hash_equals($expected, $token)) { usleep(500000); http_response_code(403); $message = 'Setup token was not accepted.'; }
    elseif (strlen($password) < 14) { http_response_code(400); $message = 'Use a family password of at least 14 characters.'; }
    elseif (!hash_equals($password, $confirm)) { http_response_code(400); $message = 'The password entries do not match.'; }
    else {
        $stmt = $db->prepare('INSERT INTO ishpage_family_access (id, password_hash) VALUES (1, ?)');
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT)]);
        @unlink($tokenPath);
        http_response_code(201);
        $message = 'Password saved. The setup token was removed. Delete setup.php from the website now, then sign in at the family page.';
    }
}
function setup_e(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>STEAM FAMILY // ONE-TIME SETUP</title>
<style>*{box-sizing:border-box;border-radius:0!important}body{margin:0;min-height:100vh;display:grid;place-items:center;background:#050906;color:#55ff79;font:14px Consolas,"Courier New",monospace}.box{width:min(500px,calc(100% - 32px));padding:24px;border:1px solid #55ff79;background:#0a120c}h1{font-size:20px;margin:0 0 8px}p,.hint{color:#8bbd95;line-height:1.5}label{display:block;margin:17px 0 7px}input,button{width:100%;padding:11px;background:#050906;color:#55ff79;border:1px solid #1c4a29;font:inherit}button{margin-top:18px;cursor:pointer}input:focus,button:hover{outline:1px solid #55ff79}.message{min-height:2em;color:#d7df67}</style>
<div class="box"><h1>STEAM FAMILY // ONE-TIME SETUP</h1><p>Create the family page password. The site stores only its password hash.</p><div class="message"><?= setup_e($message) ?></div><?php if (!$exists && http_response_code() !== 201): ?><form method="post" autocomplete="off"><label for="token">PRIVATE SETUP TOKEN</label><input id="token" name="token" type="password" required><label for="password">FAMILY PASSWORD (14+ CHARACTERS)</label><input id="password" name="password" type="password" minlength="14" required><label for="confirm">CONFIRM PASSWORD</label><input id="confirm" name="confirm" type="password" minlength="14" required><button type="submit">[ SET PASSWORD ]</button></form><?php endif ?></div></html>

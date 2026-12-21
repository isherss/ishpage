<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/lib/family_gate.php';

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$db = ish_family_db();
$password = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $db->prepare('INSERT INTO ishpage_family_access (id, password_hash) VALUES (1, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)');
$stmt->execute([$hash]);
echo "Family library password (save it now):\n{$password}\n\nOnly the password hash was stored in MySQL. Re-running this command replaces the password.\n";

<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/rngmine/lib/family_gate.php';
ish_family_require_auth();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"error":"POST required."}'; exit; }
$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body) || !ish_family_check_csrf($body['csrf'] ?? null)) { http_response_code(403); echo '{"error":"Invalid request token."}'; exit; }
if ((int) ($_SESSION['ish_family_settings_until'] ?? 0) < time()) { http_response_code(403); echo '{"error":"Re-enter the family password from Settings before saving."}'; exit; }
$games = $body['games'] ?? null;
if (!is_array($games) || count($games) > 20000) { http_response_code(400); echo '{"error":"Invalid library data."}'; exit; }
$clean = [];
foreach ($games as $g) {
    if (!is_array($g)) continue;
    $appid = preg_replace('/[^0-9]/', '', (string)($g['appid'] ?? ''));
    $name = trim((string)($g['name'] ?? ''));
    if ($appid === '' || $name === '') continue;
    $owners = $g['owners'] ?? [];
    if (!is_array($owners)) $owners = [];
    $owners = array_values(array_unique(array_filter(array_map(static fn($x) => mb_substr(trim((string)$x), 0, 100), $owners), static fn($x) => $x !== '')));
    $clean[] = ['appid' => $appid, 'name' => mb_substr($name, 0, 300), 'owners' => $owners, 'cover_url' => mb_substr((string)($g['cover_url'] ?? ''), 0, 2048), 'playable' => $g['playable'] ?? null, 'source' => mb_substr((string)($g['source'] ?? ''), 0, 100), 'playtime_minutes' => max(0, (int)($g['playtime_minutes'] ?? 0))];
}
$json = json_encode(['games' => $clean], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
if ($json === false) { http_response_code(400); echo '{"error":"Could not encode library."}'; exit; }
$db = ish_family_db();
$stmt = $db->prepare('INSERT INTO ishpage_family_library (id, data_json) VALUES (1, ?) ON DUPLICATE KEY UPDATE data_json = VALUES(data_json)');
$stmt->execute([$json]);
echo json_encode(['ok' => true, 'count' => count($clean)]);

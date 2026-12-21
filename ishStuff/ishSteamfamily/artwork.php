<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/rngmine/lib/family_gate.php';
ish_family_require_auth();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, max-age=86400');

$rawIds = (string) ($_GET['appids'] ?? $_GET['appid'] ?? '');
$appids = array_values(array_unique(array_filter(array_map(
    static fn(string $value): string => preg_replace('/[^0-9]/', '', $value),
    explode(',', $rawIds)
), static fn(string $value): bool => $value !== '' && strlen($value) <= 12)));
if (!$appids || count($appids) > 50) {
    http_response_code(400);
    echo '{"error":"Provide 1 to 50 valid app IDs."}';
    exit;
}

$input = json_encode([
    'ids' => array_map(static fn(string $id): array => ['appid' => (int) $id], $appids),
    'context' => ['language' => 'english', 'country_code' => 'US'],
    'data_request' => ['include_assets' => true],
]);
$url = 'https://api.steampowered.com/IStoreBrowseService/GetItems/v1/?input_json=' . rawurlencode((string) $input);
$context = stream_context_create(['http' => ['timeout' => 10, 'header' => "User-Agent: ishSteamfamily/1.0\r\n"]]);
$response = @file_get_contents($url, false, $context);
$data = is_string($response) ? json_decode($response, true) : null;
$covers = [];
$items = is_array($data) ? ($data['response']['store_items'] ?? []) : [];
foreach ($items as $item) {
    $appid = (string) ($item['appid'] ?? $item['id'] ?? '');
    $assets = $item['assets'] ?? [];
    $format = $assets['asset_url_format'] ?? '';
    $filename = $assets['library_capsule_2x'] ?? $assets['library_capsule'] ?? null;
    if (in_array($appid, $appids, true) && is_string($format) && $format !== '' && is_string($filename) && $filename !== '') {
        $path = str_replace('${FILENAME}', $filename, $format);
        if (!str_contains($path, '://')) {
            $covers[$appid] = 'https://shared.fastly.steamstatic.com/store_item_assets/' . ltrim($path, '/');
        }
    }
}
echo json_encode(['covers' => $covers], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

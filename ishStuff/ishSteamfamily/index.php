<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/rngmine/lib/family_gate.php';
ish_family_session();
$app = file_get_contents(__DIR__ . '/app.html');
if (!is_string($app)) { http_response_code(500); exit('Family app could not be loaded.'); }
$boot = '<script>window.FAMILY_CSRF=' . json_encode(ish_family_csrf(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
$app = str_replace('<script>', $boot . '<script>', $app);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, private');
echo $app;

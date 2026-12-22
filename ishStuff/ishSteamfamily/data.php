<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/rngmine/lib/family_gate.php';
ish_family_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$row = ish_family_db()->query('SELECT data_json FROM ishpage_family_library WHERE id = 1')->fetchColumn();
echo $row !== false ? $row : '{"games":[]}';

<?php
declare(strict_types=1);
// Déclencheur externe (planificateur) : GET /cron/run?token=… ou en-tête X-Cron-Token.
header('Content-Type: application/json; charset=utf-8');
$tok = (string) env('CRON_TOKEN', '');
$given = (string) ($_SERVER['HTTP_X_CRON_TOKEN'] ?? $_GET['token'] ?? '');
if ($tok === '' || !hash_equals($tok, $given)) { http_response_code(403); echo '{"ok":false}'; exit; }
echo json_encode(['ok' => true] + auto_run(true));

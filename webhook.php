<?php
require_once __DIR__ . '/bot_core.php';

$cfg = loadBotEnv(__DIR__ . '/.env');
header('Content-Type: application/json; charset=utf-8');

$raw = file_get_contents('php://input');
$update = json_decode((string)$raw, true);
if (!is_array($update)) {
    echo json_encode(['ok' => true, 'status' => 'webhook_ready']);
    exit;
}

$res = handleDirectClaudeUpdate($cfg, $update, __DIR__);
echo json_encode($res, JSON_UNESCAPED_UNICODE);

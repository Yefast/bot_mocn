<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
require_once __DIR__ . '/bot_core.php';

$cfg = loadBotEnv(__DIR__ . '/.env');
if ($cfg['TELEGRAM_BOT_TOKEN'] === '' || $cfg['OPENROUTER_API_KEY'] === '') {
    fwrite(STDERR, "Missing TELEGRAM_BOT_TOKEN or OPENROUTER_API_KEY in .env\n");
    exit(1);
}

$offsetFile = __DIR__ . '/storage/offset.txt';
if (!is_dir(__DIR__ . '/storage')) @mkdir(__DIR__ . '/storage', 0777, true);
$offset = file_exists($offsetFile) ? (int)file_get_contents($offsetFile) : 0;

echo "Direct Claude Telegram Poller (Album + Vision + Yemenas Archive) started...\n";
while (true) {
    $res = tgCall($cfg['TELEGRAM_BOT_TOKEN'], 'getUpdates', ['offset' => $offset, 'timeout' => 25]);
    if (!empty($res['ok']) && !empty($res['result'])) {
        $groups = [];
        foreach ($res['result'] as $upd) {
            $offset = max($offset, ((int)$upd['update_id']) + 1);
            file_put_contents($offsetFile, (string)$offset);

            if (!empty($upd['callback_query'])) {
                handleDirectClaudeUpdate($cfg, $upd, __DIR__);
                continue;
            }
            $msg = $upd['message'] ?? null;
            if (!$msg) continue;
            $chatId = (int)($msg['chat']['id'] ?? 0);
            $mgId = (string)($msg['media_group_id'] ?? '');
            $key = $mgId !== '' ? "{$chatId}:mg:{$mgId}" : "{$chatId}:msg:" . ($msg['message_id'] ?? uniqid());
            $groups[$key][] = $msg;
        }
        foreach ($groups as $batch) {
            handleDirectClaudeMessages($cfg, $batch, __DIR__);
        }
    }
    sleep(1);
}

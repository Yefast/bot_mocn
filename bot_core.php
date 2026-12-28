<?php
/**
 * Athar Media — Direct Claude AI Telegram Bot (Standalone, Zero-DB)
 * Supports text, screenshots/photos (Vision), persistent per-chat memory,
 * and automatic HTML motion/poster file generation + sendDocument delivery.
 */

function loadBotEnv(string $envPath): array {
    $cfg = [
        'TELEGRAM_BOT_TOKEN' => getenv('TELEGRAM_BOT_TOKEN') ?: '',
        'OPENROUTER_API_KEY' => getenv('OPENROUTER_API_KEY') ?: '',
        'OPENROUTER_MODEL' => getenv('OPENROUTER_MODEL') ?: 'anthropic/claude-sonnet-5.6',
        'BASE_URL' => rtrim((string)(getenv('BASE_URL') ?: ''), '/'),
    ];
    if (file_exists($envPath)) {
        foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v, " \t\n\r\0\x0B\"'");
            if (array_key_exists($k, $cfg) && $v !== '') {
                $cfg[$k] = $k === 'BASE_URL' ? rtrim($v, '/') : $v;
            }
        }
    }
    return $cfg;
}

function tgCall(string $token, string $method, array $params = []): array {
    $ch = curl_init("https://api.telegram.org/bot{$token}/{$method}");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $params,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 35,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);
    return json_decode((string)$raw, true) ?: ['ok' => false];
}

function tgSendDocument(string $token, int $chatId, string $absPath, string $caption = ''): array {
    if (!file_exists($absPath)) return ['ok' => false];
    $post = ['chat_id' => $chatId, 'document' => new CURLFile($absPath)];
    if ($caption !== '') $post['caption'] = mb_substr($caption, 0, 900);
    return tgCall($token, 'sendDocument', $post);
}

function tgSendLong(string $token, int $chatId, string $text, ?array $keyboard = null): void {
    $chunks = [];
    $len = mb_strlen($text, 'UTF-8');
    for ($i = 0; $i < $len; $i += 3800) {
        $chunks[] = mb_substr($text, $i, 3800, 'UTF-8');
    }
    if (empty($chunks)) $chunks = [''];
    $last = count($chunks) - 1;
    foreach ($chunks as $idx => $chunk) {
        $params = ['chat_id' => $chatId, 'text' => $chunk, 'parse_mode' => 'HTML'];
        if ($idx === $last && $keyboard) {
            $params['reply_markup'] = json_encode($keyboard, JSON_UNESCAPED_UNICODE);
        }
        $res = tgCall($token, 'sendMessage', $params);
        if (empty($res['ok'])) {
            unset($params['parse_mode']);
            tgCall($token, 'sendMessage', $params);
        }
    }
}

function getMainKeyboard(): array {
    return [
        'inline_keyboard' => [
            [['text' => '🧹 مسح ذاكرة المحادثة', 'callback_data' => 'cmd:clear']],
        ],
    ];
}

function downloadTgImageDataUrl(string $token, string $fileId): string {
    $info = tgCall($token, 'getFile', ['file_id' => $fileId]);
    $filePath = $info['result']['file_path'] ?? '';
    if ($filePath === '') return '';
    $url = "https://api.telegram.org/file/bot{$token}/{$filePath}";
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_SSL_VERIFYPEER => false]);
    $bin = curl_exec($ch);
    curl_close($ch);
    if (!$bin) return '';
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $mime = in_array($ext, ['png', 'webp', 'gif'], true) ? "image/{$ext}" : 'image/jpeg';
    return "data:{$mime};base64," . base64_encode($bin);
}

function handleDirectClaudeUpdate(array $cfg, array $update, string $baseDir): array {
    $token = $cfg['TELEGRAM_BOT_TOKEN'];
    $orKey = $cfg['OPENROUTER_API_KEY'];
    $model = $cfg['OPENROUTER_MODEL'];
    $baseUrl = $cfg['BASE_URL'];

    if (!empty($update['callback_query'])) {
        $cb = $update['callback_query'];
        $chatId = (int)($cb['message']['chat']['id'] ?? 0);
        $data = (string)($cb['data'] ?? '');
        if ($data === 'cmd:clear' && $chatId) {
            $hf = "{$baseDir}/storage/history_{$chatId}.json";
            if (file_exists($hf)) @unlink($hf);
            tgCall($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => 'تم مسح الذاكرة']);
            tgCall($token, 'sendMessage', [
                'chat_id' => $chatId,
                'text' => "🧹 تم مسح ذاكرة المحادثة. أرسل برومبت أو لقطة شاشة جديدة.",
                'reply_markup' => json_encode(getMainKeyboard(), JSON_UNESCAPED_UNICODE),
            ]);
            return ['ok' => true, 'type' => 'cleared'];
        }
        return ['ok' => true, 'type' => 'cb_ignored'];
    }

    $msg = $update['message'] ?? null;
    if (!$msg) return ['ok' => true, 'type' => 'ignored'];

    $chatId = (int)($msg['chat']['id'] ?? 0);
    $text = trim((string)($msg['text'] ?? $msg['caption'] ?? ''));

    if ($text === '/start' || $text === '/menu') {
        tgCall($token, 'sendMessage', [
            'chat_id' => $chatId,
            'text' => "🤖 <b>تواصل مباشر مع Claude AI</b>\nأرسل أي برومبت أو لقطات شاشة وسأرد عليك مباشرة أو أنتج لك ملف HTML للموشن/البوستر فوراً.",
            'parse_mode' => 'HTML',
            'reply_markup' => json_encode(getMainKeyboard(), JSON_UNESCAPED_UNICODE),
        ]);
        return ['ok' => true, 'type' => 'start'];
    }

    $images = [];
    if (!empty($msg['photo'])) {
        $best = end($msg['photo']);
        if (!empty($best['file_id'])) {
            $dUrl = downloadTgImageDataUrl($token, $best['file_id']);
            if ($dUrl !== '') $images[] = $dUrl;
        }
    } elseif (!empty($msg['document']['file_id']) && strpos((string)($msg['document']['mime_type'] ?? ''), 'image/') === 0) {
        $dUrl = downloadTgImageDataUrl($token, $msg['document']['file_id']);
        if ($dUrl !== '') $images[] = $dUrl;
    }

    if ($text === '' && empty($images)) return ['ok' => true, 'type' => 'empty'];
    if ($text === '') $text = 'حلّل الصورة المرفقة ونفّذ المطلوب باحترافية.';

    $storageDir = "{$baseDir}/storage";
    if (!is_dir($storageDir)) @mkdir($storageDir, 0777, true);
    $histFile = "{$storageDir}/history_{$chatId}.json";
    $history = file_exists($histFile) ? (json_decode((string)file_get_contents($histFile), true) ?: []) : [];
    $history = array_slice($history, -10);

    $sys = "أنت Claude (مخرج ومصمم ومبرمج مباشر) تتواصل مع المستخدم عبر تيليجرام بدون أي وسيط.\n"
        . "- حلّل الصور ولقطات الشاشة المرفقة بدقة.\n"
        . "- عند طلب موشن جرافيك أو بوستر أو صفحة تفاعلية، أخرج ملف HTML واحد ذاتي الاحتواء كامل من <!doctype html> إلى </html> مع GSAP 3.12.5 وخطوط عربية Cairo/IBM Plex Sans Arabic واتجاه dir=\"rtl\".";

    $messages = [['role' => 'system', 'content' => $sys]];
    foreach ($history as $h) $messages[] = $h;
    if (!empty($images)) {
        $parts = [['type' => 'text', 'text' => $text]];
        foreach ($images as $im) $parts[] = ['type' => 'image_url', 'image_url' => ['url' => $im]];
        $messages[] = ['role' => 'user', 'content' => $parts];
    } else {
        $messages[] = ['role' => 'user', 'content' => $text];
    }

    tgCall($token, 'sendChatAction', ['chat_id' => $chatId, 'action' => 'typing']);

    $ch = curl_init('https://openrouter.ai/api/v1/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['model' => $model, 'max_tokens' => 9000, 'messages' => $messages], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $orKey],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 110,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $raw = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $dec = json_decode((string)$raw, true);
    $reply = trim((string)($dec['choices'][0]['message']['content'] ?? ''));
    if ($reply === '' || $http >= 400) {
        tgSendLong($token, $chatId, "⚠️ خطأ من OpenRouter (HTTP {$http})", getMainKeyboard());
        return ['ok' => false, 'http' => $http];
    }

    $history[] = ['role' => 'user', 'content' => mb_substr($text, 0, 1200)];
    $history[] = ['role' => 'assistant', 'content' => mb_substr($reply, 0, 2000)];
    file_put_contents($histFile, json_encode($history, JSON_UNESCAPED_UNICODE));

    $htmlOut = '';
    if (preg_match('/```(?:html)?\s*([\s\S]*?)```/i', $reply, $hm) && stripos($hm[1], '<html') !== false) {
        $htmlOut = trim($hm[1]);
    } elseif (preg_match('/(?:<!doctype\s+html|<html)\b[\s\S]*?<\/html>/i', $reply, $hm2)) {
        $htmlOut = trim($hm2[0]);
    }

    if ($htmlOut !== '') {
        $prodDir = "{$baseDir}/productions";
        if (!is_dir($prodDir)) @mkdir($prodDir, 0777, true);
        $fname = "tg_{$chatId}_" . date('Ymd_His') . ".html";
        $abs = "{$prodDir}/{$fname}";
        file_put_contents($abs, $htmlOut);
        $link = $baseUrl !== '' ? "{$baseUrl}/productions/{$fname}" : $fname;
        tgSendDocument($token, $chatId, $abs, "🎬 تم الإنتاج مباشرة من Claude!\n🔗 {$link}");
        return ['ok' => true, 'type' => 'html_sent', 'file' => $fname];
    }

    tgSendLong($token, $chatId, htmlspecialchars($reply, ENT_QUOTES, 'UTF-8'), getMainKeyboard());
    return ['ok' => true, 'type' => 'text_sent'];
}

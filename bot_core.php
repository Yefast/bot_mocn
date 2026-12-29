<?php
/**
 * Athar Media — Direct Claude AI Telegram Bot (Standalone, Zero-DB)
 * - Receives single & album (media_group_id) photos/screenshots + persists recent images
 * - Receives Voice notes & Audio files (MP3/OGG/WAV/M4A) + ElevenLabs STT timestamps
 * - Built-in YEMENAS archive & brand guidelines (yemenas_archive/)
 * - Persists latest HTML motion for iterative editing in Telegram
 * - Sends generated HTML + High-Res 1080x1920 MP4 with muxed Voiceover audio
 */

function loadBotEnv(string $envPath): array {
    $cfg = [
        'TELEGRAM_BOT_TOKEN' => getenv('TELEGRAM_BOT_TOKEN') ?: '',
        'OPENROUTER_API_KEY' => getenv('OPENROUTER_API_KEY') ?: '',
        'OPENROUTER_MODEL' => getenv('OPENROUTER_MODEL') ?: 'anthropic/claude-sonnet-5.6',
        'ELEVENLABS_API_KEY' => getenv('ELEVENLABS_API_KEY') ?: '',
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
        CURLOPT_TIMEOUT => 45,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);
    return json_decode((string)$raw, true) ?: ['ok' => false];
}

function tgSendFile(string $token, int $chatId, string $method, string $field, string $absPath, string $caption = ''): array {
    if (!file_exists($absPath)) return ['ok' => false];
    $post = ['chat_id' => $chatId, $field => new CURLFile($absPath)];
    if ($caption !== '') $post['caption'] = mb_substr($caption, 0, 900);
    return tgCall($token, $method, $post);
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
            [['text' => '🧹 مسح ذاكرة المحادثة والصور والصوت', 'callback_data' => 'cmd:clear']],
        ],
    ];
}

function downloadTgBinary(string $token, string $fileId): array {
    $info = tgCall($token, 'getFile', ['file_id' => $fileId]);
    $filePath = $info['result']['file_path'] ?? '';
    if ($filePath === '') return ['ok' => false];
    $url = "https://api.telegram.org/file/bot{$token}/{$filePath}";
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 45, CURLOPT_SSL_VERIFYPEER => false]);
    $bin = curl_exec($ch);
    curl_close($ch);
    if (!$bin) return ['ok' => false];
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) ?: 'bin';
    return ['ok' => true, 'bin' => $bin, 'ext' => $ext];
}

function transcribeAudioWithElevenLabs(string $elKey, string $absAudioPath): array {
    if ($elKey === '' || !file_exists($absAudioPath)) return ['ok' => false, 'text' => ''];
    $ch = curl_init('https://api.elevenlabs.io/v1/speech-to-text');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => [
            'model_id' => 'scribe_v1',
            'language_code' => 'ara',
            'timestamps_granularity' => 'word',
            'file' => new CURLFile($absAudioPath),
        ],
        CURLOPT_HTTPHEADER => ['xi-api-key: ' . $elKey],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $raw = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $dec = json_decode((string)$raw, true);
    if ($http >= 400 || empty($dec['text'])) return ['ok' => false, 'text' => ''];

    $duration = 0;
    $beats = [];
    if (!empty($dec['words']) && is_array($dec['words'])) {
        $lastW = end($dec['words']);
        $duration = (float)($lastW['end'] ?? 0);

        $buf = [];
        $segStart = null;
        $segEnd = 0.0;
        foreach ($dec['words'] as $w) {
            $wt = trim((string)($w['text'] ?? ''));
            if ($wt === '') continue;
            $ws = (float)($w['start'] ?? 0);
            $we = (float)($w['end'] ?? $ws);
            if ($segStart === null) $segStart = $ws;
            $buf[] = $wt;
            $segEnd = $we;
            if (($segEnd - $segStart) >= 4.2 || preg_match('/[.،!؟…]$/u', $wt)) {
                $beats[] = sprintf('[%02d:%02d -> %02d:%02d] %s', (int)floor($segStart / 60), (int)floor($segStart) % 60, (int)floor($segEnd / 60), (int)ceil($segEnd) % 60, implode(' ', $buf));
                $buf = [];
                $segStart = null;
            }
        }
        if (!empty($buf) && $segStart !== null) {
            $beats[] = sprintf('[%02d:%02d -> %02d:%02d] %s', (int)floor($segStart / 60), (int)floor($segStart) % 60, (int)floor($segEnd / 60), (int)ceil($segEnd) % 60, implode(' ', $buf));
        }
    }
    return ['ok' => true, 'text' => trim((string)$dec['text']), 'duration' => $duration, 'beats' => implode("\n", array_slice($beats, 0, 14))];
}

function loadYemenasArchivePrompt(string $baseDir): string {
    $archDir = "{$baseDir}/yemenas_archive";
    if (!is_dir($archDir)) return '';
    $parts = [];
    $searchDirs = [$archDir, "{$archDir}/yemenas-motion/04_Brand_Kit", "{$archDir}/yemenas-motion/05_Analysis_and_Guides"];
    $docs = [
        '01_brand_colors_typography.md',
        '02_services_and_assets.md',
        '03_motion_styles_catalog.md',
        '04_voiceover_and_scripts.md',
        'yemenas_motion_strategy.md',
        'yemenas_marketing_master_plan.md',
        '01_Videos_catalog.md',
    ];
    foreach ($docs as $doc) {
        foreach ($searchDirs as $dir) {
            $p = "{$dir}/{$doc}";
            if (file_exists($p)) {
                $parts[] = "=== {$doc} ===\n" . mb_substr((string)file_get_contents($p), 0, 2000);
                break;
            }
        }
    }

    $svgPath = "{$archDir}/yemenas-motion/07_Logo_Assets/yemenas_logo_icon.svg";
    if (file_exists($svgPath)) {
        $parts[] = "=== Official YEMENAS SVG Logo ===\n" . mb_substr((string)file_get_contents($svgPath), 0, 2500);
    }

    $engineDir = "{$archDir}/yemenas-motion/02_Motion_Engine";
    if (is_dir($engineDir)) {
        $htmlFiles = glob("{$engineDir}/*.html") ?: [];
        if (!empty($htmlFiles)) {
            $names = array_map('basename', $htmlFiles);
            $parts[] = "=== Reference Motion HTML Templates (02_Motion_Engine) ===\n" . implode(', ', $names);
        }
        $refSample = "{$engineDir}/all_services_master.html";
        if (!file_exists($refSample)) $refSample = "{$engineDir}/p2p_masterpiece.html";
        if (file_exists($refSample)) {
            $parts[] = "=== Visual Craft Reference (" . basename($refSample) . " excerpt) ===\n" . mb_substr((string)file_get_contents($refSample), 0, 3500);
        }
    }
    return implode("\n\n", $parts);
}

function loadYemenasVisualReferences(string $baseDir, int $limit = 3): array {
    $candidates = [
        "{$baseDir}/yemenas_archive/assets/screen_home2.png",
        "{$baseDir}/yemenas_archive/assets/screen_visa.png",
        "{$baseDir}/yemenas_archive/assets/screen_trading.png",
        "{$baseDir}/yemenas_archive/06_Posters_and_Designs/Meta_Ads/Portrait_4x5/meta_ad_visa_1080x1350.png",
        "{$baseDir}/yemenas_archive/06_Posters_and_Designs/WhatsApp_Status/wa_status_p2p_pay_1080x1920.png",
    ];
    $out = [];
    foreach ($candidates as $path) {
        if (count($out) >= $limit) break;
        if (!file_exists($path)) continue;
        $bin = @file_get_contents($path);
        if ($bin === false || strlen($bin) < 1000) continue;
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = $ext === 'png' ? 'image/png' : 'image/jpeg';
        $out[] = ['data_url' => "data:{$mime};base64," . base64_encode($bin), 'rel_path' => basename($path)];
    }
    return $out;
}

function loadMotionSkillsPrompt(string $baseDir, bool $hasAudio = false): string {
    $skillsDir = "{$baseDir}/skills";
    if (!is_dir($skillsDir)) return '';
    $files = [
        '01_cinematic_storyboard.md',
        '02_kinetic_typography_rtl.md',
        '03_3d_camera_physics.md',
        '04_vector_4k_craft.md',
    ];
    if ($hasAudio) {
        $files[] = '05_audio_sync_sfx.md';
    }
    $parts = [];
    foreach ($files as $f) {
        $p = "{$skillsDir}/{$f}";
        if (file_exists($p)) {
            $parts[] = trim((string)file_get_contents($p));
        }
    }
    return implode("\n\n", $parts);
}

function tryRenderMp4FromHtml(string $htmlPath, string $mp4Path, int $durationSec = 20, string $audioPath = ''): array {
    $ffmpeg = trim((string)@shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where ffmpeg 2>NUL' : 'which ffmpeg 2>/dev/null'));
    if ($ffmpeg === '') return ['ok' => false, 'reason' => 'ffmpeg_missing'];
    $node = trim((string)@shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where node 2>NUL' : 'which node 2>/dev/null'));
    $recScript = __DIR__ . '/record_mp4.mjs';
    if ($node !== '' && file_exists($recScript)) {
        $cmd = escapeshellarg($node) . ' ' . escapeshellarg($recScript) . ' ' . escapeshellarg($htmlPath) . ' ' . escapeshellarg($mp4Path) . ' ' . (int)$durationSec . ($audioPath !== '' ? (' ' . escapeshellarg($audioPath)) : '') . ' 2>&1';
        @shell_exec($cmd);
        if (file_exists($mp4Path) && filesize($mp4Path) > 50000) {
            return ['ok' => true, 'path' => $mp4Path];
        }
    }
    return ['ok' => false, 'reason' => 'renderer_unavailable'];
}

function handleDirectClaudeMessages(array $cfg, array $messages, string $baseDir): array {
    if (empty($messages)) return ['ok' => true, 'type' => 'empty'];
    $token = $cfg['TELEGRAM_BOT_TOKEN'];
    $orKey = $cfg['OPENROUTER_API_KEY'];
    $model = $cfg['OPENROUTER_MODEL'];
    $elKey = $cfg['ELEVENLABS_API_KEY'] ?? '';
    $baseUrl = $cfg['BASE_URL'];

    $first = $messages[0];
    $chatId = (int)($first['chat']['id'] ?? 0);
    if (!$chatId) return ['ok' => true, 'type' => 'no_chat'];

    $storageDir = "{$baseDir}/storage";
    $prodDir = "{$baseDir}/productions";
    if (!is_dir($storageDir)) @mkdir($storageDir, 0777, true);
    if (!is_dir($prodDir)) @mkdir($prodDir, 0777, true);

    $imgCacheFile = "{$storageDir}/images_{$chatId}.json";
    $audioCacheFile = "{$storageDir}/audio_{$chatId}.json";
    $histFile = "{$storageDir}/history_{$chatId}.json";
    $lastHtmlFile = "{$storageDir}/last_html_{$chatId}.html";

    $texts = [];
    $newImages = [];
    $newAudioMeta = null;

    foreach ($messages as $msg) {
        $t = trim((string)($msg['text'] ?? $msg['caption'] ?? ''));
        if ($t !== '') $texts[] = $t;

        // 1. Photos & Image Documents
        if (!empty($msg['photo'])) {
            $best = end($msg['photo']);
            if (!empty($best['file_id'])) {
                $dl = downloadTgBinary($token, $best['file_id']);
                if (!empty($dl['ok'])) {
                    $mime = in_array($dl['ext'], ['png', 'webp', 'gif'], true) ? "image/{$dl['ext']}" : 'image/jpeg';
                    $idx = count($newImages) + 1;
                    $shotName = "shot_{$chatId}_" . time() . "_{$idx}.{$dl['ext']}";
                    file_put_contents("{$prodDir}/{$shotName}", $dl['bin']);
                    $newImages[] = ['data_url' => "data:{$mime};base64," . base64_encode($dl['bin']), 'rel_path' => $shotName];
                }
            }
        } elseif (!empty($msg['document']['file_id'])) {
            $mime = strtolower((string)($msg['document']['mime_type'] ?? ''));
            $fn = strtolower((string)($msg['document']['file_name'] ?? ''));
            if (strpos($mime, 'image/') === 0 || preg_match('/\.(png|jpe?g|webp|gif)$/i', $fn)) {
                $dl = downloadTgBinary($token, $msg['document']['file_id']);
                if (!empty($dl['ok'])) {
                    $m = strpos($mime, 'image/') === 0 ? $mime : 'image/png';
                    $idx = count($newImages) + 1;
                    $shotName = "shot_{$chatId}_" . time() . "_{$idx}.{$dl['ext']}";
                    file_put_contents("{$prodDir}/{$shotName}", $dl['bin']);
                    $newImages[] = ['data_url' => "data:{$m};base64," . base64_encode($dl['bin']), 'rel_path' => $shotName];
                }
            } elseif (strpos($mime, 'audio/') === 0 || preg_match('/\.(mp3|ogg|oga|wav|m4a|aac)$/i', $fn)) {
                $dl = downloadTgBinary($token, $msg['document']['file_id']);
                if (!empty($dl['ok'])) {
                    $audioName = "vo_{$chatId}_" . time() . ".{$dl['ext']}";
                    $absAudio = "{$prodDir}/{$audioName}";
                    file_put_contents($absAudio, $dl['bin']);
                    $stt = transcribeAudioWithElevenLabs($elKey, $absAudio);
                    $newAudioMeta = ['file' => $audioName, 'abs' => $absAudio, 'duration' => (int)ceil($stt['duration'] ?: ($msg['document']['duration'] ?? 20)), 'transcript' => $stt['text'] ?? '', 'beats' => $stt['beats'] ?? ''];
                }
            }
        }

        // 2. Voice notes & Audio messages
        $audObj = $msg['voice'] ?? $msg['audio'] ?? null;
        if (!empty($audObj['file_id'])) {
            $dl = downloadTgBinary($token, $audObj['file_id']);
            if (!empty($dl['ok'])) {
                $ext = $dl['ext'] === 'oga' ? 'ogg' : $dl['ext'];
                $audioName = "vo_{$chatId}_" . time() . ".{$ext}";
                $absAudio = "{$prodDir}/{$audioName}";
                file_put_contents($absAudio, $dl['bin']);
                $stt = transcribeAudioWithElevenLabs($elKey, $absAudio);
                $dur = (int)ceil($stt['duration'] ?: ($audObj['duration'] ?? 20));
                $newAudioMeta = ['file' => $audioName, 'abs' => $absAudio, 'duration' => $dur, 'transcript' => $stt['text'] ?? '', 'beats' => $stt['beats'] ?? ''];
            }
        }
    }

    $combinedText = trim(implode("\n", $texts));
    if ($combinedText === '/start' || $combinedText === '/menu') {
        tgCall($token, 'sendMessage', [
            'chat_id' => $chatId,
            'text' => "🤖 <b>تواصل مباشر مع Claude AI + أرشيف يمناس</b>\n• أرسل لقطات الشاشة (أو ألبوم صور) + ملف التعليق الصوتي (Voice / MP3).\n• سأحلّل الصور والصوت وأنتج لك موشن جرافيك متزامن مع التعليق الصوتي بدقة عالية.\n• يمكنك طلب تعديل الموشن في أي وقت.",
            'parse_mode' => 'HTML',
            'reply_markup' => json_encode(getMainKeyboard(), JSON_UNESCAPED_UNICODE),
        ]);
        return ['ok' => true, 'type' => 'start'];
    }

    // Cache images & audio across turns
    $cachedImages = file_exists($imgCacheFile) ? (json_decode((string)file_get_contents($imgCacheFile), true) ?: []) : [];
    if (!empty($newImages)) {
        $cachedImages = array_slice(array_merge($cachedImages, $newImages), -5);
        file_put_contents($imgCacheFile, json_encode($cachedImages));
    }
    $activeImages = !empty($newImages) ? array_slice($newImages, 0, 5) : array_slice($cachedImages, -4);

    if ($newAudioMeta !== null) {
        file_put_contents($audioCacheFile, json_encode($newAudioMeta, JSON_UNESCAPED_UNICODE));
    }
    $activeAudio = $newAudioMeta ?: (file_exists($audioCacheFile) ? (json_decode((string)file_get_contents($audioCacheFile), true) ?: null) : null);

    // If user sent ONLY media (no text prompt yet), acknowledge clearly and wait OR proceed if both audio + prompt exist
    if ($combinedText === '' && (!empty($newImages) || $newAudioMeta !== null)) {
        $partsAck = [];
        if (!empty($newImages)) $partsAck[] = "📸 <b>" . count($newImages) . "</b> صورة/لقطة شاشة";
        if ($newAudioMeta !== null) {
            $partsAck[] = "🎙️ ملف صوتي ({$newAudioMeta['duration']}ث)" . ($newAudioMeta['transcript'] !== '' ? ("\n📝 النص المستخرج: <i>" . htmlspecialchars(mb_substr($newAudioMeta['transcript'], 0, 220), ENT_QUOTES, 'UTF-8') . "...</i>") : '');
        }
        tgCall($token, 'sendMessage', [
            'chat_id' => $chatId,
            'text' => "✅ تم استلام وحفظ:\n" . implode("\n", $partsAck) . "\n\nأرسل الآن البرومبت أو قل «اصنع الموشن» وسأربط الصور بالتعليق الصوتي!",
            'parse_mode' => 'HTML',
            'reply_markup' => json_encode(getMainKeyboard(), JSON_UNESCAPED_UNICODE),
        ]);
        return ['ok' => true, 'type' => 'media_cached'];
    }
    if ($combinedText === '' && empty($activeImages) && !$activeAudio) return ['ok' => true, 'type' => 'empty'];

    $history = file_exists($histFile) ? (json_decode((string)file_get_contents($histFile), true) ?: []) : [];
    $history = array_slice($history, -8);
    $yemenasContext = loadYemenasArchivePrompt($baseDir);
    $skillsContext = loadMotionSkillsPrompt($baseDir, $activeAudio !== null);
    $lastHtmlContext = file_exists($lastHtmlFile) ? mb_substr((string)file_get_contents($lastHtmlFile), 0, 12000) : '';

    $savedShotsInfo = !empty($activeImages)
        ? ("مسارات لقطات الشاشة المحفوظة للمستخدم (في نفس مجلد productions/):\n" . implode("\n", array_map(fn($x) => "- ./" . $x['rel_path'], $activeImages)))
        : '';
    $audioInfo = $activeAudio
        ? ("ملف التعليق الصوتي للمستخدم (في نفس مجلد productions/):\n- ./{$activeAudio['file']} (المدة: {$activeAudio['duration']} ثانية)\n- النص الصوتي المفرّغ:\n{$activeAudio['transcript']}" . (!empty($activeAudio['beats']) ? ("\n- التوقيتات الزمنية للجمل (زامن كل مشهد مع توقيته):\n{$activeAudio['beats']}") : ''))
        : '';

    $sys = "أنت Claude (مخرج ومصمم ومبرمج موشن جرافيك عالمي) تتواصل مع المستخدم عبر تيليجرام بدون أي وسيط.\n"
        . "- حلّل الصور ولقطات الشاشة المرفقة بدقة.\n"
        . "- عند طلب موشن جرافيك أو بوستر أو تعديل الموشن السابق: أخرج ملف HTML واحد ذاتي الاحتواء كامل من <!doctype html> إلى </html> مع GSAP 3.12.5 وخطوط عربية IBM Plex Sans Arabic / Cairo وSpace Grotesk واتجاه dir=\"rtl\" بدقة 4K Vector حادة (1080x1920 متجاوب).\n"
        . "- استخدم لقطات الشاشة المرفقة (إن وجدت) عبر مسارها النسبي `./shot_...` داخل إطارات هواتف 3D، وزامن الصوت المرفق عبر `<audio id=\"voAudio\" src=\"./vo_...\" preload=\"auto\"></audio>` مع مشاهد الـ Timeline.\n\n"
        . ($skillsContext !== '' ? "=== مهارات وقواعد الإخراج والتحريك الإلزامية ===\n{$skillsContext}\n\n" : '')
        . ($savedShotsInfo !== '' ? "{$savedShotsInfo}\n\n" : '')
        . ($audioInfo !== '' ? "{$audioInfo}\n\n" : '')
        . ($yemenasContext !== '' ? "=== أرشيف ومرجع يمناس الرسمي ===\n{$yemenasContext}\n\n" : '')
        . ($lastHtmlContext !== '' ? "=== آخر كود موشن/تصميم أنتجته للمستخدم (عدّل عليه إذا طلب التعديل) ===\n{$lastHtmlContext}\n" : '');

    $apiMsgs = [['role' => 'system', 'content' => $sys]];
    foreach ($history as $h) $apiMsgs[] = $h;
    $visionImages = !empty($activeImages) ? $activeImages : loadYemenasVisualReferences($baseDir, 3);
    if (!empty($visionImages)) {
        $parts = [['type' => 'text', 'text' => $combinedText]];
        foreach ($visionImages as $im) $parts[] = ['type' => 'image_url', 'image_url' => ['url' => $im['data_url']]];
        $apiMsgs[] = ['role' => 'user', 'content' => $parts];
    } else {
        $apiMsgs[] = ['role' => 'user', 'content' => $combinedText];
    }

    tgCall($token, 'sendChatAction', ['chat_id' => $chatId, 'action' => 'typing']);

    $ch = curl_init('https://openrouter.ai/api/v1/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['model' => $model, 'max_tokens' => 9500, 'messages' => $apiMsgs], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $orKey],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 120,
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

    $history[] = ['role' => 'user', 'content' => mb_substr($combinedText, 0, 1200)];
    $history[] = ['role' => 'assistant', 'content' => mb_substr($reply, 0, 1500)];
    file_put_contents($histFile, json_encode($history, JSON_UNESCAPED_UNICODE));

    $htmlOut = '';
    if (preg_match('/```(?:html)?\s*([\s\S]*?)```/i', $reply, $hm) && stripos($hm[1], '<html') !== false) {
        $htmlOut = trim($hm[1]);
    } elseif (preg_match('/(?:<!doctype\s+html|<html)\b[\s\S]*?<\/html>/i', $reply, $hm2)) {
        $htmlOut = trim($hm2[0]);
    }

    if ($htmlOut !== '') {
        $slug = "tg_{$chatId}_" . date('Ymd_His');
        $absHtml = "{$prodDir}/{$slug}.html";
        $absMp4 = "{$prodDir}/{$slug}.mp4";
        file_put_contents($absHtml, $htmlOut);
        file_put_contents($lastHtmlFile, $htmlOut);

        $link = $baseUrl !== '' ? "{$baseUrl}/productions/{$slug}.html" : "{$slug}.html";
        tgSendFile($token, $chatId, 'sendDocument', 'document', $absHtml, "🎬 تم إنتاج/تعديل الموشن مباشرة!\n🔗 {$link}");

        $dur = (int)($activeAudio['duration'] ?? 20);
        $audAbs = (string)($activeAudio['abs'] ?? '');
        $mp4Res = tryRenderMp4FromHtml($absHtml, $absMp4, $dur, $audAbs);
        if (!empty($mp4Res['ok'])) {
            tgSendFile($token, $chatId, 'sendVideo', 'video', $absMp4, "🎥 نسخة الفيديو عالية الدقة (1080×1920 MP4 + الصوت)");
        }
        return ['ok' => true, 'type' => 'html_sent', 'file' => "{$slug}.html", 'mp4' => !empty($mp4Res['ok'])];
    }

    tgSendLong($token, $chatId, htmlspecialchars($reply, ENT_QUOTES, 'UTF-8'), getMainKeyboard());
    return ['ok' => true, 'type' => 'text_sent'];
}

function handleDirectClaudeUpdate(array $cfg, array $update, string $baseDir): array {
    $token = $cfg['TELEGRAM_BOT_TOKEN'];
    if (!empty($update['callback_query'])) {
        $cb = $update['callback_query'];
        $chatId = (int)($cb['message']['chat']['id'] ?? 0);
        if (($cb['data'] ?? '') === 'cmd:clear' && $chatId) {
            foreach (["history_{$chatId}.json", "images_{$chatId}.json", "audio_{$chatId}.json", "last_html_{$chatId}.html"] as $f) {
                $p = "{$baseDir}/storage/{$f}";
                if (file_exists($p)) @unlink($p);
            }
            tgCall($token, 'answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => 'تم مسح الذاكرة والصور والصوت']);
            tgCall($token, 'sendMessage', [
                'chat_id' => $chatId,
                'text' => "🧹 تم مسح الذاكرة والصور والصوت وآخر HTML. أرسل لقطات شاشة أو تعليقاً صوتياً جديداً.",
                'reply_markup' => json_encode(getMainKeyboard(), JSON_UNESCAPED_UNICODE),
            ]);
            return ['ok' => true, 'type' => 'cleared'];
        }
        return ['ok' => true, 'type' => 'cb_ignored'];
    }
    if (!empty($update['message'])) {
        return handleDirectClaudeMessages($cfg, [$update['message']], $baseDir);
    }
    return ['type' => 'ignored'];
}

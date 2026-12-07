<?php
/* Meta webhook: WhatsApp Cloud API, Facebook Messenger and Instagram DM all post here.
   Callback URL in the Meta app: https://<site>/ai/webhook.php */
require __DIR__ . '/lib.php';

// 1. Meta checks the URL once with a GET
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $token = (string)setting('verify_token', '');
    if ($token !== '' && ($_GET['hub_mode'] ?? '') === 'subscribe' && hash_equals($token, (string)($_GET['hub_verify_token'] ?? ''))) {
        header('Content-Type: text/plain');
        echo (string)($_GET['hub_challenge'] ?? '');
    } else {
        http_response_code(403);
        echo 'forbidden';
    }
    exit;
}

// 2. Every POST must be signed with the app secret
$raw = file_get_contents('php://input');
$secret = (string)setting('app_secret', '');
$sig = (string)($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
if ($secret === '' || !hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), $sig)) {
    log_line('webhook: bad or missing signature');
    http_response_code(403);
    exit;
}
$data = json_decode($raw, true);

// 3. Collect the incoming customer messages
$jobs = [];   // [shop, channel, user_id, user_name, text, mid]
$object = $data['object'] ?? '';
foreach ($data['entry'] ?? [] as $entry) {
    if ($object === 'whatsapp_business_account') {
        foreach ($entry['changes'] ?? [] as $ch) {
            $v = $ch['value'] ?? [];
            $shop = shop_by('wa_phone_id', $v['metadata']['phone_number_id'] ?? '');
            if (!$shop) continue;
            $names = [];
            foreach ($v['contacts'] ?? [] as $c) $names[$c['wa_id'] ?? ''] = $c['profile']['name'] ?? '';
            foreach ($v['messages'] ?? [] as $m) {
                $from = (string)($m['from'] ?? '');
                $jobs[] = [$shop, 'wa', $from, $names[$from] ?? '', wa_text($m), (string)($m['id'] ?? '')];
            }
        }
    } elseif ($object === 'page' || $object === 'instagram') {
        $channel = $object === 'page' ? 'fb' : 'ig';
        $shop = shop_by($channel === 'fb' ? 'fb_page_id' : 'ig_id', (string)($entry['id'] ?? ''));
        if (!$shop) continue;
        foreach ($entry['messaging'] ?? [] as $ev) {
            $msg = $ev['message'] ?? null;
            if (!$msg || !empty($msg['is_echo'])) continue;          // our own replies come back as echoes
            $from = (string)($ev['sender']['id'] ?? '');
            if ($from === '' || $from === (string)($entry['id'] ?? '')) continue;
            $text = trim((string)($msg['text'] ?? ''));
            if ($text === '' && !empty($msg['attachments'])) $text = '[গ্রাহক একটা ' . ($msg['attachments'][0]['type'] ?? 'ফাইল') . ' পাঠিয়েছেন]';
            if ($text === '') continue;
            $jobs[] = [$shop, $channel, $from, '', $text, (string)($msg['mid'] ?? '')];
        }
    }
}

// 4. Answer Meta at once (it retries if we are slow), then do the AI work
http_response_code(200);
header('Content-Type: text/plain');
echo 'ok';
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
ignore_user_abort(true);
set_time_limit(180);

foreach ($jobs as $j) {
    list($shop, $channel, $from, $name, $text, $mid) = $j;
    if ($from === '' || $text === '') continue;
    if ($mid !== '') {                                   // Meta can deliver the same message twice
        $ins = q('INSERT OR IGNORE INTO seen(mid, created) VALUES(?, ?)', [$mid, now()]);
        if ($ins->rowCount() === 0) continue;
    }
    try {
        $convo = convo_get($shop['id'], $channel, $from, $name);
        $reply = agent_reply($shop, $convo, mb_substr($text, 0, 2000));
        if ($reply !== '') send_to_customer($shop, $convo, $reply);
    } catch (Throwable $e) {
        log_line('webhook job: ' . $e->getMessage());
    }
}
if (mt_rand(1, 50) === 1) q('DELETE FROM seen WHERE created < ?', [date('Y-m-d H:i:s', time() - 3 * 86400)]);

function wa_text($m) {
    $type = $m['type'] ?? '';
    if ($type === 'text') return trim((string)($m['text']['body'] ?? ''));
    if ($type === 'button') return trim((string)($m['button']['text'] ?? ''));
    if ($type === 'interactive') {
        $i = $m['interactive'] ?? [];
        return trim((string)($i['button_reply']['title'] ?? $i['list_reply']['title'] ?? ''));
    }
    if (in_array($type, ['image', 'video', 'document'], true)) {
        $cap = trim((string)($m[$type]['caption'] ?? ''));
        return '[গ্রাহক একটা ' . $type . ' পাঠিয়েছেন]' . ($cap !== '' ? " $cap" : '');
    }
    if ($type === 'audio') return '[গ্রাহক একটা ভয়েস মেসেজ পাঠিয়েছেন — লিখে জানাতে অনুরোধ করুন]';
    if ($type === 'location') return '[গ্রাহক লোকেশন পাঠিয়েছেন]';
    return '';
}

<?php
/* Meta webhook for the AI shop agent: WhatsApp Cloud API, Facebook page and Instagram DMs.
   Callback URL: https://subhamoy.co.in/agent/webhook.php */
require __DIR__ . '/lib.php';

// 1. Meta checks the URL once when you save the webhook
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $token = (string)cfg('verify_token');
    if (($_GET['hub_mode'] ?? '') === 'subscribe' && $token !== '' && hash_equals($token, (string)($_GET['hub_verify_token'] ?? ''))) {
        header('Content-Type: text/plain');
        echo $_GET['hub_challenge'] ?? '';
    } else {
        http_response_code(403);
        echo 'forbidden';
    }
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }

// 2. only accept posts signed with our app secret
$raw = file_get_contents('php://input');
$secret = (string)cfg('meta_app_secret');
$sig = (string)($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
if ($secret === '' || !hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), $sig)) {
    http_response_code(403);
    echo 'bad signature';
    exit;
}

// 3. answer Meta right away (it retries slow webhooks), then do the work
ignore_user_abort(true);
set_time_limit(120);
http_response_code(200);
header('Content-Type: text/plain');
header('Connection: close');
echo 'ok';
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
else { header('Content-Length: 2'); @ob_end_flush(); flush(); }

$data = json_decode($raw, true);
if (!is_array($data)) exit;

function first_time($id) {
    if ($id === '') return true;
    $n = aq('INSERT OR IGNORE INTO seen(msg_id, created) VALUES(?, ?)', [$id, now_ts()])->rowCount();
    if (mt_rand(1, 50) === 1) aq('DELETE FROM seen WHERE created < ?', [date('Y-m-d H:i:s', time() - 7 * 86400)]);
    return $n > 0;
}

function wa_message_text($m) {
    switch ($m['type'] ?? '') {
        case 'text': return (string)($m['text']['body'] ?? '');
        case 'button': return (string)($m['button']['text'] ?? '');
        case 'interactive':
            $i = $m['interactive'] ?? [];
            return (string)($i['button_reply']['title'] ?? $i['list_reply']['title'] ?? '');
        case 'image': case 'video': case 'document':
            $cap = (string)($m[$m['type']]['caption'] ?? '');
            return '[customer sent a ' . $m['type'] . ']' . ($cap !== '' ? ' ' . $cap : '');
        case 'audio': return '[customer sent a voice note]';
        case 'location': return '[customer shared a location]';
        case 'sticker': case 'reaction': return '';
        default: return '[customer sent a ' . ($m['type'] ?? 'message') . ']';
    }
}

try {
    $object = $data['object'] ?? '';

    if ($object === 'whatsapp_business_account') {
        foreach ($data['entry'] ?? [] as $entry) foreach ($entry['changes'] ?? [] as $change) {
            $v = $change['value'] ?? [];
            $shop = shop_by('wa_phone_number_id', $v['metadata']['phone_number_id'] ?? '');
            if (!$shop) continue;
            $names = [];
            foreach ($v['contacts'] ?? [] as $ct) $names[$ct['wa_id'] ?? ''] = (string)($ct['profile']['name'] ?? '');
            foreach ($v['messages'] ?? [] as $m) {
                if (!first_time((string)($m['id'] ?? ''))) continue;
                $from = preg_replace('/\D/', '', (string)($m['from'] ?? ''));
                $text = trim(wa_message_text($m));
                if ($from === '' || $text === '') continue;
                wa_post($shop, ['status' => 'read', 'message_id' => $m['id']]); // blue ticks
                if ($from === preg_replace('/\D/', '', (string)$shop['owner_wa'])) handle_owner($shop, $text);
                else handle_customer($shop, 'wa', $from, $text, $names[$from] ?? '');
            }
        }
    } elseif ($object === 'page' || $object === 'instagram') {
        $channel = $object === 'page' ? 'fb' : 'ig';
        foreach ($data['entry'] ?? [] as $entry) {
            $shop = shop_by($channel === 'fb' ? 'page_id' : 'ig_id', (string)($entry['id'] ?? ''));
            if (!$shop || empty($shop['page_token'])) continue;
            foreach ($entry['messaging'] ?? [] as $ev) {
                $m = $ev['message'] ?? null;
                if (!$m || !empty($m['is_echo'])) continue; // skip the shop's own sent messages
                if (!first_time((string)($m['mid'] ?? ''))) continue;
                $text = trim((string)($m['text'] ?? ''));
                if ($text === '' && !empty($m['attachments'])) $text = '[customer sent a ' . ($m['attachments'][0]['type'] ?? 'file') . ']';
                $from = (string)($ev['sender']['id'] ?? '');
                if ($from === '' || $text === '') continue;
                handle_customer($shop, $channel, $from, $text);
            }
        }
    }
} catch (Throwable $e) {
    alog('error', 'webhook: ' . $e->getMessage() . ' @' . $e->getLine());
}

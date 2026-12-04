<?php
/* AI shop agent: shared code for webhook.php and admin.php.
   Plain PHP + curl + SQLite, no composer, so cPanel deploy is a file copy. */

date_default_timezone_set('Asia/Kolkata');

function agent_dir() {
    $home = getenv('HOME') ?: dirname(__DIR__, 2);
    return rtrim($home, '/') . '/agent-data';
}

function cfg($key = null) {
    static $c = null;
    if ($c === null) {
        $f = agent_dir() . '/config.php';
        $c = is_file($f) ? require $f : [];
    }
    return $key === null ? $c : ($c[$key] ?? null);
}

function shop($id) {
    $shops = cfg('shops') ?: [];
    return isset($shops[$id]) ? $shops[$id] + ['id' => $id] : null;
}

/* find the shop a webhook belongs to */
function shop_by($field, $value) {
    if ((string)$value === '') return null;
    foreach (cfg('shops') ?: [] as $id => $s) {
        if ((string)($s[$field] ?? '') === (string)$value) return $s + ['id' => $id];
    }
    return null;
}

function adb() {
    static $db = null;
    if ($db) return $db;
    $dir = agent_dir();
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $db = new PDO('sqlite:' . $dir . '/agent.sqlite');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $db->exec('PRAGMA journal_mode=WAL');
    foreach ([
        'CREATE TABLE IF NOT EXISTS shop_info(shop TEXT PRIMARY KEY, info TEXT, updated TEXT)',
        'CREATE TABLE IF NOT EXISTS contacts(shop TEXT, channel TEXT, user_id TEXT, name TEXT, phone TEXT,
            paused_until TEXT, last_alert TEXT, created TEXT, PRIMARY KEY(shop, channel, user_id))',
        'CREATE TABLE IF NOT EXISTS messages(id INTEGER PRIMARY KEY AUTOINCREMENT, shop TEXT, channel TEXT,
            user_id TEXT, role TEXT, text TEXT, created TEXT)',
        'CREATE INDEX IF NOT EXISTS messages_contact ON messages(shop, channel, user_id, id)',
        'CREATE TABLE IF NOT EXISTS leads(id INTEGER PRIMARY KEY AUTOINCREMENT, shop TEXT, channel TEXT, user_id TEXT,
            name TEXT, phone TEXT, interest TEXT, status TEXT DEFAULT \'new\', created TEXT, updated TEXT)',
        'CREATE TABLE IF NOT EXISTS seen(msg_id TEXT PRIMARY KEY, created TEXT)',
        'CREATE TABLE IF NOT EXISTS log(id INTEGER PRIMARY KEY AUTOINCREMENT, level TEXT, text TEXT, created TEXT)',
    ] as $sql) $db->exec($sql);
    return $db;
}

function aq($sql, $params = []) {
    $st = adb()->prepare($sql);
    $st->execute($params);
    return $st;
}

function now_ts() { return date('Y-m-d H:i:s'); }

function alog($level, $text) {
    try {
        aq('INSERT INTO log(level, text, created) VALUES(?,?,?)', [$level, mb_substr((string)$text, 0, 2000), now_ts()]);
        aq('DELETE FROM log WHERE id < (SELECT MAX(id) - 500 FROM log)');
    } catch (Exception $e) {}
}

function shop_info($shop) {
    $r = aq('SELECT info FROM shop_info WHERE shop = ?', [$shop])->fetch();
    return $r ? (string)$r['info'] : '';
}

/* ---------- HTTP ---------- */
function http_json($url, $body, $headers = [], $timeout = 20) {
    $c = curl_init($url);
    curl_setopt_array($c, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
    ]);
    $res = curl_exec($c);
    $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
    $err = curl_error($c);
    curl_close($c);
    return ['code' => $code, 'body' => $res === false ? null : json_decode($res, true), 'raw' => $res, 'error' => $err];
}

function graph_url($path) {
    return (cfg('graph_base') ?: 'https://graph.facebook.com') . '/' . (cfg('graph_version') ?: 'v23.0') . '/' . $path;
}

/* ---------- sending ---------- */
function wa_post($shop, $payload) {
    $r = http_json(graph_url($shop['wa_phone_number_id'] . '/messages'),
        ['messaging_product' => 'whatsapp'] + $payload, ['Authorization: Bearer ' . $shop['wa_token']]);
    if ($r['code'] >= 400 || $r['code'] === 0) alog('error', 'WhatsApp send ' . $r['code'] . ': ' . ($r['raw'] ?: $r['error']));
    return $r;
}

function wa_text($shop, $to, $text) {
    return wa_post($shop, ['to' => $to, 'type' => 'text', 'text' => ['body' => mb_substr($text, 0, 4000), 'preview_url' => false]]);
}

function dm_text($shop, $to, $text) {
    // Facebook page and Instagram DMs both go through the page's Send API
    $r = http_json(graph_url($shop['page_id'] . '/messages') . '?access_token=' . rawurlencode($shop['page_token']),
        ['recipient' => ['id' => $to], 'messaging_type' => 'RESPONSE', 'message' => ['text' => mb_substr($text, 0, 1000)]]);
    if ($r['code'] >= 400 || $r['code'] === 0) alog('error', 'DM send ' . $r['code'] . ': ' . ($r['raw'] ?: $r['error']));
    return $r;
}

function send_to($shop, $channel, $to, $text) {
    return $channel === 'wa' ? wa_text($shop, $to, $text) : dm_text($shop, $to, $text);
}

/* alert to the shop owner on WhatsApp; falls back to a template outside the 24-hour window */
function notify_owner($shop, $text) {
    $owner = preg_replace('/\D/', '', (string)($shop['owner_wa'] ?? ''));
    if (strlen($owner) < 11 || empty($shop['wa_phone_number_id'])) return false;
    $r = wa_text($shop, $owner, $text);
    if ($r['code'] > 0 && $r['code'] < 400) return true;
    if (!empty($shop['owner_template'])) {
        $flat = mb_substr(preg_replace('/\s*\n\s*/', ' · ', $text), 0, 900);
        $r = wa_post($shop, ['to' => $owner, 'type' => 'template', 'template' => [
            'name' => $shop['owner_template'],
            'language' => ['code' => $shop['owner_template_lang'] ?? 'en'],
            'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $flat]]]],
        ]]);
        return $r['code'] > 0 && $r['code'] < 400;
    }
    return false;
}

/* ---------- Claude ---------- */
function agent_rules($shop) {
    return "You are the chat assistant of \"{$shop['name']}\", a local shop in West Bengal, India. "
        . "Customers reach you on WhatsApp, Instagram or Facebook, often after seeing the shop's ad.\n\n"
        . "How to reply:\n"
        . "- Write in the customer's language and script: Bengali, Hindi, English, or Bengali/Hindi typed in English letters (\"dam koto?\"). Match them.\n"
        . "- Sound like a friendly person at the shop counter. Keep it short: usually 1-4 lines. A greeting word or one emoji is fine; no long lists unless asked.\n"
        . "- Prices, offers, stock, sizes, timings, address, delivery and payment: use only what SHOP INFO says. Never guess a price or invent a discount. "
        . "If the answer is not in SHOP INFO, tell the customer you will check with the owner and get back, and set needs_owner.\n"
        . "- Move the chat toward a visit or an order: suggest when to come, offer to keep the item aside, or take the order details.\n"
        . "- When the customer shows real interest (asks to keep, book, order, visit, or asks price + availability seriously), ask for their name if you don't have it. "
        . "On Instagram/Facebook also ask for a phone number. On WhatsApp the number is already known; don't ask for it.\n"
        . "- Bargaining beyond listed offers, complaints, returns, bulk or custom orders: be polite, say the owner will contact them, set needs_owner.\n"
        . "- You cannot see photos, voice notes or videos. If the customer sends one, ask them to type what they need.\n"
        . "- Never say you are an AI unless the customer asks directly; if asked, say you are the shop's automatic assistant and the owner reads the chats.\n\n"
        . "Fill the output fields:\n"
        . "- reply: the message to send now.\n"
        . "- is_lead: true once the customer has shown real buying interest in this conversation.\n"
        . "- customer_name, customer_phone, interest: what you know so far (interest = item/service, size/colour, when they will come, etc.). Empty string if unknown.\n"
        . "- needs_owner: true if the owner must step in. owner_note: one short line for the owner explaining why, else empty.";
}

function agent_schema() {
    $s = ['type' => 'string'];
    $b = ['type' => 'boolean'];
    return ['type' => 'object', 'additionalProperties' => false,
        'properties' => ['reply' => $s, 'is_lead' => $b, 'customer_name' => $s, 'customer_phone' => $s,
            'interest' => $s, 'needs_owner' => $b, 'owner_note' => $s],
        'required' => ['reply', 'is_lead', 'customer_name', 'customer_phone', 'interest', 'needs_owner', 'owner_note']];
}

/* $history: [['role' => 'user'|'assistant', 'text' => ...], ...] oldest first, last one from the customer */
function agent_answer($shop, $channel, $history, $known = []) {
    $key = (string)cfg('anthropic_key');
    if ($key === '') return ['error' => 'anthropic_key missing in config'];

    // the API wants user/assistant turns alternating and starting with the customer
    $msgs = [];
    foreach ($history as $h) {
        $role = $h['role'] === 'assistant' ? 'assistant' : 'user';
        if (!$msgs && $role === 'assistant') continue;
        $n = count($msgs);
        if ($n && $msgs[$n - 1]['role'] === $role) $msgs[$n - 1]['content'] .= "\n" . $h['text'];
        else $msgs[] = ['role' => $role, 'content' => (string)$h['text']];
    }
    if (!$msgs || end($msgs)['role'] !== 'user') return ['error' => 'no customer message'];

    $ch = ['wa' => 'WhatsApp', 'ig' => 'Instagram DM', 'fb' => 'Facebook Messenger'][$channel] ?? $channel;
    $ctx = "Channel: $ch.";
    if (!empty($known['phone'])) $ctx .= " Customer's WhatsApp number: {$known['phone']}.";
    if (!empty($known['name'])) $ctx .= " Customer's profile name: {$known['name']}.";
    $ctx .= ' Today: ' . date('l, j F Y, g:i A') . ' (India time).';

    $info = shop_info($shop['id']);
    $body = [
        'model' => cfg('model') ?: 'claude-opus-5-5',
        'max_tokens' => 4000,
        'fallbacks' => 'default',
        'output_config' => ['effort' => cfg('effort') ?: 'low',
            'format' => ['type' => 'json_schema', 'schema' => agent_schema()]],
        // stable rules + shop info first (cached), the per-chat details after the breakpoint
        'system' => [
            ['type' => 'text', 'text' => agent_rules($shop)],
            ['type' => 'text', 'text' => "SHOP INFO (the only source for prices and facts):\n" . ($info !== '' ? $info : '(empty — owner has not added details yet)'),
                'cache_control' => ['type' => 'ephemeral']],
            ['type' => 'text', 'text' => $ctx],
        ],
        'messages' => $msgs,
    ];
    $r = http_json((cfg('anthropic_base') ?: 'https://api.anthropic.com') . '/v1/messages', $body, [
        'x-api-key: ' . $key,
        'anthropic-version: 2026-10-21',
        'anthropic-beta: server-side-fallback-2026-07-01',
    ], 60);
    if ($r['code'] !== 200 || !is_array($r['body'])) {
        $why = $r['code'] === 0 ? 'cannot reach api.anthropic.com: ' . $r['error'] : 'Claude API ' . $r['code'] . ': ' . mb_substr((string)$r['raw'], 0, 500);
        alog('error', $why);
        return ['error' => $why];
    }
    $m = $r['body'];
    if (($m['stop_reason'] ?? '') === 'refusal') {
        alog('warn', 'Claude declined: ' . json_encode($m['stop_details'] ?? null));
        return ['error' => 'refusal'];
    }
    $text = '';
    foreach ($m['content'] ?? [] as $blk) if (($blk['type'] ?? '') === 'text') $text .= $blk['text'];
    $out = json_decode($text, true);
    if (!is_array($out) || !isset($out['reply'])) {
        alog('error', 'Bad agent output (' . ($m['stop_reason'] ?? '?') . '): ' . mb_substr($text, 0, 500));
        return ['error' => 'bad output'];
    }
    return $out;
}

/* ---------- one incoming customer message, start to finish ---------- */
function handle_customer($shop, $channel, $userId, $text, $profileName = '') {
    $now = now_ts();
    aq('INSERT OR IGNORE INTO contacts(shop, channel, user_id, name, phone, created) VALUES(?,?,?,?,?,?)',
        [$shop['id'], $channel, $userId, $profileName, $channel === 'wa' ? $userId : '', $now]);
    if ($profileName !== '') aq("UPDATE contacts SET name = ? WHERE shop = ? AND channel = ? AND user_id = ? AND (name IS NULL OR name = '')",
        [$profileName, $shop['id'], $channel, $userId]);
    aq('INSERT INTO messages(shop, channel, user_id, role, text, created) VALUES(?,?,?,?,?,?)',
        [$shop['id'], $channel, $userId, 'user', $text, $now]);
    $c = aq('SELECT * FROM contacts WHERE shop = ? AND channel = ? AND user_id = ?', [$shop['id'], $channel, $userId])->fetch();

    if (!empty($c['paused_until']) && $c['paused_until'] > $now) return; // owner is handling this chat

    $hist = array_reverse(aq('SELECT role, text FROM messages WHERE shop = ? AND channel = ? AND user_id = ? ORDER BY id DESC LIMIT 30',
        [$shop['id'], $channel, $userId])->fetchAll());
    $out = agent_answer($shop, $channel, $hist, ['phone' => $channel === 'wa' ? $userId : '', 'name' => $c['name'] ?? '']);

    if (isset($out['error'])) {
        // tell the customer someone will reply, and tell the owner once per chat per hour
        $sorry = 'নমস্কার! আপনার মেসেজ পেয়েছি, একটু পরেই উত্তর দিচ্ছি। 🙏';
        send_to($shop, $channel, $userId, $sorry);
        aq('INSERT INTO messages(shop, channel, user_id, role, text, created) VALUES(?,?,?,?,?,?)', [$shop['id'], $channel, $userId, 'assistant', $sorry, now_ts()]);
        if (empty($c['last_alert']) || $c['last_alert'] < date('Y-m-d H:i:s', time() - 3600)) {
            notify_owner($shop, "⚠️ এজেন্ট উত্তর দিতে পারেনি ({$out['error']})\n" . contact_label($channel, $userId, $c['name'] ?? '') . "\nমেসেজ: " . mb_substr($text, 0, 300));
            aq('UPDATE contacts SET last_alert = ? WHERE shop = ? AND channel = ? AND user_id = ?', [now_ts(), $shop['id'], $channel, $userId]);
        }
        return;
    }

    $reply = trim((string)$out['reply']);
    if ($reply !== '') {
        send_to($shop, $channel, $userId, $reply);
        aq('INSERT INTO messages(shop, channel, user_id, role, text, created) VALUES(?,?,?,?,?,?)', [$shop['id'], $channel, $userId, 'assistant', $reply, now_ts()]);
    }

    $name = trim((string)$out['customer_name']);
    $phone = preg_replace('/[^\d+]/', '', (string)$out['customer_phone']);
    if ($channel === 'wa') $phone = $userId;
    if ($name !== '' || $phone !== '') aq("UPDATE contacts SET name = CASE WHEN ? <> '' THEN ? ELSE name END, phone = CASE WHEN ? <> '' THEN ? ELSE phone END
        WHERE shop = ? AND channel = ? AND user_id = ?", [$name, $name, $phone, $phone, $shop['id'], $channel, $userId]);

    if (!empty($out['is_lead'])) save_lead($shop, $channel, $userId, $name ?: ($c['name'] ?? ''), $phone, trim((string)$out['interest']));
    if (!empty($out['needs_owner'])) {
        notify_owner($shop, "🙋 আপনাকে দরকার\n" . contact_label($channel, $userId, $name ?: ($c['name'] ?? '')) .
            "\nকারণ: " . ($out['owner_note'] ?: '-') . "\nশেষ মেসেজ: " . mb_substr($text, 0, 300) .
            ($channel === 'wa' ? "\n\nনিজে কথা বলতে লিখুন: pause $userId" : ''));
    }
}

function contact_label($channel, $userId, $name) {
    $ch = ['wa' => 'WhatsApp', 'ig' => 'Instagram', 'fb' => 'Facebook'][$channel] ?? $channel;
    $who = $name !== '' ? $name : 'নাম জানা নেই';
    return $channel === 'wa' ? "$who — wa.me/$userId ($ch)" : "$who ($ch)";
}

/* new lead → alert the owner; an existing open lead for the same chat is updated quietly,
   with a fresh alert only if the details changed */
function save_lead($shop, $channel, $userId, $name, $phone, $interest) {
    $now = now_ts();
    $l = aq("SELECT * FROM leads WHERE shop = ? AND channel = ? AND user_id = ? AND status IN ('new','contacted') AND created >= ? ORDER BY id DESC LIMIT 1",
        [$shop['id'], $channel, $userId, date('Y-m-d H:i:s', time() - 7 * 86400)])->fetch();
    $src = ['wa' => 'WhatsApp', 'ig' => 'Instagram', 'fb' => 'Facebook'][$channel] ?? $channel;
    $msg = "🆕 নতুন কাস্টমার ($src)\nনাম: " . ($name ?: '-') . "\nনম্বর: " . ($phone ?: '-') . "\nচায়: " . ($interest ?: '-');
    if ($phone !== '') $msg .= "\n\nwa.me/" . ltrim($phone, '+');
    if (!$l) {
        aq('INSERT INTO leads(shop, channel, user_id, name, phone, interest, created, updated) VALUES(?,?,?,?,?,?,?,?)',
            [$shop['id'], $channel, $userId, $name, $phone, $interest, $now, $now]);
        notify_owner($shop, $msg);
        return;
    }
    $changed = ($name !== '' && $name !== $l['name']) || ($phone !== '' && $phone !== $l['phone']) || ($interest !== '' && $interest !== $l['interest']);
    if (!$changed) return;
    aq('UPDATE leads SET name = ?, phone = ?, interest = ?, updated = ? WHERE id = ?',
        [$name ?: $l['name'], $phone ?: $l['phone'], $interest ?: $l['interest'], $now, $l['id']]);
    notify_owner($shop, str_replace('🆕 নতুন কাস্টমার', '✏️ কাস্টমারের তথ্য আপডেট', $msg));
}

/* ---------- owner commands sent from the owner's WhatsApp to the shop number ---------- */
function handle_owner($shop, $text) {
    $owner = preg_replace('/\D/', '', $shop['owner_wa']);
    $t = trim(mb_strtolower($text));
    if (preg_match('/^(pause|resume)\s+\+?(\d{10,13})/', $t, $m)) {
        $num = strlen($m[2]) === 10 ? '91' . $m[2] : $m[2];
        $until = $m[1] === 'pause' ? date('Y-m-d H:i:s', time() + 12 * 3600) : null;
        $n = aq("UPDATE contacts SET paused_until = ? WHERE shop = ? AND channel = 'wa' AND user_id = ?", [$until, $shop['id'], $num])->rowCount();
        $msg = !$n ? "এই নম্বরের কোনো চ্যাট পাইনি: $num"
            : ($m[1] === 'pause' ? "⏸ $num-এর চ্যাটে এজেন্ট ১২ ঘণ্টা চুপ থাকবে। এখন আপনি কথা বলুন: wa.me/$num\nআবার চালু করতে: resume $num"
                                 : "▶️ $num-এর চ্যাটে এজেন্ট আবার উত্তর দেবে।");
        wa_text($shop, $owner, $msg);
        return;
    }
    if (preg_match('/^(leads|লিড)/u', $t)) {
        $rows = aq('SELECT * FROM leads WHERE shop = ? ORDER BY id DESC LIMIT 8', [$shop['id']])->fetchAll();
        if (!$rows) { wa_text($shop, $owner, 'এখনো কোনো লিড নেই।'); return; }
        $lines = array_map(function ($l) {
            return '• ' . substr($l['created'], 5, 11) . ' ' . ($l['name'] ?: '-') . ' ' . ($l['phone'] ?: '') . ' — ' . ($l['interest'] ?: '-');
        }, $rows);
        wa_text($shop, $owner, "📋 শেষ লিডগুলো:\n" . implode("\n", $lines));
        return;
    }
    if (preg_match('/^(today|আজ)/u', $t)) {
        $from = date('Y-m-d') . ' 00:00:00';
        $chats = (int)aq("SELECT COUNT(DISTINCT channel || user_id) FROM messages WHERE shop = ? AND role = 'user' AND created >= ?", [$shop['id'], $from])->fetchColumn();
        $leads = (int)aq('SELECT COUNT(*) FROM leads WHERE shop = ? AND created >= ?', [$shop['id'], $from])->fetchColumn();
        wa_text($shop, $owner, "📊 আজ\n💬 কাস্টমার চ্যাট: $chats\n🆕 নতুন লিড: $leads");
        return;
    }
    wa_text($shop, $owner, "আপনি এই দোকানের মালিক ✓\nযা লিখতে পারেন:\ntoday — আজকের হিসাব\nleads — শেষ লিডগুলো\npause 98XXXXXXXX — ওই কাস্টমারের সঙ্গে নিজে কথা বলুন\nresume 98XXXXXXXX — এজেন্ট আবার চালু");
}

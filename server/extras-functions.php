
/* ---------- extras: reviews, bookings, blog, packages, WhatsApp alerts ---------- */
function ensure_extra() {
    static $done = false;
    if ($done) return;
    $done = true;
    if (is_mysql()) {
        $sql = [
            "CREATE TABLE IF NOT EXISTS reviews(
              id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, name VARCHAR(80), rating TINYINT, body VARCHAR(700),
              approved TINYINT DEFAULT 0, created DATETIME) DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS bookings(
              id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, name VARCHAR(80), phone VARCHAR(15), service VARCHAR(120),
              package VARCHAR(80), budget VARCHAR(40), want_date VARCHAR(20), message VARCHAR(1000), quote TEXT,
              status VARCHAR(20) DEFAULT 'new', created DATETIME) DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS posts(
              id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(160), image VARCHAR(400), excerpt VARCHAR(300),
              body MEDIUMTEXT, published TINYINT DEFAULT 1, views INT DEFAULT 0, created DATETIME) DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS packages(
              id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80), price INT, period VARCHAR(40), features TEXT,
              popular TINYINT DEFAULT 0, sort INT DEFAULT 0) DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS settings(k VARCHAR(40) PRIMARY KEY, v TEXT) DEFAULT CHARSET=utf8mb4",
        ];
    } else {
        $sql = [
            "CREATE TABLE IF NOT EXISTS reviews(id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, name TEXT, rating INTEGER, body TEXT, approved INTEGER DEFAULT 0, created TEXT)",
            "CREATE TABLE IF NOT EXISTS bookings(id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, name TEXT, phone TEXT, service TEXT, package TEXT, budget TEXT, want_date TEXT, message TEXT, quote TEXT, status TEXT DEFAULT 'new', created TEXT)",
            "CREATE TABLE IF NOT EXISTS posts(id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, image TEXT, excerpt TEXT, body TEXT, published INTEGER DEFAULT 1, views INTEGER DEFAULT 0, created TEXT)",
            "CREATE TABLE IF NOT EXISTS packages(id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, price INTEGER, period TEXT, features TEXT, popular INTEGER DEFAULT 0, sort INTEGER DEFAULT 0)",
            "CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT)",
        ];
    }
    foreach ($sql as $s) db()->exec($s);

    if (!q('SELECT COUNT(*) FROM packages')->fetchColumn()) {
        $ins = db()->prepare('INSERT INTO packages(name,price,period,features,popular,sort) VALUES(?,?,?,?,?,?)');
        $ins->execute(['Basic', 4999, 'এককালীন', "১ পেজের ওয়েবসাইট\nমোবাইলে ঠিকঠাক চলে\nWhatsApp ও কল বাটন\nGoogle-এ তোলা", 0, 1]);
        $ins->execute(['Standard', 12999, 'এককালীন', "৫ পেজ পর্যন্ত\nঅ্যাডমিন প্যানেল\nছবি ও লেখা নিজে বদলানো\nডোমেন ও হোস্টিং সেটআপ\n১ মাস ফ্রি সাপোর্ট", 1, 2]);
        $ins->execute(['Premium', 29999, 'এককালীন', "যত খুশি পেজ\nলগইন ও ডাটাবেস\nবিলিং / বুকিং সিস্টেম\nএকাধিক ভাষা\n৩ মাস ফ্রি সাপোর্ট", 0, 3]);
    }
    if (setting('quote_items') === null) {
        set_setting('quote_items', json_encode([
            ['name' => 'বেসিক ওয়েবসাইট (১ পেজ)', 'price' => 4000],
            ['name' => 'প্রতি অতিরিক্ত পেজ', 'price' => 1000],
            ['name' => 'অ্যাডমিন প্যানেল', 'price' => 5000],
            ['name' => 'লগইন ও ডাটাবেস', 'price' => 4000],
            ['name' => 'বিলিং / খাতা সিস্টেম', 'price' => 8000],
            ['name' => 'অনলাইন বুকিং ফর্ম', 'price' => 3000],
            ['name' => 'একাধিক ভাষা', 'price' => 2500],
            ['name' => 'ডোমেন + ১ বছর হোস্টিং', 'price' => 2500],
            ['name' => 'Google-এ তোলা (SEO)', 'price' => 1500],
        ], JSON_UNESCAPED_UNICODE));
    }
}

function setting($k, $default = null) {
    $r = q('SELECT v FROM settings WHERE k = ?', [$k])->fetch();
    return $r ? $r['v'] : $default;
}
function set_setting($k, $v) {
    q('DELETE FROM settings WHERE k = ?', [$k]);
    q('INSERT INTO settings(k, v) VALUES(?, ?)', [$k, (string)$v]);
}

/* site on/off switches set from the admin panel; anything not saved yet counts as on */
function site_flag_keys() {
    return ['bg3d', 'hero3d', 'shards', 'loginCard', 'scrollFx', 'band', 'darkDefault',
        'services', 'process', 'packages', 'quote', 'reviews', 'blog', 'booking', 'cta',
        'waFloat', 'quoteFab', 'popup'];
}
function site_flags() {
    $saved = json_decode((string)setting('site_flags', '{}'), true);
    $out = [];
    foreach (site_flag_keys() as $k) $out[$k] = is_array($saved) && array_key_exists($k, $saved) ? (bool)$saved[$k] : true;
    return $out;
}

/* WhatsApp alert to the owner through CallMeBot (free; key is set in admin) */
function wa_send($text) {
    $phone = preg_replace('/\D/', '', (string)setting('wa_phone', ''));
    $key = trim((string)setting('wa_key', ''));
    if ($phone === '' || $key === '') return false;
    if (strlen($phone) === 10) $phone = '91' . $phone;
    $url = 'https://api.callmebot.com/whatsapp.php?phone=' . $phone . '&apikey=' . rawurlencode($key) . '&text=' . rawurlencode($text);
    if (function_exists('curl_init')) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4]);
        $res = curl_exec($c);
        $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
        curl_close($c);
        return $res !== false && $code < 400;
    }
    $ctx = stream_context_create(['http' => ['timeout' => 6]]);
    return @file_get_contents($url, false, $ctx) !== false;
}
function wa_notify($event, $text, $buttons = null) {
    if (setting('notify_' . $event, '1') !== '1') return;
    tg_send($text, $buttons);
    wa_send($text);
}

/* ---------- Telegram bot: alerts with buttons + a few commands ---------- */
function tg_api($method, $params = []) {
    $token = trim((string)setting('tg_token', ''));
    if ($token === '' || !function_exists('curl_init')) return null;
    // some hosts block api.telegram.org; then calls go through the owner's Google Apps Script relay
    $relay = trim((string)setting('tg_relay', ''));
    $url = $relay !== '' ? $relay : 'https://api.telegram.org/bot' . $token . '/' . $method;
    $body = $relay !== '' ? ['token' => $token, 'method' => $method, 'params' => (object)$params] : $params;
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
        CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE)]);
    $res = curl_exec($c);
    curl_close($c);
    return $res === false ? null : json_decode($res, true);
}
function tg_send($text, $buttons = null, $chat = null) {
    $chat = $chat ?: setting('tg_chat', '');
    if ($chat === '' || setting('tg_token', '') === '') return false;
    $p = ['chat_id' => $chat, 'text' => mb_substr($text, 0, 4000), 'disable_web_page_preview' => true];
    if ($buttons) $p['reply_markup'] = ['inline_keyboard' => $buttons];
    $r = tg_api('sendMessage', $p);
    return !empty($r['ok']);
}
function tg_wa_link($phone) {
    $d = preg_replace('/\D/', '', (string)$phone);
    if (strlen($d) === 10) $d = '91' . $d;
    return 'https://wa.me/' . $d;
}
function tg_booking_buttons($id, $phone) {
    return [
        [['text' => '💬 WhatsApp-এ কথা বলো', 'url' => tg_wa_link($phone)]],
        [['text' => '📞 যোগাযোগ করেছি', 'callback_data' => "b:$id:contacted"], ['text' => '✅ কাজ শেষ', 'callback_data' => "b:$id:done"]],
        [['text' => '✖ বাতিল', 'callback_data' => "b:$id:cancelled"]],
    ];
}
function tg_review_buttons($id) {
    return [[['text' => '✅ সাইটে দেখাও', 'callback_data' => "r:$id:ok"], ['text' => '🗑 মুছে দাও', 'callback_data' => "r:$id:del"]]];
}
function tg_help() {
    return "যা যা লিখতে পারো:\n/today — আজকের হিসাব\n/month — এই মাসের হিসাব\n/bookings — নতুন বুকিংগুলো\n/reviews — অনুমোদনের অপেক্ষায় রিভিউ\n/help — এই তালিকা";
}
function tg_today() {
    $d = q('SELECT * FROM daily WHERE day = ?', [today()])->fetch() ?: [];
    $from = today() . ' 00:00:00';
    $b = (int)q('SELECT COUNT(*) FROM bookings WHERE created >= ?', [$from])->fetchColumn();
    $r = (int)q('SELECT COUNT(*) FROM reviews WHERE created >= ?', [$from])->fetchColumn();
    return "📊 আজ (" . today() . ")\n👀 পেজ ভিউ: " . (int)($d['views'] ?? 0) . "\n🔑 লগইন: " . (int)($d['logins'] ?? 0) .
        "\n🆕 নতুন অ্যাকাউন্ট: " . (int)($d['signups'] ?? 0) . "\n🖱 প্রজেক্ট ওপেন: " . (int)($d['clicks'] ?? 0) .
        "\n📩 বুকিং: $b\n⭐ রিভিউ: $r";
}
function tg_month() {
    $all = monthly_report();
    $m = end($all);
    return "📅 এই মাস ({$m['month']})\n👀 পেজ ভিউ: {$m['views']}\n🔑 লগইন: {$m['logins']}\n🆕 নতুন অ্যাকাউন্ট: {$m['signups']}" .
        "\n🖱 প্রজেক্ট ওপেন: {$m['clicks']}\n📩 বুকিং: {$m['bookings']}\n⭐ রিভিউ: {$m['reviews']}";
}
function tg_booking_text($b) {
    $t = "📩 বুকিং #{$b['id']}\n{$b['name']} — {$b['phone']}\nকাজ: {$b['service']}";
    if ($b['package'] !== '' && $b['package'] !== null) $t .= "\nপ্যাকেজ: {$b['package']}";
    if ($b['budget'] !== '' && $b['budget'] !== null) $t .= "\nবাজেট: {$b['budget']}";
    if ($b['want_date'] !== '' && $b['want_date'] !== null) $t .= "\nকবে চাই: {$b['want_date']}";
    if ($b['message'] !== '' && $b['message'] !== null) $t .= "\n\n{$b['message']}";
    return $t;
}
function tg_handle($update) {
    $owner = (string)setting('tg_chat', '');
    if (isset($update['callback_query'])) {
        $cb = $update['callback_query'];
        $chat = (string)($cb['message']['chat']['id'] ?? '');
        if ($owner === '' || $chat !== $owner) { tg_api('answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => 'অনুমতি নেই']); return; }
        $parts = explode(':', (string)($cb['data'] ?? ''));
        $id = (int)($parts[1] ?? 0);
        $done = '';
        if ($parts[0] === 'b' && in_array($parts[2] ?? '', ['contacted', 'done', 'cancelled'], true)) {
            q('UPDATE bookings SET status = ? WHERE id = ?', [$parts[2], $id]);
            $done = ['contacted' => '📞 যোগাযোগ করা হয়েছে', 'done' => '✅ কাজ শেষ', 'cancelled' => '✖ বাতিল'][$parts[2]];
        } elseif ($parts[0] === 'r' && ($parts[2] ?? '') === 'ok') {
            q('UPDATE reviews SET approved = 1 WHERE id = ?', [$id]);
            $done = '✅ রিভিউ সাইটে দেখানো হচ্ছে';
        } elseif ($parts[0] === 'r' && ($parts[2] ?? '') === 'del') {
            q('DELETE FROM reviews WHERE id = ?', [$id]);
            $done = '🗑 রিভিউ মুছে দেওয়া হয়েছে';
        }
        tg_api('answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => $done ?: 'ঠিক আছে']);
        if ($done !== '') {
            $p = ['chat_id' => $chat, 'message_id' => $cb['message']['message_id'],
                  'text' => mb_substr(($cb['message']['text'] ?? '') . "\n\n— $done", 0, 4000)];
            if ($parts[0] === 'b' && $parts[2] !== 'done' && $parts[2] !== 'cancelled') {
                $b = q('SELECT phone FROM bookings WHERE id = ?', [$id])->fetch();
                if ($b) $p['reply_markup'] = ['inline_keyboard' => array_slice(tg_booking_buttons($id, $b['phone']), 0, 1)];
            }
            tg_api('editMessageText', $p);
        }
        return;
    }
    $msg = $update['message'] ?? null;
    if (!$msg || !isset($msg['text'])) return;
    $chat = (string)$msg['chat']['id'];
    $text = trim($msg['text']);
    if (preg_match('/^\/start(?:\s+(\S+))?/', $text, $m)) {
        $code = (string)setting('tg_code', '');
        if ($owner === '' && $code !== '' && ($m[1] ?? '') === $code) {
            set_setting('tg_chat', $chat);
            set_setting('tg_code', '');
            tg_send("✅ সংযোগ হয়ে গেছে! এখন থেকে subhamoy.co.in-এর বুকিং, রিভিউ আর লগইনের খবর এখানে আসবে।\n\n" . tg_help(), null, $chat);
        } elseif ($chat === $owner) {
            tg_send("আগেই সংযোগ করা আছে ✓\n\n" . tg_help(), null, $chat);
        } else {
            tg_send('এই বটটা শুধু সাইটের মালিকের জন্য।', null, $chat);
        }
        return;
    }
    if ($owner === '' || $chat !== $owner) { tg_send('এই বটটা শুধু সাইটের মালিকের জন্য।', null, $chat); return; }
    $cmd = strtolower(preg_replace('/@\S+$/', '', strtok($text, ' ')));
    if ($cmd === '/today') tg_send(tg_today());
    elseif ($cmd === '/month') tg_send(tg_month());
    elseif ($cmd === '/bookings') {
        $rows = q("SELECT * FROM bookings WHERE status IN ('new','contacted') ORDER BY id DESC LIMIT 5")->fetchAll();
        if (!$rows) tg_send('এখন কোনো খোলা বুকিং নেই 👍');
        foreach ($rows as $b) tg_send(tg_booking_text($b) . ($b['status'] === 'contacted' ? "\n\n— 📞 যোগাযোগ করা হয়েছে" : ''), tg_booking_buttons($b['id'], $b['phone']));
    } elseif ($cmd === '/reviews') {
        $rows = q('SELECT * FROM reviews WHERE approved = 0 ORDER BY id DESC LIMIT 5')->fetchAll();
        if (!$rows) tg_send('অপেক্ষায় কোনো রিভিউ নেই 👍');
        foreach ($rows as $r) tg_send("⭐ রিভিউ #{$r['id']} ({$r['rating']}/5)\n{$r['name']}\n{$r['body']}", tg_review_buttons($r['id']));
    } else tg_send(tg_help());
}

function public_post($p, $full = false) {
    $out = ['id' => (int)$p['id'], 'title' => $p['title'], 'image' => $p['image'], 'excerpt' => $p['excerpt'], 'created' => substr($p['created'], 0, 10), 'views' => (int)$p['views']];
    if ($full) $out['body'] = $p['body'];
    return $out;
}
function first_name($name) {
    $parts = preg_split('/\s+/', trim((string)$name));
    return $parts[0] . (count($parts) > 1 ? ' ' . mb_substr(end($parts), 0, 1) . '.' : '');
}
function monthly_report() {
    $months = [];
    for ($i = 5; $i >= 0; $i--) $months[date('Y-m', strtotime("first day of -$i month"))] = ['logins' => 0, 'signups' => 0, 'views' => 0, 'clicks' => 0, 'bookings' => 0, 'reviews' => 0];
    $from = array_key_first($months) . '-01';
    foreach (q('SELECT SUBSTR(day,1,7) m, SUM(logins) l, SUM(signups) s, SUM(views) v, SUM(clicks) c FROM daily WHERE day >= ? GROUP BY SUBSTR(day,1,7)', [$from]) as $r) {
        if (isset($months[$r['m']])) $months[$r['m']] = array_merge($months[$r['m']], ['logins' => (int)$r['l'], 'signups' => (int)$r['s'], 'views' => (int)$r['v'], 'clicks' => (int)$r['c']]);
    }
    foreach (['bookings', 'reviews'] as $t) {
        foreach (q("SELECT SUBSTR(created,1,7) m, COUNT(*) n FROM $t WHERE created >= ? GROUP BY SUBSTR(created,1,7)", [$from]) as $r) {
            if (isset($months[$r['m']])) $months[$r['m']][$t] = (int)$r['n'];
        }
    }
    $list = [];
    foreach ($months as $m => $v) $list[] = ['month' => $m] + $v;
    return $list;
}


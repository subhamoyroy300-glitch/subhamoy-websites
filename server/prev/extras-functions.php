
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
function wa_notify($event, $text) {
    if (setting('notify_' . $event, '1') !== '1') return;
    wa_send($text);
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



/* ================= EXTRAS (public) ================= */
case 'extras':
    ensure_extra();
    $reviews = q('SELECT name, rating, body, created FROM reviews WHERE approved = 1 ORDER BY id DESC LIMIT 30')->fetchAll();
    foreach ($reviews as &$r) { $r['name'] = first_name($r['name']); $r['rating'] = (int)$r['rating']; $r['created'] = substr($r['created'], 0, 10); }
    unset($r);
    $avg = q('SELECT AVG(rating) a, COUNT(*) n FROM reviews WHERE approved = 1')->fetch();
    $packs = q('SELECT id, name, price, period, features, popular FROM packages ORDER BY sort, id')->fetchAll();
    foreach ($packs as &$p) { $p['id'] = (int)$p['id']; $p['price'] = (int)$p['price']; $p['popular'] = (int)$p['popular']; $p['features'] = array_values(array_filter(array_map('trim', explode("\n", (string)$p['features'])))); }
    unset($p);
    $posts = array_map('public_post', q('SELECT * FROM posts WHERE published = 1 ORDER BY id DESC LIMIT 24')->fetchAll());
    out(['ok' => true,
        'reviews' => $reviews,
        'rating' => ['avg' => $avg['n'] ? round((float)$avg['a'], 1) : 0, 'count' => (int)$avg['n']],
        'packages' => $packs,
        'quoteItems' => json_decode((string)setting('quote_items', '[]'), true) ?: [],
        'posts' => $posts,
        'site' => site_flags()]);

case 'post':
    ensure_extra();
    $p = q('SELECT * FROM posts WHERE id = ? AND published = 1', [(int)($_GET['id'] ?? 0)])->fetch();
    if (!$p) out(['ok' => false, 'error' => 'not_found'], 404);
    q('UPDATE posts SET views = views + 1 WHERE id = ?', [$p['id']]);
    out(['ok' => true, 'post' => public_post($p, true)]);

case 'review_add':
    ensure_extra();
    $u = need_user();
    $in = input();
    $rating = max(1, min(5, (int)($in['rating'] ?? 0)));
    $body = clean($in['body'] ?? '', 600);
    if (mb_strlen($body) < 5) out(['ok' => false, 'error' => 'short'], 400);
    if (q('SELECT COUNT(*) FROM reviews WHERE user_id = ? AND created >= ?', [$u['id'], date('Y-m-d H:i:s', time() - 86400)])->fetchColumn() >= 2)
        out(['ok' => false, 'error' => 'limit'], 429);
    q('INSERT INTO reviews(user_id,name,rating,body,approved,created) VALUES(?,?,?,?,0,?)', [$u['id'], $u['name'], $rating, $body, now()]);
    $rid = (int)db()->lastInsertId();
    wa_notify('review', "⭐ নতুন রিভিউ ($rating/5)\n{$u['name']} ({$u['phone']})\n$body\n\nAdmin থেকে অনুমোদন দিন।", tg_review_buttons($rid));
    out(['ok' => true]);

case 'booking_add':
    ensure_extra();
    $u = need_user();
    $in = input();
    $service = clean($in['service'] ?? '', 120);
    if ($service === '') out(['ok' => false, 'error' => 'service'], 400);
    $quote = $in['quote'] ?? null;
    $quoteJson = is_array($quote) ? mb_substr(json_encode($quote, JSON_UNESCAPED_UNICODE), 0, 4000) : '';
    if (q('SELECT COUNT(*) FROM bookings WHERE user_id = ? AND created >= ?', [$u['id'], date('Y-m-d H:i:s', time() - 3600)])->fetchColumn() >= 3)
        out(['ok' => false, 'error' => 'limit'], 429);
    $row = [$u['id'], $u['name'], $u['phone'], $service, clean($in['package'] ?? '', 80), clean($in['budget'] ?? '', 40),
        clean($in['date'] ?? '', 20), clean($in['message'] ?? '', 1000), $quoteJson, now()];
    q('INSERT INTO bookings(user_id,name,phone,service,package,budget,want_date,message,quote,created) VALUES(?,?,?,?,?,?,?,?,?,?)', $row);
    $bid = (int)db()->lastInsertId();
    $txt = "📩 নতুন বুকিং\n{$u['name']} — {$u['phone']}\nকাজ: $service";
    if ($row[4] !== '') $txt .= "\nপ্যাকেজ: {$row[4]}";
    if ($row[5] !== '') $txt .= "\nবাজেট: {$row[5]}";
    if ($row[6] !== '') $txt .= "\nকবে চাই: {$row[6]}";
    if (is_array($quote) && isset($quote['total'])) $txt .= "\nকোটেশন: ₹" . (int)$quote['total'];
    if ($row[7] !== '') $txt .= "\n\n{$row[7]}";
    wa_notify('booking', $txt, tg_booking_buttons($bid, $u['phone']));
    out(['ok' => true]);

/* ================= EXTRAS (admin) ================= */
case 'site_save':
    ensure_extra();
    need_admin();
    $in = input()['site'] ?? [];
    if (!is_array($in)) out(['ok' => false, 'error' => 'bad'], 400);
    $flags = [];
    foreach (site_flag_keys() as $k) $flags[$k] = array_key_exists($k, $in) ? (bool)$in[$k] : true;
    set_setting('site_flags', json_encode($flags));
    out(['ok' => true, 'site' => $flags]);

case 'admin_extras':
    ensure_extra();
    need_admin();
    $packs = q('SELECT * FROM packages ORDER BY sort, id')->fetchAll();
    out(['ok' => true,
        'reviews' => q('SELECT * FROM reviews ORDER BY id DESC LIMIT 300')->fetchAll(),
        'bookings' => q('SELECT * FROM bookings ORDER BY id DESC LIMIT 300')->fetchAll(),
        'posts' => q('SELECT id,title,image,excerpt,body,published,views,created FROM posts ORDER BY id DESC')->fetchAll(),
        'packages' => $packs,
        'quoteItems' => json_decode((string)setting('quote_items', '[]'), true) ?: [],
        'site' => site_flags(),
        'settings' => [
            'wa_phone' => (string)setting('wa_phone', ''),
            'wa_key_set' => setting('wa_key', '') !== '',
            'notify_login' => setting('notify_login', '1') === '1',
            'notify_booking' => setting('notify_booking', '1') === '1',
            'notify_review' => setting('notify_review', '1') === '1',
            'tg_token_set' => setting('tg_token', '') !== '',
            'tg_bot' => (string)setting('tg_bot', ''),
            'tg_linked' => setting('tg_chat', '') !== '',
            'tg_code' => (string)setting('tg_code', ''),
            'tg_relay' => (string)setting('tg_relay', ''),
        ],
        'report' => monthly_report(),
        'pending' => ['reviews' => (int)q('SELECT COUNT(*) FROM reviews WHERE approved = 0')->fetchColumn(),
                      'bookings' => (int)q("SELECT COUNT(*) FROM bookings WHERE status = 'new'")->fetchColumn()]]);

case 'review_update':
    ensure_extra();
    need_admin();
    $in = input();
    $id = (int)($in['id'] ?? 0);
    if (!empty($in['delete'])) q('DELETE FROM reviews WHERE id = ?', [$id]);
    else q('UPDATE reviews SET approved = ? WHERE id = ?', [empty($in['approved']) ? 0 : 1, $id]);
    out(['ok' => true]);

case 'booking_update':
    ensure_extra();
    need_admin();
    $in = input();
    $id = (int)($in['id'] ?? 0);
    if (!empty($in['delete'])) q('DELETE FROM bookings WHERE id = ?', [$id]);
    else {
        $st = in_array($in['status'] ?? '', ['new', 'contacted', 'done', 'cancelled'], true) ? $in['status'] : 'new';
        q('UPDATE bookings SET status = ? WHERE id = ?', [$st, $id]);
    }
    out(['ok' => true]);

case 'post_save':
    ensure_extra();
    need_admin();
    $in = input();
    $title = clean($in['title'] ?? '', 160);
    if ($title === '') out(['ok' => false, 'error' => 'টাইটেল দিন'], 400);
    $img = trim((string)($in['image'] ?? ''));
    if (preg_match('/^\s*(javascript|data|vbscript):/i', $img)) $img = '';
    $body = mb_substr(strip_tags((string)($in['body'] ?? '')), 0, 60000);
    $excerpt = clean($in['excerpt'] ?? '', 300);
    if ($excerpt === '') $excerpt = mb_substr(preg_replace('/\s+/', ' ', $body), 0, 160);
    $vals = [$title, mb_substr($img, 0, 400), $excerpt, $body, empty($in['published']) ? 0 : 1];
    $id = (int)($in['id'] ?? 0);
    if ($id) q('UPDATE posts SET title=?, image=?, excerpt=?, body=?, published=? WHERE id=?', array_merge($vals, [$id]));
    else { q('INSERT INTO posts(title,image,excerpt,body,published,created) VALUES(?,?,?,?,?,?)', array_merge($vals, [now()])); $id = (int)db()->lastInsertId(); }
    out(['ok' => true, 'id' => $id]);

case 'post_delete':
    ensure_extra();
    need_admin();
    q('DELETE FROM posts WHERE id = ?', [(int)(input()['id'] ?? 0)]);
    out(['ok' => true]);

case 'package_save':
    ensure_extra();
    need_admin();
    $in = input();
    $name = clean($in['name'] ?? '', 80);
    if ($name === '') out(['ok' => false, 'error' => 'প্যাকেজের নাম দিন'], 400);
    $vals = [$name, max(0, (int)($in['price'] ?? 0)), clean($in['period'] ?? '', 40), mb_substr(strip_tags((string)($in['features'] ?? '')), 0, 2000),
        empty($in['popular']) ? 0 : 1, (int)($in['sort'] ?? 0)];
    $id = (int)($in['id'] ?? 0);
    if ($id) q('UPDATE packages SET name=?, price=?, period=?, features=?, popular=?, sort=? WHERE id=?', array_merge($vals, [$id]));
    else q('INSERT INTO packages(name,price,period,features,popular,sort) VALUES(?,?,?,?,?,?)', $vals);
    out(['ok' => true]);

case 'package_delete':
    ensure_extra();
    need_admin();
    q('DELETE FROM packages WHERE id = ?', [(int)(input()['id'] ?? 0)]);
    out(['ok' => true]);

case 'quote_items_save':
    ensure_extra();
    need_admin();
    $items = [];
    foreach ((array)(input()['items'] ?? []) as $it) {
        $n = clean($it['name'] ?? '', 80);
        if ($n !== '') $items[] = ['name' => $n, 'price' => max(0, (int)($it['price'] ?? 0))];
    }
    set_setting('quote_items', json_encode(array_slice($items, 0, 40), JSON_UNESCAPED_UNICODE));
    out(['ok' => true]);

case 'settings_save':
    ensure_extra();
    need_admin();
    $in = input();
    set_setting('wa_phone', preg_replace('/\D/', '', (string)($in['wa_phone'] ?? '')));
    if (isset($in['wa_key']) && trim((string)$in['wa_key']) !== '') set_setting('wa_key', trim((string)$in['wa_key']));
    if (!empty($in['wa_key_clear'])) set_setting('wa_key', '');
    foreach (['login', 'booking', 'review'] as $e) set_setting('notify_' . $e, empty($in['notify_' . $e]) ? '0' : '1');
    out(['ok' => true]);

case 'tg_connect':
    ensure_extra();
    need_admin();
    $token = trim((string)(input()['token'] ?? ''));
    if (!preg_match('/^\d{5,15}:[A-Za-z0-9_-]{30,60}$/', $token)) out(['ok' => false, 'error' => 'Token ঠিক নেই — BotFather-এর দেওয়া পুরো লাইনটা কপি করো'], 400);
    set_setting('tg_token', $token);
    $me = tg_api('getMe');
    if (empty($me['ok'])) {
        set_setting('tg_token', '');
        out(['ok' => false, 'error' => $me === null ? 'সার্ভার থেকে Telegram-এ যাওয়া যাচ্ছে না — নিচে Google রিলে বসাও' : 'Telegram এই token চিনতে পারল না']);
    }
    $secret = bin2hex(random_bytes(16));
    $hook = 'https://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/api.php?action=tg_hook';
    $set = tg_api('setWebhook', ['url' => $hook, 'secret_token' => $secret, 'allowed_updates' => ['message', 'callback_query']]);
    if (empty($set['ok'])) out(['ok' => false, 'error' => 'Webhook বসানো গেল না: ' . ($set['description'] ?? '')]);
    $code = bin2hex(random_bytes(6));
    set_setting('tg_secret', $secret);
    set_setting('tg_bot', $me['result']['username']);
    set_setting('tg_chat', '');
    set_setting('tg_code', $code);
    tg_api('setMyCommands', ['commands' => [
        ['command' => 'today', 'description' => 'আজকের হিসাব'], ['command' => 'month', 'description' => 'এই মাসের হিসাব'],
        ['command' => 'bookings', 'description' => 'নতুন বুকিং'], ['command' => 'reviews', 'description' => 'অপেক্ষায় রিভিউ'],
        ['command' => 'help', 'description' => 'সাহায্য']]]);
    out(['ok' => true, 'bot' => $me['result']['username'], 'code' => $code]);

case 'tg_relay_save':
    ensure_extra();
    need_admin();
    $url = trim((string)(input()['url'] ?? ''));
    if ($url !== '' && !preg_match('#^https://script\.google\.com/macros/s/[A-Za-z0-9_-]+/exec$#', $url)) out(['ok' => false, 'error' => 'লিংকটা ঠিক নেই — শেষে /exec থাকতে হবে'], 400);
    set_setting('tg_relay', $url);
    out(['ok' => true]);

case 'tg_disconnect':
    ensure_extra();
    need_admin();
    tg_api('deleteWebhook');
    foreach (['tg_token', 'tg_secret', 'tg_bot', 'tg_chat', 'tg_code'] as $k) set_setting($k, '');
    out(['ok' => true]);

case 'tg_hook':
    ensure_extra();
    $secret = (string)setting('tg_secret', '');
    if ($secret === '' || !hash_equals($secret, (string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''))) out(['ok' => false], 403);
    $update = json_decode((string)file_get_contents('php://input'), true);
    if (is_array($update)) { try { tg_handle($update); } catch (Throwable $e) {} }
    out(['ok' => true]);

case 'tg_test':
    ensure_extra();
    need_admin();
    $ok = tg_send("✅ subhamoy.co.in থেকে টেস্ট মেসেজ — Telegram অ্যালার্ট ঠিকঠাক কাজ করছে।\n\n" . tg_help());
    out(['ok' => $ok, 'error' => $ok ? null : 'পাঠানো গেল না — আগে বটে Start চাপো']);

case 'wa_test':
    ensure_extra();
    need_admin();
    $ok = wa_send("✅ subhamoy.co.in থেকে টেস্ট মেসেজ — WhatsApp অ্যালার্ট ঠিকঠাক কাজ করছে।");
    out(['ok' => $ok, 'error' => $ok ? null : 'পাঠানো গেল না — নম্বর আর API key চেক করুন']);


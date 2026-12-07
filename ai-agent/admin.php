<?php
/* Admin for the shop AI agent: shops, leads, conversations, test chat, settings. */
require __DIR__ . '/lib.php';
session_name('aiadm');
session_set_cookie_params(['lifetime' => 0, 'path' => dirname($_SERVER['SCRIPT_NAME']) ?: '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Strict']);
session_start();
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

$p = preg_replace('/[^a-z]/', '', (string)($_GET['p'] ?? 'home'));
$hash = (string)setting('pass_hash', '');
$msg = '';

function csrf() { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function csrf_field() { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function go($url) { header('Location: ' . $url); exit; }
function post($k, $n = 5000) { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $n); }

/* ---- first run: choose a password ---- */
if ($hash === '') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $a = (string)($_POST['pass'] ?? '');
        if (strlen($a) < 8) $msg = 'পাসওয়ার্ড অন্তত ৮ অক্ষরের দিন।';
        elseif ($a !== (string)($_POST['pass2'] ?? '')) $msg = 'দুটো পাসওয়ার্ড মিলছে না।';
        else {
            set_setting('pass_hash', password_hash($a, PASSWORD_DEFAULT));
            set_setting('verify_token', bin2hex(random_bytes(12)));
            set_setting('cron_key', bin2hex(random_bytes(12)));
            session_regenerate_id(true);
            $_SESSION['ok'] = 1;
            go('admin.php?p=settings');
        }
    }
    page_top('প্রথমবার সেটআপ', false);
    echo '<div class="card narrow"><h2>প্রথমবার সেটআপ</h2><p>অ্যাডমিন পাসওয়ার্ড ঠিক করুন। এটা শুধু একবারই হবে।</p>' . ($msg ? '<p class="err">' . h($msg) . '</p>' : '') .
        '<form method="post"><label>পাসওয়ার্ড<input type="password" name="pass" required minlength="8" autocomplete="new-password"></label>' .
        '<label>আবার লিখুন<input type="password" name="pass2" required minlength="8" autocomplete="new-password"></label><button>সেভ করুন</button></form></div>';
    page_bottom();
    exit;
}

/* ---- login ---- */
if ($p === 'logout') { $_SESSION = []; session_destroy(); go('admin.php'); }
if (empty($_SESSION['ok'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $ip = substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . 'login'), 0, 16);
        if (bump("login:$ip") > 10) $msg = 'অনেকবার ভুল হয়েছে, কাল আবার চেষ্টা করুন।';
        elseif (password_verify((string)($_POST['pass'] ?? ''), $hash)) { session_regenerate_id(true); $_SESSION['ok'] = 1; go('admin.php'); }
        else { $msg = 'ভুল পাসওয়ার্ড।'; usleep(700000); }
    }
    page_top('লগইন', false);
    echo '<div class="card narrow"><h2>🔐 AI এজেন্ট অ্যাডমিন</h2>' . ($msg ? '<p class="err">' . h($msg) . '</p>' : '') .
        '<form method="post"><label>পাসওয়ার্ড<input type="password" name="pass" required autofocus autocomplete="current-password"></label><button>ঢুকুন</button></form></div>';
    page_bottom();
    exit;
}

/* ---- actions (POST) ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('bad request'); }
    $a = (string)($_POST['a'] ?? '');
    if ($a === 'settings') {
        foreach (['model', 'effort', 'graph_version', 'verify_token', 'relay_url', 'fallback_text'] as $k) set_setting($k, post($k, 500));
        foreach (['anthropic_key', 'app_secret', 'tg_token', 'relay_secret'] as $k) if (post($k) !== '') set_setting($k, post($k, 500));
        if (post('newpass') !== '') {
            if (strlen(post('newpass')) < 8) go('admin.php?p=settings&m=short');
            set_setting('pass_hash', password_hash(post('newpass'), PASSWORD_DEFAULT));
        }
        go('admin.php?p=settings&m=saved');
    }
    if ($a === 'shop') {
        $id = (int)($_POST['id'] ?? 0);
        $slug = strtolower(preg_replace('/[^a-z0-9-]+/i', '-', post('slug', 60) ?: post('name', 60)));
        $slug = trim($slug, '-') ?: 'shop-' . time();
        $cols = ['name' => post('name', 120), 'slug' => $slug, 'active' => isset($_POST['active']) ? 1 : 0,
            'info' => post('info', 20000), 'style' => post('style', 3000), 'owner_name' => post('owner_name', 80),
            'owner_phone' => preg_replace('/\D/', '', post('owner_phone', 20)), 'cmb_key' => post('cmb_key', 80), 'tg_chat' => post('tg_chat', 40),
            'wa_phone_id' => post('wa_phone_id', 40), 'fb_page_id' => post('fb_page_id', 40), 'ig_id' => post('ig_id', 40),
            'web_enabled' => isset($_POST['web_enabled']) ? 1 : 0, 'web_daily_limit' => max(10, (int)post('web_daily_limit', 6))];
        foreach (['wa_token', 'page_token'] as $k) if (post($k) !== '') $cols[$k] = post($k, 1000);
        if ($cols['name'] === '') go('admin.php?p=shop&id=' . $id . '&m=name');
        $clash = q('SELECT id FROM shops WHERE slug = ? AND id != ?', [$slug, $id])->fetch();
        if ($clash) { $cols['slug'] = $slug . '-' . substr((string)time(), -4); }
        if ($id) {
            $set = implode(', ', array_map(function ($k) { return "$k = ?"; }, array_keys($cols)));
            q("UPDATE shops SET $set WHERE id = ?", array_merge(array_values($cols), [$id]));
        } else {
            $cols['created'] = now();
            q('INSERT INTO shops(' . implode(',', array_keys($cols)) . ') VALUES(' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($cols));
            $id = (int)db()->lastInsertId();
        }
        go('admin.php?p=shop&id=' . $id . '&m=saved');
    }
    if ($a === 'demo_shop') {
        if (!shop_by('slug', 'demo')) {
            q('INSERT INTO shops(name, slug, active, info, style, web_enabled, web_daily_limit, created) VALUES(?,?,1,?,?,1,300,?)',
                ['মা কালী মিষ্টান্ন ভাণ্ডার (ডেমো)', 'demo', demo_info(), 'This is a demo shop shown on a sales page. If someone asks, say it is a demo of the AI agent by Subhamoy Roy (WhatsApp 9474368613) and any shop can get one.', now()]);
        }
        go('admin.php?p=shops');
    }
    if ($a === 'shop_delete') {
        $id = (int)$_POST['id'];
        q('DELETE FROM messages WHERE convo_id IN (SELECT id FROM convos WHERE shop_id = ?)', [$id]);
        q('DELETE FROM convos WHERE shop_id = ?', [$id]);
        q('DELETE FROM leads WHERE shop_id = ?', [$id]);
        q('DELETE FROM shops WHERE id = ?', [$id]);
        go('admin.php?p=shops');
    }
    if ($a === 'test_alert') {
        $s = shop((int)$_POST['id']);
        $ok = $s && notify_owner($s, "✅ টেস্ট: {$s['name']}-এর AI এজেন্টের খবর এখানে আসবে।");
        go('admin.php?p=shop&id=' . (int)$_POST['id'] . '&m=' . ($ok ? 'alertok' : 'alertfail'));
    }
    if ($a === 'lead_status') {
        $st = in_array($_POST['status'] ?? '', ['new', 'contacted', 'won', 'lost'], true) ? $_POST['status'] : 'new';
        q('UPDATE leads SET status = ?, updated = ? WHERE id = ?', [$st, now(), (int)$_POST['id']]);
        go('admin.php?p=leads&shop=' . (int)($_POST['shop'] ?? 0));
    }
    if ($a === 'convo') {
        $c = q('SELECT * FROM convos WHERE id = ?', [(int)$_POST['id']])->fetch();
        if ($c) {
            if (isset($_POST['pause'])) q('UPDATE convos SET paused = ? WHERE id = ?', [(int)$_POST['pause'], $c['id']]);
            if (isset($_POST['done'])) q('UPDATE convos SET attention = 0 WHERE id = ?', [$c['id']]);
            $t = post('reply', 1900);
            if ($t !== '') {
                $ok = send_to_customer(shop($c['shop_id']), $c, $t);
                add_message($c['id'], 'owner', $t);
                q('UPDATE convos SET attention = 0 WHERE id = ?', [$c['id']]);
                if (!$ok) go('admin.php?p=convo&id=' . $c['id'] . '&m=sendfail');
            }
        }
        go('admin.php?p=convo&id=' . (int)$_POST['id']);
    }
    if ($a === 'test') {
        $s = shop((int)$_POST['shop']);
        if ($s) {
            if (isset($_POST['reset'])) {
                $c = q("SELECT id FROM convos WHERE shop_id = ? AND channel = 'test' AND user_id = 'admin'", [$s['id']])->fetch();
                if ($c) { q('DELETE FROM messages WHERE convo_id = ?', [$c['id']]); q('DELETE FROM leads WHERE convo_id = ?', [$c['id']]); }
            } elseif (post('text') !== '') {
                agent_reply($s, convo_get($s['id'], 'test', 'admin', 'টেস্ট (অ্যাডমিন)'), post('text', 800));
            }
        }
        go('admin.php?p=test&shop=' . (int)$_POST['shop']);
    }
    go('admin.php');
}

/* ---- pages ---- */
$shops = q('SELECT * FROM shops ORDER BY name')->fetchAll();
$shopNames = [];
foreach ($shops as $s) $shopNames[$s['id']] = $s['name'];
if ($p === 'csv') {
    $sid = (int)($_GET['shop'] ?? 0);
    $rows = $sid ? q('SELECT * FROM leads WHERE shop_id = ? ORDER BY id DESC', [$sid])->fetchAll() : q('SELECT * FROM leads ORDER BY id DESC')->fetchAll();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="leads-' . today() . '.csv"');
    $f = fopen('php://output', 'w');
    fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, ['date', 'shop', 'channel', 'name', 'phone', 'interest', 'notes', 'status']);
    foreach ($rows as $l) fputcsv($f, array_map(function ($v) { return preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : $v; },
        [$l['created'], $shopNames[$l['shop_id']] ?? '', $l['channel'], $l['name'], $l['phone'], $l['interest'], $l['notes'], $l['status']]));
    exit;
}

$m = (string)($_GET['m'] ?? '');
$notes = ['saved' => '✅ সেভ হয়েছে', 'alertok' => '✅ টেস্ট মেসেজ পাঠানো হয়েছে — ফোনে দেখুন', 'alertfail' => '⚠️ খবর যায়নি — Telegram / CallMeBot সেটিং দেখুন',
    'sendfail' => '⚠️ গ্রাহককে পাঠানো যায়নি (WhatsApp-এ ২৪ ঘণ্টা পেরিয়ে গেলে শুধু টেমপ্লেট যায়) — লগ দেখুন', 'short' => 'পাসওয়ার্ড অন্তত ৮ অক্ষর', 'name' => 'দোকানের নাম দিন'];
page_top('AI এজেন্ট', true, $p);
if (isset($notes[$m])) echo '<p class="note">' . h($notes[$m]) . '</p>';

if ($p === 'home') {
    if (trim((string)setting('anthropic_key', '')) === '') echo '<p class="err">শুরু করতে <a href="?p=settings">সেটিং</a>-এ Anthropic API key দিন।</p>';
    $from = today() . ' 00:00:00';
    echo '<div class="grid">';
    foreach ([
        ['আজকের কথোপকথন', q('SELECT COUNT(DISTINCT convo_id) FROM messages WHERE created >= ?', [$from])->fetchColumn()],
        ['আজকের নতুন লিড', q('SELECT COUNT(*) FROM leads WHERE created >= ?', [$from])->fetchColumn()],
        ['আপনাকে দরকার', q('SELECT COUNT(*) FROM convos WHERE attention = 1')->fetchColumn()],
        ['খোলা লিড', q("SELECT COUNT(*) FROM leads WHERE status IN ('new','contacted')")->fetchColumn()],
    ] as $k) echo '<div class="stat"><b>' . (int)$k[1] . '</b><span>' . h($k[0]) . '</span></div>';
    echo '</div>';
    $att = q('SELECT * FROM convos WHERE attention = 1 ORDER BY last_at DESC LIMIT 20')->fetchAll();
    echo '<div class="card"><h3>🔔 আপনাকে দরকার</h3>' . ($att ? convo_table($att, $shopNames) : '<p class="muted">এখন কিছু নেই 👍</p>') . '</div>';
    echo '<div class="card"><h3>খরচের হিসাব (শেষ ৭ দিন)</h3><table><tr><th>দিন</th><th>দোকান</th><th>AI কল</th><th>ইনপুট টোকেন</th><th>আউটপুট টোকেন</th></tr>';
    foreach (q('SELECT * FROM usage_log WHERE day >= ? ORDER BY day DESC, shop_id', [date('Y-m-d', time() - 6 * 86400)]) as $u)
        echo '<tr><td>' . h($u['day']) . '</td><td>' . h($shopNames[$u['shop_id']] ?? '—') . '</td><td>' . (int)$u['calls'] . '</td><td>' . number_format($u['in_tok']) . '</td><td>' . number_format($u['out_tok']) . '</td></tr>';
    echo '</table><p class="muted">মডেল: ' . h(ai_model()) . ' — দাম Anthropic Console-এ দেখুন।</p></div>';
}

if ($p === 'shops') {
    echo '<div class="card"><h3>দোকানগুলো <a class="btn sm" href="?p=shop">+ নতুন দোকান</a></h3><table><tr><th>নাম</th><th>চ্যানেল</th><th>লিড</th><th></th></tr>';
    foreach ($shops as $s) {
        $ch = [];
        if ($s['wa_phone_id']) $ch[] = 'WhatsApp';
        if ($s['fb_page_id']) $ch[] = 'FB';
        if ($s['ig_id']) $ch[] = 'Insta';
        if ($s['web_enabled']) $ch[] = 'ওয়েব';
        $n = q('SELECT COUNT(*) FROM leads WHERE shop_id = ?', [$s['id']])->fetchColumn();
        echo '<tr><td>' . h($s['name']) . ($s['active'] ? '' : ' <span class="tag">বন্ধ</span>') . '</td><td>' . h(implode(', ', $ch) ?: '—') . '</td><td>' . (int)$n .
            '</td><td><a href="?p=shop&id=' . $s['id'] . '">এডিট</a> · <a href="?p=test&shop=' . $s['id'] . '">টেস্ট</a></td></tr>';
    }
    echo '</table>';
    if (!shop_by('slug', 'demo')) echo '<form method="post">' . csrf_field() . '<input type="hidden" name="a" value="demo_shop"><button class="ghost">🍬 সেলস পেজের জন্য ডেমো দোকান বানান</button></form>';
    echo '</div>';
}

if ($p === 'shop') {
    $s = shop((int)($_GET['id'] ?? 0)) ?: ['id' => 0, 'name' => '', 'slug' => '', 'active' => 1, 'info' => sample_info(), 'style' => '', 'owner_name' => '', 'owner_phone' => '',
        'cmb_key' => '', 'tg_chat' => '', 'wa_phone_id' => '', 'wa_token' => '', 'fb_page_id' => '', 'ig_id' => '', 'page_token' => '', 'web_enabled' => 0, 'web_daily_limit' => 300];
    $base = site_base();
    echo '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="a" value="shop"><input type="hidden" name="id" value="' . (int)$s['id'] . '">' .
        '<h3>' . ($s['id'] ? 'দোকান: ' . h($s['name']) : 'নতুন দোকান') . '</h3>' .
        '<div class="two"><label>দোকানের নাম<input name="name" required value="' . h($s['name']) . '"></label>' .
        '<label>ছোট নাম (লিংকের জন্য, ইংরেজিতে)<input name="slug" value="' . h($s['slug']) . '" placeholder="ma-kali-store"></label></div>' .
        '<label class="check"><input type="checkbox" name="active"' . ($s['active'] ? ' checked' : '') . '> চালু আছে</label>' .
        '<label>দোকানের তথ্য — AI শুধু এখান থেকেই দাম/অফার বলবে<textarea name="info" rows="16">' . h($s['info']) . '</textarea></label>' .
        '<label>মালিকের বাড়তি নির্দেশ (ঐচ্ছিক)<textarea name="style" rows="3" placeholder="যেমন: ১০% এর বেশি ছাড় দেবে না। সবসময় \'দাদা/দিদি\' বলে কথা বলবে।">' . h($s['style']) . '</textarea></label>' .
        '<h4>মালিককে খবর (নতুন লিড, অর্ডার, সাহায্য দরকার)</h4><div class="two">' .
        '<label>মালিকের নাম<input name="owner_name" value="' . h($s['owner_name']) . '"></label>' .
        '<label>মালিকের WhatsApp নম্বর<input name="owner_phone" value="' . h($s['owner_phone']) . '" inputmode="numeric"></label>' .
        '<label>CallMeBot API key (WhatsApp খবরের জন্য)<input name="cmb_key" value="' . h($s['cmb_key']) . '"></label>' .
        '<label>Telegram chat id <a href="?p=tgids" target="_blank">খুঁজুন</a><input name="tg_chat" value="' . h($s['tg_chat']) . '"></label></div>' .
        '<h4>WhatsApp Cloud API</h4><div class="two">' .
        '<label>Phone number ID<input name="wa_phone_id" value="' . h($s['wa_phone_id']) . '"></label>' .
        '<label>Access token ' . ($s['wa_token'] ? '<span class="tag">সেভ করা আছে</span>' : '') . '<input name="wa_token" type="password" autocomplete="off" placeholder="বদলাতে চাইলে নতুনটা দিন"></label></div>' .
        '<h4>Facebook Page ও Instagram</h4><div class="two">' .
        '<label>Facebook Page ID<input name="fb_page_id" value="' . h($s['fb_page_id']) . '"></label>' .
        '<label>Instagram account ID<input name="ig_id" value="' . h($s['ig_id']) . '"></label>' .
        '<label>Page access token ' . ($s['page_token'] ? '<span class="tag">সেভ করা আছে</span>' : '') . '<input name="page_token" type="password" autocomplete="off" placeholder="বদলাতে চাইলে নতুনটা দিন"></label></div>' .
        '<h4>ওয়েবসাইট চ্যাট</h4><label class="check"><input type="checkbox" name="web_enabled"' . ($s['web_enabled'] ? ' checked' : '') . '> দোকানের ওয়েবসাইটে চ্যাট বক্স চালু</label>' .
        '<label>দিনে সর্বোচ্চ ওয়েব মেসেজ (খরচ সামলাতে)<input name="web_daily_limit" type="number" min="10" value="' . (int)$s['web_daily_limit'] . '"></label>' .
        ($s['id'] && $s['web_enabled'] ? '<p>ওয়েবসাইটে বসানোর কোড:</p><pre>' . h('<script src="' . $base . '/widget.js" data-shop="' . $s['slug'] . '" data-title="' . $s['name'] . '" defer></script>') . '</pre>' : '') .
        '<button>সেভ করুন</button></form>';
    if ($s['id']) {
        echo '<div class="card row"><form method="post">' . csrf_field() . '<input type="hidden" name="a" value="test_alert"><input type="hidden" name="id" value="' . $s['id'] . '"><button class="ghost">📲 মালিককে টেস্ট খবর পাঠান</button></form>' .
            '<a class="btn ghost" href="?p=test&shop=' . $s['id'] . '">💬 AI টেস্ট করুন</a>' .
            '<form method="post" onsubmit="return confirm(\'দোকান, সব লিড আর কথোপকথন মুছে যাবে। নিশ্চিত?\')">' . csrf_field() . '<input type="hidden" name="a" value="shop_delete"><input type="hidden" name="id" value="' . $s['id'] . '"><button class="danger">মুছে দিন</button></form></div>';
    }
}

if ($p === 'leads') {
    $sid = (int)($_GET['shop'] ?? 0);
    $rows = $sid ? q('SELECT * FROM leads WHERE shop_id = ? ORDER BY id DESC LIMIT 300', [$sid])->fetchAll() : q('SELECT * FROM leads ORDER BY id DESC LIMIT 300')->fetchAll();
    echo '<div class="card"><h3>লিড ' . shop_filter('leads', $shops, $sid) . ' <a class="btn sm ghost" href="?p=csv&shop=' . $sid . '">⬇ CSV</a></h3><table><tr><th>কবে</th><th>দোকান</th><th>নাম / ফোন</th><th>কী চান</th><th>অবস্থা</th></tr>';
    $lbl = ['new' => '🆕 নতুন', 'contacted' => '📞 কথা হয়েছে', 'won' => '✅ বিক্রি', 'lost' => '✖ হয়নি'];
    foreach ($rows as $l) {
        $opts = '';
        foreach ($lbl as $k => $v) $opts .= '<option value="' . $k . '"' . ($l['status'] === $k ? ' selected' : '') . '>' . $v . '</option>';
        $ph = $l['phone'] ? '<a href="https://wa.me/' . h(strlen($l['phone']) === 10 ? '91' . $l['phone'] : $l['phone']) . '" target="_blank" rel="noopener">' . h($l['phone']) . '</a>' : '—';
        echo '<tr><td>' . h(substr($l['created'], 5, 11)) . '<br><small>' . h(channel_label($l['channel'])) . '</small></td><td>' . h($shopNames[$l['shop_id']] ?? '—') . '</td><td>' . h($l['name'] ?: '—') . '<br>' . $ph .
            '</td><td>' . h($l['interest']) . ($l['notes'] ? '<br><small>' . h($l['notes']) . '</small>' : '') . ' <a href="?p=convo&id=' . (int)$l['convo_id'] . '">চ্যাট</a></td>' .
            '<td><form method="post">' . csrf_field() . '<input type="hidden" name="a" value="lead_status"><input type="hidden" name="id" value="' . $l['id'] . '"><input type="hidden" name="shop" value="' . $sid . '"><select name="status" onchange="this.form.submit()">' . $opts . '</select></form></td></tr>';
    }
    echo '</table>' . ($rows ? '' : '<p class="muted">এখনও কোনো লিড নেই।</p>') . '</div>';
}

if ($p === 'convos') {
    $sid = (int)($_GET['shop'] ?? 0);
    $rows = $sid ? q('SELECT * FROM convos WHERE shop_id = ? ORDER BY last_at DESC LIMIT 200', [$sid])->fetchAll() : q('SELECT * FROM convos ORDER BY last_at DESC LIMIT 200')->fetchAll();
    echo '<div class="card"><h3>কথোপকথন ' . shop_filter('convos', $shops, $sid) . '</h3>' . ($rows ? convo_table($rows, $shopNames) : '<p class="muted">এখনও কিছু নেই।</p>') . '</div>';
}

if ($p === 'convo') {
    $c = q('SELECT * FROM convos WHERE id = ?', [(int)($_GET['id'] ?? 0)])->fetch();
    if (!$c) { echo '<p>পাওয়া যায়নি।</p>'; }
    else {
        $s = shop($c['shop_id']);
        echo '<div class="card"><h3>' . h(convo_head($s ?: ['name' => '—'], $c)) . '</h3><div class="chat">';
        foreach (q('SELECT * FROM messages WHERE convo_id = ? ORDER BY id', [$c['id']]) as $mm)
            echo '<div class="b ' . h($mm['role']) . '"><small>' . ['user' => 'গ্রাহক', 'assistant' => 'AI', 'owner' => 'আপনি'][$mm['role']] . ' · ' . h(substr($mm['created'], 5, 11)) . '</small>' . nl2br(h($mm['text'])) . '</div>';
        echo '</div><form method="post" class="row">' . csrf_field() . '<input type="hidden" name="a" value="convo"><input type="hidden" name="id" value="' . $c['id'] . '">' .
            ($c['paused'] ? '<button name="pause" value="0">▶ AI আবার চালু করুন</button>' : '<button name="pause" value="1" class="ghost">⏸ এই গ্রাহকের জন্য AI থামান (আমি নিজে উত্তর দেব)</button>') .
            ($c['attention'] ? '<button name="done" value="1" class="ghost">✔ দেখা হয়ে গেছে</button>' : '') . '</form>';
        if (in_array($c['channel'], ['wa', 'fb', 'ig'], true))
            echo '<form method="post">' . csrf_field() . '<input type="hidden" name="a" value="convo"><input type="hidden" name="id" value="' . $c['id'] . '"><label>নিজে উত্তর দিন<textarea name="reply" rows="3" required></textarea></label><button>পাঠান</button></form>';
        echo '</div>';
    }
}

if ($p === 'test') {
    $sid = (int)($_GET['shop'] ?? ($shops[0]['id'] ?? 0));
    $s = shop($sid);
    echo '<div class="card"><h3>💬 AI টেস্ট ' . shop_filter('test', $shops, $sid, false) . '</h3>';
    if (!$s) echo '<p>আগে একটা <a href="?p=shop">দোকান যোগ করুন</a>।</p>';
    else {
        echo '<p class="muted">গ্রাহক সেজে লিখুন — যেমন "dam koto?" বা "kal dokan khola?"। লিড আর খবর আসল মতোই যাবে।</p><div class="chat">';
        $c = q("SELECT id FROM convos WHERE shop_id = ? AND channel = 'test' AND user_id = 'admin'", [$sid])->fetch();
        if ($c) foreach (q('SELECT * FROM messages WHERE convo_id = ? ORDER BY id', [$c['id']]) as $mm)
            echo '<div class="b ' . h($mm['role']) . '">' . nl2br(h($mm['text'])) . '</div>';
        echo '</div><form method="post" class="row">' . csrf_field() . '<input type="hidden" name="a" value="test"><input type="hidden" name="shop" value="' . $sid . '">' .
            '<input name="text" placeholder="গ্রাহকের মেসেজ…" autofocus autocomplete="off" style="flex:1"><button>পাঠান</button><button name="reset" value="1" class="ghost" formnovalidate>নতুন করে</button></form>';
    }
    echo '</div>';
}

if ($p === 'tgids') {
    $tg = trim((string)setting('tg_token', ''));
    echo '<div class="card"><h3>Telegram chat id</h3>';
    if ($tg === '') echo '<p>আগে সেটিং-এ Telegram bot token দিন।</p>';
    else {
        list($code, $res) = http_json("https://api.telegram.org/bot$tg/getUpdates", ['limit' => 50], [], 15);
        echo '<p>দোকান-মালিককে বলুন বটটা খুলে যেকোনো মেসেজ পাঠাতে, তারপর এই পেজ রিফ্রেশ করুন।</p><table><tr><th>নাম</th><th>chat id</th></tr>';
        $seen = [];
        foreach (($res['result'] ?? []) as $u) {
            $ch = $u['message']['chat'] ?? null;
            if (!$ch || isset($seen[$ch['id']])) continue;
            $seen[$ch['id']] = 1;
            echo '<tr><td>' . h(trim(($ch['first_name'] ?? '') . ' ' . ($ch['last_name'] ?? '') . ' ' . ($ch['title'] ?? ''))) . '</td><td><code>' . h($ch['id']) . '</code></td></tr>';
        }
        echo '</table>' . ($code !== 200 ? '<p class="err">Telegram থেকে উত্তর আসেনি (' . (int)$code . ')। বটে webhook লাগানো থাকলে এটা কাজ করে না — এই কাজের জন্য আলাদা বট বানান।</p>' : '');
    }
    echo '</div>';
}

if ($p === 'settings') {
    $base = site_base();
    $key = (string)setting('anthropic_key', '');
    $model = ai_model();
    $models = ['claude-opus-5-5' => 'Claude Opus 5.5 — সবচেয়ে ভালো', 'claude-sonnet-5-5' => 'Claude Sonnet 5.5 — ভালো, কম খরচ', 'claude-haiku-5-5' => 'Claude Haiku 5.5 — সবচেয়ে সস্তা ও দ্রুত'];
    $mo = '';
    foreach ($models as $k => $v) $mo .= '<option value="' . $k . '"' . ($model === $k ? ' selected' : '') . '>' . h($v) . '</option>';
    $ef = '';
    foreach (['low' => 'low — দ্রুত (চ্যাটের জন্য যথেষ্ট)', 'medium' => 'medium', 'high' => 'high — ধীর, বেশি ভাবে'] as $k => $v)
        $ef .= '<option value="' . $k . '"' . ((setting('effort', 'low') ?: 'low') === $k ? ' selected' : '') . '>' . h($v) . '</option>';
    echo '<form method="post" class="card">' . csrf_field() . '<input type="hidden" name="a" value="settings"><h3>⚙️ সেটিং</h3>' .
        '<h4>AI (Anthropic)</h4><label>Anthropic API key ' . ($key ? '<span class="tag">…' . h(substr($key, -4)) . '</span>' : '') . '<input name="anthropic_key" type="password" autocomplete="off" placeholder="sk-ant-… (বদলাতে চাইলে নতুনটা দিন)"></label>' .
        '<div class="two"><label>মডেল<select name="model">' . $mo . '</select></label><label>ভাবার মাত্রা (effort)<select name="effort">' . $ef . '</select></label></div>' .
        '<label>AI উত্তর দিতে না পারলে গ্রাহককে যা যাবে<input name="fallback_text" value="' . h(setting('fallback_text', '')) . '" placeholder="ধন্যবাদ! আপনার মেসেজ পেয়েছি, দোকান থেকে একটু পরেই উত্তর দেওয়া হবে 🙏"></label>' .
        '<h4>Meta (WhatsApp / Facebook / Instagram)</h4>' .
        '<p>Meta app-এর Webhook-এ বসান:<br>Callback URL: <code>' . h($base) . '/webhook.php</code><br>Verify token: <code>' . h(setting('verify_token', '')) . '</code></p>' .
        '<div class="two"><label>Verify token<input name="verify_token" value="' . h(setting('verify_token', '')) . '"></label>' .
        '<label>App secret ' . (setting('app_secret', '') ? '<span class="tag">সেভ করা আছে</span>' : '<span class="tag red">দরকার</span>') . '<input name="app_secret" type="password" autocomplete="off"></label>' .
        '<label>Graph API version<input name="graph_version" value="' . h(graph_ver()) . '"></label></div>' .
        '<h4>মালিকদের Telegram খবর</h4><label>Telegram bot token (এই কাজের জন্য আলাদা বট) ' . (setting('tg_token', '') ? '<span class="tag">সেভ করা আছে</span>' : '') . '<input name="tg_token" type="password" autocomplete="off"></label>' .
        '<h4>রিলে (হোস্টিং বাইরের সাইট আটকালে)</h4><div class="two"><label>Google Apps Script relay URL<input name="relay_url" value="' . h(setting('relay_url', '')) . '"></label>' .
        '<label>Relay secret<input name="relay_secret" type="password" autocomplete="off"></label></div>' .
        '<h4>রোজকার সারাংশ (cron)</h4><p>cPanel → Cron Jobs-এ রোজ রাত ৯টায়:<br><code>curl -s "' . h($base) . '/cron.php?key=' . h(setting('cron_key', '')) . '" &gt;/dev/null</code></p>' .
        '<h4>অ্যাডমিন পাসওয়ার্ড বদলান</h4><input name="newpass" type="password" autocomplete="new-password" placeholder="ফাঁকা রাখলে বদলাবে না">' .
        '<button>সেভ করুন</button></form>';
    $log = data_dir() . '/agent.log';
    if (is_file($log)) {
        $lines = array_slice(file($log), -25);
        echo '<div class="card"><h3>শেষ লগ</h3><pre>' . h(implode('', $lines)) . '</pre></div>';
    }
}
page_bottom();

/* ---------- helpers ---------- */
function site_base() {
    $https = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
}
function shop_filter($page, $shops, $sid, $all = true) {
    $o = $all ? '<option value="0">সব দোকান</option>' : '';
    foreach ($shops as $s) $o .= '<option value="' . $s['id'] . '"' . ($sid == $s['id'] ? ' selected' : '') . '>' . h($s['name']) . '</option>';
    return '<select onchange="location=\'?p=' . $page . '&shop=\'+this.value">' . $o . '</select>';
}
function convo_table($rows, $names) {
    $t = '<table><tr><th>শেষ মেসেজ</th><th>দোকান</th><th>গ্রাহক</th><th>শেষ কথা</th></tr>';
    foreach ($rows as $c) {
        $last = q('SELECT text FROM messages WHERE convo_id = ? ORDER BY id DESC LIMIT 1', [$c['id']])->fetchColumn();
        $who = $c['user_name'] ?: ($c['channel'] === 'wa' ? $c['user_id'] : 'গ্রাহক');
        $t .= '<tr><td>' . h(substr($c['last_at'], 5, 11)) . '</td><td>' . h($names[$c['shop_id']] ?? '—') . '</td><td><a href="?p=convo&id=' . $c['id'] . '">' . h($who) . '</a><br><small>' .
            h(channel_label($c['channel'])) . ($c['paused'] ? ' · ⏸' : '') . ($c['attention'] ? ' · 🔔' : '') . '</small></td><td>' . h(mb_substr((string)$last, 0, 80)) . '</td></tr>';
    }
    return $t . '</table>';
}
function sample_info() {
    return "ঠিকানা: \nফোন / WhatsApp: \nখোলা থাকে: সকাল ৯টা – রাত ৯টা, রবিবার বন্ধ\nহোম ডেলিভারি: \n\nজিনিস ও দাম:\n- \n- \n\nএখনকার অফার:\n- \n\nপেমেন্ট: ক্যাশ, UPI\nঅন্যান্য তথ্য: ";
}
function demo_info() {
    return "ঠিকানা: স্টেশন রোড, বর্ধমান (ডেমো)\nফোন / WhatsApp: 9474368613\nখোলা থাকে: রোজ সকাল ৭টা – রাত ১০টা, রবিবারও খোলা\nহোম ডেলিভারি: ৩ কিমি-র মধ্যে, ₹৫০০-র বেশি অর্ডারে ফ্রি, নইলে ₹৩০\n\nজিনিস ও দাম:\n- মিষ্টি দই: ১ কেজি ₹১৮০, ½ কেজি ₹৯৫\n- রসগোল্লা: ₹১০ পিস, ২০ পিসের হাঁড়ি ₹১৯০\n- সন্দেশ (নলেন গুড়, শীতকালে): ₹১৫ পিস\n- ল্যাংচা: ₹১২ পিস\n- সিঙ্গাড়া: ₹৮ পিস (বিকেল ৪টের পর গরম)\n\nএখনকার অফার:\n- এই সপ্তাহে ২ কেজি দই নিলে ₹২০ ছাড়\n- ১০০ পিসের বেশি মিষ্টিতে ৫% ছাড়\n\nঅর্ডার: বিয়ে, অন্নপ্রাশন, পুজোর অর্ডার নেওয়া হয় — কমপক্ষে ২ দিন আগে জানাতে হয়, ৩০% অ্যাডভান্স।\nপেমেন্ট: ক্যাশ, UPI";
}
function page_top($title, $nav, $p = '') {
    echo '<!DOCTYPE html><html lang="bn"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>' . h($title) . '</title>' .
        '<style>*{box-sizing:border-box}body{margin:0;font-family:"Hind Siliguri",system-ui,sans-serif;background:#f2f4f7;color:#1b1f24;font-size:15px}' .
        'nav{background:#1e3a5f;display:flex;flex-wrap:wrap;gap:2px;padding:6px 10px;position:sticky;top:0;z-index:5}nav a{color:#dfe7f2;text-decoration:none;padding:8px 10px;border-radius:8px}nav a.on,nav a:hover{background:#ffffff22;color:#fff}' .
        'main{max-width:1000px;margin:0 auto;padding:14px}.card{background:#fff;border-radius:12px;padding:16px;margin-bottom:14px;box-shadow:0 1px 3px #0001;overflow-x:auto}.narrow{max-width:380px;margin:60px auto}' .
        'h3{margin:0 0 12px;display:flex;gap:10px;align-items:center;flex-wrap:wrap}h4{margin:18px 0 8px;color:#1e3a5f}label{display:block;margin:8px 0;font-weight:600;font-size:14px}' .
        'input,textarea,select{width:100%;padding:9px 10px;border:1px solid #cfd6df;border-radius:8px;font:inherit;font-weight:400;margin-top:4px;background:#fff}h3 select{width:auto;margin:0}' .
        'label.check{display:flex;gap:8px;align-items:center}label.check input{width:auto;margin:0}.two{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:0 14px}' .
        'button,.btn{background:#1e3a5f;color:#fff;border:0;border-radius:8px;padding:10px 16px;font:inherit;cursor:pointer;text-decoration:none;display:inline-block;margin-top:8px}.sm{padding:5px 10px;font-size:13px;margin:0}' .
        '.ghost{background:#e8eef6;color:#1e3a5f}.danger{background:#b3261e}.row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.row form{margin:0}.row input{margin:8px 0 0}' .
        'table{width:100%;border-collapse:collapse;font-size:14px}th,td{text-align:left;padding:8px 6px;border-bottom:1px solid #eef1f4;vertical-align:top}th{color:#5b6573;font-weight:600}td select{width:auto;margin:0}' .
        '.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:14px}.stat{background:#fff;border-radius:12px;padding:14px;box-shadow:0 1px 3px #0001}.stat b{font-size:28px;display:block;color:#1e3a5f}.stat span{color:#5b6573;font-size:13px}' .
        '.note{background:#e6f4ea;padding:10px 12px;border-radius:8px}.err{background:#fde8e6;color:#8c1d18;padding:10px 12px;border-radius:8px}.muted{color:#6b7480}.tag{background:#e8eef6;color:#1e3a5f;border-radius:6px;padding:1px 7px;font-size:12px;font-weight:400}.tag.red{background:#fde8e6;color:#8c1d18}' .
        'pre{background:#f5f7fa;padding:10px;border-radius:8px;white-space:pre-wrap;word-break:break-all;font-size:12.5px}code{background:#f5f7fa;padding:1px 5px;border-radius:4px;word-break:break-all}' .
        '.chat{display:flex;flex-direction:column;gap:8px;background:#f2f4f7;padding:12px;border-radius:10px;max-height:60vh;overflow-y:auto}.b{max-width:80%;padding:8px 11px;border-radius:12px;background:#fff;align-self:flex-start;white-space:normal}' .
        '.b.user{background:#1e3a5f;color:#fff;align-self:flex-end}.b.owner{background:#fdf0e6;border:1px solid #e0702a55}.b small{display:block;opacity:.65;font-size:11px}</style></head><body>';
    if ($nav) {
        echo '<nav>';
        foreach (['home' => '🏠 ড্যাশবোর্ড', 'leads' => '🧲 লিড', 'convos' => '💬 কথোপকথন', 'shops' => '🏪 দোকান', 'test' => '🧪 টেস্ট', 'settings' => '⚙️ সেটিং', 'logout' => 'বেরোন'] as $k => $v)
            echo '<a href="?p=' . $k . '"' . ($p === $k ? ' class="on"' : '') . '>' . $v . '</a>';
        echo '</nav>';
    }
    echo '<main>';
}
function page_bottom() { echo '</main></body></html>'; }

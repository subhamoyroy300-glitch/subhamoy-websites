<?php
/* AI shop agent admin: shop info, leads, chats, test box. https://subhamoy.co.in/agent/admin.php */
require __DIR__ . '/lib.php';
session_name('agentadm');
session_start();
header('X-Frame-Options: DENY');

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function back($q = '') { header('Location: admin.php' . ($q !== '' ? '?' . $q : '')); exit; }

$pass = (string)cfg('admin_password');
$action = $_POST['action'] ?? '';
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action !== 'login' && !hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) back();

if ($action === 'login') {
    usleep(400000);
    if ($pass !== '' && hash_equals($pass, (string)($_POST['password'] ?? ''))) { session_regenerate_id(true); $_SESSION['ok'] = 1; }
    back();
}
if ($action === 'logout') { session_destroy(); back(); }

$authed = !empty($_SESSION['ok']) && $pass !== '';
$shops = cfg('shops') ?: [];
$sid = (string)($_GET['shop'] ?? $_POST['shop'] ?? array_key_first($shops) ?? '');
$shop = $sid !== '' ? shop($sid) : null;
$testOut = null;

if ($authed && $shop) {
    if ($action === 'info') {
        aq('INSERT OR REPLACE INTO shop_info(shop, info, updated) VALUES(?,?,?)', [$sid, mb_substr((string)$_POST['info'], 0, 20000), now_ts()]);
        back('shop=' . urlencode($sid) . '&saved=1');
    }
    if ($action === 'lead' && in_array($_POST['status'] ?? '', ['new', 'contacted', 'won', 'lost'], true)) {
        aq('UPDATE leads SET status = ?, updated = ? WHERE id = ? AND shop = ?', [$_POST['status'], now_ts(), (int)$_POST['id'], $sid]);
        back('shop=' . urlencode($sid) . '#leads');
    }
    if ($action === 'pause') {
        $until = ($_POST['on'] ?? '') === '1' ? date('Y-m-d H:i:s', time() + 12 * 3600) : null;
        aq('UPDATE contacts SET paused_until = ? WHERE shop = ? AND channel = ? AND user_id = ?', [$until, $sid, $_POST['channel'], $_POST['user']]);
        back('shop=' . urlencode($sid) . '&chat=' . urlencode($_POST['channel'] . ':' . $_POST['user']) . '#chats');
    }
    if ($action === 'test') {
        $_SESSION['test'] = $_SESSION['test'] ?? [];
        if (!empty($_POST['reset'])) $_SESSION['test'] = [];
        else {
            $_SESSION['test'][] = ['role' => 'user', 'text' => mb_substr((string)$_POST['q'], 0, 1000)];
            $testOut = agent_answer($shop, $_POST['channel'] === 'wa' ? 'wa' : 'ig', $_SESSION['test'], $_POST['channel'] === 'wa' ? ['phone' => '919800000000'] : []);
            if (!isset($testOut['error'])) $_SESSION['test'][] = ['role' => 'assistant', 'text' => $testOut['reply']];
            else array_pop($_SESSION['test']);
        }
    }
}
$csrf = h($_SESSION['csrf']);
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<title>AI এজেন্ট – অ্যাডমিন</title>
<style>
:root { --p: #1e3a5f; --a: #e8792b; --ai: #4338ca; --line: #dfe3ea; --muted: #6b7280; }
* { box-sizing: border-box; }
body { margin: 0; font-family: 'Hind Siliguri', system-ui, sans-serif; background: #f4f6f9; color: #1f2937; line-height: 1.5; }
header { background: var(--p); color: #fff; padding: 12px 18px; display: flex; gap: 12px; align-items: center; justify-content: space-between; flex-wrap: wrap; }
header b { font-size: 18px; }
main { max-width: 1000px; margin: 0 auto; padding: 18px; display: grid; gap: 18px; }
.card { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 18px; }
h2 { margin: 0 0 10px; font-size: 19px; }
.muted { color: var(--muted); font-size: 14px; }
textarea, input, select { width: 100%; font: inherit; padding: 10px; border: 1px solid var(--line); border-radius: 8px; }
textarea { min-height: 260px; }
button, .btn { font: inherit; font-weight: 600; border: 0; border-radius: 8px; padding: 9px 16px; background: var(--p); color: #fff; cursor: pointer; text-decoration: none; display: inline-block; }
button.ghost { background: #eef0f4; color: #1f2937; }
button.small { padding: 4px 10px; font-size: 13px; }
table { width: 100%; border-collapse: collapse; font-size: 14.5px; }
th, td { text-align: left; padding: 8px 6px; border-bottom: 1px solid var(--line); vertical-align: top; }
.tag { font-size: 12px; padding: 2px 8px; border-radius: 99px; background: #eef0f4; }
.ok { background: #e7f7ee; color: #157347; padding: 8px 12px; border-radius: 8px; margin-bottom: 10px; }
.err { background: #fde8e8; color: #b42318; padding: 8px 12px; border-radius: 8px; margin: 8px 0; }
.bubbles { display: flex; flex-direction: column; gap: 6px; max-height: 420px; overflow-y: auto; background: #ece5dd; padding: 12px; border-radius: 10px; }
.b { max-width: 80%; padding: 6px 10px; border-radius: 8px; white-space: pre-wrap; font-size: 14.5px; }
.b.user { background: #fff; align-self: flex-start; }
.b.assistant { background: #dcf8c6; align-self: flex-end; }
.row { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.row > * { flex: 1; min-width: 140px; }
.row > button, .row > .btn { flex: 0 0 auto; }
pre { white-space: pre-wrap; font-size: 13px; background: #f8fafc; padding: 10px; border-radius: 8px; }
.login { max-width: 340px; margin: 80px auto; }
</style>
</head>
<body>
<?php if (!$authed): ?>
  <div class="card login">
    <h2>AI এজেন্ট – অ্যাডমিন</h2>
    <?php if ($pass === ''): ?>
      <p class="err">সার্ভারে ~/agent-data/config.php-তে admin_password বসানো নেই।</p>
    <?php else: ?>
      <form method="post"><input type="hidden" name="action" value="login">
        <p><input type="password" name="password" placeholder="পাসওয়ার্ড" autofocus></p>
        <button>ঢুকুন</button></form>
    <?php endif; ?>
  </div>
<?php elseif (!$shop): ?>
  <div class="card login"><p class="err">config.php-তে কোনো দোকান (shops) নেই।</p></div>
<?php else:
  $info = shop_info($sid);
  $leads = aq('SELECT * FROM leads WHERE shop = ? ORDER BY id DESC LIMIT 200', [$sid])->fetchAll();
  $chats = aq("SELECT c.*, (SELECT text FROM messages m WHERE m.shop = c.shop AND m.channel = c.channel AND m.user_id = c.user_id ORDER BY id DESC LIMIT 1) last,
      (SELECT created FROM messages m WHERE m.shop = c.shop AND m.channel = c.channel AND m.user_id = c.user_id ORDER BY id DESC LIMIT 1) at
      FROM contacts c WHERE c.shop = ? ORDER BY at DESC LIMIT 60", [$sid])->fetchAll();
  $open = (string)($_GET['chat'] ?? '');
  $chName = ['wa' => 'WhatsApp', 'ig' => 'Instagram', 'fb' => 'Facebook'];
?>
<header>
  <b>🤖 <?= h($shop['name']) ?></b>
  <form method="get" class="row" style="max-width:420px">
    <?php if (count($shops) > 1): ?>
      <select name="shop" onchange="this.form.submit()"><?php foreach ($shops as $k => $s): ?><option value="<?= h($k) ?>"<?= $k === $sid ? ' selected' : '' ?>><?= h($s['name']) ?></option><?php endforeach; ?></select>
    <?php endif; ?>
  </form>
  <form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="logout"><button class="ghost small">লগআউট</button></form>
</header>
<main>

<section class="card" id="info">
  <h2>দোকানের তথ্য</h2>
  <p class="muted">এজেন্ট শুধু এখানে যা লেখা আছে তা থেকেই দাম, অফার, সময় বলবে। সাধারণ ভাষায় লিখুন। শেষ বদল: <?= h(aq('SELECT updated FROM shop_info WHERE shop = ?', [$sid])->fetchColumn() ?: '—') ?></p>
  <?php if (!empty($_GET['saved'])): ?><div class="ok">সেভ হয়েছে ✓ এখন থেকে এজেন্ট নতুন তথ্য বলবে।</div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="info"><input type="hidden" name="shop" value="<?= h($sid) ?>">
    <textarea name="info" placeholder="দোকানের নাম, ঠিকানা, খোলার সময়, ফোন
কী কী বিক্রি হয় আর দাম:
- তাঁতের শাড়ি ₹650–₹1200 (লাল, সবুজ, হলুদ)
- ...
চলতি অফার:
- ২টো শাড়ি ₹1500 (৩১ ডিসেম্বর পর্যন্ত)
হোম ডেলিভারি / পেমেন্ট / রিটার্ন নিয়ম:
- ..."><?= h($info) ?></textarea>
    <p><button>সেভ করুন</button></p>
  </form>
</section>

<section class="card" id="test">
  <h2>টেস্ট করুন</h2>
  <p class="muted">কাস্টমার সেজে লিখে দেখুন এজেন্ট কী উত্তর দেয়। এখান থেকে কাউকে কিছু পাঠানো হয় না।</p>
  <?php if (!empty($_SESSION['test'])): ?>
    <div class="bubbles"><?php foreach ($_SESSION['test'] as $m): ?><div class="b <?= h($m['role']) ?>"><?= h($m['text']) ?></div><?php endforeach; ?></div>
  <?php endif; ?>
  <?php if ($testOut && isset($testOut['error'])): ?><div class="err">সমস্যা: <?= h($testOut['error']) ?></div><?php endif; ?>
  <?php if ($testOut && !isset($testOut['error'])): ?>
    <pre>লিড: <?= $testOut['is_lead'] ? 'হ্যাঁ' : 'না' ?> · নাম: <?= h($testOut['customer_name'] ?: '-') ?> · নম্বর: <?= h($testOut['customer_phone'] ?: '-') ?> · চায়: <?= h($testOut['interest'] ?: '-') ?><?= $testOut['needs_owner'] ? "\nমালিককে দরকার: " . h($testOut['owner_note']) : '' ?></pre>
  <?php endif; ?>
  <form method="post" class="row" style="margin-top:10px">
    <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="test"><input type="hidden" name="shop" value="<?= h($sid) ?>">
    <select name="channel" style="flex:0 0 140px"><option value="wa">WhatsApp</option><option value="ig"<?= ($_POST['channel'] ?? '') === 'ig' ? ' selected' : '' ?>>Insta / FB</option></select>
    <input name="q" placeholder="যেমন: saree er dam koto?" autofocus>
    <button>পাঠান</button>
    <button class="ghost" name="reset" value="1">নতুন করে</button>
  </form>
</section>

<section class="card" id="leads">
  <h2>লিড (<?= count($leads) ?>)</h2>
  <?php if (!$leads): ?><p class="muted">এখনো কোনো লিড নেই।</p><?php else: ?>
  <div style="overflow-x:auto"><table>
    <tr><th>কবে</th><th>নাম / নম্বর</th><th>চায়</th><th>কোথা থেকে</th><th>অবস্থা</th></tr>
    <?php foreach ($leads as $l): ?>
    <tr>
      <td><?= h(substr($l['created'], 5, 11)) ?></td>
      <td><?= h($l['name'] ?: '-') ?><br><?php if ($l['phone']): ?><a href="https://wa.me/<?= h(ltrim($l['phone'], '+')) ?>" target="_blank"><?= h($l['phone']) ?></a><?php endif; ?></td>
      <td><?= h($l['interest']) ?></td>
      <td><span class="tag"><?= h($chName[$l['channel']] ?? $l['channel']) ?></span></td>
      <td><form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="lead"><input type="hidden" name="shop" value="<?= h($sid) ?>"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
        <select name="status" onchange="this.form.submit()"><?php foreach (['new' => 'নতুন', 'contacted' => 'কথা হয়েছে', 'won' => 'কিনেছে ✓', 'lost' => 'হয়নি'] as $k => $v): ?><option value="<?= $k ?>"<?= $l['status'] === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></form></td>
    </tr>
    <?php endforeach; ?>
  </table></div>
  <?php endif; ?>
</section>

<section class="card" id="chats">
  <h2>চ্যাট</h2>
  <?php if (!$chats): ?><p class="muted">এখনো কোনো চ্যাট আসেনি।</p><?php endif; ?>
  <?php foreach ($chats as $c): $key = $c['channel'] . ':' . $c['user_id']; $paused = $c['paused_until'] && $c['paused_until'] > now_ts(); ?>
    <div style="border-bottom:1px solid var(--line);padding:8px 0">
      <div class="row">
        <a href="?shop=<?= urlencode($sid) ?>&chat=<?= urlencode($key) ?>#chats" style="flex:1"><b><?= h($c['name'] ?: ($c['channel'] === 'wa' ? '+' . $c['user_id'] : 'কাস্টমার')) ?></b>
          <span class="tag"><?= h($chName[$c['channel']] ?? '') ?></span> <?= $paused ? '<span class="tag">⏸ আপনি কথা বলছেন</span>' : '' ?><br>
          <span class="muted"><?= h(substr((string)$c['at'], 5, 11)) ?> · <?= h(mb_substr((string)$c['last'], 0, 80)) ?></span></a>
        <form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="pause"><input type="hidden" name="shop" value="<?= h($sid) ?>">
          <input type="hidden" name="channel" value="<?= h($c['channel']) ?>"><input type="hidden" name="user" value="<?= h($c['user_id']) ?>"><input type="hidden" name="on" value="<?= $paused ? '0' : '1' ?>">
          <button class="ghost small"><?= $paused ? '▶️ এজেন্ট চালু' : '⏸ নিজে কথা বলব' ?></button></form>
      </div>
      <?php if ($open === $key):
        $ms = array_reverse(aq('SELECT role, text, created FROM messages WHERE shop = ? AND channel = ? AND user_id = ? ORDER BY id DESC LIMIT 60', [$sid, $c['channel'], $c['user_id']])->fetchAll()); ?>
        <div class="bubbles" style="margin-top:8px"><?php foreach ($ms as $m): ?><div class="b <?= h($m['role']) ?>"><?= h($m['text']) ?></div><?php endforeach; ?></div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</section>

<section class="card">
  <h2>সমস্যার লগ</h2>
  <?php $logs = aq('SELECT * FROM log ORDER BY id DESC LIMIT 15')->fetchAll(); ?>
  <?php if (!$logs): ?><p class="muted">কোনো সমস্যা নেই ✓</p><?php else: ?>
    <pre><?php foreach ($logs as $g) echo h($g['created'] . ' [' . $g['level'] . '] ' . $g['text']) . "\n"; ?></pre>
  <?php endif; ?>
</section>

</main>
<?php endif; ?>
</body>
</html>

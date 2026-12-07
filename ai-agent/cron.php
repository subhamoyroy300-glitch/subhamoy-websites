<?php
/* Daily summary to every shop owner. Run once a day from cPanel cron:
   curl -s "https://<site>/ai/cron.php?key=<cron key>"   or   php cron.php */
require __DIR__ . '/lib.php';
if (PHP_SAPI !== 'cli') {
    $k = (string)setting('cron_key', '');
    if ($k === '' || !hash_equals($k, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('forbidden'); }
}
header('Content-Type: text/plain; charset=utf-8');
$from = today() . ' 00:00:00';
foreach (q('SELECT * FROM shops WHERE active = 1')->fetchAll() as $s) {
    $chats = (int)q("SELECT COUNT(DISTINCT m.convo_id) FROM messages m JOIN convos c ON c.id = m.convo_id
        WHERE c.shop_id = ? AND c.channel != 'test' AND m.role = 'user' AND m.created >= ?", [$s['id'], $from])->fetchColumn();
    $leads = q("SELECT * FROM leads WHERE shop_id = ? AND channel != 'test' AND created >= ? ORDER BY id", [$s['id'], $from])->fetchAll();
    $att = (int)q("SELECT COUNT(*) FROM convos WHERE shop_id = ? AND attention = 1 AND channel != 'test'", [$s['id']])->fetchColumn();
    if ($chats === 0 && !$leads && $att === 0) { echo "{$s['name']}: nothing today\n"; continue; }
    $t = "📊 আজকের হিসাব — {$s['name']}\n💬 গ্রাহক কথা বলেছেন: $chats জন\n🧲 নতুন লিড: " . count($leads);
    foreach (array_slice($leads, 0, 10) as $i => $l)
        $t .= "\n" . ($i + 1) . ". " . ($l['name'] ?: 'নাম নেই') . ($l['phone'] ? " ({$l['phone']})" : '') . " — " . mb_substr($l['interest'], 0, 60);
    if (count($leads) > 10) $t .= "\n…আরও " . (count($leads) - 10) . "টা";
    if ($att) $t .= "\n🔔 আপনার উত্তরের অপেক্ষায়: $att জন";
    $t .= "\n\nশুভ রাত্রি 🙏";
    echo $s['name'] . ': ' . (notify_owner($s, $t) ? 'sent' : 'NOT sent') . "\n";
}

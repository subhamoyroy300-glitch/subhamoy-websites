<?php
/* Website chat for a shop (also the live demo on the sales page).
   POST {shop, sid, text} -> {ok, reply}. Only shops with "website chat" on. */
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

function out($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$shop = shop_by('slug', (string)($in['shop'] ?? ''));
if (!$shop || (int)$shop['web_enabled'] !== 1) out(['ok' => false, 'error' => 'shop'], 404);

$sid = preg_replace('/[^a-zA-Z0-9]/', '', (string)($in['sid'] ?? ''));
if (strlen($sid) < 12) out(['ok' => false, 'error' => 'sid'], 400);
$sid = substr($sid, 0, 40);

if (($in['history'] ?? false) === true) {
    $c = q("SELECT id FROM convos WHERE shop_id = ? AND channel = 'web' AND user_id = ?", [$shop['id'], $sid])->fetch();
    $rows = $c ? q("SELECT role, text FROM messages WHERE convo_id = ? ORDER BY id DESC LIMIT 30", [$c['id']])->fetchAll() : [];
    out(['ok' => true, 'shop' => $shop['name'], 'messages' => array_reverse($rows)]);
}

$text = trim((string)($in['text'] ?? ''));
if ($text === '') out(['ok' => false, 'error' => 'empty'], 400);
$text = mb_substr($text, 0, 800);

// keep costs safe: per visitor, per IP, per shop, per day
$ip = substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . 'ai'), 0, 16);
if (bump("ip:$ip") > 60 || bump("sid:$sid") > 40 || bump("shop:{$shop['id']}") > max(10, (int)$shop['web_daily_limit']))
    out(['ok' => true, 'reply' => 'আজ অনেক মেসেজ হয়ে গেছে 🙏 সরাসরি দোকানে ফোন বা WhatsApp করুন।', 'limited' => true]);

$convo = convo_get($shop['id'], 'web', $sid, '');
$reply = agent_reply($shop, $convo, $text);
out(['ok' => true, 'reply' => $reply !== '' ? $reply : 'মেসেজ পেয়েছি, দোকান থেকে শীঘ্রই উত্তর দেওয়া হবে 🙏']);

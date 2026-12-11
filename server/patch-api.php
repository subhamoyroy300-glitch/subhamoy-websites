<?php
/* Runs on deploy: swaps the extras blocks inside the live api.php for the
   current ones in this repo. Leaves api.php untouched if anything looks off. */
$api = $argv[1] ?? '';
if (!is_file($api)) { echo "patch-api: api.php not found\n"; exit(0); }
$src = file_get_contents($api);
$dir = __DIR__;
$out = str_replace("\r\n", "\n", $src);
foreach (['extras-functions.php', 'extras-cases.php'] as $f) {
    $new = trim(file_get_contents("$dir/$f"));
    if (strpos($out, $new) !== false) { echo "patch-api: $f already current\n"; continue; }
    // prev/ holds the last deployed copy, prev-1/ the one before (in case a deploy was skipped)
    $done = false;
    foreach (['prev', 'prev-1'] as $p) {
        if (!is_file("$dir/$p/$f")) continue;
        $old = trim(str_replace("\r\n", "\n", file_get_contents("$dir/$p/$f")));
        $at = strpos($out, $old);
        if ($at === false) continue;
        $out = substr_replace($out, $new, $at, strlen($old));
        $done = true;
        break;
    }
    if (!$done) { echo "patch-api: $f — old block not found, api.php left as is\n"; exit(0); }
}
if ($out === str_replace("\r\n", "\n", $src)) exit(0);
$tmp = $api . '.new';
file_put_contents($tmp, $out);
exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($tmp) . ' 2>&1', $lint, $code);
if ($code !== 0) { unlink($tmp); echo "patch-api: syntax check failed, api.php left as is\n"; exit(0); }
$bak = getenv('HOME') . '/site-backups/api.php.bak-' . date('Ymd-His');
@mkdir(dirname($bak), 0755, true);
copy($api, $bak);
chmod($tmp, fileperms($api) & 0777);
rename($tmp, $api);
echo "patch-api: updated (backup $bak)\n";

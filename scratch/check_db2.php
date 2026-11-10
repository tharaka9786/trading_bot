<?php
require 'C:/wamp64/www/Trading_bot/config/db.php';
$pdo = getDbConnection();
$count = $pdo->query('SELECT COUNT(*) FROM smc_signals')->fetchColumn();
echo "Records: $count\n";
$rows = $pdo->query("SELECT id, symbol, direction, entry_zone_low, entry_zone_high, stop_loss, tp1, tp2, ai_confidence_score, created_at FROM smc_signals ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    $dir = $r['direction'];
    $el = (float)$r['entry_zone_low'];
    $eh = (float)$r['entry_zone_high'];
    $tp1 = (float)$r['tp1'];
    $tp2 = (float)$r['tp2'];
    $sl = (float)$r['stop_loss'];
    $ok = ($dir === 'LONG') ? ($tp1 > $eh && $tp2 > $eh) : ($tp1 < $el && $tp2 < $el);
    $flag = $ok ? 'OK' : 'BUG';
    echo sprintf("[%s] #%d %s %s | entry=[%.6f-%.6f] SL=%.6f TP1=%.6f TP2=%.6f [%s]\n",
        $r['created_at'], $r['id'], $r['symbol'], $dir, $el, $eh, $sl, $tp1, $tp2, $flag);
}
// Count malformed signals
$bugs = $pdo->query("SELECT COUNT(*) FROM smc_signals WHERE (direction='LONG' AND tp1 <= entry_zone_high) OR (direction='SHORT' AND tp1 >= entry_zone_low)")->fetchColumn();
echo "Malformed (tp inside entry zone): $bugs\n";

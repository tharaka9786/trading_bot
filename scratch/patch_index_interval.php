<?php
$file = 'C:/wamp64/www/Trading_bot/index.php';
$content = file_get_contents($file);
$src = str_replace("\r\n", "\n", $content);
$orig = $src;

// 1. Line 532 & 535: PHP renderSignalCardHtml
$target1 = <<<'PHP'
        $scoreVal = $score !== null ? (string)round($score, 1) : '';
        $numericTf = preg_replace('/[^0-9]/', '', (string)$tf) ?: '15';
        $calcUrl = 'calculator.php?symbol=' . urlencode($s['symbol']) . '&entry=' . urlencode((string)$entryLow) . '&exit=' . urlencode((string)$tp1) . '&sl=' . urlencode((string)$sl) . '&side=' . urlencode($dir) . '&leverage=10';
        $chartUrl = 'chart.php?symbol=' . urlencode($s['symbol'])
            . '&interval=' . urlencode($numericTf)
PHP;
$replace1 = <<<'PHP'
        $scoreVal = $score !== null ? (string)round($score, 1) : '';
        $cleanTf = strtolower(trim((string)$tf)) ?: '15m';
        $calcUrl = 'calculator.php?symbol=' . urlencode($s['symbol']) . '&entry=' . urlencode((string)$entryLow) . '&exit=' . urlencode((string)$tp1) . '&sl=' . urlencode((string)$sl) . '&side=' . urlencode($dir) . '&leverage=10';
        $chartUrl = 'chart.php?symbol=' . urlencode($s['symbol'])
            . '&interval=' . urlencode($cleanTf)
PHP;

if (strpos($src, $target1) !== false) {
    $src = str_replace($target1, $replace1, $src);
    echo "✅ Patched index.php renderSignalCardHtml\n";
} else {
    echo "⚠️ Target 1 not found in index.php\n";
}

// 2. Line 667 & 670: PHP renderCompactTableRowHtml
$target2 = <<<'PHP'
        $scoreVal = $score !== null ? (string)round($score, 1) : '';
        $numericTf = preg_replace('/[^0-9]/', '', (string)$tf) ?: '15';
        $calcUrl = 'calculator.php?symbol=' . urlencode($s['symbol']) . '&entry=' . urlencode((string)$entryLow) . '&exit=' . urlencode((string)$tp1) . '&sl=' . urlencode((string)$sl) . '&side=' . urlencode($dir) . '&leverage=10';
        $chartUrl = 'chart.php?symbol=' . urlencode($s['symbol'])
            . '&interval=' . urlencode($numericTf)
PHP;
$replace2 = <<<'PHP'
        $scoreVal = $score !== null ? (string)round($score, 1) : '';
        $cleanTf = strtolower(trim((string)$tf)) ?: '15m';
        $calcUrl = 'calculator.php?symbol=' . urlencode($s['symbol']) . '&entry=' . urlencode((string)$entryLow) . '&exit=' . urlencode((string)$tp1) . '&sl=' . urlencode((string)$sl) . '&side=' . urlencode($dir) . '&leverage=10';
        $chartUrl = 'chart.php?symbol=' . urlencode($s['symbol'])
            . '&interval=' . urlencode($cleanTf)
PHP;

if (strpos($src, $target2) !== false) {
    $src = str_replace($target2, $replace2, $src);
    echo "✅ Patched index.php renderCompactTableRowHtml\n";
} else {
    echo "⚠️ Target 2 not found in index.php\n";
}

// 3. Line 3977 & 3979: JS createSignalCard
$target3 = <<<'JS'
        const tfNum = (s.timeframe ? String(s.timeframe).replace(/\D/g, '') : '') || '15';
        const aiScoreStr = (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined && s.ai_confidence_score !== '') ? parseFloat(s.ai_confidence_score).toFixed(1) : '';
        const chartUrl = `chart.php?symbol=${encodeURIComponent(s.symbol)}&interval=${encodeURIComponent(tfNum)}&entry_low=${encodeURIComponent(s.entry_zone_low || '')}&entry_high=${encodeURIComponent(s.entry_zone_high || '')}&sl=${encodeURIComponent(s.stop_loss || '')}&tp1=${encodeURIComponent(s.target_price || '')}&tp2=${encodeURIComponent(s.target_price_2 || '')}&dir=${encodeURIComponent(s.direction || 'LONG')}${aiScoreStr ? '&ai=' + encodeURIComponent(aiScoreStr) : ''}&rr=1:2.0`;
JS;
$replace3 = <<<'JS'
        const cleanInterval = (s.timeframe ? String(s.timeframe).toLowerCase().trim() : '') || '15m';
        const aiScoreStr = (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined && s.ai_confidence_score !== '') ? parseFloat(s.ai_confidence_score).toFixed(1) : '';
        const chartUrl = `chart.php?symbol=${encodeURIComponent(s.symbol)}&interval=${encodeURIComponent(cleanInterval)}&entry_low=${encodeURIComponent(s.entry_zone_low || '')}&entry_high=${encodeURIComponent(s.entry_zone_high || '')}&sl=${encodeURIComponent(s.stop_loss || '')}&tp1=${encodeURIComponent(s.target_price || '')}&tp2=${encodeURIComponent(s.target_price_2 || '')}&dir=${encodeURIComponent(s.direction || 'LONG')}${aiScoreStr ? '&ai=' + encodeURIComponent(aiScoreStr) : ''}&rr=1:2.0`;
JS;

if (strpos($src, $target3) !== false) {
    $src = str_replace($target3, $replace3, $src);
    echo "✅ Patched index.php JS createSignalCard\n";
} else {
    echo "⚠️ Target 3 not found in index.php\n";
}

// 4. Line 4085 & 4087: JS createSignalRow
$target4 = <<<'JS'
        const tfNum = (s.timeframe ? String(s.timeframe).replace(/\D/g, '') : '') || '15';
        const aiScoreStr = (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined && s.ai_confidence_score !== '') ? parseFloat(s.ai_confidence_score).toFixed(1) : '';
        const chartUrl = `chart.php?symbol=${encodeURIComponent(s.symbol)}&interval=${encodeURIComponent(tfNum)}&entry_low=${encodeURIComponent(s.entry_zone_low || '')}&entry_high=${encodeURIComponent(s.entry_zone_high || '')}&sl=${encodeURIComponent(s.stop_loss || '')}&tp1=${encodeURIComponent(s.target_price || '')}&tp2=${encodeURIComponent(s.target_price_2 || '')}&dir=${encodeURIComponent(s.direction || 'LONG')}${aiScoreStr ? '&ai=' + encodeURIComponent(aiScoreStr) : ''}&rr=1:2.0`;
JS;
$replace4 = <<<'JS'
        const cleanInterval = (s.timeframe ? String(s.timeframe).toLowerCase().trim() : '') || '15m';
        const aiScoreStr = (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined && s.ai_confidence_score !== '') ? parseFloat(s.ai_confidence_score).toFixed(1) : '';
        const chartUrl = `chart.php?symbol=${encodeURIComponent(s.symbol)}&interval=${encodeURIComponent(cleanInterval)}&entry_low=${encodeURIComponent(s.entry_zone_low || '')}&entry_high=${encodeURIComponent(s.entry_zone_high || '')}&sl=${encodeURIComponent(s.stop_loss || '')}&tp1=${encodeURIComponent(s.target_price || '')}&tp2=${encodeURIComponent(s.target_price_2 || '')}&dir=${encodeURIComponent(s.direction || 'LONG')}${aiScoreStr ? '&ai=' + encodeURIComponent(aiScoreStr) : ''}&rr=1:2.0`;
JS;

if (strpos($src, $target4) !== false) {
    $src = str_replace($target4, $replace4, $src);
    echo "✅ Patched index.php JS createSignalRow\n";
} else {
    echo "⚠️ Target 4 not found in index.php\n";
}

if ($src !== $orig) {
    $srcCrlf = str_replace("\n", "\r\n", $src);
    file_put_contents($file, $srcCrlf);
    echo "✅ Successfully written index.php (" . strlen($srcCrlf) . " bytes)\n";
} else {
    echo "❌ No changes made to index.php\n";
}


<?php
$file = 'C:/wamp64/www/Trading_bot/assets/js/live_core.js';
$raw = file_get_contents($file);
$src = str_replace("\r\n", "\n", $raw);

$target = <<<'JS'
    function buildTradingViewChartUrl(s) {
        if (!s) return 'chart.php';
        const tfNum = (s.timeframe ? String(s.timeframe).replace(/\D/g, '') : '') || '15';
        const aiScoreStr = (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined && s.ai_confidence_score !== '') ? parseFloat(s.ai_confidence_score).toFixed(1) : '';
        let url = `chart.php?symbol=${encodeURIComponent(s.symbol || '')}&interval=${encodeURIComponent(tfNum)}&entry_low=${encodeURIComponent(s.entry_zone_low || '')}&entry_high=${encodeURIComponent(s.entry_zone_high || '')}&sl=${encodeURIComponent(s.stop_loss || '')}&tp1=${encodeURIComponent(s.target_price || '')}&tp2=${encodeURIComponent(s.target_price_2 || '')}&dir=${encodeURIComponent(s.direction || 'LONG')}${aiScoreStr ? '&ai=' + encodeURIComponent(aiScoreStr) : ''}&rr=1:2.0`;
        if (s.confluences) {
            url += `&confluences=${encodeURIComponent(s.confluences)}`;
        }
        return url;
    }
JS;

$replace = <<<'JS'
    function buildTradingViewChartUrl(s) {
        if (!s) return 'chart.php';
        const cleanInterval = (s.timeframe ? String(s.timeframe).toLowerCase().trim() : '') || '15m';
        const aiScoreStr = (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined && s.ai_confidence_score !== '') ? parseFloat(s.ai_confidence_score).toFixed(1) : '';
        let url = `chart.php?symbol=${encodeURIComponent(s.symbol || '')}&interval=${encodeURIComponent(cleanInterval)}&entry_low=${encodeURIComponent(s.entry_zone_low || '')}&entry_high=${encodeURIComponent(s.entry_zone_high || '')}&sl=${encodeURIComponent(s.stop_loss || '')}&tp1=${encodeURIComponent(s.target_price || '')}&tp2=${encodeURIComponent(s.target_price_2 || '')}&dir=${encodeURIComponent(s.direction || 'LONG')}${aiScoreStr ? '&ai=' + encodeURIComponent(aiScoreStr) : ''}&rr=1:2.0`;
        if (s.confluences) {
            url += `&confluences=${encodeURIComponent(s.confluences)}`;
        }
        return url;
    }
JS;

if (strpos($src, $target) === false) {
    die("Target not found in live_core.js\n");
}

$src = str_replace($target, $replace, $src);
$srcCrlf = str_replace("\n", "\r\n", $src);
file_put_contents($file, $srcCrlf);
echo "✅ Successfully patched live_core.js\n";

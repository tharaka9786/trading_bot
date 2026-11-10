<?php
$file = 'c:/wamp64/www/Trading_bot/index.php';
$content = file_get_contents($file);

$target = <<<'PHP'
if ($filterAi === 'HIGH') {
    $query .= " AND `ai_confidence_score` >= 75.0";
} elseif ($filterAi === 'QUALIFIED') {
    $query .= " AND `ai_confidence_score` >= :min_conf";
    $params[':min_conf'] = $minAiConfidence;
} elseif ($filterAi === 'LOW') {
    $query .= " AND `ai_confidence_score` < :min_conf";
    $params[':min_conf'] = $minAiConfidence;
}
PHP;

$replacement = <<<'PHP'
if ($filterAi === 'HIGH') {
    $query .= " AND `ai_confidence_score` >= 75.0";
} elseif ($filterAi === 'QUALIFIED') {
    $query .= " AND `ai_confidence_score` >= :min_conf";
    $params[':min_conf'] = $minAiConfidence;
} elseif ($filterAi === 'LOW') {
    $query .= " AND `ai_confidence_score` < :min_conf";
    $params[':min_conf'] = $minAiConfidence;
} else {
    // Default Clean View: Hide invalidated and low-confidence clutter unless show_all is requested
    if (empty($_GET['show_all']) && $filterStatus === 'ALL') {
        $query .= " AND `status` != 'INVALIDATED' AND (`ai_confidence_score` IS NULL OR `ai_confidence_score` >= :min_conf)";
        $params[':min_conf'] = $minAiConfidence;
    }
}
PHP;

if (strpos($content, "\r\n") !== false) {
    $target = str_replace("\n", "\r\n", $target);
    $replacement = str_replace("\n", "\r\n", $replacement);
}

$newContent = str_replace($target, $replacement, $content);
file_put_contents($file, $newContent);
echo "index.php patched!\n";


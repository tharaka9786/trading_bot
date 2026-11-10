<?php
$srcFile = 'C:/wamp64/www/Trading_bot/engine/signal_processor.php';
$raw = file_get_contents($srcFile);
$src = str_replace("\r\n", "\n", $raw);

$target = <<<'PHP'
                            // REQUIREMENT 1: Strict Minimum AI Confidence Gatekeeper (Garbage Rejection)
                            // Strictly DROP and DO NOT save any setup where ai_score < minAiConfidence (>= 60.0%)
                            if ($aiConfidence < $minAiConfidence) {
                                continue;
                            }

                            $candidateSignals[] = $sig;
PHP;

$replacement = <<<'PHP'
                            // REQUIREMENT 1: Strict Minimum AI Confidence Gatekeeper (Garbage Rejection)
                            // Strictly DROP and DO NOT save any setup where ai_score < minAiConfidence (>= 60.0%)
                            if ($aiConfidence < $minAiConfidence) {
                                continue;
                            }

                            // REQUIREMENT: Strict Target Placement Boundaries (Outside Entry Zone Guarantee)
                            // LONG: tp1 & tp2 MUST be strictly > entry_zone_high
                            // SHORT: tp1 & tp2 MUST be strictly < entry_zone_low
                            $zoneHigh = (float) ($sig['entry_zone_high'] ?? 0);
                            $zoneLow  = (float) ($sig['entry_zone_low'] ?? 0);
                            $sl       = (float) ($sig['stop_loss'] ?? 0);
                            $tp1      = (float) ($sig['target_price'] ?? 0);
                            $tp2      = (float) ($sig['target_price_2'] ?? 0);

                            if ($sig['direction'] === 'LONG') {
                                if ($tp1 <= $zoneHigh || $tp2 <= $zoneHigh) {
                                    $baseEntry = $zoneHigh;
                                    $riskDist  = max($baseEntry - $sl, $baseEntry * 0.008);
                                    $sig['target_price']   = round($baseEntry + ($riskDist * 2.0), 8);
                                    $sig['target_price_2'] = round($baseEntry + ($riskDist * 3.0), 8);
                                }
                            } else {
                                if ($tp1 >= $zoneLow || $tp2 >= $zoneLow) {
                                    $baseEntry = $zoneLow;
                                    $riskDist  = max($sl - $baseEntry, $baseEntry * 0.008);
                                    $sig['target_price']   = round($baseEntry - ($riskDist * 2.0), 8);
                                    $sig['target_price_2'] = round($baseEntry - ($riskDist * 3.0), 8);
                                }
                            }

                            $candidateSignals[] = $sig;
PHP;

if (strpos($src, $target) === false) {
    die("Target block not found in signal_processor.php\n");
}

$src = str_replace($target, $replacement, $src);
$srcCrlf = str_replace("\n", "\r\n", $src);
file_put_contents($srcFile, $srcCrlf);
echo "✅ Successfully updated signal_processor.php\n";


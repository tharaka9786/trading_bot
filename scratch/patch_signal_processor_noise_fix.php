<?php
$file = 'c:/wamp64/www/Trading_bot/engine/signal_processor.php';
$content = file_get_contents($file);

// 1. Replace from $checkStmt to end of candidate loop in runScan
$startSearch = '        // Prepare prepared statements with 15-minute duplicate prevention window';
$endSearch = '                // Cache telemetry for this symbol' . "\n" . '                $cachedTelemetry[\'derivatives\'][$symbol] = [';

$isCrlf = (strpos($content, "\r\n") !== false);
if ($isCrlf) {
    $endSearch = str_replace("\n", "\r\n", $endSearch);
}

$startPos = strpos($content, $startSearch);
$endPos = strpos($content, $endSearch);

if ($startPos === false || $endPos === false) {
    die("Markers not found! startPos=" . var_export($startPos, true) . ", endPos=" . var_export($endPos, true) . "\n");
}

$replacementBody = <<<'PHP'
        // Active 60-minute cooldown lock statement: checks if pair has active setup in same direction
        $activeStmt = $this->pdo->prepare("
            SELECT id, symbol, direction, signal_type, timeframe,
                   entry_zone_high, entry_zone_low, stop_loss, target_price, target_price_2,
                   risk_reward, ai_confidence_score, status, outcome, confluences
            FROM `smc_signals`
            WHERE `symbol` = :symbol
              AND `direction` = :direction
              AND `status` IN ('PENDING', 'TRIGGERED')
              AND `created_at` >= NOW() - INTERVAL 60 MINUTE
            ORDER BY `ai_confidence_score` DESC, `created_at` DESC
            LIMIT 1
        ");

        $updateActiveStmt = $this->pdo->prepare("
            UPDATE `smc_signals` SET
                `entry_zone_high`     = :entry_zone_high,
                `entry_zone_low`      = :entry_zone_low,
                `stop_loss`           = :stop_loss,
                `target_price`        = :target_price,
                `target_price_2`      = :target_price_2,
                `risk_reward`         = :risk_reward,
                `signal_type`         = :signal_type,
                `timeframe`           = :timeframe,
                `confluences`         = :confluences,
                `ai_confidence_score` = :ai_confidence_score,
                `pos_size_qty`        = :pos_size_qty,
                `pos_margin_usd`      = :pos_margin_usd,
                `risk_usd`            = :risk_usd
            WHERE `id` = :id
        ");

        $insertStmt = $this->pdo->prepare("
            INSERT INTO `smc_signals` (
                `symbol`, `timeframe`, `direction`, `signal_type`,
                `entry_zone_high`, `entry_zone_low`, `stop_loss`,
                `target_price`, `target_price_2`, `risk_reward`,
                `status`, `created_at`,
                `htf_daily_bias`, `htf_4h_bias`, `feat_htf_score`,
                `feat_volume_ratio`, `feat_body_pct`, `feat_htf_aligned`, `feat_fvg_atr`,
                `feat_is_discount_premium`, `feat_liquidity_swept`, `feat_displacement_score`,
                `feat_in_ote_zone`, `feat_is_killzone`, `feat_has_smt`,
                `feat_bos_body_closed`, `feat_is_unmitigated`, `feat_inducement_swept`, `feat_has_eqh_eql`,
                `confluences`,
                `funding_rate`, `open_interest`,
                `pos_size_qty`, `pos_margin_usd`, `risk_usd`,
                `ai_confidence_score`
            ) VALUES (
                :symbol, :timeframe, :direction, :signal_type,
                :entry_zone_high, :entry_zone_low, :stop_loss,
                :target_price, :target_price_2, :risk_reward,
                :status, :created_at,
                :htf_daily_bias, :htf_4h_bias, :feat_htf_score,
                :feat_volume_ratio, :feat_body_pct, :feat_htf_aligned, :feat_fvg_atr,
                :feat_is_discount_premium, :feat_liquidity_swept, :feat_displacement_score,
                :feat_in_ote_zone, :feat_is_killzone, :feat_has_smt,
                :feat_bos_body_closed, :feat_is_unmitigated, :feat_inducement_swept, :feat_has_eqh_eql,
                :confluences,
                :funding_rate, :open_interest,
                :pos_size_qty, :pos_margin_usd, :risk_usd,
                :ai_confidence_score
            )
        ");

        // Strict floor: never below 60.0%
        $minAiConfidence = max(60.0, $this->getMinAiConfidence());

        // Prepare local cache structure for decoupled high-performance live feed
        $cacheFile = __DIR__ . '/../logs/live_feed_cache.json';
        $cachedTelemetry = [
            'derivatives' => [],
            'tickers'     => [],
            'cached_at'   => date('Y-m-d H:i:s'),
        ];
        if (file_exists($cacheFile)) {
            $existingCacheRaw = @file_get_contents($cacheFile);
            if ($existingCacheRaw) {
                $decoded = json_decode($existingCacheRaw, true);
                if (is_array($decoded)) {
                    $cachedTelemetry = array_merge($cachedTelemetry, $decoded);
                    if (!isset($cachedTelemetry['derivatives'])) $cachedTelemetry['derivatives'] = [];
                    if (!isset($cachedTelemetry['tickers'])) $cachedTelemetry['tickers'] = [];
                }
            }
        }

        foreach ($pairs as $symbolIndex => $symbol) {

            try {
                // Fetch live derivatives telemetry for symbol
                $fundingRate = $this->api->getFundingRate($symbol);
                $openInterest = $this->api->getOpenInterest($symbol);

                // Fetch Multi-Timeframe Bias Matrix (1D Macro + 4H POI)
                $htfBias = $this->htfEngine->calculatePairBias($symbol);

                $latestSymbolPrice = null;
                $candidateSignals = [];

                foreach ($timeframes as $tf) {
                    $stats['combinations_scanned']++;

                    try {
                        // 1. Ingest closed Futures candles from concurrent multi-cURL batch buffer
                        $candlesKey = "{$symbol}|{$tf}";
                        $candles = $batchCandles[$candlesKey] ?? [];
                        if (empty($candles)) {
                            $candles = $this->api->getKlines($symbol, $tf, 100);
                        }
                        if (empty($candles)) {
                            continue;
                        }

                        $lastCandle = end($candles);
                        if (!empty($lastCandle['close'])) {
                            $latestSymbolPrice = (float) $lastCandle['close'];
                        }

                        // 2. Detect SMC Setups with Tier 2 Enhancements & Cross-Market SMT vs BTCUSDT
                        $pairSmt = $this->detectPairSmtDivergence($symbol, $candles, $btc15mCandles);
                        $hasSmtForSymbol = ($pairSmt['bullish_smt'] || $pairSmt['bearish_smt']) ? 1 : 0;
                        $detectedSignals = $this->detector->detectAll(
                            $candles,
                            $symbol,
                            $tf,
                            null,
                            $riskSettings['account_balance'],
                            $riskSettings['risk_per_trade_pct'],
                            $riskSettings['default_leverage'],
                            $hasSmtForSymbol
                        );

                        // 3. Screen setups through MTF Alignment & Strict AI Confidence Gatekeeper
                        foreach ($detectedSignals as $sig) {
                            $htfScore = $this->htfEngine->calculateSetupHtfScore($sig['direction'], $htfBias);
                            $sig['htf_daily_bias'] = $htfBias['daily_bias'];
                            $sig['htf_4h_bias'] = $htfBias['four_h_bias'];
                            $sig['feat_htf_score'] = $htfScore;
                            $sig['feat_htf_aligned'] = ($htfScore >= 70.0) ? 1 : 0;

                            // HARD FILTER: Discard any setup where feat_htf_score < 50.0%
                            if ($htfScore < 50.0) {
                                continue;
                            }

                            $isBullishSmtMatch = ($sig['direction'] === 'LONG' && ($pairSmt['bullish_smt'] || $smt['bullish_smt']));
                            $isBearishSmtMatch = ($sig['direction'] === 'SHORT' && ($pairSmt['bearish_smt'] || $smt['bearish_smt']));
                            $sig['feat_has_smt'] = ($isBullishSmtMatch || $isBearishSmtMatch) ? 1 : 0;
                            $sig['funding_rate'] = $fundingRate;
                            $sig['open_interest'] = $openInterest;

                            // Compute real-time AI win probability score (0.00% - 100.00%)
                            $aiConfidence = $this->computeAiConfidence($sig);
                            $sig['ai_confidence_score'] = $aiConfidence;

                            // REQUIREMENT 1: Strict Minimum AI Confidence Gatekeeper (Garbage Rejection)
                            // Strictly DROP and DO NOT save any setup where ai_score < minAiConfidence (>= 60.0%)
                            if ($aiConfidence < $minAiConfidence) {
                                continue;
                            }

                            $candidateSignals[] = $sig;
                        }

                        // 4. Update status of existing PENDING signals for this pair/timeframe
                        $updated = $this->updatePendingSignals($symbol, $tf, $candles);
                        $stats['signals_updated'] += $updated;

                    } catch (Throwable $e) {
                        $stats['errors'][] = "[{$symbol} {$tf}]: " . $e->getMessage();
                    }
                }

                // =============================================================
                // REQUIREMENT 2 & 3: Price-Zone Clustering & Active Cooldown Lock
                // =============================================================
                if (!empty($candidateSignals)) {
                    $consolidatedSetups = $this->consolidateAndSelectBestSetups($candidateSignals, 0.008);

                    foreach ($consolidatedSetups as $sig) {
                        $direction = $sig['direction'];
                        $newScore  = (float) $sig['ai_confidence_score'];

                        // Check existing active setup in same direction within 60 minutes
                        $activeStmt->execute([
                            ':symbol'    => $symbol,
                            ':direction' => $direction,
                        ]);
                        $existingActive = $activeStmt->fetch(PDO::FETCH_ASSOC);

                        if ($existingActive) {
                            $existingScore = (float) ($existingActive['ai_confidence_score'] ?? 0);

                            if ($newScore > $existingScore) {
                                // Superior institutional setup detected: Update existing record coordinates in place
                                $confluencesStr = $this->formatConfluencesForDb($sig['confluences'] ?? []);
                                $updateActiveStmt->execute([
                                    ':entry_zone_high'     => $sig['entry_zone_high'],
                                    ':entry_zone_low'      => $sig['entry_zone_low'],
                                    ':stop_loss'           => $sig['stop_loss'],
                                    ':target_price'        => $sig['target_price'],
                                    ':target_price_2'      => $sig['target_price_2'],
                                    ':risk_reward'         => $sig['risk_reward'],
                                    ':signal_type'         => $sig['signal_type'],
                                    ':timeframe'           => $sig['timeframe'],
                                    ':confluences'         => $confluencesStr,
                                    ':ai_confidence_score' => $newScore,
                                    ':pos_size_qty'        => $sig['pos_size_qty'] ?? null,
                                    ':pos_margin_usd'      => $sig['pos_margin_usd'] ?? null,
                                    ':risk_usd'            => $sig['risk_usd'] ?? null,
                                    ':id'                  => $existingActive['id'],
                                ]);
                                $stats['signals_updated']++;
                            }
                            // Else if newScore <= existingScore: discard completely (no duplicate noise)
                        } else {
                            // No active setup in 60m: Insert fresh PENDING setup
                            $sig['created_at'] = date('Y-m-d H:i:s');
                            $sig['status']     = 'PENDING';

                            $confluencesStr = $this->formatConfluencesForDb($sig['confluences'] ?? []);

                            $insertStmt->execute([
                                ':symbol'                   => $sig['symbol'],
                                ':timeframe'                => $sig['timeframe'],
                                ':direction'                => $sig['direction'],
                                ':signal_type'              => $sig['signal_type'],
                                ':entry_zone_high'          => $sig['entry_zone_high'],
                                ':entry_zone_low'           => $sig['entry_zone_low'],
                                ':stop_loss'                => $sig['stop_loss'],
                                ':target_price'             => $sig['target_price'],
                                ':target_price_2'           => $sig['target_price_2'],
                                ':risk_reward'              => $sig['risk_reward'],
                                ':status'                   => $sig['status'],
                                ':created_at'               => $sig['created_at'],
                                ':htf_daily_bias'           => $sig['htf_daily_bias'],
                                ':htf_4h_bias'              => $sig['htf_4h_bias'],
                                ':feat_htf_score'           => $sig['feat_htf_score'],
                                ':feat_volume_ratio'        => $sig['feat_volume_ratio'] ?? null,
                                ':feat_body_pct'            => $sig['feat_body_pct'] ?? null,
                                ':feat_htf_aligned'         => $sig['feat_htf_aligned'] ?? 0,
                                ':feat_fvg_atr'             => $sig['feat_fvg_atr'] ?? null,
                                ':feat_is_discount_premium' => $sig['feat_is_discount_premium'] ?? null,
                                ':feat_liquidity_swept'     => $sig['feat_liquidity_swept'] ?? 0,
                                ':feat_displacement_score'  => $sig['feat_displacement_score'] ?? null,
                                ':feat_in_ote_zone'          => $sig['feat_in_ote_zone'] ?? 0,
                                ':feat_is_killzone'          => $sig['feat_is_killzone'] ?? 0,
                                ':feat_has_smt'              => $sig['feat_has_smt'] ?? 0,
                                ':feat_bos_body_closed'      => $sig['feat_bos_body_closed'] ?? 0,
                                ':feat_is_unmitigated'       => $sig['feat_is_unmitigated'] ?? 1,
                                ':feat_inducement_swept'     => $sig['feat_inducement_swept'] ?? 0,
                                ':feat_has_eqh_eql'          => $sig['feat_has_eqh_eql'] ?? 0,
                                ':confluences'               => $confluencesStr,
                                ':funding_rate'             => $fundingRate,
                                ':open_interest'            => $openInterest,
                                ':pos_size_qty'             => $sig['pos_size_qty'] ?? null,
                                ':pos_margin_usd'           => $sig['pos_margin_usd'] ?? null,
                                ':risk_usd'                 => $sig['risk_usd'] ?? null,
                                ':ai_confidence_score'      => $newScore,
                            ]);

                            $newSignalId = (int) $this->pdo->lastInsertId();
                            $sig['id'] = $newSignalId;
                            $stats['new_signals_detected']++;
                        }
                    }
                }

PHP;

if ($isCrlf) {
    $replacementBody = str_replace("\n", "\r\n", $replacementBody);
}

$newContent = substr($content, 0, $startPos) . $replacementBody . substr($content, $endPos);

// 2. Add helper methods before the closing bracket of the class
$classEnd = "\n}\n";
if ($isCrlf) {
    $classEnd = "\r\n}\r\n";
}

$lastBracePos = strrpos($newContent, '}');
if ($lastBracePos === false) {
    die("Closing brace not found!\n");
}

$helperMethods = <<<'PHP'

    /**
     * Consolidate overlapping / adjacent candidate setups into distinct price-zone clusters,
     * select the setup with the highest AI confidence per cluster, merge other pattern names into confluences,
     * and select the single best setup per pair/direction (at most 1 per pair).
     *
     * @param array<array> $candidates High-conviction candidates for a symbol across all timeframes
     * @param float $tolerancePct Price variance threshold (default 0.008 = 0.8%)
     * @return array<array> Consolidated best setups (at most 1 per pair)
     */
    public function consolidateAndSelectBestSetups(array $candidates, float $tolerancePct = 0.008): array
    {
        if (empty($candidates)) {
            return [];
        }

        // 1. Separate candidates by direction
        $byDirection = [];
        foreach ($candidates as $cand) {
            $dir = strtoupper($cand['direction'] ?? 'LONG');
            $byDirection[$dir][] = $cand;
        }

        $bestByDirection = [];

        foreach ($byDirection as $dir => $list) {
            // Sort candidates descending by AI confidence score
            usort($list, static function ($a, $b) {
                return ($b['ai_confidence_score'] <=> $a['ai_confidence_score']);
            });

            // Cluster overlapping / adjacent setups
            $clusters = [];
            foreach ($list as $cand) {
                $candLow  = (float) ($cand['entry_zone_low'] ?? 0);
                $candHigh = (float) ($cand['entry_zone_high'] ?? 0);
                $candMid  = ($candLow + $candHigh) / 2.0;

                $matchedClusterIndex = null;
                foreach ($clusters as $idx => $cluster) {
                    $leader = $cluster['leader'];
                    $leaderLow  = (float) ($leader['entry_zone_low'] ?? 0);
                    $leaderHigh = (float) ($leader['entry_zone_high'] ?? 0);
                    $leaderMid  = ($leaderLow + $leaderHigh) / 2.0;

                    // Condition A: Entry zones overlap
                    $overlaps = (max($candLow, $leaderLow) <= min($candHigh, $leaderHigh));

                    // Condition B: Midpoint price variance <= tolerancePct (0.8%)
                    $variance = abs($candMid - $leaderMid) / max(1e-8, min($candMid, $leaderMid));

                    if ($overlaps || $variance <= $tolerancePct) {
                        $matchedClusterIndex = $idx;
                        break;
                    }
                }

                if ($matchedClusterIndex !== null) {
                    $clusters[$matchedClusterIndex]['members'][] = $cand;
                } else {
                    $clusters[] = [
                        'leader'  => $cand,
                        'members' => [$cand],
                    ];
                }
            }

            // Consolidate confluences within each cluster
            $consolidatedClusters = [];
            foreach ($clusters as $cluster) {
                $leader = $cluster['leader'];
                $confluencesList = $this->extractConfluencesList($leader['confluences'] ?? []);

                foreach ($cluster['members'] as $member) {
                    if ($member === $leader) {
                        continue;
                    }

                    // Convert overlapping pattern type into confluence tag
                    $tag = $this->patternTypeToConfluenceTag($member['signal_type'] ?? '');
                    if ($tag !== '' && !in_array($tag, $confluencesList, true)) {
                        $confluencesList[] = $tag;
                    }

                    // Import any other confluences from this member
                    $memberConfs = $this->extractConfluencesList($member['confluences'] ?? []);
                    foreach ($memberConfs as $mc) {
                        if (!in_array($mc, $confluencesList, true)) {
                            $confluencesList[] = $mc;
                        }
                    }

                    // Mark multi-timeframe confirmation if patterns span multiple timeframes
                    if (($member['timeframe'] ?? '') !== ($leader['timeframe'] ?? '')) {
                        $mtfTag = 'MTF_' . strtoupper((string)$member['timeframe']) . '_POI';
                        if (!in_array($mtfTag, $confluencesList, true)) {
                            $confluencesList[] = $mtfTag;
                        }
                    }
                }

                $leader['confluences'] = json_encode(array_values($confluencesList));
                $consolidatedClusters[] = $leader;
            }

            // Select the single highest-scoring cluster setup for this direction
            usort($consolidatedClusters, static function ($a, $b) {
                return ($b['ai_confidence_score'] <=> $a['ai_confidence_score']);
            });

            if (!empty($consolidatedClusters[0])) {
                $bestByDirection[$dir] = $consolidatedClusters[0];
            }
        }

        // To guarantee at most 1 distinct high-conviction setup per pair per scan:
        // If both LONG and SHORT candidates passed, select the one with the highest AI confidence score.
        if (count($bestByDirection) > 1) {
            usort($bestByDirection, static function ($a, $b) {
                return ($b['ai_confidence_score'] <=> $a['ai_confidence_score']);
            });
            return [$bestByDirection[0]];
        }

        return array_values($bestByDirection);
    }

    /**
     * Map a raw SMC signal type into a standard confluence tag.
     */
    private function patternTypeToConfluenceTag(string $type): string
    {
        $u = strtoupper(trim($type));
        if ($u === '') return '';
        if (str_contains($u, 'FVG')) return 'FVG_CONFLUENCE';
        if (str_contains($u, 'BPR')) return 'BPR_CONFLUENCE';
        if (str_contains($u, 'ORDER_BLOCK') || str_contains($u, '_OB')) return 'ORDER_BLOCK_CONFLUENCE';
        if (str_contains($u, 'BREAKER')) return 'BREAKER_CONFLUENCE';
        if (str_contains($u, 'IDM') || str_contains($u, 'INDUCEMENT')) return 'IDM_CONFLUENCE';
        if (str_contains($u, 'EQH') || str_contains($u, 'EQL')) return 'EQH_EQL_CONFLUENCE';
        if (str_contains($u, 'SWEEP') || str_contains($u, 'LIQUIDITY')) return 'LIQUIDITY_SWEEP_CONFLUENCE';
        if (str_contains($u, 'CHOCH')) return 'CHOCH_CONFLUENCE';
        if (str_contains($u, 'BOS')) return 'BOS_CONFLUENCE';
        return $u . '_CONFLUENCE';
    }

    /**
     * Extract a clean array of string confluences from array, json, or comma-separated string.
     *
     * @param mixed $confluences
     * @return array<string>
     */
    private function extractConfluencesList($confluences): array
    {
        if (empty($confluences)) {
            return [];
        }
        if (is_array($confluences)) {
            return array_values(array_filter(array_map('strval', $confluences)));
        }
        if (is_string($confluences)) {
            $decoded = json_decode($confluences, true);
            if (is_array($decoded)) {
                return array_values(array_filter(array_map('strval', $decoded)));
            }
            $parts = explode(',', $confluences);
            return array_values(array_filter(array_map('trim', $parts)));
        }
        return [];
    }

    /**
     * Format and fit confluences array into smc_signals varchar(255) column safely.
     */
    private function formatConfluencesForDb($confluences): ?string
    {
        $list = $this->extractConfluencesList($confluences);
        if (empty($list)) {
            return null;
        }

        $json = json_encode(array_values($list));
        if ($json === false) {
            return null;
        }

        // varchar(255) safety boundary
        while (strlen($json) > 250 && count($list) > 1) {
            array_pop($list);
            $json = json_encode(array_values($list));
        }

        return $json;
    }
PHP;

if ($isCrlf) {
    $helperMethods = str_replace("\n", "\r\n", $helperMethods);
}

$finalContent = substr($newContent, 0, $lastBracePos) . $helperMethods . "\n}\n";

file_put_contents($file, $finalContent);
echo "signal_processor.php patched successfully! New length: " . strlen($finalContent) . "\n";


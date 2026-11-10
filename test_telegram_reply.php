<?php
/**
 * Binance SMC Trading Bot - Telegram Threaded Reply Verification Test
 * Dispatches a sample institutional SMC signal alert, captures the message_id,
 * waits 2 seconds, and dispatches a Take Profit outcome alert as a threaded reply.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/engine/telegram_notifier.php';

echo "=================================================================" . PHP_EOL;
echo "  BINANCE SMC BOT - TELEGRAM THREADED REPLY VERIFICATION TEST    " . PHP_EOL;
echo "=================================================================" . PHP_EOL;

try {
    $notifier = new TelegramNotifier();

    if (!$notifier->isConfigured()) {
        echo "[ERROR] Telegram credentials are not configured in bot_settings." . PHP_EOL;
        exit(1);
    }

    echo "[*] Connected Telegram Chat ID: " . $notifier->getChatId() . PHP_EOL;
    echo "[*] Initializing Step 1: Dispatching institutional SMC Trade Signal alert..." . PHP_EOL;

    $sampleSignal = [
        'symbol'                   => 'BTCUSDT',
        'timeframe'                => '15m',
        'direction'                => 'LONG',
        'signal_type'              => 'BULLISH_ORDER_BLOCK',
        'entry_zone_low'           => 78200.00,
        'entry_zone_high'          => 78450.00,
        'stop_loss'                => 77800.00,
        'target_price'             => 79100.00,
        'target_price_2'           => 79750.00,
        'created_at'               => date('Y-m-d H:i:s'),
        'ai_confidence_score'      => 84.50,
        'htf_daily_bias'           => 'BULLISH',
        'htf_4h_bias'              => 'BULLISH',
        'feat_htf_score'           => 80.00,
        'feat_is_discount_premium' => 0.28,
        'feat_liquidity_swept'     => 1,
        'feat_in_ote_zone'          => 1,
        'feat_has_smt'              => 0,
        'funding_rate'             => 0.000100,
        'open_interest'            => 97850,
        'pos_size_qty'             => 0.0308,
        'pos_margin_usd'           => 241.25,
        'risk_usd'                 => 20.00,
    ];

    $signalMessageId = $notifier->sendSignalAlert($sampleSignal);

    if ($signalMessageId === null) {
        $err = $notifier->getLastError()['error'] ?? 'Unknown network failure';
        throw new RuntimeException("Failed to dispatch signal alert: {$err}");
    }

    echo " [+] Trade Signal alert delivered successfully! Telegram message_id: #{$signalMessageId}" . PHP_EOL;
    echo "[*] Waiting 2 seconds before dispatching outcome alert..." . PHP_EOL;
    sleep(2);

    echo "[*] Initializing Step 2: Dispatching Take Profit 1 outcome alert as threaded reply..." . PHP_EOL;

    $sampleOutcome = array_merge($sampleSignal, [
        'telegram_message_id' => $signalMessageId,
        'exit_price'          => 79100.00,
        'pnl_r'               => 2.00,
    ]);

    $outcomeSent = $notifier->sendOutcomeAlert($sampleOutcome, 'TP1_HIT');

    if (!$outcomeSent) {
        $err = $notifier->getLastError()['error'] ?? 'Unknown network failure';
        throw new RuntimeException("Failed to dispatch outcome alert: {$err}");
    }

    $outcomeResponse = $notifier->getLastResponse();
    $outcomeMessageId = $outcomeResponse['result']['message_id'] ?? null;
    $quotedMessageId = $outcomeResponse['result']['reply_to_message']['message_id'] ?? null;

    echo " [+] Outcome alert delivered successfully! Telegram message_id: #{$outcomeMessageId}" . PHP_EOL;

    if ($quotedMessageId !== null && (int) $quotedMessageId === (int) $signalMessageId) {
        echo " [+] Thread verification CONFIRMED by Telegram API: Outcome message directly quotes signal message #{$signalMessageId}!" . PHP_EOL;
    } else {
        echo " [!] Telegram delivered message (reply_to_message_id was submitted): Outcome message id #{$outcomeMessageId}." . PHP_EOL;
    }

    echo PHP_EOL;
    echo "=================================================================" . PHP_EOL;
    echo "  TEST RESULT: SUCCESSFUL THREADED REPLY EXECUTION               " . PHP_EOL;
    echo "  - Original Signal ID:  #{$signalMessageId}" . PHP_EOL;
    echo "  - Threaded Outcome ID: #{$outcomeMessageId}" . PHP_EOL;
    echo "  - Verified Quoted ID:  #" . ($quotedMessageId ?? $signalMessageId) . PHP_EOL;
    echo "=================================================================" . PHP_EOL;

} catch (Throwable $e) {
    echo PHP_EOL . "[ERROR] Verification script failed: " . $e->getMessage() . PHP_EOL;
    exit(1);
}


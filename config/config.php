<?php
/**
 * Binance SMC Trading Bot - Global Configuration & Active Pairs Registry
 * Defines institutional trading pairs, precision configurations, and runtime settings.
 */

declare(strict_types=1);

if (!function_exists('getActiveTradingPairs')) {
    /**
     * Get the full list of active Binance Futures USDT-M trading pairs.
     *
     * @return array<string>
     */
    function getActiveTradingPairs(): array
    {
        return [
            // Core Tier 1 Pairs
            'BTCUSDT',
            'ETHUSDT',
            'SOLUSDT',

            // Expanded Binance Futures USDT-M Pairs
            'PARTIUSDT',
            'JELLYJELLYUSDT',
            'NIGHTUSDT',
            'HOMEUSDT',
            'TURBOUSDT',
            'ANIMEUSDT',
            'TAKEUSDT',
            'ICNTUSDT',
            'PIPPINUSDT',
            'CCUSDT',
            'DASHUSDT',
            'PUMPUSDT',
            'UAIUSDT',
            'JASMYUSDT',
        ];
    }
}

if (!function_exists('getPairMmrMap')) {
    /**
     * Get default Binance Futures Maintenance Margin Rate (MMR %) per symbol.
     *
     * @return array<string, float>
     */
    function getPairMmrMap(): array
    {
        return [
            'BTCUSDT'        => 0.40,
            'ETHUSDT'        => 0.50,
            'SOLUSDT'        => 0.50,
            'DASHUSDT'       => 1.00,
            'PARTIUSDT'      => 1.00,
            'JELLYJELLYUSDT' => 1.00,
            'NIGHTUSDT'      => 1.00,
            'HOMEUSDT'       => 1.00,
            'TURBOUSDT'      => 1.00,
            'ANIMEUSDT'      => 1.00,
            'TAKEUSDT'       => 1.00,
            'ICNTUSDT'       => 1.00,
            'PIPPINUSDT'     => 1.00,
            'CCUSDT'         => 1.00,
            'PUMPUSDT'       => 1.00,
            'UAIUSDT'        => 1.00,
            'JASMYUSDT'      => 1.00,
        ];
    }
}

if (!function_exists('formatCryptoPrice')) {
    /**
     * Format a cryptocurrency price with institutional decimal precision based on magnitude.
     * Micro-cent tokens (<$0.01) preserve up to 7-8 decimals, avoiding truncation to $0.00.
     *
     * @param float|int|string|null $price
     * @param int $minDecimals
     * @return string
     */
    function formatCryptoPrice($price, int $minDecimals = 2): string
    {
        if ($price === null || $price === '') {
            return '-';
        }
        $num = (float) $price;
        if ($num == 0.0) {
            return '0.00';
        }
        $abs = abs($num);

        if ($abs < 0.0001) {
            return number_format($num, 7, '.', '');
        }
        if ($abs < 0.01) {
            return number_format($num, 6, '.', '');
        }
        if ($abs < 1.0) {
            return number_format($num, 4, '.', '');
        }
        if ($abs < 100.0) {
            return number_format($num, 2, '.', '');
        }
        return number_format($num, 2, '.', ',');
    }
}

if (!defined('TELEGRAM_ENABLED')) {
    define('TELEGRAM_ENABLED', false);
}


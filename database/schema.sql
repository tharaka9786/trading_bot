-- Binance USDT-M Futures SMC Technical Analysis Bot Database Schema
-- Character set: utf8mb4

CREATE DATABASE IF NOT EXISTS `binance_smc_bot`
    DEFAULT CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `binance_smc_bot`;

-- Table: smc_signals
-- Tracks detected Smart Money Concepts Futures trade setups, outcome performance, and ML features
CREATE TABLE IF NOT EXISTS `smc_signals` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `symbol` VARCHAR(20) NOT NULL COMMENT 'e.g. BTCUSDT, ETHUSDT, SOLUSDT',
    `timeframe` VARCHAR(10) NOT NULL COMMENT 'e.g. 15m, 1h, 4h',
    `direction` ENUM('LONG', 'SHORT') NOT NULL,
    `signal_type` VARCHAR(40) NOT NULL COMMENT 'BULLISH_FVG, BEARISH_FVG, BULLISH_OB, BEARISH_OB, BOS_LONG, BOS_SHORT, CHOCH_REVERSAL, LIQUIDITY_SWEEP_SSL, LIQUIDITY_SWEEP_BSL',
    `entry_zone_high` DECIMAL(18, 8) NOT NULL,
    `entry_zone_low` DECIMAL(18, 8) NOT NULL,
    `stop_loss` DECIMAL(18, 8) NOT NULL,
    `target_price` DECIMAL(18, 8) NOT NULL COMMENT 'TP1 (1:2 RR)',
    `target_price_2` DECIMAL(18, 8) NULL COMMENT 'TP2 (1:3 RR)',
    `risk_reward` DECIMAL(4, 2) NOT NULL DEFAULT 2.00,
    `status` ENUM('PENDING', 'TRIGGERED', 'INVALIDATED') NOT NULL DEFAULT 'PENDING',
    `outcome` ENUM('NONE', 'ACTIVE', 'TP1_HIT', 'TP2_HIT', 'SL_HIT', 'EXPIRED') NOT NULL DEFAULT 'NONE',
    `exit_price` DECIMAL(18, 8) NULL,
    `pnl_r` DECIMAL(5, 2) NOT NULL DEFAULT 0.00,
    `feat_volume_ratio` DECIMAL(8, 4) NULL,
    `feat_body_pct` DECIMAL(5, 4) NULL,
    `feat_htf_aligned` TINYINT(1) NOT NULL DEFAULT 0,
    `feat_fvg_atr` DECIMAL(8, 4) NULL,
    `feat_is_discount_premium` DECIMAL(5, 4) NULL COMMENT '0.0000=Deep Discount, 1.0000=Extreme Premium',
    `feat_liquidity_swept` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 if BSL/SSL swept prior to setup',
    `feat_displacement_score` DECIMAL(5, 4) NULL COMMENT 'Combined volume & body expansion score 0-1',
    `pos_size_qty` DECIMAL(18, 6) NULL COMMENT 'Position quantity in coins',
    `pos_margin_usd` DECIMAL(14, 2) NULL COMMENT 'Required initial margin at leverage in USD',
    `risk_usd` DECIMAL(10, 2) NULL COMMENT 'Pre-defined dollar risk',
    `feat_in_ote_zone` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 if within 0.618-0.786 Fibonacci OTE zone',
    `feat_is_killzone` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 if formed in London or NY AM ICT Killzone',
    `feat_has_smt` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 if SMT divergence confirmed',
    `feat_bos_body_closed` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 if BOS candle body strictly closed beyond swing pivot',
    `feat_is_unmitigated` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 if zone is fresh and unmitigated prior to entry',
    `feat_inducement_swept` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 if internal inducement pullback was swept before entry',
    `feat_has_eqh_eql` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 if Equal Highs or Equal Lows formed within 0.05% tolerance',
    `htf_daily_bias` ENUM('BULLISH', 'BEARISH', 'NEUTRAL') NOT NULL DEFAULT 'NEUTRAL' COMMENT '1D Macro Bias',
    `htf_4h_bias` ENUM('BULLISH', 'BEARISH', 'NEUTRAL') NOT NULL DEFAULT 'NEUTRAL' COMMENT '4H Intermediate POI Bias',
    `feat_htf_score` DECIMAL(5, 2) NOT NULL DEFAULT 50.00 COMMENT 'Composite HTF Alignment Score (0.00 - 100.00)',
    `funding_rate` DECIMAL(10, 6) NULL COMMENT 'Binance Futures funding rate',
    `open_interest` DECIMAL(20, 2) NULL COMMENT 'Binance Futures open interest contracts',
    `ai_confidence_score` DECIMAL(5, 2) NULL,
    `telegram_message_id` BIGINT NULL COMMENT 'Telegram message ID for threaded reply alerts',
    `triggered_at` TIMESTAMP NULL DEFAULT NULL,
    `closed_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_symbol_tf` (`symbol`, `timeframe`),
    INDEX `idx_direction` (`direction`),
    INDEX `idx_status` (`status`),
    INDEX `idx_outcome` (`outcome`),
    INDEX `idx_confidence` (`ai_confidence_score`),
    INDEX `idx_tg_msg_id` (`telegram_message_id`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: economic_calendar
-- Stores high-impact macroeconomic events (USD FOMC, CPI, NFP, PPI) for volatility protection
CREATE TABLE IF NOT EXISTS `economic_calendar` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `country` VARCHAR(10) NOT NULL DEFAULT 'USD',
    `impact` ENUM('High', 'Medium', 'Low', 'Holiday') NOT NULL,
    `event_time` TIMESTAMP NOT NULL,
    `forecast` VARCHAR(50) NULL,
    `previous` VARCHAR(50) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_event_unique` (`title`, `country`, `event_time`),
    INDEX `idx_event_time` (`event_time`, `impact`, `country`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: bot_settings
-- Key-value configuration storage for trading pairs, timeframes, and credentials
CREATE TABLE IF NOT EXISTS `bot_settings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `setting_key` VARCHAR(50) NOT NULL UNIQUE,
    `setting_value` TEXT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed default bot configuration
INSERT INTO `bot_settings` (`setting_key`, `setting_value`) VALUES
    ('active_pairs', 'BTCUSDT,ETHUSDT,SOLUSDT,PARTIUSDT,JELLYJELLYUSDT,NIGHTUSDT,HOMEUSDT,TURBOUSDT,ANIMEUSDT,TAKEUSDT,ICNTUSDT,PIPPINUSDT,CCUSDT,DASHUSDT,PUMPUSDT,UAIUSDT,JASMYUSDT'),
    ('timeframes', '15m,1h'),
    ('telegram_token', ''),
    ('telegram_chat_id', ''),
    ('min_ai_confidence', '60.00'),
    ('account_balance', '2000.00'),
    ('risk_per_trade_pct', '1.0'),
    ('default_leverage', '10'),
    ('auto_retrain_enabled', '1'),
    ('retrain_batch_size', '30'),
    ('trades_since_last_retrain', '0'),
    ('model_generation', 'v4.0'),
    ('consecutive_sl_count', '0'),
    ('drawdown_defense_active', '0'),
    ('drawdown_trades_remaining', '0'),
    ('news_filter_enabled', '1'),
    ('news_buffer_before_mins', '30'),
    ('news_buffer_after_mins', '30'),
    ('is_news_lockout_active', '0'),
    ('active_news_event_name', ''),
    ('last_news_sync_time', '')
ON DUPLICATE KEY UPDATE `setting_key` = VALUES(`setting_key`);

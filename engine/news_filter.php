<?php
/**
 * Binance SMC Trading Bot - High-Impact News & Macroeconomic Volatility Filter
 * Protects automated futures trades from non-farm payrolls (NFP), FOMC rate decisions,
 * CPI inflation reports, and high-impact macroeconomic liquidity sweeps.
 *
 * Source: ForexFactory Economic Calendar Weekly API Feed
 * Timezone: Asia/Colombo (UTC+05:30)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

class NewsFilter
{
    private const FEED_URL = 'https://nfs.faireconomy.media/ff_calendar_thisweek.json';
    private const CACHE_TTL_SECONDS = 14400; // 4 Hours cache

    private PDO $pdo;
    private string $cacheFile;

    /**
     * @param PDO|null $pdo Database connection
     * @param string|null $cacheFile Custom cache file path for unit testing/mocking
     */
    public function __construct(?PDO $pdo = null, ?string $cacheFile = null)
    {
        $this->pdo = $pdo ?? getDbConnection(true);
        $this->cacheFile = $cacheFile ?? (__DIR__ . '/../logs/news_calendar_cache.json');

        $cacheDir = dirname($this->cacheFile);
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
    }

    /**
     * Synchronize weekly calendar events with ForexFactory.
     * Caches feed to disk for 4 hours to avoid rate limits during continuous cron loops.
     *
     * @param bool $forceRefresh Bypass disk cache if true
     * @return array Synced high-impact USD events
     */
    public function syncWeeklyCalendar(bool $forceRefresh = false): array
    {
        try {
            $jsonData = null;
            $isFromCache = false;

            // Check if cache file exists and is fresh (< 4 hours)
            if (!$forceRefresh && file_exists($this->cacheFile) && (time() - filemtime($this->cacheFile)) < self::CACHE_TTL_SECONDS) {
                $cachedContent = @file_get_contents($this->cacheFile);
                if (!empty($cachedContent)) {
                    $jsonData = $cachedContent;
                    $isFromCache = true;
                }
            }

            // Fetch from external API if not in cache or forced
            if ($jsonData === null) {
                $jsonData = $this->fetchFeedWithCurl(self::FEED_URL);
                if ($jsonData !== null) {
                    @file_put_contents($this->cacheFile, $jsonData);
                }
            }

            if ($jsonData === null) {
                // If API failed and cache file exists even if expired, use as fallback
                if (file_exists($this->cacheFile)) {
                    $jsonData = @file_get_contents($this->cacheFile);
                }
            }

            if (empty($jsonData)) {
                return [];
            }

            $events = json_decode($jsonData, true);
            if (!is_array($events)) {
                return [];
            }

            $syncedEvents = [];
            $upsertStmt = $this->pdo->prepare("
                INSERT INTO `economic_calendar` (`title`, `country`, `impact`, `event_time`, `forecast`, `previous`)
                VALUES (:title, :country, :impact, :event_time, :forecast, :previous)
                ON DUPLICATE KEY UPDATE
                    `forecast` = VALUES(`forecast`),
                    `previous` = VALUES(`previous`)
            ");

            $colomboTz = new DateTimeZone('Asia/Colombo');

            foreach ($events as $item) {
                $country = trim((string)($item['country'] ?? ''));
                $impact  = trim((string)($item['impact'] ?? ''));

                // Strict Filter: High-impact USD macroeconomic events only
                if (strcasecmp($country, 'USD') !== 0 || strcasecmp($impact, 'High') !== 0) {
                    continue;
                }

                $rawDate = (string)($item['date'] ?? '');
                if (empty($rawDate)) {
                    continue;
                }

                try {
                    $dt = new DateTime($rawDate);
                    $dt->setTimezone($colomboTz);
                    $eventTimeColombo = $dt->format('Y-m-d H:i:s');
                } catch (Throwable $e) {
                    continue;
                }

                $title    = trim((string)($item['title'] ?? 'USD High-Impact Event'));
                $forecast = isset($item['forecast']) && $item['forecast'] !== '' ? (string)$item['forecast'] : null;
                $previous = isset($item['previous']) && $item['previous'] !== '' ? (string)$item['previous'] : null;

                $upsertStmt->execute([
                    ':title'      => $title,
                    ':country'    => 'USD',
                    ':impact'     => 'High',
                    ':event_time' => $eventTimeColombo,
                    ':forecast'   => $forecast,
                    ':previous'   => $previous,
                ]);

                $syncedEvents[] = [
                    'title'      => $title,
                    'country'    => 'USD',
                    'impact'     => 'High',
                    'event_time' => $eventTimeColombo,
                    'forecast'   => $forecast,
                    'previous'   => $previous,
                ];
            }

            // Update last_news_sync_time in bot_settings
            $nowColombo = (new DateTime('now', $colomboTz))->format('Y-m-d H:i:s');
            $this->updateSetting('last_news_sync_time', $nowColombo);

            return $syncedEvents;
        } catch (Throwable $e) {
            error_log("[NewsFilter::syncWeeklyCalendar] Non-blocking error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Check if current market time is currently locked out by a High-Impact news event.
     * Window: [event_time - news_buffer_before_mins] <= now <= [event_time + news_buffer_after_mins]
     *
     * @param int|null $customTimestamp Optional simulated timestamp for testing
     * @return array{
     *     lockout: bool,
     *     reason: string,
     *     event: ?array,
     *     buffer_before?: int,
     *     buffer_after?: int,
     *     mins_remaining?: int
     * }
     */
    public function checkNewsLockout(?int $customTimestamp = null): array
    {
        $enabled = (int)$this->getSetting('news_filter_enabled', '1');
        if ($enabled === 0) {
            $this->updateSetting('is_news_lockout_active', '0');
            $this->updateSetting('active_news_event_name', '');
            return [
                'lockout' => false,
                'reason'  => 'Macroeconomic news filter disabled in bot settings',
                'event'   => null,
            ];
        }

        $bufferBefore = (int)$this->getSetting('news_buffer_before_mins', '30');
        $bufferAfter  = (int)$this->getSetting('news_buffer_after_mins', '30');

        $nowTs = $customTimestamp ?? time();
        $colomboTz = new DateTimeZone('Asia/Colombo');
        
        // Window: [event_time - bufferBefore] <= now <= [event_time + bufferAfter]
        // Equivalent to: [now - bufferAfter] <= event_time <= [now + bufferBefore]
        $minEventTime = (new DateTime('@' . ($nowTs - ($bufferAfter * 60))))->setTimezone($colomboTz)->format('Y-m-d H:i:s');
        $maxEventTime = (new DateTime('@' . ($nowTs + ($bufferBefore * 60))))->setTimezone($colomboTz)->format('Y-m-d H:i:s');

        // Query active lockout events using indexed event_time range
        $stmt = $this->pdo->prepare("
            SELECT * FROM `economic_calendar`
            WHERE `country` = 'USD'
              AND `impact` = 'High'
              AND `event_time` >= :min_time
              AND `event_time` <= :max_time
            ORDER BY `event_time` ASC
            LIMIT 1
        ");
        $stmt->execute([
            ':min_time' => $minEventTime,
            ':max_time' => $maxEventTime,
        ]);

        $activeEvent = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($activeEvent) {
            $eventTs = (new DateTime($activeEvent['event_time'], $colomboTz))->getTimestamp();
            $eventEndTs = $eventTs + ($bufferAfter * 60);
            $minsRemaining = max(0, (int) ceil(($eventEndTs - $nowTs) / 60));

            $this->updateSetting('is_news_lockout_active', '1');
            $this->updateSetting('active_news_event_name', (string)$activeEvent['title']);

            return [
                'lockout'        => true,
                'reason'         => "Active news lockout for '{$activeEvent['title']}' ({$minsRemaining}m remaining)",
                'event'          => $activeEvent,
                'buffer_before'  => $bufferBefore,
                'buffer_after'   => $bufferAfter,
                'mins_remaining' => $minsRemaining,
            ];
        }

        // Outside all news lockout windows
        $prevLockout = (int)$this->getSetting('is_news_lockout_active', '0');
        if ($prevLockout === 1) {
            $this->updateSetting('is_news_lockout_active', '0');
            $this->updateSetting('active_news_event_name', '');
        }

        return [
            'lockout' => false,
            'reason'  => 'Clear of high-impact macroeconomic news volatility windows',
            'event'   => null,
        ];
    }

    /**
     * Get upcoming High-Impact USD economic events.
     *
     * @param int $limit Max records to return
     * @return array
     */
    public function getUpcomingEvents(int $limit = 5): array
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM `economic_calendar`
            WHERE `country` = 'USD'
              AND `impact` = 'High'
              AND `event_time` >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
            ORDER BY `event_time` ASC
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get all High-Impact USD economic events scheduled for today (Asia/Colombo).
     *
     * @return array
     */
    public function getTodaysEvents(): array
    {
        $stmt = $this->pdo->query("
            SELECT * FROM `economic_calendar`
            WHERE `country` = 'USD'
              AND `impact` = 'High'
              AND DATE(`event_time`) = CURDATE()
            ORDER BY `event_time` ASC
        ");

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Helper to read a bot setting value.
     */
    public function getSetting(string $key, string $default = ''): string
    {
        $stmt = $this->pdo->prepare("SELECT `setting_value` FROM `bot_settings` WHERE `setting_key` = :key LIMIT 1");
        $stmt->execute([':key' => $key]);
        $val = $stmt->fetchColumn();
        return ($val !== false && $val !== null) ? (string)$val : $default;
    }

    /**
     * Helper to update or insert a bot setting.
     */
    public function updateSetting(string $key, string $val): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `bot_settings` (`setting_key`, `setting_value`)
            VALUES (:key, :val)
            ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
        ");
        $stmt->execute([':key' => $key, ':val' => $val]);
    }

    /**
     * Fetch feed via cURL with automatic SSL fallback.
     */
    /**
     * Fetch feed via cURL with automatic SSL fallback and strict non-blocking timeouts.
     */
    private function fetchFeedWithCurl(string $url): ?string
    {
        try {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $response = curl_exec($ch);
            $errno = curl_errno($ch);
            curl_close($ch);

            if ($response === false || $errno !== 0) {
                // Fallback for Windows/WAMP SSL certificate authority issues
                $ch = curl_init();
                curl_setopt_array($ch, [
                    CURLOPT_URL            => $url,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 5,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => 0,
                ]);
                $response = curl_exec($ch);
                curl_close($ch);
            }

            return is_string($response) && !empty($response) ? $response : null;
        } catch (Throwable $e) {
            return null;
        }
    }
}

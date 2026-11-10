<?php
/**
 * Binance SMC Trading Bot - Database Connection & Global Configuration
 * Standardized on Sri Lanka Standard Time (Asia/Colombo - UTC+05:30)
 * Configured for WAMP Server default settings.
 */

// Global Timezone Standardization
date_default_timezone_set('Asia/Colombo');

// Database Configuration Constants
defined('DB_HOST')     || define('DB_HOST', '127.0.0.1');
defined('DB_PORT')     || define('DB_PORT', '3306');
defined('DB_NAME')     || define('DB_NAME', 'binance_smc_bot');
defined('DB_USER')     || define('DB_USER', 'root');
defined('DB_PASS')     || define('DB_PASS', '');
defined('DB_CHARSET')  || define('DB_CHARSET', 'utf8mb4');

/**
 * Convert millisecond timestamp to Asia/Colombo formatted string.
 */
function formatToColomboTime(int|float $ms): string
{
    $sec = sprintf('%.3f', $ms / 1000);
    $dt = DateTime::createFromFormat('U.u', $sec);
    if ($dt === false) {
        $dt = new DateTime('@' . (int) ($ms / 1000));
    }
    $dt->setTimezone(new DateTimeZone('Asia/Colombo'));
    return $dt->format('Y-m-d H:i:s');
}

/**
 * Detect the working Python binary path on Windows / Linux systems.
 */
function getPythonBinary(): string
{
    $candidates = [
        'C:\\Users\\thara\\AppData\\Local\\Programs\\Python\\Python312\\python.exe',
        'python',
        'py',
        'C:\\Python312\\python.exe',
        'C:\\Python311\\python.exe',
    ];

    foreach ($candidates as $bin) {
        if (@file_exists($bin)) {
            return $bin;
        }
    }

    return 'python';
}

/**
 * Returns a PDO connection instance.
 *
 * @param bool $selectDatabase Whether to select DB_NAME immediately
 * @return PDO
 * @throws PDOException
 */
function getDbConnection(bool $selectDatabase = true): PDO
{
    static $cachedPdo = null;

    if ($cachedPdo !== null && $selectDatabase) {
        return $cachedPdo;
    }

    $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";charset=" . DB_CHARSET;
    if ($selectDatabase) {
        $dsn .= ";dbname=" . DB_NAME;
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 5,
    ];

    $pdoInstance = new PDO($dsn, DB_USER, DB_PASS, $options);
    $pdoInstance->exec("SET time_zone = '+05:30';");

    if ($selectDatabase) {
        $cachedPdo = $pdoInstance;
    }

    return $pdoInstance;
}

// Automatically initialize $pdo for scripts requiring this file
try {
    $pdo = getDbConnection(true);
} catch (PDOException $e) {
    // If the database does not exist yet (before setup.php runs), allow the file to be included
    // without crashing non-database setup scripts if DB_NAME isn't ready.
    $pdo = null;
    $dbConnectionError = $e->getMessage();
}

return $pdo;


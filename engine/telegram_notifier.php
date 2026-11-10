<?php
/**
 * Binance SMC Trading Bot - Telegram Notifier Module (DEPRECATED & DEACTIVATED)
 *
 * @deprecated Telegram notifications have been deactivated in favor of
 * HTML5 Desktop Notifications (Web Notifications API) and synthesized Web Audio chimes.
 * All dispatch methods are stubbed to return immediately with zero external network overhead.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

class TelegramNotifier
{
    private ?string $token = null;
    private ?string $chatId = null;
    private int $timeout = 1;
    private bool $allowInsecureLocalSsl = true;
    private ?array $lastError = null;
    private ?array $lastResponse = null;

    /**
     * Stubbed Constructor.
     */
    public function __construct(
        ?string $token = null,
        ?string $chatId = null,
        ?PDO $pdo = null,
        int $timeout = 1,
        bool $allowInsecureLocalSsl = true
    ) {
        $this->token = null;
        $this->chatId = null;
    }

    /**
     * Always returns false to indicate Telegram notifications are deactivated.
     */
    public function isConfigured(): bool
    {
        return false;
    }

    public function getToken(): ?string
    {
        return null;
    }

    public function getChatId(): ?string
    {
        return null;
    }

    public function getLastError(): ?array
    {
        return null;
    }

    public function getLastResponse(): ?array
    {
        return ['ok' => true, 'result' => ['message_id' => 1]];
    }

    public function getLastMessageId(): ?int
    {
        return null;
    }

    /**
     * Stubbed sendMessage: Returns true immediately with 0 network calls.
     */
    public function sendMessage(string $message, ?int $replyToMessageId = null): bool
    {
        return true;
    }

    /**
     * Stubbed sendSignalAlert: Returns null immediately with 0 network calls.
     */
    public function sendSignalAlert(array $signal): ?int
    {
        return null;
    }

    /**
     * Stubbed sendOutcomeAlert: Returns true immediately with 0 network calls.
     */
    public function sendOutcomeAlert(array $trade, string $outcome): bool
    {
        return true;
    }

    /**
     * Stubbed sendNewsLockoutAlert: Returns true immediately with 0 network calls.
     */
    public function sendNewsLockoutAlert(array $event, bool $isEntering, int $bufferMins = 30): bool
    {
        return true;
    }

    /**
     * Stubbed sendDrawdownDefenseAlert: Returns true immediately with 0 network calls.
     */
    public function sendDrawdownDefenseAlert(bool $activated, int $consecutiveSl, float $newRiskPct, float $newConfidence): bool
    {
        return true;
    }

    /**
     * Stubbed cURL executor.
     */
    public function executeCurl(string $url, array $payload): bool
    {
        return true;
    }
}

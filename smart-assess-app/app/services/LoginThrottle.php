<?php
declare(strict_types=1);

/**
 * Limits password guessing on the client and internal sign-in forms.
 *
 * - One account: after 5 failed sign-ins in 15 minutes, the account is locked
 *   for the rest of that window. Even the correct password is refused until
 *   then, so a guessing tool cannot tell when it found the password.
 * - One connection (IP address): after 20 failed sign-ins in 15 minutes, every
 *   sign-in from it is refused for the rest of that window, so one attacker
 *   cannot try a few passwords on many accounts.
 *
 * Failures are counted in request_draft_rate (hashed keys, pruned after a day
 * by the draft cleanup), so no new table or migration is needed. A successful
 * sign-in clears that account's failures. Every failure and lockout is written
 * to the PHP error log (no password, the username only as a short hash).
 */
final class LoginThrottle
{
    public const WINDOW_MINUTES = 15;
    public const ACCOUNT_LIMIT = 5;
    public const IP_LIMIT = 20;

    public const LOCKED_MESSAGE = 'Too many failed sign-in attempts. For your security, sign-in is locked for 15 minutes. Try again later.';

    private const ACCOUNT_BUCKET = 'login_account';
    private const IP_BUCKET = 'login_ip';

    public function __construct(private PDO $pdo, private string $ipAddress)
    {
    }

    /** Throws 429 when this account or this connection is locked. Call before checking the password. */
    public function assertAllowed(string $portal, string $login): void
    {
        $accountLocked = $this->failures(self::ACCOUNT_BUCKET, $this->accountKey($portal, $login)) >= self::ACCOUNT_LIMIT;
        $ipLocked = $this->failures(self::IP_BUCKET, $this->ipKey()) >= self::IP_LIMIT;
        if ($accountLocked || $ipLocked) {
            error_log('[SMART_ASSESS_LOGIN] Locked ' . $portal . ' sign-in refused (' . ($accountLocked ? 'account' : 'connection')
                . ' ' . substr($this->accountKey($portal, $login), 0, 12) . ', ip ' . $this->ipAddress . ').');
            throw new SaHttpException(429, self::LOCKED_MESSAGE, 'login_locked');
        }
    }

    /** Records one failed sign-in for this account and this connection. */
    public function recordFailure(string $portal, string $login): void
    {
        $insert = $this->pdo->prepare('INSERT INTO request_draft_rate (client_hash, bucket) VALUES (:c, :b)');
        $insert->execute(['c' => $this->accountKey($portal, $login), 'b' => self::ACCOUNT_BUCKET]);
        $insert->execute(['c' => $this->ipKey(), 'b' => self::IP_BUCKET]);
        error_log('[SMART_ASSESS_LOGIN] Failed ' . $portal . ' sign-in (account ' . substr($this->accountKey($portal, $login), 0, 12)
            . ', ip ' . $this->ipAddress . ').');
    }

    /** Clears this account's failures after a successful sign-in. */
    public function recordSuccess(string $portal, string $login): void
    {
        $this->pdo->prepare('DELETE FROM request_draft_rate WHERE client_hash = :c AND bucket = :b')
            ->execute(['c' => $this->accountKey($portal, $login), 'b' => self::ACCOUNT_BUCKET]);
    }

    private function failures(string $bucket, string $key): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM request_draft_rate
             WHERE client_hash = :c AND bucket = :b AND created_at > DATE_SUB(NOW(), INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE)'
        );
        $stmt->execute(['c' => $key, 'b' => $bucket]);
        return (int) $stmt->fetchColumn();
    }

    private function accountKey(string $portal, string $login): string
    {
        return hash('sha256', 'smart-assess-login-account|' . $portal . '|' . mb_strtolower(trim($login), 'UTF-8'));
    }

    private function ipKey(): string
    {
        return hash('sha256', 'smart-assess-login-ip|' . $this->ipAddress);
    }
}

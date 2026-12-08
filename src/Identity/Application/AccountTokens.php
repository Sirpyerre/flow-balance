<?php

declare(strict_types=1);

namespace FlowBalance\Identity\Application;

use PDO;

/** Single-use, expiring account links. Only the SHA-256 of a token is stored (design D1, D2). */
final readonly class AccountTokens
{
    public const EMAIL_VERIFICATION = 'email_verification';
    public const PASSWORD_RESET = 'password_reset';
    private const LIFETIME = [self::EMAIL_VERIFICATION => 86400, self::PASSWORD_RESET => 3600];
    private const MINIMUM_GAP_SECONDS = 60;
    private const HOURLY_LIMIT = 5;

    public function __construct(private PDO $database) {}

    public static function lifetime(string $purpose): int
    {
        return self::LIFETIME[$purpose];
    }

    /** A new token, or null when this account already got its share of links: the caller answers the same either way. */
    public function issue(string $userId, string $purpose, int $now): ?string
    {
        $recent = $this->database->prepare(
            'SELECT COUNT(*) AS total, COALESCE(MAX(UNIX_TIMESTAMP(created_at)), 0) AS latest
            FROM account_tokens WHERE user_id = ? AND purpose = ? AND created_at > FROM_UNIXTIME(?)'
        );
        $recent->execute([$userId, $purpose, $now - 3600]);
        $state = $recent->fetch(PDO::FETCH_ASSOC);
        if ((int) $state['total'] >= self::HOURLY_LIMIT || (int) $state['latest'] > $now - self::MINIMUM_GAP_SECONDS) {
            return null;
        }
        $this->database->prepare('UPDATE account_tokens SET used_at = FROM_UNIXTIME(?)
            WHERE user_id = ? AND purpose = ? AND used_at IS NULL')->execute([$now, $userId, $purpose]);
        $token = bin2hex(random_bytes(32));
        $this->database->prepare('INSERT INTO account_tokens (token_hash, user_id, purpose, created_at, expires_at)
            VALUES (?, ?, ?, FROM_UNIXTIME(?), FROM_UNIXTIME(?))')
            ->execute([hash('sha256', $token), $userId, $purpose, $now, $now + self::LIFETIME[$purpose]]);
        return $token;
    }

    /** The owner's id when the token is known, unused, unexpired and of this purpose; the token is spent on the way. */
    public function consume(string $token, string $purpose, int $now): ?string
    {
        if (!self::wellFormed($token)) {
            return null;
        }
        $query = $this->database->prepare('SELECT CAST(user_id AS CHAR) AS userId FROM account_tokens
            WHERE token_hash = ? AND purpose = ? AND used_at IS NULL AND expires_at > FROM_UNIXTIME(?) FOR UPDATE');
        $query->execute([hash('sha256', $token), $purpose, $now]);
        $userId = $query->fetchColumn();
        if (!is_string($userId)) {
            return null;
        }
        $this->database->prepare('UPDATE account_tokens SET used_at = FROM_UNIXTIME(?) WHERE token_hash = ?')
            ->execute([$now, hash('sha256', $token)]);
        return $userId;
    }

    public function revokeAll(string $userId, int $now): void
    {
        $this->database->prepare('UPDATE account_tokens SET used_at = FROM_UNIXTIME(?) WHERE user_id = ? AND used_at IS NULL')
            ->execute([$now, $userId]);
    }

    private static function wellFormed(string $token): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/', $token) === 1;
    }
}

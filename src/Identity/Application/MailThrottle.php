<?php

declare(strict_types=1);

namespace FlowBalance\Identity\Application;

use PDO;

/**
 * Caps the mail-sending requests from one IP address (design D4). It answers the same whether or not an account
 * exists, so a 429 here reveals nothing. The key is an HMAC, like the login throttle's, so the table holds no IPs.
 */
final readonly class MailThrottle
{
    private const WINDOW_SECONDS = 3600;

    public function __construct(private PDO $database, #[\SensitiveParameter] private string $secret, private int $hourlyLimit) {}

    /** Null when the request may go on, otherwise the seconds to wait. */
    public function retryAfter(string $ip, int $now): ?int
    {
        $packedIp = inet_pton($ip);
        $key = hash_hmac('sha256', 'mail' . "\0" . ($packedIp === false ? $ip : $packedIp), $this->secret);
        $this->database->prepare('INSERT INTO mail_throttles (key_hash, updated_at)
            VALUES (?, FROM_UNIXTIME(?)) ON DUPLICATE KEY UPDATE key_hash = key_hash')->execute([$key, $now]);
        $query = $this->database->prepare('SELECT sent_at FROM mail_throttles WHERE key_hash = ? FOR UPDATE');
        $query->execute([$key]);
        $sent = json_decode((string) $query->fetchColumn(), true, flags: JSON_THROW_ON_ERROR);
        $sent = array_values(array_filter($sent, static fn (int $at): bool => $at > $now - self::WINDOW_SECONDS));
        if (count($sent) >= $this->hourlyLimit) {
            return max(1, $sent[0] + self::WINDOW_SECONDS - $now);
        }
        $sent[] = $now;
        $this->database->prepare('UPDATE mail_throttles SET sent_at = ?, updated_at = FROM_UNIXTIME(?) WHERE key_hash = ?')
            ->execute([json_encode($sent, JSON_THROW_ON_ERROR), $now, $key]);
        return null;
    }
}

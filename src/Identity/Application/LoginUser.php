<?php

declare(strict_types=1);

namespace FlowBalance\Identity\Application;

use FlowBalance\Identity\Domain\EmailAddress;
use FlowBalance\Identity\Infrastructure\NativePasswordHasher;
use PDO;

final readonly class LoginUser
{
    public function __construct(private PDO $database, private NativePasswordHasher $hasher, private string $secret) {}

    public function login(string $email, string $password, string $ip, int $now): array
    {
        $normalized = EmailAddress::normalize($email);
        $packedIp = inet_pton($ip);
        $key = hash_hmac('sha256', $normalized . "\0" . ($packedIp === false ? $ip : $packedIp), $this->secret);
        $this->database->prepare('INSERT INTO login_throttles (key_hash, updated_at)
            VALUES (?, FROM_UNIXTIME(?)) ON DUPLICATE KEY UPDATE key_hash = key_hash')->execute([$key, $now]);
        $query = $this->database->prepare(
            'SELECT failed_at AS failures, CAST(UNIX_TIMESTAMP(blocked_until) AS UNSIGNED) AS blockedUntil
            FROM login_throttles WHERE key_hash = ? FOR UPDATE'
        );
        $query->execute([$key]);
        $state = $query->fetch(PDO::FETCH_ASSOC);
        if ((int) $state['blockedUntil'] > $now) {
            return ['retryAfter' => (int) $state['blockedUntil'] - $now];
        }
        $userQuery = $this->database->prepare(
            'SELECT CAST(id AS CHAR) AS id, name, email, password_hash, email_verified_at FROM users WHERE email_normalized = ? FOR UPDATE'
        );
        $userQuery->execute([$normalized]);
        $user = $userQuery->fetch(PDO::FETCH_ASSOC);
        $hash = $user['password_hash'] ?? '$argon2id$v=19$m=65536,t=4,p=1$SGVsbG9Xb3JsZDEyMzQ1Ng$AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA';
        if ($this->hasher->verify($password, $hash) && $user) {
            if ($this->hasher->needsRehash($hash)) {
                $this->database->prepare('UPDATE users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP(6) WHERE id = ?')
                    ->execute([$this->hasher->hash($password), $user['id']]);
            }
            $this->database->prepare("UPDATE login_throttles SET failed_at = '[]', blocked_until = NULL,
                updated_at = FROM_UNIXTIME(?) WHERE key_hash = ?")->execute([$now, $key]);
            // The password was right, so the failures are cleared; the account just cannot be used yet.
            if ($user['email_verified_at'] === null) {
                return ['unverified' => true];
            }
            unset($user['password_hash'], $user['email_verified_at']);
            return ['user' => $user];
        }
        $failures = $state['blockedUntil'] === null ? json_decode($state['failures'], true, flags: JSON_THROW_ON_ERROR) : [];
        $failures = array_values(array_filter($failures, static fn (int $at): bool => $at > $now - 900));
        $failures[] = $now;
        $blockedUntil = count($failures) >= 5 ? $now + 900 : null;
        $this->database->prepare('UPDATE login_throttles SET
            failed_at = ?, blocked_until = FROM_UNIXTIME(?), updated_at = FROM_UNIXTIME(?) WHERE key_hash = ?')
            ->execute([json_encode($failures, JSON_THROW_ON_ERROR), $blockedUntil, $now, $key]);
        return $blockedUntil === null ? [] : ['retryAfter' => 900];
    }
}

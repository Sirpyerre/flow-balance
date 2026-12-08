<?php

declare(strict_types=1);

namespace FlowBalance\Identity\Application;

use FlowBalance\Identity\Domain\EmailAddress;
use FlowBalance\Identity\Infrastructure\NativePasswordHasher;
use FlowBalance\Shared\Mail\Mailer;
use FlowBalance\Shared\Mail\Outbox;
use PDO;

/**
 * Email confirmation and password recovery. Requests about an email answer the same whether or not it has an
 * account; the mail itself waits in the Outbox until the transaction commits and the response is out.
 */
final readonly class AccountAccess
{
    public function __construct(
        private PDO $database,
        private AccountTokens $tokens,
        private AccountEmails $emails,
        private ?Mailer $mailer,
        private NativePasswordHasher $hasher,
    ) {}

    /** Without a mail transport, only the routes that send mail are unavailable (design D6). */
    public function canSendMail(): bool
    {
        return $this->mailer !== null;
    }

    public function sendVerification(string $userId, string $name, string $email, int $now): void
    {
        $token = $this->tokens->issue($userId, AccountTokens::EMAIL_VERIFICATION, $now);
        if ($token !== null && $this->mailer !== null) {
            Outbox::queue($this->mailer, $this->emails->verification($name, $email, $token));
        }
    }

    public function resendVerification(string $email, int $now): void
    {
        $user = $this->user($email);
        if ($user !== null && $user['verified'] === null) {
            $this->sendVerification($user['id'], $user['name'], $user['email'], $now);
        }
    }

    public function confirmEmail(string $token, int $now): bool
    {
        $userId = $this->tokens->consume($token, AccountTokens::EMAIL_VERIFICATION, $now);
        if ($userId === null) {
            return false;
        }
        $this->database->prepare('UPDATE users SET email_verified_at = COALESCE(email_verified_at, FROM_UNIXTIME(?)),
            updated_at = CURRENT_TIMESTAMP(6) WHERE id = ?')->execute([$now, $userId]);
        return true;
    }

    public function requestPasswordReset(string $email, int $now): void
    {
        $user = $this->user($email);
        if ($user === null) {
            return;
        }
        $token = $this->tokens->issue($user['id'], AccountTokens::PASSWORD_RESET, $now);
        if ($token !== null && $this->mailer !== null) {
            Outbox::queue($this->mailer, $this->emails->passwordReset($user['name'], $user['email'], $token));
        }
    }

    /** Sets the new password, confirms the address (the link proves it), closes every session and spends every link (design D8). */
    public function resetPassword(string $token, #[\SensitiveParameter] string $password, int $now): bool
    {
        $userId = $this->tokens->consume($token, AccountTokens::PASSWORD_RESET, $now);
        if ($userId === null) {
            return false;
        }
        $this->database->prepare('UPDATE users SET password_hash = ?, email_verified_at = COALESCE(email_verified_at, FROM_UNIXTIME(?)),
            updated_at = CURRENT_TIMESTAMP(6) WHERE id = ?')->execute([$this->hasher->hash($password), $now, $userId]);
        $this->tokens->revokeAll($userId, $now);
        $this->database->prepare("UPDATE server_sessions SET revoked_at = FROM_UNIXTIME(?), payload = '{}'
            WHERE user_id = ? AND revoked_at IS NULL")->execute([$now, $userId]);
        $query = $this->database->prepare('SELECT name, email FROM users WHERE id = ?');
        $query->execute([$userId]);
        $user = $query->fetch(PDO::FETCH_ASSOC);
        if ($this->mailer !== null) {
            Outbox::queue($this->mailer, $this->emails->passwordChanged($user['name'], $user['email'], $now));
        }
        return true;
    }

    /** @return array{id: string, name: string, email: string, verified: ?string}|null */
    private function user(string $email): ?array
    {
        $query = $this->database->prepare('SELECT CAST(id AS CHAR) AS id, name, email, email_verified_at AS verified
            FROM users WHERE email_normalized = ? FOR UPDATE');
        $query->execute([EmailAddress::normalize($email)]);
        $user = $query->fetch(PDO::FETCH_ASSOC);
        return $user === false ? null : $user;
    }
}

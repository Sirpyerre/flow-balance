<?php

declare(strict_types=1);

use FlowBalance\Identity\Application\AccountAccess;
use FlowBalance\Identity\Application\AccountEmails;
use FlowBalance\Identity\Application\AccountTokens;
use FlowBalance\Identity\Application\MailThrottle;
use FlowBalance\Identity\Infrastructure\NativePasswordHasher;
use FlowBalance\Shared\Mail\Mailer;
use FlowBalance\Shared\Mail\MailMessage;
use FlowBalance\Shared\Mail\Outbox;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/AppClient.php';

/** Email confirmation and password recovery, through the API and against the clock. */
final class AccountEmailTest extends TestCase
{
    private const PASSWORD = 'Una contraseña exacta';
    private ?PDO $database = null;
    /** @var list<string> */
    private array $emails = [];

    protected function tearDown(): void
    {
        putenv('MAIL_IP_HOURLY_LIMIT');
        putenv('MAIL_TRANSPORT');
        Outbox::discard();
        if ($this->database === null) {
            return;
        }
        if ($this->database->inTransaction()) {
            $this->database->rollBack();
        }
        foreach ($this->emails as $email) {
            $query = $this->database->prepare('SELECT id FROM users WHERE email_normalized = ?');
            $query->execute([strtolower($email)]);
            $id = $query->fetchColumn();
            if ($id === false) {
                continue;
            }
            foreach (['server_sessions', 'account_tokens'] as $table) {
                $this->database->prepare("DELETE FROM {$table} WHERE user_id = ?")->execute([$id]);
            }
            $this->database->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
        }
    }

    private function boot(): AppClient
    {
        if (getenv('TEST_DB_PASSWORD') === false) {
            self::markTestSkipped('Configure the dedicated test database');
        }
        $this->database = (require dirname(__DIR__, 2) . '/config/database.php')->connect();
        return AppClient::boot();
    }

    private function email(string $prefix): string
    {
        return $this->emails[] = $prefix . '-' . bin2hex(random_bytes(6)) . '@example.test';
    }

    public function testRegistrationNeedsAConfirmedEmailBeforeLogin(): void
    {
        $app = $this->boot();
        $email = $this->email('signup');
        [$status, $body, $cookie] = $app->signUp('Ana <b>', $email, self::PASSWORD);
        self::assertSame(201, $status, json_encode($body));
        self::assertSame(['verification' => 'pending', 'email' => $email], $body);
        self::assertSame(401, $app->request('GET', '/api/auth/session', $cookie)[0], 'Registering opens no session');
        $stored = $this->database->prepare('SELECT email_verified_at FROM users WHERE email_normalized = ?');
        $stored->execute([$email]);
        self::assertNull($stored->fetchColumn());

        [$message] = MailBox::messagesTo($email);
        self::assertSame('Confirma tu correo en Flow Balance', $message['subject']);
        self::assertStringContainsString(AppClient::ORIGIN . '/verify-email#token=', $message['text']);
        self::assertStringContainsString('24 horas', $message['text']);
        self::assertStringContainsString('Ana &lt;b&gt;', $message['html']);
        $token = MailBox::token($email, '/verify-email');
        $hash = $this->database->prepare('SELECT COUNT(*) FROM account_tokens WHERE token_hash = ?');
        $hash->execute([$token]);
        self::assertSame(0, (int) $hash->fetchColumn(), 'Only the hash of a token is stored');

        [$status, $body] = $app->write('/api/auth/login', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertSame(403, $status);
        self::assertSame('email_not_verified', $body['error']['code']);
        [$status, $body] = $app->write('/api/auth/login', ['email' => $email, 'password' => 'otra contraseña']);
        self::assertSame(401, $status);
        self::assertSame('invalid_credentials', $body['error']['code']);

        self::assertSame(200, $app->write('/api/auth/email-verification', ['token' => $token])[0]);
        [$status, $body] = $app->write('/api/auth/email-verification', ['token' => $token]);
        self::assertSame(422, $status);
        self::assertSame('invalid_token', $body['error']['code']);
        [$status, $body, $cookie] = $app->write('/api/auth/login', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertSame(200, $status, json_encode($body));
        self::assertSame(200, $app->request('GET', '/api/auth/session', $cookie)[0]);
    }

    public function testResendAnswersTheSameForEveryAddressAndRespectsTheLimits(): void
    {
        $app = $this->boot();
        $pending = $this->email('pending');
        $confirmed = $this->email('confirmed');
        $unknown = $this->email('unknown');
        self::assertSame(201, $app->signUp('Ana', $pending, self::PASSWORD)[0]);
        self::assertSame(200, $app->register('Luis', $confirmed, self::PASSWORD)[0]);

        $answers = [];
        foreach ([$pending, $confirmed, $unknown] as $email) {
            [$status, $body] = $app->write('/api/auth/email-verification/resend', ['email' => $email]);
            $answers[] = [$status, $body];
        }
        self::assertSame(202, $answers[0][0]);
        self::assertSame([$answers[0]], array_values(array_unique([...$answers], SORT_REGULAR)), 'Identical answers');
        self::assertCount(1, MailBox::messagesTo($pending), 'No second link within a minute of the first');
        self::assertCount(1, MailBox::messagesTo($confirmed), 'Only the first confirmation');
        self::assertSame([], MailBox::messagesTo($unknown));

        [$status] = $app->write('/api/auth/email-verification/resend', ['email' => 'no es correo']);
        self::assertSame(422, $status);

        putenv('MAIL_IP_HOURLY_LIMIT=1');
        [$status, $body, , , $headers] = $app->write('/api/auth/password-reset', ['email' => $pending]);
        self::assertSame(429, $status, json_encode($body));
        self::assertSame('too_many_requests', $body['error']['code']);
        self::assertGreaterThan(0, (int) $headers['Retry-After'][0]);
    }

    public function testPasswordResetChangesThePasswordClosesSessionsAndNotifies(): void
    {
        $app = $this->boot();
        $email = $this->email('reset');
        $unknown = $this->email('nobody');
        [, , $session] = $app->register('Ana', $email, self::PASSWORD);

        $known = $app->write('/api/auth/password-reset', ['email' => $email]);
        $missing = $app->write('/api/auth/password-reset', ['email' => $unknown]);
        self::assertSame(202, $known[0]);
        self::assertSame([$known[0], $known[1]], [$missing[0], $missing[1]]);
        self::assertSame([], MailBox::messagesTo($unknown));
        self::assertSame('Restablece tu contraseña de Flow Balance', MailBox::messagesTo($email)[0]['subject']);
        $token = MailBox::token($email, '/reset-password');

        $newPassword = 'Una contraseña nueva y larga';
        [$status, $body] = $app->write('/api/auth/password-reset/confirm', ['token' => $token, 'password' => 'corta', 'passwordConfirmation' => 'corta']);
        self::assertSame(422, $status);
        self::assertArrayHasKey('password', $body['error']['fields']);
        [$status, $body] = $app->write('/api/auth/password-reset/confirm', ['token' => $token, 'password' => $newPassword, 'passwordConfirmation' => $newPassword]);
        self::assertSame(200, $status, json_encode($body), 'A validation error does not spend the link');
        self::assertSame(['passwordChanged' => true], $body);

        self::assertSame(401, $app->request('GET', '/api/auth/session', $session)[0], 'Every session is closed');
        self::assertSame(401, $app->write('/api/auth/login', ['email' => $email, 'password' => self::PASSWORD])[0]);
        self::assertSame(200, $app->write('/api/auth/login', ['email' => $email, 'password' => $newPassword])[0]);
        self::assertSame('Tu contraseña de Flow Balance cambió', MailBox::messagesTo($email)[0]['subject']);
        [$status, $body] = $app->write('/api/auth/password-reset/confirm', ['token' => $token, 'password' => $newPassword, 'passwordConfirmation' => $newPassword]);
        self::assertSame(422, $status);
        self::assertSame('invalid_token', $body['error']['code']);
    }

    public function testRecoveringAnUnconfirmedAccountConfirmsTheOwnersAddress(): void
    {
        $app = $this->boot();
        $email = $this->email('owner');
        self::assertSame(201, $app->signUp('Alguien más', $email, 'La contraseña del intruso')[0]);
        $verification = MailBox::token($email, '/verify-email');
        self::assertSame(202, $app->write('/api/auth/password-reset', ['email' => $email])[0]);
        $newPassword = 'La contraseña de la dueña';
        self::assertSame(200, $app->write('/api/auth/password-reset/confirm', [
            'token' => MailBox::token($email, '/reset-password'), 'password' => $newPassword, 'passwordConfirmation' => $newPassword,
        ])[0]);
        self::assertSame(200, $app->write('/api/auth/login', ['email' => $email, 'password' => $newPassword])[0]);
        self::assertSame(422, $app->write('/api/auth/email-verification', ['token' => $verification])[0], 'Older links are spent');
    }

    public function testLinksExpireAfter24HoursAnd60Minutes(): void
    {
        $this->boot();
        $this->database->beginTransaction();
        $email = $this->email('clock');
        $this->database->prepare("INSERT INTO users (name, email, email_normalized, password_hash) VALUES ('Ana', ?, ?, 'unused')")
            ->execute([$email, $email]);
        $userId = (string) $this->database->lastInsertId();
        $tokens = new AccountTokens($this->database);
        $now = 1_800_000_000;

        $verification = $tokens->issue($userId, AccountTokens::EMAIL_VERIFICATION, $now);
        self::assertNull($tokens->issue($userId, AccountTokens::EMAIL_VERIFICATION, $now + 59), 'One link a minute');
        self::assertNull($tokens->consume($verification, AccountTokens::PASSWORD_RESET, $now), 'Purposes do not mix');
        self::assertNull($tokens->consume($verification, AccountTokens::EMAIL_VERIFICATION, $now + 86400), 'Expired at 24 h');
        self::assertSame($userId, $tokens->consume($verification, AccountTokens::EMAIL_VERIFICATION, $now + 86399));

        $reset = $tokens->issue($userId, AccountTokens::PASSWORD_RESET, $now);
        self::assertNull($tokens->consume($reset, AccountTokens::PASSWORD_RESET, $now + 3600), 'Expired at 60 min');
        $older = $tokens->issue($userId, AccountTokens::PASSWORD_RESET, $now + 60);
        $newer = $tokens->issue($userId, AccountTokens::PASSWORD_RESET, $now + 120);
        self::assertNull($tokens->consume($older, AccountTokens::PASSWORD_RESET, $now + 130), 'A new link replaces the old one');
        self::assertSame($userId, $tokens->consume($newer, AccountTokens::PASSWORD_RESET, $now + 3719));
        foreach ([180, 240] as $offset) {
            self::assertNotNull($tokens->issue($userId, AccountTokens::PASSWORD_RESET, $now + $offset));
        }
        self::assertNull($tokens->issue($userId, AccountTokens::PASSWORD_RESET, $now + 300), 'Five links an hour');
        self::assertNotNull($tokens->issue($userId, AccountTokens::PASSWORD_RESET, $now + 3661));

        $throttle = new MailThrottle($this->database, str_repeat('s', 32), 10);
        $ip = '2001:db8::' . dechex(random_int(1, 0xffff));
        for ($request = 0; $request < 10; ++$request) {
            self::assertNull($throttle->retryAfter($ip, $now + $request));
        }
        self::assertSame(3600, $throttle->retryAfter($ip, $now + 10) + 10, 'The eleventh waits for the oldest to leave the hour');
        self::assertNull($throttle->retryAfter($ip, $now + 3600));
    }

    public function testMailWaitsForTheCommitAndIsDroppedOnRollback(): void
    {
        $this->boot();
        $sent = new class implements Mailer {
            public array $messages = [];
            public function send(MailMessage $message): void { $this->messages[] = $message; }
        };
        $this->database->beginTransaction();
        $email = $this->email('rollback');
        $this->database->prepare("INSERT INTO users (name, email, email_normalized, password_hash) VALUES ('Ana', ?, ?, 'unused')")
            ->execute([$email, $email]);
        $access = new AccountAccess($this->database, new AccountTokens($this->database), new AccountEmails(AppClient::ORIGIN), $sent, new NativePasswordHasher());
        $access->sendVerification((string) $this->database->lastInsertId(), 'Ana', $email, time());
        self::assertSame([], $sent->messages, 'Nothing leaves before the response');
        $this->database->rollBack();
        Outbox::discard();
        Outbox::flush();
        self::assertSame([], $sent->messages);
    }

    public function testWithoutMailSettingsOnlyTheMailRoutesAreUnavailable(): void
    {
        $app = $this->boot();
        $email = $this->email('nomail');
        self::assertSame(200, $app->register('Ana', $email, self::PASSWORD)[0]);
        putenv('MAIL_TRANSPORT=mailjet');
        [$status, $body] = $app->signUp('Luis', $this->email('nomail-luis'), self::PASSWORD);
        self::assertSame(503, $status);
        self::assertSame('mail_unavailable', $body['error']['code']);
        self::assertSame(503, $app->write('/api/auth/password-reset', ['email' => $email])[0]);
        self::assertSame(200, $app->write('/api/auth/login', ['email' => $email, 'password' => self::PASSWORD])[0]);
        self::assertSame(200, $app->request('GET', '/api/health', '')[0]);
    }
}

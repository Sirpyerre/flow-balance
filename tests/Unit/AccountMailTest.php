<?php

declare(strict_types=1);

use FlowBalance\Identity\Application\AccountEmails;
use FlowBalance\Shared\Configuration\AppSettings;
use FlowBalance\Shared\Mail\FileMailer;
use FlowBalance\Shared\Mail\MailDeliveryFailed;
use FlowBalance\Shared\Mail\MailjetMailer;
use FlowBalance\Shared\Mail\MailMessage;
use PHPUnit\Framework\TestCase;

final class AccountMailTest extends TestCase
{
    private const PRODUCTION = ['APP_ENV' => 'production', 'APP_ORIGIN' => 'https://flow.monoforms.com',
        'APP_SECRET' => 'a-signing-secret-of-at-least-32-characters'];

    public function testEmailsAreInSpanishWithTheTokenInTheFragment(): void
    {
        $emails = new AccountEmails('https://flow.monoforms.com');
        $token = str_repeat('ab', 32);
        $verification = $emails->verification('Ana "Lu" <b>', 'ana@example.test', $token);
        self::assertSame('Confirma tu correo en Flow Balance', $verification->subject);
        self::assertStringContainsString("https://flow.monoforms.com/verify-email#token={$token}", $verification->text);
        self::assertStringContainsString('24 horas', $verification->text);
        self::assertStringContainsString('Ana &quot;Lu&quot; &lt;b&gt;', $verification->html);
        self::assertStringNotContainsString('<b>', $verification->html);

        $reset = $emails->passwordReset('Ana', 'ana@example.test', $token);
        self::assertSame('Restablece tu contraseña de Flow Balance', $reset->subject);
        self::assertStringContainsString("/reset-password#token={$token}", $reset->html);
        self::assertStringContainsString('60 minutos', $reset->text);

        // 2026-12-08 03:16 UTC is 21:16 on 7 December in Mexico City.
        $changed = $emails->passwordChanged('Ana', 'ana@example.test', 1796699760);
        self::assertSame('Tu contraseña de Flow Balance cambió', $changed->subject);
        self::assertStringContainsString('7 de diciembre de 2026 a las 21:16', $changed->text);
    }

    public function testMailjetPayloadDisablesTrackingAndReportsFailures(): void
    {
        $calls = [];
        $mailer = new MailjetMailer('key', 'secret', 'no-reply@monoforms.com', 'Flow Balance',
            static function (string $url, string $credentials, string $body) use (&$calls): array {
                $calls[] = [$url, $credentials, json_decode($body, true)];
                return [200, '{"Messages":[{"Status":"success"}]}'];
            });
        $mailer->send(new MailMessage('ana@example.test', 'Ana', 'Asunto', 'Texto', '<p>HTML</p>'));
        [[$url, $credentials, $payload]] = $calls;
        self::assertSame('https://api.mailjet.com/v3.1/send', $url);
        self::assertSame('key:secret', $credentials);
        $message = $payload['Messages'][0];
        self::assertSame(['Email' => 'no-reply@monoforms.com', 'Name' => 'Flow Balance'], $message['From']);
        self::assertSame([['Email' => 'ana@example.test', 'Name' => 'Ana']], $message['To']);
        self::assertSame(['disabled', 'disabled'], [$message['TrackClicks'], $message['TrackOpens']]);
        self::assertSame(['Texto', '<p>HTML</p>'], [$message['TextPart'], $message['HTMLPart']]);

        $failing = new MailjetMailer('key', 'secret', 'no-reply@monoforms.com', 'Flow Balance',
            static fn (): array => [401, '{"ErrorMessage":"API key authentication/authorization failure"}']);
        try {
            $failing->send(new MailMessage('ana@example.test', 'Ana', 'Asunto', 'Texto', '<p>HTML</p>'));
            self::fail('Expected a delivery failure');
        } catch (MailDeliveryFailed $error) {
            self::assertStringNotContainsString('secret', $error->getMessage());
        }
    }

    public function testTheTransportFollowsTheEnvironment(): void
    {
        self::assertNull(AppSettings::fromEnvironment(self::PRODUCTION)->mailer(), 'Production without keys sends nothing');
        self::assertNull(AppSettings::fromEnvironment([...self::PRODUCTION, 'MAIL_TRANSPORT' => 'file'])->mailer(),
            'Production never writes mail to files');
        $keys = ['MAILJET_API_KEY' => 'key', 'MAILJET_API_SECRET' => 'secret'];
        self::assertInstanceOf(MailjetMailer::class, AppSettings::fromEnvironment([...self::PRODUCTION, ...$keys])->mailer());
        self::assertNull(AppSettings::fromEnvironment([...self::PRODUCTION, ...$keys, 'MAIL_FROM_EMAIL' => 'no es correo'])->mailer());
        self::assertInstanceOf(FileMailer::class, AppSettings::fromEnvironment(['APP_ENV' => 'testing'])->mailer());
        self::assertNull(AppSettings::fromEnvironment(['APP_ENV' => 'development', 'MAIL_TRANSPORT' => 'mailjet'])->mailer());
        self::assertSame(10, AppSettings::fromEnvironment(self::PRODUCTION)->mailHourlyLimitPerIp);
        self::assertSame(3, AppSettings::fromEnvironment([...self::PRODUCTION, 'MAIL_IP_HOURLY_LIMIT' => '3'])->mailHourlyLimitPerIp);
    }
}

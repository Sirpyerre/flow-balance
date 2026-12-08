<?php

declare(strict_types=1);

namespace FlowBalance\Shared\Configuration;

use FlowBalance\Identity\Domain\EmailAddress;
use FlowBalance\Shared\Mail\FileMailer;
use FlowBalance\Shared\Mail\Mailer;
use FlowBalance\Shared\Mail\MailjetMailer;

final readonly class AppSettings
{
    private const DEVELOPMENT_ORIGIN = 'https://flow-balance.test';
    private const MINIMUM_SECRET_LENGTH = 32;

    private function __construct(
        public string $environment,
        public string $origin,
        private string $secret,
        public array $trustedProxyPeers,
        public string $proxyToken,
        /** @var list<string> Normalized addresses allowed into the admin panel; empty means nobody. */
        public array $adminEmails = [],
        /** @var array<string, string> Mail settings; incomplete ones disable only the routes that send mail (design D6). */
        private array $mail = [],
        /** Mail-sending requests one IP may make per hour (design D4). */
        public int $mailHourlyLimitPerIp = 10,
    ) {}

    public static function fromEnvironment(array $values): self
    {
        $environment = $values['APP_ENV'] ?? 'development';
        if (!in_array($environment, ['development', 'testing', 'production'], true)) {
            throw new InvalidConfiguration('Unknown application environment');
        }
        $origin = is_string($values['APP_ORIGIN'] ?? null) ? $values['APP_ORIGIN'] : '';
        if ($environment === 'production') {
            // Never fall back to the development origin: it would be accepted as the site's own.
            if ($origin === '') {
                throw new InvalidConfiguration('Missing application setting: APP_ORIGIN');
            }
            if (!preg_match('#\Ahttps://[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:[0-9]{1,5})?\z#', $origin)) {
                throw new InvalidConfiguration('Invalid application setting: APP_ORIGIN');
            }
        }
        $secretKey = $environment === 'testing' ? 'TEST_APP_SECRET' : 'APP_SECRET';
        return new self(
            $environment,
            $origin === '' ? self::DEVELOPMENT_ORIGIN : $origin,
            is_string($values[$secretKey] ?? null) ? $values[$secretKey] : '',
            array_map('trim', explode(',', is_string($values['TRUSTED_API_PROXY_PEERS'] ?? null) ? $values['TRUSTED_API_PROXY_PEERS'] : '')),
            is_string($values['CLIENT_IP_PROXY_TOKEN'] ?? null) ? $values['CLIENT_IP_PROXY_TOKEN'] : '',
            self::adminEmails(is_string($values['ADMIN_EMAILS'] ?? null) ? $values['ADMIN_EMAILS'] : ''),
            self::mailSettings($values, $environment),
            // Tests and local development register many accounts from 127.0.0.1; production keeps the strict default.
            is_string($values['MAIL_IP_HOURLY_LIMIT'] ?? null) && ctype_digit($values['MAIL_IP_HOURLY_LIMIT']) && (int) $values['MAIL_IP_HOURLY_LIMIT'] > 0
                ? (int) $values['MAIL_IP_HOURLY_LIMIT'] : ($environment === 'production' ? 10 : 1000),
        );
    }

    /** @return array<string, string> */
    private static function mailSettings(array $values, string $environment): array
    {
        $string = static fn (string $key, string $default = ''): string =>
            is_string($values[$key] ?? null) && trim($values[$key]) !== '' ? trim($values[$key]) : $default;
        return [
            'transport' => $string('MAIL_TRANSPORT', $environment === 'production' ? 'mailjet' : 'file'),
            'apiKey' => $string('MAILJET_API_KEY'),
            'apiSecret' => $string('MAILJET_API_SECRET'),
            'fromEmail' => $string('MAIL_FROM_EMAIL', 'no-reply@monoforms.com'),
            'fromName' => $string('MAIL_FROM_NAME', 'Flow Balance'),
        ];
    }

    /** The configured transport, or null when mail cannot be sent; production never writes mail to files. */
    public function mailer(): ?Mailer
    {
        $mail = $this->mail + ['transport' => $this->environment === 'production' ? 'mailjet' : 'file'];
        if ($mail['transport'] === 'file' && $this->environment !== 'production') {
            return new FileMailer(self::mailDirectory());
        }
        if ($mail['transport'] !== 'mailjet' || ($mail['apiKey'] ?? '') === '' || ($mail['apiSecret'] ?? '') === ''
            || filter_var($mail['fromEmail'] ?? '', FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        return new MailjetMailer($mail['apiKey'], $mail['apiSecret'], $mail['fromEmail'], $mail['fromName'] ?? 'Flow Balance');
    }

    /** Where the file transport writes; tests and Playwright read the links from here. */
    public static function mailDirectory(): string
    {
        return dirname(__DIR__, 3) . '/data/mail';
    }

    /** @return list<string> */
    private static function adminEmails(string $list): array
    {
        $emails = array_map(EmailAddress::normalize(...), explode(',', $list));
        return array_values(array_unique(array_filter($emails, static fn (string $email): bool => $email !== '')));
    }

    /** The signing secret, or null when it is missing or too short to be safe. */
    public function secret(): ?string
    {
        return strlen($this->secret) < self::MINIMUM_SECRET_LENGTH ? null : $this->secret;
    }
}

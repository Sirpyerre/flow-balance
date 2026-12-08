<?php

declare(strict_types=1);

namespace FlowBalance\Shared\Mail;

/**
 * Messages wait here until the request's transaction has committed and the response is out (design D5):
 * a rolled-back token is never mailed, and the response time does not depend on whether mail was sent.
 */
final class Outbox
{
    /** @var list<array{0: Mailer, 1: MailMessage}> */
    private static array $pending = [];

    public static function queue(Mailer $mailer, MailMessage $message): void
    {
        self::$pending[] = [$mailer, $message];
    }

    public static function discard(): void
    {
        self::$pending = [];
    }

    public static function flush(): void
    {
        $pending = self::$pending;
        self::$pending = [];
        foreach ($pending as [$mailer, $message]) {
            try {
                $mailer->send($message);
            } catch (\Throwable $error) {
                error_log('Flow Balance mail failure: ' . $error->getMessage());
            }
        }
    }
}

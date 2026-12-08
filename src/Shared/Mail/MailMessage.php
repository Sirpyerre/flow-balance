<?php

declare(strict_types=1);

namespace FlowBalance\Shared\Mail;

final readonly class MailMessage
{
    public function __construct(
        public string $toEmail,
        public string $toName,
        public string $subject,
        public string $text,
        public string $html,
    ) {}
}

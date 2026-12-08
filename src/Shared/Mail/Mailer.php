<?php

declare(strict_types=1);

namespace FlowBalance\Shared\Mail;

interface Mailer
{
    /** @throws MailDeliveryFailed */
    public function send(MailMessage $message): void;
}

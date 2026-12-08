<?php

declare(strict_types=1);

namespace FlowBalance\Shared\Mail;

/** Development and test transport: one JSON file per message, never sent anywhere. */
final readonly class FileMailer implements Mailer
{
    public function __construct(private string $directory) {}

    public function send(MailMessage $message): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new MailDeliveryFailed('Cannot create the mail directory');
        }
        $name = sprintf('%s/%.6f-%s.json', $this->directory, microtime(true), bin2hex(random_bytes(4)));
        $content = json_encode([
            'to' => $message->toEmail, 'toName' => $message->toName, 'subject' => $message->subject,
            'text' => $message->text, 'html' => $message->html,
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (file_put_contents($name, $content, LOCK_EX) === false) {
            throw new MailDeliveryFailed('Cannot write the message file');
        }
    }
}

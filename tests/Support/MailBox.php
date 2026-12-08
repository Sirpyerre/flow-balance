<?php

declare(strict_types=1);

use FlowBalance\Shared\Configuration\AppSettings;

/** Reads what the file mail transport wrote, so tests follow the same links a person would. */
final class MailBox
{
    /** @return list<array{to: string, subject: string, text: string, html: string}> newest first */
    public static function messagesTo(string $email): array
    {
        $files = glob(AppSettings::mailDirectory() . '/*.json') ?: [];
        rsort($files);
        $messages = [];
        foreach ($files as $file) {
            $message = json_decode((string) file_get_contents($file), true);
            if (is_array($message) && strcasecmp($message['to'], trim($email)) === 0) {
                $messages[] = $message;
            }
        }
        return $messages;
    }

    /** The token of the newest link to $path (/verify-email or /reset-password) mailed to $email. */
    public static function token(string $email, string $path): string
    {
        foreach (self::messagesTo($email) as $message) {
            if (preg_match('~' . preg_quote($path, '~') . '#token=([a-f0-9]{64})~', $message['text'], $match)) {
                return $match[1];
            }
        }
        throw new RuntimeException("No {$path} link was mailed to {$email}");
    }
}

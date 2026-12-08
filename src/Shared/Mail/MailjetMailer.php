<?php

declare(strict_types=1);

namespace FlowBalance\Shared\Mail;

/** Sends through Mailjet's Send API v3.1 with click and open tracking off, so links are never rewritten. */
final readonly class MailjetMailer implements Mailer
{
    public const ENDPOINT = 'https://api.mailjet.com/v3.1/send';

    /** @param (callable(string, string, string): array{0: int, 1: string})|null $transport for tests: url, credentials, body → status, response */
    public function __construct(
        private string $apiKey,
        #[\SensitiveParameter] private string $apiSecret,
        private string $fromEmail,
        private string $fromName,
        private mixed $transport = null,
    ) {}

    public function payload(MailMessage $message): array
    {
        return ['Messages' => [[
            'From' => ['Email' => $this->fromEmail, 'Name' => $this->fromName],
            'To' => [['Email' => $message->toEmail, 'Name' => $message->toName]],
            'Subject' => $message->subject,
            'TextPart' => $message->text,
            'HTMLPart' => $message->html,
            'TrackClicks' => 'disabled',
            'TrackOpens' => 'disabled',
        ]]];
    }

    public function send(MailMessage $message): void
    {
        $body = json_encode($this->payload($message), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        [$status, $response] = ($this->transport ?? self::post(...))(self::ENDPOINT, $this->apiKey . ':' . $this->apiSecret, $body);
        $result = json_decode($response, true);
        if ($status < 200 || $status >= 300 || ($result['Messages'][0]['Status'] ?? null) !== 'success') {
            $code = $result['Messages'][0]['Errors'][0]['ErrorCode'] ?? $result['ErrorMessage'] ?? 'unknown';
            throw new MailDeliveryFailed("Mailjet rejected the message: HTTP {$status}, " . (is_string($code) ? $code : 'unknown'));
        }
    }

    /**
     * PHP's own HTTPS stream, so the server needs no extra extension.
     *
     * @return array{0: int, 1: string}
     */
    private static function post(string $url, #[\SensitiveParameter] string $credentials, string $body): array
    {
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAuthorization: Basic " . base64_encode($credentials),
            'content' => $body,
            'timeout' => 10,
            'ignore_errors' => true, // read Mailjet's error body instead of a bare warning
        ], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $response = @file_get_contents($url, false, $context);
        $headers = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
        if ($response === false || !preg_match('#\AHTTP/\S+ (\d{3})#', $headers[0] ?? '', $status)) {
            throw new MailDeliveryFailed('Mailjet unreachable');
        }
        return [(int) $status[1], $response];
    }
}

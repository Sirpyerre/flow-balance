<?php

declare(strict_types=1);

namespace FlowBalance\Identity\Application;

use DateTimeImmutable;
use DateTimeZone;
use FlowBalance\Shared\Mail\MailMessage;

/** The account emails, in es-MX, as plain text and HTML (design D10). */
final readonly class AccountEmails
{
    private const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto',
        'septiembre', 'octubre', 'noviembre', 'diciembre'];

    public function __construct(private string $origin) {}

    /** The token goes in the fragment: it never reaches server logs or the Referer header. */
    public function link(string $path, string $token): string
    {
        return $this->origin . $path . '#token=' . $token;
    }

    public function verification(string $name, string $email, string $token): MailMessage
    {
        $link = $this->link('/verify-email', $token);
        return $this->message($name, $email, 'Confirma tu correo en Flow Balance', [
            'Gracias por crear tu cuenta en Flow Balance. Para empezar a usarla, confirma que este correo es tuyo.',
        ], 'Confirmar mi correo', $link, [
            'El enlace vence en 24 horas y sirve una sola vez.',
            'Si no creaste una cuenta en Flow Balance, ignora este correo: nadie podrá usarla sin confirmar.',
        ]);
    }

    public function passwordReset(string $name, string $email, string $token): MailMessage
    {
        $link = $this->link('/reset-password', $token);
        return $this->message($name, $email, 'Restablece tu contraseña de Flow Balance', [
            'Recibimos una solicitud para restablecer la contraseña de tu cuenta de Flow Balance.',
        ], 'Elegir una contraseña nueva', $link, [
            'El enlace vence en 60 minutos y sirve una sola vez.',
            'Si no lo pediste, ignora este correo: tu contraseña no cambiará.',
        ]);
    }

    public function passwordChanged(string $name, string $email, int $changedAt): MailMessage
    {
        $when = (new DateTimeImmutable('@' . $changedAt))->setTimezone(new DateTimeZone('America/Mexico_City'));
        $date = sprintf('%d de %s de %s a las %s', (int) $when->format('j'), self::MONTHS[(int) $when->format('n') - 1],
            $when->format('Y'), $when->format('H:i'));
        return $this->message($name, $email, 'Tu contraseña de Flow Balance cambió', [
            "La contraseña de tu cuenta de Flow Balance cambió el {$date} (hora del centro de México).",
            'Por seguridad, cerramos todas las sesiones abiertas. Inicia sesión de nuevo con tu contraseña nueva.',
        ], 'Iniciar sesión', $this->origin . '/login', [
            'Si no fuiste tú, restablece tu contraseña de inmediato desde «¿Olvidaste tu contraseña?» en la página de inicio de sesión.',
        ]);
    }

    /** @param list<string> $before @param list<string> $after */
    private function message(string $name, string $email, string $subject, array $before, string $action, string $link, array $after): MailMessage
    {
        $greeting = "Hola, {$name}:";
        $text = implode("\n\n", [$greeting, ...$before, "{$action}:\n{$link}", ...$after, '— Flow Balance']) . "\n";
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $paragraph = static fn (string $value): string =>
            '<p style="margin:0 0 16px;font-size:16px;line-height:1.5;color:#1f2330">' . $e($value) . '</p>';
        $small = static fn (string $value): string =>
            '<p style="margin:0 0 12px;font-size:14px;line-height:1.5;color:#545a6e">' . $e($value) . '</p>';
        $html = '<!doctype html><html lang="es-MX"><head><meta charset="utf-8"><title>' . $e($subject) . '</title></head>'
            . '<body style="margin:0;padding:24px;background:#f1f2fa;font-family:Inter,Arial,sans-serif">'
            . '<div style="max-width:520px;margin:0 auto;padding:32px;background:#ffffff;border-radius:16px">'
            . '<p style="margin:0 0 24px;font-size:14px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#6d3fe0">Flow Balance</p>'
            . $paragraph($greeting) . implode('', array_map($paragraph, $before))
            . '<p style="margin:24px 0"><a href="' . $e($link) . '" style="display:inline-block;padding:14px 24px;border-radius:10px;'
            . 'background:#7c3aed;color:#ffffff;font-size:16px;font-weight:600;text-decoration:none">' . $e($action) . '</a></p>'
            . $small('Si el botón no funciona, copia este enlace en tu navegador:')
            . '<p style="margin:0 0 24px;font-size:13px;line-height:1.5;word-break:break-all"><a href="' . $e($link) . '" style="color:#6d3fe0">' . $e($link) . '</a></p>'
            . implode('', array_map($small, $after))
            . '</div></body></html>';
        return new MailMessage($email, $name, $subject, $text, $html);
    }
}

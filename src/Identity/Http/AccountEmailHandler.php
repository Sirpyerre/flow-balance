<?php

declare(strict_types=1);

namespace FlowBalance\Identity\Http;

use FlowBalance\Identity\Application\AccountAccess;
use FlowBalance\Identity\Application\MailThrottle;
use FlowBalance\Identity\Domain\RegistrationInput;
use FlowBalance\Shared\Clock\Clock;
use FlowBalance\Shared\Http\ClientIpResolver;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Confirm an email, resend its link, request a password reset or set a new password.
 * Requests about an address answer the same whether or not it has an account.
 */
final readonly class AccountEmailHandler implements RequestHandlerInterface
{
    public const CONFIRM_EMAIL = 'confirm-email';
    public const RESEND_VERIFICATION = 'resend-verification';
    public const REQUEST_RESET = 'request-reset';
    public const RESET_PASSWORD = 'reset-password';

    public function __construct(
        private string $operation,
        private AccountAccess $access,
        private Clock $clock,
        private MailThrottle $throttle,
        private ClientIpResolver $clientIp,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $data = (array) $request->getParsedBody();
        $string = static fn (string $key): string => is_string($data[$key] ?? null) ? $data[$key] : '';
        return match ($this->operation) {
            self::CONFIRM_EMAIL => $this->confirmEmail($string('token')),
            self::RESEND_VERIFICATION, self::REQUEST_RESET => $this->requestLink($request, trim($string('email'), " \t\n\r\v\f")),
            self::RESET_PASSWORD => $this->resetPassword($string('token'), $string('password'), $string('passwordConfirmation')),
        };
    }

    private function confirmEmail(string $token): ResponseInterface
    {
        return $this->access->confirmEmail($token, $this->clock->now())
            ? new JsonResponse(['verified' => true])
            : AccountResponses::invalidToken();
    }

    private function requestLink(ServerRequestInterface $request, string $email): ResponseInterface
    {
        if (!RegistrationInput::validEmail($email)) {
            return AccountResponses::validation(['email' => 'Ingresa un correo válido']);
        }
        if (!$this->access->canSendMail()) {
            return AccountResponses::mailUnavailable();
        }
        $now = $this->clock->now();
        $retryAfter = $this->throttle->retryAfter($this->clientIp->resolve($request), $now);
        if ($retryAfter !== null) {
            return AccountResponses::tooManyRequests($retryAfter);
        }
        if ($this->operation === self::RESEND_VERIFICATION) {
            $this->access->resendVerification($email, $now);
            $message = 'Si hay una cuenta pendiente de confirmar con ese correo, te enviamos un enlace nuevo.';
        } else {
            $this->access->requestPasswordReset($email, $now);
            $message = 'Si hay una cuenta con ese correo, te enviamos un enlace para restablecer tu contraseña.';
        }
        return new JsonResponse(['message' => $message], 202);
    }

    private function resetPassword(string $token, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $confirmation): ResponseInterface
    {
        $fields = [];
        if (!RegistrationInput::validPassword($password)) {
            $fields['password'] = 'Usa una contraseña de 12 a 128 caracteres';
        }
        if ($confirmation === '' || $password !== $confirmation) {
            $fields['passwordConfirmation'] = 'Las contraseñas no coinciden';
        }
        if ($fields) {
            return AccountResponses::validation($fields);
        }
        return $this->access->resetPassword($token, $password, $this->clock->now())
            ? new JsonResponse(['passwordChanged' => true])
            : AccountResponses::invalidToken();
    }
}

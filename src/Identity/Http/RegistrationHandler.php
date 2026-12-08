<?php

declare(strict_types=1);

namespace FlowBalance\Identity\Http;

use FlowBalance\Identity\Application\AccountAccess;
use FlowBalance\Identity\Application\MailThrottle;
use FlowBalance\Identity\Application\RegisterUser;
use FlowBalance\Identity\Domain\RegistrationInput;
use FlowBalance\Shared\Clock\Clock;
use FlowBalance\Shared\Http\ClientIpResolver;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Creates the account unconfirmed and mails the link; no session until the address is confirmed. */
final readonly class RegistrationHandler implements RequestHandlerInterface
{
    public function __construct(
        private RegisterUser $registration,
        private Clock $clock,
        private AccountAccess $access,
        private MailThrottle $throttle,
        private ClientIpResolver $clientIp,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $input = new RegistrationInput((array) $request->getParsedBody());
        if ($input->errors) {
            return AccountResponses::validation($input->errors);
        }
        if (!$this->access->canSendMail()) {
            return AccountResponses::mailUnavailable();
        }
        $now = $this->clock->now();
        $retryAfter = $this->throttle->retryAfter($this->clientIp->resolve($request), $now);
        if ($retryAfter !== null) {
            return AccountResponses::tooManyRequests($retryAfter);
        }
        $user = $this->registration->register($input);
        if ($user === null) {
            return AccountResponses::error(422, 'duplicate_email', 'No se pudo crear la cuenta con este correo');
        }
        $this->access->sendVerification($user['id'], $user['name'], $user['email'], $now);
        return new JsonResponse(['verification' => 'pending', 'email' => $user['email']], 201);
    }
}

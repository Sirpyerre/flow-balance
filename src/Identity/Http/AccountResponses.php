<?php

declare(strict_types=1);

namespace FlowBalance\Identity\Http;

use Laminas\Diactoros\Response\JsonResponse;

/** Error responses shared by the routes that send account email. */
final class AccountResponses
{
    public static function mailUnavailable(): JsonResponse
    {
        return self::error(503, 'mail_unavailable', 'No podemos enviar correos en este momento. Intenta de nuevo más tarde');
    }

    public static function tooManyRequests(int $retryAfter): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => 'too_many_requests',
            'message' => 'Hiciste demasiadas solicitudes. Intenta de nuevo más tarde']], 429, ['Retry-After' => (string) $retryAfter]);
    }

    public static function invalidToken(): JsonResponse
    {
        return self::error(422, 'invalid_token', 'El enlace no es válido o ya venció. Pide uno nuevo');
    }

    /** @param array<string, string> $fields */
    public static function validation(array $fields): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => 'validation_failed', 'message' => 'Revisa los campos indicados',
            'fields' => $fields]], 422);
    }

    public static function error(int $status, string $code, string $message): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code, 'message' => $message]], $status);
    }
}

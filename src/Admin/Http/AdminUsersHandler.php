<?php

declare(strict_types=1);

namespace FlowBalance\Admin\Http;

use FlowBalance\Admin\Infrastructure\SqlAdminUserReader;
use Laminas\Diactoros\Response\JsonResponse;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class AdminUsersHandler implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $page = $request->getQueryParams()['page'] ?? '1';
        if (!is_string($page) || !preg_match('/\A[1-9][0-9]{0,6}\z/', $page)) {
            return new JsonResponse(['error' => ['code' => 'validation_failed', 'message' => 'Revisa los campos indicados']], 422);
        }
        return new JsonResponse((new SqlAdminUserReader($request->getAttribute(PDO::class)))->read((int) $page));
    }
}

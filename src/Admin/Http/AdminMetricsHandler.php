<?php

declare(strict_types=1);

namespace FlowBalance\Admin\Http;

use FlowBalance\Admin\Infrastructure\SqlAdminMetricsReader;
use FlowBalance\Shared\Clock\SystemClock;
use Laminas\Diactoros\Response\JsonResponse;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class AdminMetricsHandler implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new JsonResponse((new SqlAdminMetricsReader($request->getAttribute(PDO::class)))->read((new SystemClock())->now()));
    }
}

<?php

declare(strict_types=1);

use FlowBalance\Admin\Http\AdminMetricsHandler;
use FlowBalance\Admin\Http\AdminUsersHandler;
use FlowBalance\Finance\Infrastructure\SqlAccountDataReader;
use FlowBalance\Finance\Http\MonthlyReportHandler;
use FlowBalance\Finance\Http\OwnedResourceHandler;
use FlowBalance\Finance\Http\PaymentCorrectionHandler;
use FlowBalance\Finance\Http\PaymentListHandler;
use FlowBalance\Finance\Http\ProjectBalanceReportHandler;
use FlowBalance\Finance\Http\IncomeWriteHandler;
use FlowBalance\Identity\Application\AccountAccess;
use FlowBalance\Identity\Application\AccountEmails;
use FlowBalance\Identity\Application\AccountTokens;
use FlowBalance\Identity\Application\LoginUser;
use FlowBalance\Identity\Application\MailThrottle;
use FlowBalance\Identity\Application\RegisterUser;
use FlowBalance\Identity\Domain\AdminPolicy;
use FlowBalance\Identity\Domain\SessionPolicy;
use FlowBalance\Identity\Http\AccountEmailHandler;
use FlowBalance\Identity\Http\AuthRequestMiddleware;
use FlowBalance\Identity\Http\LoginHandler;
use FlowBalance\Identity\Http\LogoutHandler;
use FlowBalance\Identity\Http\RegistrationHandler;
use FlowBalance\Identity\Infrastructure\NativePasswordHasher;
use FlowBalance\Identity\Infrastructure\SqlSessionPersistence;
use FlowBalance\Shared\Clock\SystemClock;
use FlowBalance\Shared\Configuration\AppSettings;
use FlowBalance\Shared\Configuration\InvalidConfiguration;
use FlowBalance\Shared\Database\UnitOfWork;
use FlowBalance\Shared\Http\ClientIpResolver;
use FlowBalance\Shared\Http\HealthCheck;
use FlowBalance\Shared\Mail\Outbox;
use Laminas\Diactoros\Response\JsonResponse;
use Mezzio\Application;
use Mezzio\Csrf\SessionCsrfGuard;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

return static function (Application $app): void {
    $settings = static fn (): AppSettings => require __DIR__ . '/settings.php';
    $transaction = static function (ServerRequestInterface $request, RequestHandlerInterface $handler) use ($settings) {
        try {
            $settings();
            $config = require __DIR__ . '/database.php';
            $database = $config->connect();
            $clock = new SystemClock();
            $work = new UnitOfWork($database);
            $session = new SessionMiddleware(new SqlSessionPersistence($database, $clock, new SessionPolicy()));
            return $work->transaction(static fn () => $session->process(
                $request->withAttribute(PDO::class, $database)->withAttribute(UnitOfWork::class, $work),
                $handler,
            ));
        } catch (InvalidConfiguration $error) {
            Outbox::discard();
            error_log('Flow Balance configuration failure: ' . $error->getMessage());
            return new JsonResponse(['error' => [
                'code' => 'configuration_unavailable', 'message' => 'Intenta de nuevo más tarde',
            ]], 503);
        } catch (PDOException $error) {
            Outbox::discard();
            error_log('Flow Balance database failure: ' . $error->getCode());
            return new JsonResponse(['error' => [
                'code' => 'persistence_unavailable', 'message' => 'Intenta de nuevo más tarde',
            ]], 503);
        } catch (Throwable $error) {
            // A rolled-back request must not mail the links it created (design D5).
            Outbox::discard();
            throw $error;
        }
    };

    // Outside $transaction on purpose: no session, no transaction, nothing written (design D16).
    $app->get('/api/health', new HealthCheck($settings, static fn (): PDO => (require __DIR__ . '/database.php')->connect()));

    $app->get('/api/auth/csrf', [$transaction, static function (ServerRequestInterface $request, RequestHandlerInterface $next) {
        $guard = new SessionCsrfGuard($request->getAttribute(SessionInterface::class));
        return new JsonResponse(['csrfToken' => $guard->generateToken()]);
    }]);

    // Email confirmation and password recovery share their wiring; null when APP_SECRET is unusable.
    $accountRoute = static function (callable $handler) use ($settings): callable {
        return static function (ServerRequestInterface $request, RequestHandlerInterface $next) use ($settings, $handler) {
            $current = $settings();
            $secret = $current->secret();
            if ($secret === null) {
                return new JsonResponse(['error' => ['code' => 'configuration_unavailable', 'message' => 'Intenta de nuevo más tarde']], 503);
            }
            $database = $request->getAttribute(PDO::class);
            $hasher = new NativePasswordHasher();
            $access = new AccountAccess($database, new AccountTokens($database), new AccountEmails($current->origin),
                $current->mailer(), $hasher);
            $throttle = new MailThrottle($database, $secret, $current->mailHourlyLimitPerIp);
            $clientIp = new ClientIpResolver($current->trustedProxyPeers, $current->proxyToken);
            [$requireAnonymous, $inner] = $handler($request, $access, $throttle, $clientIp, $hasher);
            return (new AuthRequestMiddleware($current->origin, requireAnonymous: $requireAnonymous))->process($request, $inner);
        };
    };

    $app->post('/api/auth/register', [$transaction, $accountRoute(
        static fn (ServerRequestInterface $request, AccountAccess $access, MailThrottle $throttle, ClientIpResolver $clientIp, NativePasswordHasher $hasher) => [true,
            new RegistrationHandler(
                new RegisterUser($request->getAttribute(PDO::class), $request->getAttribute(UnitOfWork::class), $hasher),
                new SystemClock(), $access, $throttle, $clientIp,
            )],
    )]);
    foreach ([
        '/api/auth/email-verification' => AccountEmailHandler::CONFIRM_EMAIL,
        '/api/auth/email-verification/resend' => AccountEmailHandler::RESEND_VERIFICATION,
        '/api/auth/password-reset' => AccountEmailHandler::REQUEST_RESET,
        '/api/auth/password-reset/confirm' => AccountEmailHandler::RESET_PASSWORD,
    ] as $path => $operation) {
        // Not anonymous-only: a link must work even in a browser that has a session open (design D7).
        $app->post($path, [$transaction, $accountRoute(
            static fn (ServerRequestInterface $request, AccountAccess $access, MailThrottle $throttle, ClientIpResolver $clientIp) => [false,
                new AccountEmailHandler($operation, $access, new SystemClock(), $throttle, $clientIp)],
        )]);
    }
    $app->post('/api/auth/login', [$transaction, static function (ServerRequestInterface $request, RequestHandlerInterface $next) use ($settings) {
        $current = $settings();
        $secret = $current->secret();
        if ($secret === null) {
            return new JsonResponse(['error' => ['code' => 'configuration_unavailable', 'message' => 'Intenta de nuevo más tarde']], 503);
        }
        $service = new LoginUser($request->getAttribute(PDO::class), new NativePasswordHasher(), $secret);
        return (new AuthRequestMiddleware($current->origin))->process($request, new LoginHandler($service, new SystemClock(), new ClientIpResolver(
                $current->trustedProxyPeers,
                $current->proxyToken,
            )));
    }]);
    $app->get('/api/auth/session', [$transaction, static function (ServerRequestInterface $request, RequestHandlerInterface $next) use ($settings) {
        $session = $request->getAttribute(SessionInterface::class);
        $userId = $session->get('userId');
        if ($userId === null) {
            return new JsonResponse(['error' => [
                'code' => 'authentication_required', 'message' => 'Inicia sesión para continuar',
            ]], 401);
        }
        $query = $request->getAttribute(PDO::class)->prepare('SELECT CAST(id AS CHAR) AS id, name, email FROM users WHERE id = ?');
        $query->execute([$userId]);
        $authenticatedAt = $session->get('authenticatedAt');
        $user = $query->fetch(PDO::FETCH_ASSOC);
        $user['isAdmin'] = (new AdminPolicy($settings()->adminEmails))->isAdmin($user['email']);
        return new JsonResponse(['user' => $user, 'session' => [
            'idleExpiresAt' => gmdate(DATE_ATOM, (new SessionPolicy())->idleDeadline($authenticatedAt, $session->get('lastActivityAt'))),
            'absoluteExpiresAt' => gmdate(DATE_ATOM, $authenticatedAt + SessionPolicy::ABSOLUTE_SECONDS),
        ]]);
    }]);
    $private = static function (ServerRequestInterface $request, RequestHandlerInterface $next) {
        $session = $request->getAttribute(SessionInterface::class);
        if (!$session->has('userId')) {
            return new JsonResponse(['error' => ['code' => 'authentication_required', 'message' => 'Inicia sesión para continuar']], 401);
        }
        if (array_key_exists('userId', $request->getQueryParams())) {
            return new JsonResponse(['error' => ['code' => 'validation_failed', 'message' => 'Revisa los campos indicados']], 422);
        }
        $response = $next->handle($request);
        if ($response->getStatusCode() === 204 || $response->getStatusCode() >= 400) {
            return $response;
        }
        $now = $session->get('lastActivityAt');
        if ($request->getMethod() !== 'GET' || $request->getHeaderLine('X-Session-Activity') !== 'passive') {
            $now = time();
            $session->set('lastActivityAt', $now);
        }
        return $response->withHeader('X-Session-Idle-Expires-At',
            gmdate(DATE_ATOM, (new SessionPolicy())->idleDeadline($session->get('authenticatedAt'), $now)));
    };
    $app->get('/api/dashboard', [$transaction, $private,
        static function (ServerRequestInterface $request, RequestHandlerInterface $next) {
            $userId = $request->getAttribute(SessionInterface::class)->get('userId');
            $month = (new DateTimeImmutable('now', new DateTimeZone('America/Mexico_City')))->format('Y-m');
            $reader = new SqlAccountDataReader($request->getAttribute(PDO::class));
            return new JsonResponse($reader->read($userId, $month));
        },
    ]);
    // 404 (not 403) for everyone else: the admin routes must not reveal that they exist.
    $admin = static function (ServerRequestInterface $request, RequestHandlerInterface $next) use ($settings) {
        $query = $request->getAttribute(PDO::class)->prepare('SELECT email FROM users WHERE id = ?');
        $query->execute([$request->getAttribute(SessionInterface::class)->get('userId')]);
        $email = $query->fetchColumn();
        if (!is_string($email) || !(new AdminPolicy($settings()->adminEmails))->isAdmin($email)) {
            return new JsonResponse(['error' => ['code' => 'not_found', 'message' => 'No encontrado']], 404);
        }
        return $next->handle($request);
    };
    $app->get('/api/admin/users', [$transaction, $private, $admin, new AdminUsersHandler()]);
    $app->get('/api/admin/metrics', [$transaction, $private, $admin, new AdminMetricsHandler()]);
    $app->post('/api/auth/logout', [$transaction, $private,
        static function (ServerRequestInterface $request, RequestHandlerInterface $next) use ($settings) {
            $origin = $settings()->origin;
            return (new AuthRequestMiddleware($origin, requireAnonymous: false))->process($request, new LogoutHandler());
        },
    ]);
    $app->get('/api/payments', [$transaction, $private, new PaymentListHandler()]);
    $app->get('/api/reports/project-balances', [$transaction, $private, new ProjectBalanceReportHandler()]);
    $app->get('/api/reports/monthly', [$transaction, $private, new MonthlyReportHandler()]);
    $app->get('/api/reports/monthly/export', [$transaction, $private, new MonthlyReportHandler(export: true)]);
    foreach ([
        '/api/clients' => 'client',
        '/api/projects' => 'project',
        '/api/projects/{id}/agreement-preview' => 'agreement-preview',
        '/api/payments/preview' => 'preview',
        '/api/payments' => 'payment',
        '/api/payments/{id}/charges' => 'charge',
    ] as $path => $operation) {
        $app->post($path, [$transaction, $private,
            static function (ServerRequestInterface $request, RequestHandlerInterface $next) use ($operation, $settings) {
                $origin = $settings()->origin;
                return (new AuthRequestMiddleware($origin, requireAnonymous: false))->process($request, new IncomeWriteHandler($operation));
            },
        ]);
    }
    $correctPayment = static function (ServerRequestInterface $request, RequestHandlerInterface $next) use ($settings) {
        $origin = $settings()->origin;
        return (new AuthRequestMiddleware($origin, requireAnonymous: false))->process($request, new PaymentCorrectionHandler());
    };
    $app->post('/api/payments/{id}/preview', [$transaction, $private, $correctPayment], 'payments.preview-edit');
    $app->patch('/api/payments/{id}', [$transaction, $private, $correctPayment], 'payments.patch');
    $app->delete('/api/payments/{id}', [$transaction, $private, $correctPayment], 'payments.delete');
    foreach (['clients', 'projects', 'payments'] as $type) {
        $handler = new OwnedResourceHandler($type);
        $app->get("/api/{$type}/{id}", [$transaction, $private, $handler], "{$type}.get");
        if ($type === 'payments') {
            continue;
        }
        $app->patch("/api/{$type}/{id}", [$transaction, $private,
            static function (ServerRequestInterface $request, RequestHandlerInterface $next) use ($handler, $settings) {
                $origin = $settings()->origin;
                return (new AuthRequestMiddleware($origin, requireAnonymous: false))->process($request, $handler);
            },
        ], "{$type}.patch");
    }
};

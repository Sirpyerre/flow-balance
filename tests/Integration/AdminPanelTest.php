<?php

declare(strict_types=1);

use FlowBalance\Admin\Infrastructure\SqlAdminMetricsReader;
use FlowBalance\Admin\Infrastructure\SqlAdminUserReader;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/AppClient.php';

final class AdminPanelTest extends TestCase
{
    private array $ids = [];
    private ?PDO $database = null;

    protected function tearDown(): void
    {
        putenv('ADMIN_EMAILS');
        if ($this->database !== null && $this->ids !== []) {
            $marks = implode(',', array_fill(0, count($this->ids), '?'));
            foreach (['payments', 'projects', 'clients', 'server_sessions', 'account_tokens'] as $table) {
                $this->database->prepare("DELETE FROM {$table} WHERE user_id IN ({$marks})")->execute($this->ids);
            }
            $this->database->prepare("DELETE FROM users WHERE id IN ({$marks})")->execute($this->ids);
        }
    }

    private function boot(): AppClient
    {
        if (getenv('TEST_DB_PASSWORD') === false) {
            self::markTestSkipped('Configure the dedicated test database');
        }
        $this->database = (require dirname(__DIR__, 2) . '/config/database.php')->connect();
        return AppClient::boot();
    }

    public function testAccessIsLimitedToAdministratorsAndResponsesAreSafe(): void
    {
        $app = $this->boot();
        $suffix = bin2hex(random_bytes(6));
        $adminEmail = "admin-{$suffix}@example.com";
        putenv('ADMIN_EMAILS=  ' . strtoupper($adminEmail) . ' ');
        [, $admin, $adminCookie] = $app->register('Admin', $adminEmail, 'una contraseña larga 1');
        [, $common, $commonCookie] = $app->register('Común', "common-{$suffix}@example.com", 'una contraseña larga 1');
        $this->ids = [$admin['user']['id'], $common['user']['id']];

        [$anonymous] = $app->request('GET', '/api/admin/users', '');
        self::assertSame(401, $anonymous);
        [$status, $body] = $app->request('GET', '/api/admin/users', $commonCookie);
        self::assertSame(404, $status);
        self::assertSame('not_found', $body['error']['code']);
        [$status] = $app->request('GET', '/api/admin/metrics', $commonCookie);
        self::assertSame(404, $status);

        [, $session] = $app->request('GET', '/api/auth/session', $adminCookie);
        self::assertTrue($session['user']['isAdmin']);
        [, $session] = $app->request('GET', '/api/auth/session', $commonCookie);
        self::assertFalse($session['user']['isAdmin']);

        [$status, $users, , $cache] = $app->request('GET', '/api/admin/users', $adminCookie);
        self::assertSame(200, $status);
        self::assertStringContainsString('no-store', $cache);
        self::assertSame($common['user']['id'], $users['users'][0]['id'], 'Newest first');
        self::assertSame(0, $users['users'][0]['clientCount']);
        $raw = json_encode($users);
        foreach (['password', 'token_hash', 'hash'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $raw);
        }
        [$status] = $app->request('GET', '/api/admin/users?page=abc', $adminCookie);
        self::assertSame(422, $status);
        [$status, $metrics] = $app->request('GET', '/api/admin/metrics', $adminCookie);
        self::assertSame(200, $status);
        self::assertGreaterThanOrEqual(2, $metrics['registeredToday']);
        self::assertCount(30, $metrics['dailyRegistrations']);
        [$status] = $app->write('/api/admin/users', [], $adminCookie);
        self::assertContains($status, [404, 405]);

        putenv('ADMIN_EMAILS');
        [$status] = $app->request('GET', '/api/admin/users', $adminCookie);
        self::assertSame(404, $status, 'An empty ADMIN_EMAILS admits nobody');
    }

    public function testReadersCountPerUserAndFillEmptyDays(): void
    {
        $app = $this->boot();
        $suffix = bin2hex(random_bytes(6));
        [, $user, $cookie] = $app->register('Conteo', "count-{$suffix}@example.com", 'una contraseña larga 1');
        $id = $user['user']['id'];
        $this->ids = [$id];
        $this->database->prepare('INSERT INTO clients (user_id, name) VALUES (?, ?)')->execute([$id, 'C1']);

        $row = $this->row((new SqlAdminUserReader($this->database))->read(1), $id);
        self::assertSame(1, $row['clientCount']);
        self::assertSame(0, $row['projectCount']);
        self::assertNotNull($row['lastActivityAt']);

        // Past midnight Mexico City is 06:00 UTC: a user created at 05:59 UTC belongs to the previous local day.
        $this->database->prepare('UPDATE users SET created_at = ? WHERE id = ?')->execute(['2026-03-10 05:59:00', $id]);
        $now = (new DateTimeImmutable('2026-03-10 18:00:00', new DateTimeZone('UTC')))->getTimestamp();
        $metrics = (new SqlAdminMetricsReader($this->database))->read($now);
        $days = array_column($metrics['dailyRegistrations'], 'count', 'date');
        self::assertSame(1, $days['2026-03-09']);
        self::assertSame(0, $days['2026-03-10']);
        self::assertSame('2026-03-10', array_key_last($days));
        self::assertGreaterThanOrEqual(1, $metrics['registered7d']);
    }

    private function row(array $page, string $id): array
    {
        foreach ($page['users'] as $user) {
            if ($user['id'] === $id) {
                return $user;
            }
        }
        // Not on the first page: the test database holds many users.
        $total = $page['pageCount'];
        for ($p = 2; $p <= $total; $p++) {
            foreach ((new SqlAdminUserReader($this->database))->read($p)['users'] as $user) {
                if ($user['id'] === $id) {
                    return $user;
                }
            }
        }
        self::fail('User not listed');
    }
}

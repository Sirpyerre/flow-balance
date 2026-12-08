<?php

declare(strict_types=1);

namespace FlowBalance\Admin\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

/** Read-only list of registered users with usage counts. Never selects hashes, tokens or amounts. */
final readonly class SqlAdminUserReader
{
    public const PAGE_SIZE = 25;
    private const LOCAL_ZONE = 'America/Mexico_City';

    public function __construct(private PDO $database) {}

    /** @return array{users: list<array<string, mixed>>, page: int, pageCount: int, total: int} */
    public function read(int $page): array
    {
        $total = (int) $this->database->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $pageCount = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, $page), $pageCount);
        $query = $this->database->prepare('SELECT id, name, email, created_at FROM users ORDER BY id DESC LIMIT ? OFFSET ?');
        $query->bindValue(1, self::PAGE_SIZE, PDO::PARAM_INT);
        $query->bindValue(2, ($page - 1) * self::PAGE_SIZE, PDO::PARAM_INT);
        $query->execute();
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        $ids = array_column($rows, 'id');
        $clients = $this->counts('clients', $ids);
        $projects = $this->counts('projects', $ids);
        $payments = $this->counts('payments', $ids, ' AND deleted_at IS NULL');
        $activity = $this->lastActivity($ids);
        return ['users' => array_map(static fn (array $row): array => [
            'id' => (string) $row['id'], 'name' => $row['name'], 'email' => $row['email'],
            'createdAt' => self::iso($row['created_at']),
            'lastActivityAt' => isset($activity[$row['id']]) ? self::iso($activity[$row['id']]) : null,
            'clientCount' => $clients[$row['id']] ?? 0,
            'projectCount' => $projects[$row['id']] ?? 0,
            'paymentCount' => $payments[$row['id']] ?? 0,
        ], $rows), 'page' => $page, 'pageCount' => $pageCount, 'total' => $total];
    }

    /** @param list<int|string> $ids @return array<int|string, int> */
    private function counts(string $table, array $ids, string $where = ''): array
    {
        if ($ids === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $query = $this->database->prepare("SELECT user_id, COUNT(*) AS total FROM {$table} WHERE user_id IN ({$marks}){$where} GROUP BY user_id");
        $query->execute($ids);
        return array_map('intval', array_column($query->fetchAll(PDO::FETCH_ASSOC), 'total', 'user_id'));
    }

    /** @param list<int|string> $ids @return array<int|string, string> */
    private function lastActivity(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $query = $this->database->prepare("SELECT user_id, MAX(last_activity_at) AS last_at FROM server_sessions
            WHERE user_id IN ({$marks}) AND authenticated_at IS NOT NULL GROUP BY user_id");
        $query->execute($ids);
        return array_column($query->fetchAll(PDO::FETCH_ASSOC), 'last_at', 'user_id');
    }

    private static function iso(string $utc): string
    {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(self::LOCAL_ZONE))->format(DATE_ATOM);
    }
}

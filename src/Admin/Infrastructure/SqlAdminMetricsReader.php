<?php

declare(strict_types=1);

namespace FlowBalance\Admin\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

/** Aggregate usage counts. Day boundaries are local (America/Mexico_City); stored times are UTC. */
final readonly class SqlAdminMetricsReader
{
    private const LOCAL_ZONE = 'America/Mexico_City';
    private const DAYS = 30;

    public function __construct(private PDO $database) {}

    /** @return array<string, mixed> */
    public function read(int $now): array
    {
        $local = new DateTimeZone(self::LOCAL_ZONE);
        $utc = new DateTimeZone('UTC');
        $today = (new DateTimeImmutable('@' . $now))->setTimezone($local)->setTime(0, 0);
        $start = static fn (int $daysBack): string => $today->modify("-{$daysBack} days")->setTimezone($utc)->format('Y-m-d H:i:s.u');
        $tomorrow = $today->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s.u');

        $registered = fn (string $from): int => $this->scalar('SELECT COUNT(*) FROM users WHERE created_at >= ? AND created_at < ?', [$from, $tomorrow]);
        $active = fn (string $from): int => $this->scalar('SELECT COUNT(DISTINCT user_id) FROM server_sessions
            WHERE user_id IS NOT NULL AND authenticated_at IS NOT NULL AND last_activity_at >= ? AND last_activity_at < ?', [$from, $tomorrow]);

        $query = $this->database->prepare('SELECT created_at FROM users WHERE created_at >= ? AND created_at < ?');
        $query->execute([$start(self::DAYS - 1), $tomorrow]);
        $perDay = [];
        foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $createdAt) {
            $day = (new DateTimeImmutable($createdAt, $utc))->setTimezone($local)->format('Y-m-d');
            $perDay[$day] = ($perDay[$day] ?? 0) + 1;
        }
        $series = [];
        for ($back = self::DAYS - 1; $back >= 0; $back--) {
            $day = $today->modify("-{$back} days")->format('Y-m-d');
            $series[] = ['date' => $day, 'count' => $perDay[$day] ?? 0];
        }
        return [
            'totalUsers' => $this->scalar('SELECT COUNT(*) FROM users', []),
            'registeredToday' => $registered($start(0)),
            'registered7d' => $registered($start(6)),
            'registered30d' => $registered($start(self::DAYS - 1)),
            'active7d' => $active($start(6)),
            'active30d' => $active($start(self::DAYS - 1)),
            'dailyRegistrations' => $series,
        ];
    }

    private function scalar(string $sql, array $values): int
    {
        $query = $this->database->prepare($sql);
        $query->execute($values);
        return (int) $query->fetchColumn();
    }
}

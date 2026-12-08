<?php

declare(strict_types=1);

use FlowBalance\Shared\Database\DatabaseConfig;
use Phinx\Db\Adapter\MysqlAdapter;
use Phinx\Migration\AbstractMigration;
use PHPUnit\Framework\TestCase;

/** Existing accounts keep their access: the migration counts them as confirmed since they were created. */
final class AccountTokensMigrationTest extends TestCase
{
    private const DATABASE = 'flow_balance_migration_test';

    private PDO $database;

    protected function setUp(): void
    {
        if (getenv('MIGRATION_TEST_DB_PASSWORD') === false) {
            self::markTestSkipped('Configure the dedicated migration test database');
        }
        require_once dirname(__DIR__, 2) . '/config/database.php'; // loads .env
        $this->database = DatabaseConfig::fromEnvironment(array_replace($_ENV, $_SERVER, getenv(), ['APP_ENV' => 'migration-testing']))->connect();
        self::assertSame(self::DATABASE, $this->database->query('SELECT DATABASE()')->fetchColumn(), 'Refusing to drop tables elsewhere');
        $this->emptyDatabase();
    }

    protected function tearDown(): void
    {
        if (isset($this->database)) {
            $this->emptyDatabase();
        }
    }

    private function emptyDatabase(): void
    {
        $tables = $this->database->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
        if ($tables !== []) {
            $this->database->exec('SET FOREIGN_KEY_CHECKS = 0');
            $this->database->exec('DROP TABLE IF EXISTS `' . implode('`, `', $tables) . '`');
            $this->database->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    public function testExistingAccountsAreConfirmedAndTheRollbackProtectsTokens(): void
    {
        $root = dirname(__DIR__, 2);
        $adapter = (new MysqlAdapter(['name' => self::DATABASE]))->setConnection($this->database);
        $migration = static function (string $class, string $file) use ($root, $adapter): AbstractMigration {
            require_once "$root/db/migrations/$file.php";
            return (new $class('testing', (int) substr($file, 0, 14)))->setAdapter($adapter);
        };
        $migration('CreateUsers', '20261118000100_create_users')->up();
        $migration('CreateAuthenticationState', '20261118000200_create_authentication_state')->up();
        $this->database->exec("INSERT INTO users (name, email, email_normalized, password_hash, created_at) VALUES
            ('Ana', 'ana@example.test', 'ana@example.test', 'unused', '2026-11-23 10:00:00.123456')");

        $tokens = $migration('AddEmailVerificationAndAccountTokens', '20261208000100_add_email_verification_and_account_tokens');
        $tokens->up();
        self::assertSame('2026-11-23 10:00:00.123456',
            $this->database->query("SELECT email_verified_at FROM users WHERE email = 'ana@example.test'")->fetchColumn());

        $this->database->exec("INSERT INTO users (name, email, email_normalized, password_hash) VALUES ('Luis', 'luis@example.test', 'luis@example.test', 'unused')");
        self::assertNull($this->database->query("SELECT email_verified_at FROM users WHERE email = 'luis@example.test'")->fetchColumn(),
            'New accounts start unconfirmed');

        $this->database->exec("INSERT INTO account_tokens (token_hash, user_id, purpose, created_at, expires_at)
            VALUES (REPEAT('a', 64), 2, 'email_verification', NOW(6), NOW(6))");
        try {
            $tokens->down();
            self::fail('Expected the rollback guard');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('Preserve the rows in account_tokens', $error->getMessage());
        }
        try {
            $this->database->exec("INSERT INTO account_tokens (token_hash, user_id, purpose, created_at, expires_at)
                VALUES (REPEAT('b', 64), 2, 'otro', NOW(6), NOW(6))");
            self::fail('Expected the purpose check');
        } catch (PDOException $error) {
            self::assertSame(4025, $error->errorInfo[1], $error->getMessage());
        }
        $this->database->exec('DELETE FROM account_tokens');
        $tokens->down();
        self::assertSame(0, (int) $this->database->query("SELECT COUNT(*) FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'email_verified_at'")->fetchColumn());
    }
}

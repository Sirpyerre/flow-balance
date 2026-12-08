<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddEmailVerificationAndAccountTokens extends AbstractMigration
{
    public function up(): void
    {
        $this->execute('ALTER TABLE users ADD COLUMN email_verified_at DATETIME(6) NULL AFTER password_hash');
        // Accounts that exist before this change keep their access: they count as confirmed since they were created.
        $this->execute('UPDATE users SET email_verified_at = created_at WHERE email_verified_at IS NULL');
        // Only the SHA-256 of each token is stored; the token itself travels in the link's fragment.
        $this->execute(<<<'SQL'
            CREATE TABLE account_tokens (
                token_hash CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_nopad_bin NOT NULL PRIMARY KEY,
                user_id BIGINT NOT NULL,
                purpose VARCHAR(32) NOT NULL CHECK (purpose IN ('email_verification', 'password_reset')),
                created_at DATETIME(6) NOT NULL,
                expires_at DATETIME(6) NOT NULL,
                used_at DATETIME(6) NULL,
                INDEX account_tokens_user_purpose_index (user_id, purpose, created_at),
                FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        // sent_at holds a JSON array of epoch seconds, like login_throttles.failed_at.
        $this->execute(<<<'SQL'
            CREATE TABLE mail_throttles (
                key_hash CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_nopad_bin NOT NULL PRIMARY KEY,
                sent_at JSON NOT NULL DEFAULT '[]',
                updated_at DATETIME(6) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(): void
    {
        if ($this->fetchRow('SELECT 1 FROM account_tokens LIMIT 1')) {
            throw new RuntimeException('Preserve the rows in account_tokens before rolling back');
        }
        $this->execute('DROP TABLE mail_throttles');
        $this->execute('DROP TABLE account_tokens');
        $this->execute('ALTER TABLE users DROP COLUMN email_verified_at');
    }
}

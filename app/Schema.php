<?php
declare(strict_types=1);

/**
 * 轻量结构迁移：保证旧版本升级后拥有新表。
 * 后续更新包可把增量 SQL 放到 sql/migrations/，Updater 会按文件名执行一次。
 */
class Schema
{
    public const VERSION = 3;

    public static function ensure(bool $force = false): void
    {
        try {
            $current = (int)setting('schema_version', 0, 0);
        } catch (Throwable $ex) {
            return; // 还没安装完成，交给 install.php
        }
        if (!$force && $current >= self::VERSION) {
            self::runPendingMigrations();
            return;
        }

        $pdo = Database::pdo();
        $pdo->exec("CREATE TABLE IF NOT EXISTS `ledgers` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(60) NOT NULL,
            `owner_id` INT UNSIGNED NOT NULL,
            `kind` VARCHAR(12) NOT NULL DEFAULT 'personal',
            `currency` CHAR(3) NOT NULL DEFAULT 'CNY',
            `note` VARCHAR(200) NOT NULL DEFAULT '',
            `archived` TINYINT NOT NULL DEFAULT 0,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_owner` (`owner_id`, `archived`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `ledger_members` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `ledger_id` INT UNSIGNED NOT NULL,
            `user_id` INT UNSIGNED NOT NULL,
            `role` VARCHAR(12) NOT NULL DEFAULT 'viewer',
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_ledger_user` (`ledger_id`, `user_id`),
            KEY `idx_user` (`user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `attachments` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id` INT UNSIGNED NOT NULL,
            `transaction_id` INT UNSIGNED NOT NULL,
            `original_name` VARCHAR(200) NOT NULL DEFAULT '',
            `stored_name` VARCHAR(200) NOT NULL,
            `mime` VARCHAR(80) NOT NULL DEFAULT '',
            `size` INT UNSIGNED NOT NULL DEFAULT 0,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_user_tx` (`user_id`, `transaction_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `updates` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id` INT UNSIGNED NOT NULL,
            `from_version` VARCHAR(30) NOT NULL DEFAULT '',
            `to_version` VARCHAR(30) NOT NULL DEFAULT '',
            `package` VARCHAR(200) NOT NULL DEFAULT '',
            `status` VARCHAR(16) NOT NULL DEFAULT 'success',
            `note` TEXT NULL,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_created` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        foreach (['accounts', 'categories', 'transactions', 'recurring', 'budgets', 'debts'] as $table) {
            self::addLedgerColumn($pdo, $table);
        }

        self::addIndex($pdo, 'accounts', 'idx_ledger', '(`ledger_id`, `archived`)');
        self::addIndex($pdo, 'categories', 'idx_ledger_type', '(`ledger_id`, `type`, `parent_id`)');
        self::addIndex($pdo, 'transactions', 'idx_ledger_date', '(`ledger_id`, `occurred_at`)');
        self::addIndex($pdo, 'transactions', 'idx_ledger_account', '(`ledger_id`, `account_id`)');
        self::addIndex($pdo, 'transactions', 'idx_ledger_category', '(`ledger_id`, `category_id`)');
        self::addIndex($pdo, 'transactions', 'idx_ledger_tx', '(`ledger_id`, `to_account_id`)');
        self::addIndex($pdo, 'recurring', 'idx_ledger', '(`ledger_id`, `active`, `next_run`)');
        self::addIndex($pdo, 'budgets', 'idx_ledger_year', '(`ledger_id`, `year`)');
        self::addIndex($pdo, 'debts', 'idx_ledger', '(`ledger_id`, `status`)');
        self::addIndex($pdo, 'attachments', 'idx_tx', '(`transaction_id`)');

        // 1.0.x 升级：每个老用户的数据归入其默认账本
        $users = $pdo->query('SELECT id, username FROM users ORDER BY id')->fetchAll();
        foreach ($users as $u) {
            $uid = (int)$u['id'];
            $st = $pdo->prepare('SELECT id FROM ledgers WHERE owner_id = ? ORDER BY id ASC LIMIT 1');
            $st->execute([$uid]);
            $lid = (int)($st->fetchColumn() ?: 0);
            if ($lid <= 0) {
                $ins = $pdo->prepare('INSERT INTO ledgers (name, owner_id, kind, currency, note, archived, created_at) VALUES (?,?,?,?,?,0,?)');
                $ins->execute(['我的账本', $uid, 'personal', 'CNY', '', date('Y-m-d H:i:s')]);
                $lid = (int)$pdo->lastInsertId();
            }
            $mem = $pdo->prepare('INSERT INTO ledger_members (ledger_id, user_id, role, created_at) VALUES (?,?,?,?)
                                  ON DUPLICATE KEY UPDATE role = VALUES(role)');
            $mem->execute([$lid, $uid, 'owner', date('Y-m-d H:i:s')]);
            foreach (['accounts', 'categories', 'transactions', 'recurring', 'budgets', 'debts'] as $table) {
                $up = $pdo->prepare("UPDATE `$table` SET ledger_id = ? WHERE user_id = ? AND ledger_id = 0");
                $up->execute([$lid, $uid]);
            }
        }

        set_setting('schema_version', self::VERSION, 0);
        self::runPendingMigrations();
    }

    private static function addLedgerColumn(PDO $pdo, string $table): void
    {
        self::addColumn($pdo, $table, 'ledger_id', 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER `user_id`');
    }

    private static function addColumn(PDO $pdo, string $table, string $column, string $definition): void
    {
        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $st->execute([$table, $column]);
        if ((int)$st->fetchColumn() > 0) {
            return;
        }
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }

    private static function addIndex(PDO $pdo, string $table, string $name, string $columns): void
    {
        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
        $st->execute([$table, $name]);
        if ((int)$st->fetchColumn() > 0) {
            return;
        }
        $pdo->exec("ALTER TABLE `$table` ADD KEY `$name` $columns");
    }

    /** 执行 sql/migrations 下尚未执行过的增量脚本 */
    public static function runPendingMigrations(): void
    {
        $dir = APP_ROOT . '/sql/migrations';
        if (!is_dir($dir)) {
            return;
        }
        $files = glob($dir . '/*.sql') ?: [];
        sort($files, SORT_STRING);
        if (!$files) {
            return;
        }
        $applied = setting_json('applied_migrations', [], 0);
        $applied = is_array($applied) ? $applied : [];
        $pdo = Database::pdo();
        $changed = false;
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $applied, true)) {
                continue;
            }
            $sql = (string)file_get_contents($file);
            foreach (self::splitSql($sql) as $statement) {
                $pdo->exec($statement);
            }
            $applied[] = $name;
            $changed = true;
        }
        if ($changed) {
            set_setting('applied_migrations', json_encode(array_values(array_unique($applied)), JSON_UNESCAPED_UNICODE), 0);
        }
    }

    /** 引号感知的 SQL 切分，够用于迁移脚本 */
    public static function splitSql(string $sql): array
    {
        $out = [];
        $buf = '';
        $inS = false;
        $inD = false;
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            if ($ch === '\\' && ($inS || $inD)) {
                $buf .= $ch . ($sql[$i + 1] ?? '');
                $i++;
                continue;
            }
            if ($ch === "'" && !$inD) {
                $inS = !$inS;
            } elseif ($ch === '"' && !$inS) {
                $inD = !$inD;
            }
            if ($ch === ';' && !$inS && !$inD) {
                $stmt = trim($buf);
                if ($stmt !== '') {
                    $out[] = $stmt;
                }
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        $stmt = trim($buf);
        if ($stmt !== '') {
            $out[] = $stmt;
        }
        return $out;
    }
}

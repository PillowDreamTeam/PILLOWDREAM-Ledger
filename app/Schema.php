<?php
declare(strict_types=1);

/**
 * 轻量结构迁移：保证旧版本升级后拥有新表。
 * 后续更新包可把增量 SQL 放到 sql/migrations/，Updater 会按文件名执行一次。
 */
class Schema
{
    public const VERSION = 2;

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
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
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

        set_setting('schema_version', self::VERSION, 0);
        self::runPendingMigrations();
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

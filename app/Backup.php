<?php
declare(strict_types=1);

/**
 * 数据库备份 / 还原（纯 PHP，不依赖 mysqldump）
 */
class Backup
{
    public static function dir(): string
    {
        $dir = APP_ROOT . '/storage/backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /** 生成完整 SQL 文本 */
    public static function dump(): string
    {
        $pdo = db();
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $sql = "-- 枕梦记账 PILLOWDREAM Ledger 数据备份\n-- 生成时间：" . now() . "\n"
            . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach ($tables as $table) {
            $create = $pdo->query('SHOW CREATE TABLE `' . $table . '`')->fetch(PDO::FETCH_NUM);
            $sql .= "DROP TABLE IF EXISTS `$table`;\n" . $create[1] . ";\n\n";

            $rows = $pdo->query('SELECT * FROM `' . $table . '`')->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) {
                continue;
            }
            $cols = array_keys($rows[0]);
            $colList = '`' . implode('`,`', $cols) . '`';
            $chunks = array_chunk($rows, 80);
            foreach ($chunks as $chunk) {
                $values = [];
                foreach ($chunk as $row) {
                    $vals = [];
                    foreach ($cols as $col) {
                        $v = $row[$col];
                        if ($v === null) {
                            $vals[] = 'NULL';
                        } elseif (is_int($v) || is_float($v)) {
                            $vals[] = (string)$v;
                        } else {
                            $vals[] = $pdo->quote((string)$v);
                        }
                    }
                    $values[] = '(' . implode(',', $vals) . ')';
                }
                $sql .= "INSERT INTO `$table` ($colList) VALUES\n" . implode(",\n", $values) . ";\n";
            }
            $sql .= "\n";
        }
        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
        return $sql;
    }

    /** 创建备份文件并登记 */
    public static function create(string $kind = 'manual', ?int $userId = null): array
    {
        $sql = self::dump();
        $name = 'pillowdream-' . date('Ymd-His') . '.sql';
        $path = self::dir() . '/' . $name;
        if (file_put_contents($path, $sql) === false) {
            throw new RuntimeException('备份写入失败，请检查 storage/backups 目录权限');
        }
        $size = filesize($path) ?: 0;
        q('INSERT INTO backups (user_id, filename, size, kind, status, created_at) VALUES (?,?,?,?,?,?)',
            [$userId, $name, $size, $kind, 'ok', now()]);
        self::prune();
        return ['filename' => $name, 'size' => $size, 'path' => $path];
    }

    /** 只保留最近 N 份 */
    public static function prune(): void
    {
        $keep = max(3, (int)setting('backup_keep', 20, 0));
        $rows = all('SELECT * FROM backups ORDER BY id DESC');
        $index = 0;
        foreach ($rows as $row) {
            $index++;
            if ($index <= $keep) {
                continue;
            }
            $path = self::dir() . '/' . basename($row['filename']);
            if (is_file($path)) {
                @unlink($path);
            }
            q('DELETE FROM backups WHERE id = ?', [$row['id']]);
        }
    }

    /** 执行 SQL 文本（还原） */
    public static function restore(string $sql): int
    {
        $pdo = db();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $count = 0;
        foreach (self::splitStatements($sql) as $stmt) {
            $trimmed = trim($stmt);
            if ($trimmed === '' || str_starts_with($trimmed, '--')) {
                continue;
            }
            try {
                $pdo->exec($trimmed);
                $count++;
            } catch (Throwable $ex) {
                $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
                throw new RuntimeException('还原失败（第 ' . ($count + 1) . ' 条语句）：' . $ex->getMessage());
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        return $count;
    }

    /** 按分号切分 SQL，忽略引号/注释内的分号 */
    public static function splitStatements(string $sql): array
    {
        $out = [];
        $buf = '';
        $len = strlen($sql);
        $inS = $inD = $inB = false;
        $inLineComment = $inBlockComment = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';

            if ($inLineComment) {
                $buf .= $ch;
                if ($ch === "\n") {
                    $inLineComment = false;
                }
                continue;
            }
            if ($inBlockComment) {
                $buf .= $ch;
                if ($ch === '*' && $next === '/') {
                    $buf .= '/';
                    $i++;
                    $inBlockComment = false;
                }
                continue;
            }
            if (!$inS && !$inD && !$inB) {
                if ($ch === '-' && $next === '-') {
                    $inLineComment = true;
                    $buf .= $ch;
                    continue;
                }
                if ($ch === '#') {
                    $inLineComment = true;
                    $buf .= $ch;
                    continue;
                }
                if ($ch === '/' && $next === '*') {
                    $inBlockComment = true;
                    $buf .= '/*';
                    $i++;
                    continue;
                }
            }

            if ($ch === '\\' && ($inS || $inD)) {
                $buf .= $ch . $next;
                $i++;
                continue;
            }
            if ($ch === "'" && !$inD && !$inB) {
                $inS = !$inS;
            } elseif ($ch === '"' && !$inS && !$inB) {
                $inD = !$inD;
            } elseif ($ch === '`' && !$inS && !$inD) {
                $inB = !$inB;
            } elseif ($ch === ';' && !$inS && !$inD && !$inB) {
                $out[] = $buf;
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        if (trim($buf) !== '') {
            $out[] = $buf;
        }
        return $out;
    }
}

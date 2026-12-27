<?php
declare(strict_types=1);

/**
 * 更新包上传与应用。
 *
 * 更新包格式（zip 根目录）：
 *   manifest.json  {"product":"pillowdream-ledger","version":"1.0.1","notes":"更新说明"}
 *   VERSION        1.0.1（可选，按 manifest 写入）
 *   index.php / cron.php / app/ / assets/ / sql/ ...
 *
 * 不允许覆盖 config/ 与 storage/；更新前自动备份当前代码与数据库。
 */
class Updater
{
    public const PRODUCT = 'pillowdream-ledger';
    public const MAX_BYTES = 52428800; // 50MB

    private const ROOT_FILES = [
        'index.php', 'cron.php', 'install.php', 'README.md',
        'manifest.webmanifest', 'sw.js', 'VERSION',
    ];
    private const ALLOWED_DIRS = ['app', 'assets', 'docs', 'sql'];

    public static function dir(): string
    {
        $dir = APP_ROOT . '/storage/updates';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    public static function applyUpload(int $userId): array
    {
        $file = $_FILES['update_zip'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException('请选择更新包（.zip）');
        }
        if ((int)$file['error'] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('更新包上传失败，错误代码 ' . (int)$file['error'] . '（可能超过服务器 upload_max_filesize）');
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0) {
            throw new InvalidArgumentException('更新包为空');
        }
        if ($size > self::MAX_BYTES) {
            throw new InvalidArgumentException('更新包不能超过 50MB');
        }
        $name = (string)($file['name'] ?? '');
        if (strtolower((string)pathinfo($name, PATHINFO_EXTENSION)) !== 'zip') {
            throw new InvalidArgumentException('更新包必须是 .zip 文件');
        }

        $tmpZip = self::dir() . '/upload-' . bin2hex(random_bytes(6)) . '.zip';
        if (!@move_uploaded_file((string)$file['tmp_name'], $tmpZip)) {
            throw new RuntimeException('更新包保存失败，请检查 storage/updates 权限');
        }

        $work = self::dir() . '/work-' . bin2hex(random_bytes(6));
        $backupZip = '';
        $fromVersion = APP_VERSION;
        try {
            $zip = new ZipArchive();
            if ($zip->open($tmpZip) !== true) {
                throw new InvalidArgumentException('无法读取这个 zip，可能已损坏');
            }
            if ($zip->numFiles > 3000) {
                $zip->close();
                throw new InvalidArgumentException('更新包文件数量过多');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = (string)$zip->statIndex($i)['name'];
                self::assertEntry($entry);
            }
            if (!@mkdir($work, 0775, true) && !is_dir($work)) {
                $zip->close();
                throw new RuntimeException('无法创建更新临时目录');
            }
            if (!$zip->extractTo($work)) {
                $zip->close();
                throw new RuntimeException('解压更新包失败');
            }
            $zip->close();

            $manifestPath = self::findManifest($work);
            if ($manifestPath === null) {
                throw new InvalidArgumentException('更新包缺少 manifest.json');
            }
            $manifest = json_decode((string)file_get_contents($manifestPath), true);
            if (!is_array($manifest)) {
                throw new InvalidArgumentException('manifest.json 不是有效的 JSON');
            }
            if (($manifest['product'] ?? '') !== self::PRODUCT) {
                throw new InvalidArgumentException('这不是枕梦记账的更新包（product 应为 ' . self::PRODUCT . '）');
            }
            $version = trim((string)($manifest['version'] ?? ''));
            if (!preg_match('/^\d+\.\d+\.\d+([.-][0-9A-Za-z.-]+)?$/', $version)) {
                throw new InvalidArgumentException('manifest.json 中的版本号格式不正确');
            }
            if (version_compare($version, $fromVersion, '<')) {
                throw new InvalidArgumentException('更新包版本 ' . $version . ' 低于当前版本 ' . $fromVersion . '，不能降级');
            }
            $source = dirname($manifestPath);
            $files = self::collectFiles($source);
            if (!$files) {
                throw new InvalidArgumentException('更新包里没有可更新的程序文件');
            }

            // 1) 备份当前代码，再备份数据库
            $backupZip = self::backupCode($fromVersion);
            Backup::create('pre_update', $userId);

            // 2) 覆盖程序文件（config/ 与 storage/ 不在允许列表）
            foreach ($files as $rel) {
                $target = APP_ROOT . '/' . $rel;
                $parent = dirname($target);
                if (!is_dir($parent) && !@mkdir($parent, 0775, true) && !is_dir($parent)) {
                    throw new RuntimeException('无法创建目录：' . $rel);
                }
                if (!@copy($source . '/' . $rel, $target)) {
                    throw new RuntimeException('写入文件失败：' . $rel);
                }
            }

            // 清掉 stat 与 opcache，确保下一次请求加载新代码（否则旧自动加载表会短暂缺类）
            clearstatcache(true);
            foreach ($files as $rel) {
                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate(APP_ROOT . '/' . $rel, true);
                }
            }
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }
            // 兼容 opcache.revalidate_freq=2 的部署：留出重新校验时间，避免刷新后仍读到旧文件
            usleep(2500000);

            // 3) 写入版本号并执行结构迁移
            if (@file_put_contents(APP_ROOT . '/VERSION', $version . "\n") === false) {
                throw new RuntimeException('无法写入 VERSION 文件');
            }
            Schema::ensure(true);
            Schema::runPendingMigrations();

            q(
                'INSERT INTO updates (user_id, from_version, to_version, package, status, note, created_at) VALUES (?,?,?,?,?,?,?)',
                [$userId, $fromVersion, $version, mb_substr($name, 0, 180), 'success', (string)($manifest['notes'] ?? ''), now()]
            );
            self::rmTree($work);
            @unlink($tmpZip);

            return [
                'ok' => true,
                'from' => $fromVersion,
                'version' => $version,
                'backup' => basename($backupZip),
                'files' => count($files),
                'notes' => (string)($manifest['notes'] ?? ''),
            ];
        } catch (Throwable $ex) {
            if ($backupZip !== '' && is_file($backupZip)) {
                try {
                    $restore = new ZipArchive();
                    if ($restore->open($backupZip) === true) {
                        $restore->extractTo(APP_ROOT);
                        $restore->close();
                    }
                } catch (Throwable $ignored) {
                }
            }
            try {
                q(
                    'INSERT INTO updates (user_id, from_version, to_version, package, status, note, created_at) VALUES (?,?,?,?,?,?,?)',
                    [$userId, $fromVersion, '', mb_substr($name, 0, 180), 'failed', mb_substr($ex->getMessage(), 0, 1000), now()]
                );
            } catch (Throwable $ignored) {
            }
            self::rmTree($work);
            @unlink($tmpZip);
            throw $ex;
        }
    }

    private static function assertEntry(string $entry): void
    {
        $entry = str_replace('\\', '/', $entry);
        if ($entry === '' || str_starts_with($entry, '/') || preg_match('#(^|/)\.\.(/|$)#', $entry)) {
            throw new InvalidArgumentException('更新包包含非法路径');
        }
        if (preg_match('#(^|/)\.#', $entry)) {
            throw new InvalidArgumentException('更新包不能包含隐藏文件');
        }
        $top = explode('/', $entry)[0];
        if ($top === 'config' || $top === 'storage') {
            throw new InvalidArgumentException('更新包不允许修改 config/ 或 storage/');
        }
    }

    private static function findManifest(string $work): ?string
    {
        if (is_file($work . '/manifest.json')) {
            return $work . '/manifest.json';
        }
        foreach (scandir($work) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            if (is_dir($work . '/' . $item) && is_file($work . '/' . $item . '/manifest.json')) {
                return $work . '/' . $item . '/manifest.json';
            }
        }
        return null;
    }

    /** @return string[] 相对程序根目录的文件列表 */
    private static function collectFiles(string $source): array
    {
        $out = [];
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $info) {
            if (!$info->isFile()) {
                continue;
            }
            $rel = str_replace('\\', '/', substr($info->getPathname(), strlen($source) + 1));
            if ($rel === 'manifest.json') {
                continue;
            }
            $top = explode('/', $rel)[0];
            if (!in_array($top, self::ALLOWED_DIRS, true) && !in_array($rel, self::ROOT_FILES, true)) {
                throw new InvalidArgumentException('更新包包含不允许的文件：' . $rel);
            }
            $out[] = $rel;
        }
        sort($out, SORT_STRING);
        return $out;
    }

    /** 把当前程序（不含 config/storage）压缩为回滚包 */
    private static function backupCode(string $version): string
    {
        $file = self::dir() . '/code-backup-' . preg_replace('/[^0-9A-Za-z.-]/', '', $version) . '-' . date('Ymd-His') . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('无法创建代码备份');
        }
        foreach (self::ALLOWED_DIRS as $dir) {
            $path = APP_ROOT . '/' . $dir;
            if (!is_dir($path)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $info) {
                if ($info->isFile()) {
                    $rel = str_replace('\\', '/', substr($info->getPathname(), strlen(APP_ROOT) + 1));
                    $zip->addFile($info->getPathname(), $rel);
                }
            }
        }
        foreach (self::ROOT_FILES as $rel) {
            if (is_file(APP_ROOT . '/' . $rel)) {
                $zip->addFile(APP_ROOT . '/' . $rel, $rel);
            }
        }
        foreach (['.htaccess', '.gitignore'] as $rel) {
            if (is_file(APP_ROOT . '/' . $rel)) {
                $zip->addFile(APP_ROOT . '/' . $rel, $rel);
            }
        }
        $zip->close();
        return $file;
    }

    private static function rmTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $info) {
            if ($info->isDir()) {
                @rmdir($info->getPathname());
            } else {
                @unlink($info->getPathname());
            }
        }
        @rmdir($dir);
    }
}

<?php
declare(strict_types=1);

/**
 * 记账凭据：PDF / PNG / JPG 上传、读取与删除
 * 文件保存在 storage/uploads/年/月/，数据库只存相对路径。
 */
class Attachments
{
    public const MAX_BYTES = 10485760; // 单张 10MB
    public const MAX_FILES = 5;

    private const MIME_MAP = [
        'pdf'  => ['application/pdf'],
        'png'  => ['image/png'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
    ];

    public static function dir(): string
    {
        return APP_ROOT . '/storage/uploads';
    }

    /** 将 $_FILES['attachments'] 规整为逐条文件数组 */
    public static function fromRequest(string $field = 'attachments'): array
    {
        $f = $_FILES[$field] ?? null;
        if (!is_array($f) || !isset($f['name'])) {
            return [];
        }
        $names = is_array($f['name']) ? $f['name'] : [$f['name']];
        $tmp = is_array($f['tmp_name']) ? $f['tmp_name'] : [$f['tmp_name']];
        $errs = is_array($f['error']) ? $f['error'] : [$f['error']];
        $sizes = is_array($f['size']) ? $f['size'] : [$f['size']];
        $out = [];
        foreach ($names as $i => $name) {
            $err = (int)($errs[$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = [
                'name' => (string)$name,
                'tmp_name' => (string)($tmp[$i] ?? ''),
                'error' => $err,
                'size' => (int)($sizes[$i] ?? 0),
            ];
        }
        return $out;
    }

    /** 上传前校验；不通过直接抛异常，避免产生“记了账但凭据没存上” */
    public static function validate(array $items): void
    {
        if (count($items) > self::MAX_FILES) {
            throw new InvalidArgumentException('每笔最多上传 ' . self::MAX_FILES . ' 张凭据');
        }
        if ($items && !is_dir(self::dir()) && !@mkdir(self::dir(), 0775, true) && !is_dir(self::dir())) {
            throw new RuntimeException('凭据目录无法创建，请检查 storage 权限');
        }
        foreach ($items as $item) {
            $err = (int)$item['error'];
            if ($err !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException(self::uploadError($err));
            }
            $size = (int)$item['size'];
            if ($size <= 0) {
                throw new InvalidArgumentException('凭据文件为空：' . $item['name']);
            }
            if ($size > self::MAX_BYTES) {
                throw new InvalidArgumentException('单张凭据不能超过 10MB：' . $item['name']);
            }
            $ext = strtolower((string)pathinfo((string)$item['name'], PATHINFO_EXTENSION));
            if (!isset(self::MIME_MAP[$ext])) {
                throw new InvalidArgumentException('只支持 PDF、PNG、JPG 凭据：' . $item['name']);
            }
            $tmp = (string)$item['tmp_name'];
            if ($tmp === '' || !is_file($tmp)) {
                throw new InvalidArgumentException('凭据上传失败：' . $item['name']);
            }
            $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
            if (!in_array($mime, self::MIME_MAP[$ext], true)) {
                throw new InvalidArgumentException('文件内容与扩展名不符：' . $item['name']);
            }
            if ($ext === 'pdf') {
                $head = (string)file_get_contents($tmp, false, null, 0, 5);
                if ($head !== '%PDF-') {
                    throw new InvalidArgumentException('不是有效的 PDF 文件：' . $item['name']);
                }
            } else {
                $info = @getimagesize($tmp);
                if (!$info || !in_array($info['mime'] ?? '', ['image/png', 'image/jpeg'], true)) {
                    throw new InvalidArgumentException('不是有效的图片文件：' . $item['name']);
                }
            }
        }
    }

    /** 保存到磁盘并写入数据库，返回成功数量 */
    public static function store(int $userId, int $txId, array $items): int
    {
        if (!$items) {
            return 0;
        }
        if (!one('SELECT id FROM transactions WHERE id = ? AND user_id = ?', [$txId, $userId])) {
            throw new InvalidArgumentException('记录不存在');
        }
        $base = self::dir();
        $sub = date('Y') . '/' . date('m');
        $targetDir = $base . '/' . $sub;
        if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            throw new RuntimeException('凭据目录无法写入，请检查 storage/uploads 权限');
        }
        $saved = 0;
        foreach ($items as $item) {
            $ext = strtolower((string)pathinfo((string)$item['name'], PATHINFO_EXTENSION));
            $stored = $sub . '/' . bin2hex(random_bytes(12)) . '.' . $ext;
            $dest = $base . '/' . $stored;
            if (!@move_uploaded_file((string)$item['tmp_name'], $dest)) {
                continue;
            }
            @chmod($dest, 0640);
            $original = self::cleanName((string)$item['name']);
            $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($dest);
            q(
                'INSERT INTO attachments (user_id, transaction_id, original_name, stored_name, mime, size, created_at)
                 VALUES (?,?,?,?,?,?,?)',
                [$userId, $txId, $original, $stored, $mime, (int)filesize($dest), now()]
            );
            $saved++;
        }
        return $saved;
    }

    public static function forTransaction(int $txId, int $userId): array
    {
        return all(
            'SELECT * FROM attachments WHERE transaction_id = ? AND user_id = ? ORDER BY id ASC',
            [$txId, $userId]
        );
    }

    public static function one(int $id, int $userId): ?array
    {
        return one('SELECT * FROM attachments WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    /** 绝对路径，并确保没有逃出上传目录 */
    public static function path(array $row): ?string
    {
        $base = realpath(self::dir());
        $path = realpath(self::dir() . '/' . ltrim((string)$row['stored_name'], '/'));
        if (!$base || !$path || !str_starts_with($path, $base . DIRECTORY_SEPARATOR) || !is_file($path)) {
            return null;
        }
        return $path;
    }

    public static function delete(int $id, int $userId): bool
    {
        $row = self::one($id, $userId);
        if (!$row) {
            return false;
        }
        $path = self::path($row);
        if ($path) {
            @unlink($path);
        }
        q('DELETE FROM attachments WHERE id = ? AND user_id = ?', [$id, $userId]);
        return true;
    }

    public static function deleteForTransaction(int $txId, int $userId): void
    {
        foreach (self::forTransaction($txId, $userId) as $row) {
            $path = self::path($row);
            if ($path) {
                @unlink($path);
            }
        }
        q('DELETE FROM attachments WHERE transaction_id = ? AND user_id = ?', [$txId, $userId]);
    }

    public static function humanSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1) . ' MB';
        }
        return max(1, (int)round($bytes / 1024)) . ' KB';
    }

    private static function cleanName(string $name): string
    {
        $name = basename(str_replace(['\\', "\0"], ['/', ''], $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? $name;
        return mb_substr(trim($name), 0, 180);
    }

    private static function uploadError(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => '凭据文件超过服务器允许的大小',
            UPLOAD_ERR_PARTIAL => '凭据只上传了一部分，请重试',
            UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时目录',
            UPLOAD_ERR_CANT_WRITE => '服务器无法写入凭据',
            UPLOAD_ERR_EXTENSION => '上传被服务器扩展中止',
            default => '凭据上传失败（代码 ' . $code . '）',
        };
    }
}

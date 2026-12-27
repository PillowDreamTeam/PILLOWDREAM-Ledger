<?php
declare(strict_types=1);

/**
 * 站点外观：favicon 与自定义 CSS（仅系统管理员设置）。
 */
class Branding
{
    public const MAX_FAVICON_BYTES = 524288;

    public static function dir(): string
    {
        return APP_ROOT . '/storage/brand';
    }

    public static function favicon(): ?array
    {
        $name = basename((string)setting('site_favicon', '', 0));
        if ($name === '') {
            return null;
        }
        $path = self::dir() . '/' . $name;
        if (!is_file($path)) {
            return null;
        }
        $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
        $types = ['png' => 'image/png', 'ico' => 'image/x-icon', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];
        return [
            'name' => $name,
            'path' => $path,
            'type' => $types[$ext] ?? 'application/octet-stream',
        ];
    }

    public static function faviconUrl(): string
    {
        return self::favicon() ? url('brand') : base_url('assets/icons/icon-192.png');
    }

    public static function faviconType(): string
    {
        $f = self::favicon();
        return $f ? $f['type'] : 'image/png';
    }

    public static function saveFavicon(?array $file, bool $remove = false): ?string
    {
        if ($remove) {
            $old = self::favicon();
            if ($old) {
                @unlink($old['path']);
            }
            forget_setting('site_favicon', 0);
            return null;
        }
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        $err = (int)($file['error'] ?? UPLOAD_ERR_OK);
        if ($err !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('图标上传失败，请重试');
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_FAVICON_BYTES) {
            throw new InvalidArgumentException('站点图标需小于 512KB');
        }
        $ext = strtolower((string)pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, ['png', 'ico', 'jpg', 'jpeg'], true)) {
            throw new InvalidArgumentException('站点图标仅支持 PNG、ICO、JPG');
        }
        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp)) {
            throw new InvalidArgumentException('图标上传失败，请重试');
        }
        $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if ($ext === 'ico') {
            $head = (string)file_get_contents($tmp, false, null, 0, 4);
            if ($head !== "\x00\x00\x01\x00") {
                throw new InvalidArgumentException('不是有效的 ICO 图标');
            }
        } elseif ($ext === 'png') {
            $info = @getimagesize($tmp);
            if (!$info || ($info['mime'] ?? '') !== 'image/png') {
                throw new InvalidArgumentException('不是有效的 PNG 图标');
            }
        } else {
            $info = @getimagesize($tmp);
            if (!$info || ($info['mime'] ?? '') !== 'image/jpeg') {
                throw new InvalidArgumentException('不是有效的 JPG 图标');
            }
        }
        if (!is_dir(self::dir()) && !@mkdir(self::dir(), 0775, true) && !is_dir(self::dir())) {
            throw new RuntimeException('图标目录无法创建，请检查 storage 权限');
        }
        $name = 'favicon-' . bin2hex(random_bytes(8)) . '.' . $ext;
        $dest = self::dir() . '/' . $name;
        if (!@move_uploaded_file($tmp, $dest)) {
            throw new RuntimeException('图标保存失败，请检查 storage/brand 权限');
        }
        @chmod($dest, 0644);
        $old = self::favicon();
        if ($old && $old['name'] !== $name) {
            @unlink($old['path']);
        }
        set_setting('site_favicon', $name, 0);
        return $name;
    }

    /** 自定义 CSS 只允许管理员写入；过滤样式标签闭合，避免逃逸 */
    public static function customCss(): string
    {
        $css = (string)setting('custom_css', '', 0);
        if ($css === '') {
            return '';
        }
        $css = str_ireplace(['</style', '<!--'], ['<\/style', ''], $css);
        return mb_substr($css, 0, 100000);
    }

    public static function saveCss(string $css): void
    {
        $css = str_ireplace(['</style', '<!--'], ['<\/style', ''], $css);
        set_setting('custom_css', mb_substr(trim($css), 0, 100000), 0);
    }
}

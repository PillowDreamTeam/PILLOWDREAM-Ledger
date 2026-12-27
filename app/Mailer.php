<?php
declare(strict_types=1);

/**
 * 极简 SMTP 邮件发送（支持 SSL / STARTTLS、HTML、附件）
 */
class Mailer
{
    public static function config(): array
    {
        return [
            'host' => (string)setting('smtp_host', '', 0),
            'port' => (int)setting('smtp_port', 465, 0),
            'secure' => (string)setting('smtp_secure', 'ssl', 0),
            'user' => (string)setting('smtp_user', '', 0),
            'pass' => (string)setting('smtp_pass', '', 0),
            'from' => (string)setting('smtp_from', '', 0),
            'from_name' => (string)setting('smtp_from_name', '枕梦记账 PILLOWDREAM Ledger', 0),
        ];
    }

    public static function configured(): bool
    {
        $c = self::config();
        return $c['host'] !== '' && $c['from'] !== '';
    }

    /**
     * @param array $attachments [['name'=>'a.xlsx','data'=>binary]]
     */
    public static function send(string $to, string $subject, string $html, array $attachments = []): void
    {
        $c = self::config();
        if (!self::configured()) {
            throw new RuntimeException('SMTP 未配置');
        }
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('收件邮箱格式不正确');
        }
        if (!filter_var($c['from'], FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('发件邮箱格式不正确，请到「设置 → 邮件与月报」修改');
        }

        $host = $c['host'];
        $port = $c['port'] ?: ($c['secure'] === 'ssl' ? 465 : 587);
        $timeout = 20;
        $remote = ($c['secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $context = stream_context_create([
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false],
        ]);
        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
        if (!$sock) {
            throw new RuntimeException('连接 SMTP 服务器失败：' . $errstr . ' (' . $errno . ')');
        }
        stream_set_timeout($sock, $timeout);

        try {
            self::expect($sock, 220);
            $ehloHost = 'localhost';
            self::cmd($sock, 'EHLO ' . $ehloHost, 250);

            if ($c['secure'] === 'tls') {
                self::cmd($sock, 'STARTTLS', 220);
                if (!stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('STARTTLS 加密失败');
                }
                self::cmd($sock, 'EHLO ' . $ehloHost, 250);
            }

            if ($c['user'] !== '') {
                self::cmd($sock, 'AUTH LOGIN', 334);
                self::cmd($sock, base64_encode($c['user']), 334);
                self::cmd($sock, base64_encode($c['pass']), 235);
            }

            self::cmd($sock, 'MAIL FROM:<' . $c['from'] . '>', 250);
            self::cmd($sock, 'RCPT TO:<' . $to . '>', 250, true);
            self::cmd($sock, 'DATA', 354);

            $body = self::buildMessage($c, $to, $subject, $html, $attachments);
            fwrite($sock, $body . "\r\n.\r\n");
            self::expect($sock, 250);
            self::cmd($sock, 'QUIT', 221, true);
        } finally {
            @fclose($sock);
        }
    }

    private static function buildMessage(array $c, string $to, string $subject, string $html, array $attachments): string
    {
        $boundary = 'ink_' . bin2hex(random_bytes(8));
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $fromName = '=?UTF-8?B?' . base64_encode($c['from_name']) . '?=';
        $date = date('r');

        $headers = [
            'Date: ' . $date,
            'From: ' . $fromName . ' <' . $c['from'] . '>',
            'To: <' . $to . '>',
            'Subject: ' . $encodedSubject,
            'Message-ID: <' . bin2hex(random_bytes(8)) . '@pillowdream.local>',
            'MIME-Version: 1.0',
        ];

        if (!$attachments) {
            $headers[] = 'Content-Type: text/html; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: base64';
            return implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($html));
        }

        $headers[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';
        $parts = [];
        $parts[] = '--' . $boundary;
        $parts[] = 'Content-Type: text/html; charset=UTF-8';
        $parts[] = 'Content-Transfer-Encoding: base64';
        $parts[] = '';
        $parts[] = chunk_split(base64_encode($html));

        foreach ($attachments as $a) {
            $raw = (string)($a['name'] ?? 'file');
            $ext = strtolower((string)pathinfo($raw, PATHINFO_EXTENSION));
            $mime = [
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'xls'  => 'application/vnd.ms-excel',
                'csv'  => 'text/csv',
                'pdf'  => 'application/pdf',
                'zip'  => 'application/zip',
                'png'  => 'image/png',
                'jpg'  => 'image/jpeg',
                'sql'  => 'application/sql',
            ][$ext] ?? 'application/octet-stream';
            $ascii = preg_match('/^[\x20-\x7E]+$/', $raw) ? $raw : ('pillowdream-' . date('Ymd') . '.' . ($ext ?: 'dat'));
            $utf8 = rawurlencode($raw);
            $parts[] = '--' . $boundary;
            $parts[] = 'Content-Type: ' . $mime . '; name="' . $ascii . '"';
            $parts[] = 'Content-Transfer-Encoding: base64';
            $parts[] = 'Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . $utf8;
            $parts[] = '';
            $parts[] = chunk_split(base64_encode($a['data'] ?? ''));
        }
        $parts[] = '--' . $boundary . '--';

        return implode("\r\n", $headers) . "\r\n\r\n" . implode("\r\n", $parts);
    }

    /** 发送命令并校验响应码 */
    private static function cmd($sock, string $command, int $expect, bool $lenient = false): string
    {
        fwrite($sock, $command . "\r\n");
        return self::expect($sock, $expect, $lenient);
    }

    private static function expect($sock, int $expect, bool $lenient = false): string
    {
        $data = '';
        while (($line = fgets($sock, 1024)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        if ($data === '') {
            throw new RuntimeException('SMTP 服务器无响应');
        }
        $code = (int)substr($data, 0, 3);
        if ($code !== $expect && !($lenient && $code >= 200 && $code < 400)) {
            throw new RuntimeException('SMTP 错误：' . trim($data));
        }
        return $data;
    }
}

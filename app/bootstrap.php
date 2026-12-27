<?php
/**
 * 枕梦记账 PILLOWDREAM Ledger · 应用引导
 * 所有入口文件（index.php / cron.php / install.php）都会加载这里。
 */
declare(strict_types=1);

if (!defined('APP_ENTRY')) {
    http_response_code(403);
    exit('Forbidden');
}

define('APP_ROOT', dirname(__DIR__));
$versionFile = APP_ROOT . '/VERSION';
define('APP_VERSION', is_file($versionFile) ? (trim((string)file_get_contents($versionFile)) ?: '1.0.0') : '1.0.0');

mb_internal_encoding('UTF-8');

$configFile = APP_ROOT . '/config/config.php';
if (!is_file($configFile)) {
    // 尚未安装
    if (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'install.php') {
        return;
    }
    header('Location: install.php');
    exit;
}

$GLOBALS['config'] = require $configFile;
$appCfg = $GLOBALS['config']['app'] ?? [];
date_default_timezone_set($appCfg['timezone'] ?? 'Asia/Shanghai');
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}
error_reporting(E_ALL);
ini_set('display_errors', !empty($appCfg['debug']) ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', APP_ROOT . '/storage/logs/php-error.log');

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => $secure,
        'samesite' => 'Lax',
    ]);
    session_name('pillowdream_ledger_sid');
    session_start();
}

require_once APP_ROOT . '/app/Database.php';
require_once APP_ROOT . '/app/functions.php';
require_once APP_ROOT . '/app/views/icons.php';
require_once APP_ROOT . '/app/Permissions.php';
require_once APP_ROOT . '/app/Auth.php';
require_once APP_ROOT . '/app/Ledger.php';

spl_autoload_register(function (string $class): void {
    $map = [
        'XlsxWriter' => '/app/XlsxWriter.php',
        'Mailer'     => '/app/Mailer.php',
        'Backup'     => '/app/Backup.php',
        'Ai'         => '/app/Ai.php',
        'AiTools'    => '/app/AiTools.php',
        'Attachments'=> '/app/Attachments.php',
        'Branding'   => '/app/Branding.php',
        'Schema'     => '/app/Schema.php',
        'Updater'    => '/app/Updater.php',
    ];
    if (isset($map[$class])) {
        require_once APP_ROOT . $map[$class];
    }
});

// 兼容旧版本：补齐新表与结构（失败不阻塞主流程，错误写入日志）
try {
    Schema::ensure();
} catch (Throwable $ex) {
    error_log('schema ensure failed: ' . $ex->getMessage());
}

// 登录后确定当前账本，并校验会话中的账本是否仍可访问
if (PHP_SAPI !== 'cli' && Auth::check()) {
    try {
        Ledger::activeId((int)Auth::id());
    } catch (Throwable $ex) {
        error_log('ledger init failed: ' . $ex->getMessage());
    }
}

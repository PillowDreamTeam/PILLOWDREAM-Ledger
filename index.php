<?php
/**
 * 枕梦记账 PILLOWDREAM Ledger · 入口
 */
define('APP_ENTRY', true);
require __DIR__ . '/app/bootstrap.php';

// /phone 兜底：部分服务器（如 Nginx try_files）会把 /phone 回退到本文件。
$requestPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
if (preg_match('#/phone(?:/|$)#', $requestPath)) {
    require APP_ROOT . '/app/phone/entry.php';
    exit;
}

$route = (string)($_GET['r'] ?? 'dashboard');

/** 路由表：page => [文件, 所需权限] */
$routes = [
    'dashboard'    => ['dashboard.php', 'tx.view'],
    'transactions' => ['transactions.php', 'tx.view'],
    'receipt'      => ['receipt.php', 'tx.view'],
    'attachment'   => ['attachment.php', 'tx.view'],
    'attachment_upload' => ['attachment_upload.php', 'tx.edit'],
    'ledgers'      => ['ledgers.php', 'tx.view'],
    'ledger_switch'=> ['ledger_switch.php', 'tx.view'],
    'accounts'     => ['accounts.php', 'tx.view'],
    'categories'   => ['categories.php', 'tx.view'],
    'recurring'    => ['recurring.php', 'tx.view'],
    'budgets'      => ['budgets.php', 'budget.manage'],
    'debts'        => ['debts.php', 'debt.manage'],
    'reports'      => ['reports.php', 'report.view'],
    'ai'           => ['ai.php', 'ai.use'],
    'notifications' => ['notifications.php', 'tx.view'],
    'profile'      => ['profile.php', 'tx.view'],
    'messages'     => ['messages.php', 'message.send'],
    'settings'     => ['settings.php', 'settings.manage'],
    'users'        => ['users.php', 'user.manage'],
    'export'       => ['export.php', 'tx.view'],
    'api'          => ['api.php', 'tx.view'],
];

if ($route === 'logout') {
    Auth::logout();
    redirect(url('login'));
}

if ($route === 'brand') {
    include APP_ROOT . '/app/pages/brand.php';
    exit;
}

if ($route === 'login') {
    include APP_ROOT . '/app/pages/login.php';
    exit;
}

if (!isset($routes[$route])) {
    http_response_code(404);
    include __DIR__ . '/app/views/404.php';
    exit;
}

require_login();
[$file, $perm] = $routes[$route];
require_perm($perm);

// 站内通知角标
$GLOBALS['nav_unread'] = unread_count((int)Auth::id());
$GLOBALS['nav_route'] = $route;

include APP_ROOT . '/app/pages/' . $file;

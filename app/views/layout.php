<?php
/**
 * 全局布局
 * 变量：$title, $content, $bodyClass（可选）
 */
require_once APP_ROOT . '/app/views/icons.php';

$me = Auth::user();
$route = $GLOBALS['nav_route'] ?? 'dashboard';
$unread = (int)($GLOBALS['nav_unread'] ?? 0);
$title = $title ?? '概览';
$bodyClass = $bodyClass ?? '';

$navGroups = [
    '记账' => [
        ['dashboard', '概览', 'grid', 'tx.view'],
        ['transactions', '流水', 'list', 'tx.view'],
        ['accounts', '账户', 'wallet', 'tx.view'],
        ['categories', '分类', 'tag', 'tx.view'],
        ['recurring', '定时记账', 'repeat', 'tx.view'],
    ],
    '分析' => [
        ['reports', '报表', 'chart', 'report.view'],
        ['budgets', '年度计划', 'target', 'budget.manage'],
        ['debts', '待收待支', 'balance', 'debt.manage'],
        ['ai', 'AI 助手', 'spark', 'ai.use'],
    ],
    '系统' => [
        ['notifications', '通知', 'bell', 'tx.view'],
        ['settings', '设置', 'gear', 'settings.manage'],
        ['users', '用户与权限', 'users', 'user.manage'],
    ],
];

$theme = setting('theme', 'light');
$base = base_url();
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?= e($theme === 'dark' ? 'dark' : 'light') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#111111">
<meta name="color-scheme" content="light dark">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="枕梦记账">
<meta name="format-detection" content="telephone=no">
<title><?= e($title) ?> · <?= e(setting('site_name', '枕梦记账 PILLOWDREAM Ledger', 0)) ?></title>
<link rel="manifest" href="<?= e($base) ?>manifest.webmanifest">
<link rel="icon" type="image/png" href="<?= e($base) ?>assets/icons/icon-192.png">
<link rel="apple-touch-icon" href="<?= e($base) ?>assets/icons/icon-192.png">
<link rel="stylesheet" href="<?= e($base) ?>assets/css/app.css?v=<?= APP_VERSION ?>">
</head>
<body class="<?= e($bodyClass) ?>" data-route="<?= e($route) ?>">
<div class="shell">
    <aside class="sidebar" id="sidebar">
        <a class="brand" href="<?= e(url('dashboard')) ?>">
            <span class="brand-mark">枕</span>
            <span class="brand-text">
                <strong>枕梦记账</strong>
                <small>PILLOWDREAM LEDGER</small>
            </span>
        </a>

        <nav class="nav">
            <?php foreach ($navGroups as $group => $items): ?>
                <?php $visible = array_values(array_filter($items, static fn($i) => Auth::can($i[3]))); ?>
                <?php if (!$visible) continue; ?>
                <div class="nav-group">
                    <div class="nav-label"><?= e($group) ?></div>
                    <?php foreach ($visible as [$key, $label, $ic, $perm]): ?>
                        <a class="nav-item<?= $route === $key ? ' is-active' : '' ?>" href="<?= e(url($key)) ?>">
                            <?= icon($ic, 18) ?>
                            <span><?= e($label) ?></span>
                            <?php if ($key === 'notifications' && $unread > 0): ?>
                                <em class="nav-badge"><?= $unread > 99 ? '99+' : $unread ?></em>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-foot">
            <a class="user-chip" href="<?= e(url('profile')) ?>">
                <span class="avatar"><?= e(mb_substr($me['display_name'] ?: $me['username'], 0, 1)) ?></span>
                <span class="user-chip-text">
                    <strong><?= e($me['display_name'] ?: $me['username']) ?></strong>
                    <small><?= e($me['role_name']) ?></small>
                </span>
            </a>
            <a class="icon-btn" href="<?= e(url('logout')) ?>" title="退出登录" aria-label="退出登录"><?= icon('logout', 18) ?></a>
        </div>
    </aside>
    <div class="sidebar-mask" data-close-drawer></div>

    <div class="main">
        <header class="topbar">
            <button class="icon-btn only-mobile" data-open-drawer aria-label="菜单"><?= icon('menu', 20) ?></button>
            <div class="topbar-title only-mobile"><?= e($title) ?></div>
            <div class="topbar-spacer"></div>
            <span class="today-chip only-desktop"><?= e(date('Y年n月j日')) ?> · 周<?= ['日','一','二','三','四','五','六'][(int)date('w')] ?></span>
            <?php if (Auth::can('tx.edit')): ?><button class="btn btn-dark btn-sm" data-quick-add><?= icon('plus', 16) ?><span class="only-desktop">记一笔</span></button><?php endif; ?>
            <a class="icon-btn bell-btn" href="<?= e(url('notifications')) ?>" aria-label="通知">
                <?= icon('bell', 19) ?>
                <?php if ($unread > 0): ?><i class="dot"></i><?php endif; ?>
            </a>
            <button class="icon-btn" data-theme-toggle aria-label="切换主题"><?= icon($theme === 'dark' ? 'sun' : 'moon', 18) ?></button>
        </header>

        <main class="content">
            <?php foreach (take_flashes() as $f): ?>
                <div class="flash flash-<?= e($f['type']) ?>" data-flash><?= e($f['msg']) ?></div>
            <?php endforeach; ?>
            <?= $content ?>
        </main>
    </div>
</div>

<nav class="tabbar only-mobile">
    <a class="tab<?= $route === 'dashboard' ? ' is-active' : '' ?>" href="<?= e(url('dashboard')) ?>"><?= icon('grid', 20) ?><span>概览</span></a>
    <a class="tab<?= $route === 'transactions' ? ' is-active' : '' ?>" href="<?= e(url('transactions')) ?>"><?= icon('list', 20) ?><span>流水</span></a>
    <?php if (Auth::can('tx.edit')): ?><button class="tab tab-add" data-quick-add aria-label="记一笔"><span class="tab-add-btn"><?= icon('plus', 22) ?></span><span>记一笔</span></button><?php endif; ?>
    <a class="tab<?= $route === 'reports' ? ' is-active' : '' ?>" href="<?= e(url('reports')) ?>"><?= icon('chart', 20) ?><span>报表</span></a>
    <a class="tab<?= in_array($route, ['profile', 'settings', 'ai'], true) ? ' is-active' : '' ?>" href="<?= e(url('profile')) ?>"><?= icon('user', 20) ?><span>我的</span></a>
</nav>

<?php if (Auth::can('tx.edit')): include APP_ROOT . '/app/views/quick_add.php'; endif; ?>

<div class="toast-wrap" id="toastWrap"></div>

<script>
window.INK = {
    base: <?= json_encode($base, JSON_UNESCAPED_SLASHES) ?>,
    csrf: <?= json_encode(csrf_token()) ?>,
    route: <?= json_encode($route) ?>,
    currency: <?= json_encode(setting('currency_symbol', '¥', 0)) ?>,
    canEdit: <?= Auth::can('tx.edit') ? 'true' : 'false' ?>
};
</script>
<script src="<?= e($base) ?>assets/js/charts.js?v=<?= APP_VERSION ?>"></script>
<script src="<?= e($base) ?>assets/js/app.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>

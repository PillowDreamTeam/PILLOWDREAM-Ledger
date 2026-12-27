<?php
/**
 * 全局布局
 * 变量：$title, $content, $bodyClass（可选）
 */
require_once APP_ROOT . '/app/views/icons.php';
// 更新后第一次请求可能仍由旧版 bootstrap 执行；结构未迁移时先给出等待页，避免查询不存在的账本表
if ((int)setting('schema_version', 0, 0) < 3) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta http-equiv="refresh" content="2"><title>正在完成升级 · 枕梦记账</title>'
        . '<style>body{margin:0;background:#f6f6f4;color:#111;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;display:grid;place-items:center;min-height:100vh}'
        . '.b{background:#fff;border:1px solid #e4e4df;border-radius:20px;padding:38px;max-width:380px;text-align:center}'
        . '.m{width:52px;height:52px;border-radius:15px;background:#111;color:#fff;display:grid;place-items:center;margin:0 auto 20px;font-size:24px}'
        . 'h1{font-size:20px;margin:0 0 10px}p{color:#777;font-size:14px;line-height:1.8;margin:0}</style></head>'
        . '<body><div class="b"><div class="m">枕</div><h1>正在完成升级</h1><p>数据库结构正在迁移，页面将在 2 秒后自动刷新。</p></div></body></html>';
    exit;
}
// 更新后第一次请求可能仍由旧版 bootstrap 执行；按需补载 v1.1 新类，避免新旧代码混合白屏
if (!class_exists('Ledger')) {
    require_once APP_ROOT . '/app/Ledger.php';
}
if (!class_exists('Branding')) {
    require_once APP_ROOT . '/app/Branding.php';
}

$me = Auth::user();
$route = $GLOBALS['nav_route'] ?? 'dashboard';
$unread = (int)($GLOBALS['nav_unread'] ?? 0);
$title = $title ?? '概览';
$bodyClass = $bodyClass ?? '';
$myLedgers = Ledger::forUser((int)$me['id']);
$activeLedgerId = Ledger::activeId((int)$me['id']);
if (!$myLedgers) {
    $myLedgers = Ledger::forUser((int)$me['id']);
}
$activeLedger = Ledger::find($activeLedgerId);
$activeRole = Ledger::role($activeLedgerId, (int)$me['id']) ?? Ledger::ROLE_VIEW;
$canTxEdit = can_ledger('tx.edit');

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
    '协作' => [
        ['ledgers', '账本与团队', 'receipt', 'tx.view'],
    ],
    '系统' => [
        ['notifications', '通知', 'bell', 'tx.view'],
        ['messages', '发消息', 'mail', 'message.send'],
        ['settings', '设置', 'gear', 'settings.manage'],
        ['users', '用户与权限', 'users', 'user.manage'],
    ],
];

$theme = setting('theme', 'light');
$base = base_url();
$brandCss = Branding::customCss();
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
<link rel="icon" type="<?= e(Branding::faviconType()) ?>" href="<?= e(Branding::faviconUrl()) ?>">
<link rel="apple-touch-icon" href="<?= e(Branding::faviconUrl()) ?>">
<link rel="stylesheet" href="<?= e($base) ?>assets/css/app.css?v=<?= APP_VERSION ?>">
<?php if ($brandCss !== ''): ?><style id="site-custom-css"><?= $brandCss ?></style><?php endif; ?>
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

        <div class="ledger-switch">
            <form method="post" action="<?= e(url('ledger_switch')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="_return" value="<?= e($_SERVER['REQUEST_URI'] ?? url('dashboard')) ?>">
                <label class="ledger-select-label">当前账本</label>
                <div class="ledger-select-row">
                    <select name="ledger_id" onchange="this.form.submit()" aria-label="切换账本">
                        <?php foreach ($myLedgers as $l): ?>
                            <option value="<?= (int)$l['id'] ?>" <?= (int)$l['id'] === $activeLedgerId ? 'selected' : '' ?>><?= e($l['name']) ?><?= $l['kind'] === 'team' ? ' · 团队' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <a class="ledger-manage" href="<?= e(url('ledgers')) ?>" title="账本与团队"><?= icon('users', 16) ?></a>
                </div>
            </form>
        </div>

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
            <?php if ($canTxEdit): ?><button class="btn btn-dark btn-sm" data-quick-add><?= icon('plus', 16) ?><span class="only-desktop">记一笔</span></button><?php endif; ?>
            <a class="icon-btn bell-btn" href="<?= e(url('notifications')) ?>" aria-label="通知">
                <?= icon('bell', 19) ?>
                <?php if ($unread > 0): ?><i class="dot"></i><?php endif; ?>
            </a>
            <button class="icon-btn" data-theme-toggle aria-label="切换主题"><?= icon($theme === 'dark' ? 'sun' : 'moon', 18) ?></button>
        </header>

        <div class="ledger-strip only-mobile">
            <a href="<?= e(url('ledgers')) ?>">
                <span class="ledger-strip-label">账本</span>
                <strong><?= e($activeLedger['name'] ?? '账本') ?></strong>
                <em><?= e(Ledger::roleLabel($activeRole)) ?></em>
                <?= icon('chevron', 14) ?>
            </a>
        </div>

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
    <?php if ($canTxEdit): ?><button class="tab tab-add" data-quick-add aria-label="记一笔"><span class="tab-add-btn"><?= icon('plus', 22) ?></span><span>记一笔</span></button><?php endif; ?>
    <a class="tab<?= $route === 'reports' ? ' is-active' : '' ?>" href="<?= e(url('reports')) ?>"><?= icon('chart', 20) ?><span>报表</span></a>
    <a class="tab<?= in_array($route, ['profile', 'settings', 'ai'], true) ? ' is-active' : '' ?>" href="<?= e(url('profile')) ?>"><?= icon('user', 20) ?><span>我的</span></a>
</nav>

<?php if ($canTxEdit): include APP_ROOT . '/app/views/quick_add.php'; endif; ?>

<dialog class="preview-dialog" id="previewDialog">
    <div class="preview-top">
        <div class="preview-heading">
            <strong data-preview-title>凭据预览</strong>
            <small data-preview-meta></small>
        </div>
        <div class="preview-actions">
            <a class="btn btn-ghost btn-sm" data-preview-download href="#" download>下载</a>
            <button class="icon-btn" type="button" data-close-preview aria-label="关闭"><?= icon('close', 20) ?></button>
        </div>
    </div>
    <div class="preview-body" data-preview-body></div>
</dialog>

<div class="tx-progress" id="txProgress" hidden aria-live="polite">
    <div class="tx-progress-card">
        <div class="tp-head"><strong data-tp-title>正在处理…</strong><span data-tp-step>1 / 2</span></div>
        <div class="tp-bar"><i data-tp-bar></i></div>
        <p class="tp-hint" data-tp-hint>请稍候，不要关闭页面</p>
    </div>
</div>

<div class="toast-wrap" id="toastWrap"></div>

<script>
window.INK = {
    base: <?= json_encode($base, JSON_UNESCAPED_SLASHES) ?>,
    csrf: <?= json_encode(csrf_token()) ?>,
    route: <?= json_encode($route) ?>,
    currency: <?= json_encode(setting('currency_symbol', '¥', 0)) ?>,
    uploadUrl: <?= json_encode(url('attachment_upload'), JSON_UNESCAPED_SLASHES) ?>,
    canEdit: <?= $canTxEdit ? 'true' : 'false' ?>
};
</script>
<script src="<?= e($base) ?>assets/js/charts.js?v=<?= APP_VERSION ?>"></script>
<script src="<?= e($base) ?>assets/js/app.js?v=<?= APP_VERSION ?>"></script>
<?php
$justUpdated = false;
if ($route === 'settings' && (string)($_GET['tab'] ?? '') === 'update' && !isset($_GET['loaded'])) {
    try {
        $lastUpdate = one("SELECT created_at FROM updates WHERE status = 'success' ORDER BY id DESC LIMIT 1");
        $justUpdated = $lastUpdate && (time() - strtotime((string)$lastUpdate['created_at'])) < 180;
    } catch (Throwable $ignored) {
    }
}
?>
<?php if ($justUpdated): ?>
<script>
// 更新后的第一次请求可能仍由旧版 PHP 执行；自动带标记刷新一次，确保加载新界面
setTimeout(function () {
    var u = new URL(window.location.href);
    u.searchParams.set('loaded', '1');
    window.location.replace(u.toString());
}, 1400);
</script>
<?php endif; ?>
</body>
</html>

<?php
declare(strict_types=1);
require_once APP_ROOT . '/app/views/phone/helpers.php';
$phFlashes = take_flashes();
$phShowTab = $phTab !== '';
$phFavicon = Branding::favicon() ? ph_root() . 'index.php?r=brand' : ph_asset('assets/icons/icon-192.png');
$phFaviconType = Branding::favicon() ? Branding::faviconType() : 'image/png';
?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, minimum-scale=1, user-scalable=no, viewport-fit=cover">
    <meta name="format-detection" content="telephone=no">
    <meta name="theme-color" content="#f2f2ef">
    <meta name="color-scheme" content="light">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="枕梦记账">
    <title><?= e($phTitle) ?> · 枕梦记账</title>
    <link rel="icon" type="<?= e($phFaviconType) ?>" href="<?= e($phFavicon) ?>">
    <link rel="apple-touch-icon" href="<?= e($phFavicon) ?>">
    <link rel="manifest" href="<?= e(ph_url('manifest')) ?>">
    <link rel="stylesheet" href="<?= e(ph_asset('assets/css/phone.css?v=' . APP_VERSION)) ?>">
</head>
<body class="ph-body <?= e($phBodyClass) ?>">
<div class="ph-app">
    <?php if (!$phHome): ?>
        <header class="ph-top">
            <?php if ($phBack): ?>
                <a class="ph-icon-btn ph-back" href="<?= e($phBack) ?>" aria-label="返回"><?= icon('arrow-right', 21) ?></a>
            <?php else: ?>
                <span class="ph-top-empty"></span>
            <?php endif; ?>
            <div class="ph-top-title"><?= e($phTitle) ?></div>
            <a class="ph-icon-btn ph-bell" href="<?= e(ph_url('notifications')) ?>" aria-label="通知">
                <?= icon('bell', 21) ?>
                <?php if ($unread > 0): ?><i class="ph-bell-dot"></i><?php endif; ?>
            </a>
        </header>
    <?php endif; ?>

    <main class="ph-main <?= $phHome ? 'is-home' : '' ?> <?= $phShowTab ? 'has-tabbar' : '' ?> <?= $p === 'ai' ? 'is-ai' : '' ?>">
        <?= $phContent ?>
    </main>

    <?php if ($phShowTab): ?>
        <nav class="ph-tabbar" aria-label="主导航">
            <a class="ph-tab <?= $phTab === 'home' ? 'is-active' : '' ?>" href="<?= e(ph_url('home')) ?>">
                <span class="ph-tab-icon"><?= icon('grid', 20) ?></span><span>首页</span>
            </a>
            <a class="ph-tab <?= $phTab === 'transactions' ? 'is-active' : '' ?>" href="<?= e(ph_url('transactions')) ?>">
                <span class="ph-tab-icon"><?= icon('list', 20) ?></span><span>流水</span>
            </a>
            <a class="ph-tab ph-tab-add" href="<?= e(ph_url('add')) ?>" aria-label="记一笔">
                <span class="ph-add-circle"><?= icon('plus', 25) ?></span>
                <span class="ph-add-label">记一笔</span>
            </a>
            <a class="ph-tab <?= $phTab === 'reports' ? 'is-active' : '' ?>" href="<?= e(ph_url('reports')) ?>">
                <span class="ph-tab-icon"><?= icon('chart', 20) ?></span><span>报表</span>
            </a>
            <a class="ph-tab <?= $phTab === 'more' ? 'is-active' : '' ?>" href="<?= e(ph_url('more')) ?>">
                <span class="ph-tab-icon"><?= icon('menu', 20) ?></span><span>我的</span>
            </a>
        </nav>
    <?php endif; ?>
</div>

<?php if ($phFlashes): ?>
    <div class="ph-flash-stack" id="ph-flash-stack">
        <?php foreach ($phFlashes as $flash): ?>
            <div class="ph-flash <?= ($flash['type'] ?? '') === 'err' ? 'is-error' : 'is-ok' ?>">
                <span><?= icon(($flash['type'] ?? '') === 'err' ? 'close' : 'check', 14) ?></span>
                <p><?= e((string)$flash['msg']) ?></p>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="ph-progress" id="ph-progress" aria-hidden="true">
    <div class="ph-progress-card">
        <div class="ph-progress-mark"><?= icon('upload', 22) ?></div>
        <strong id="ph-progress-title">正在保存</strong>
        <p id="ph-progress-step">请稍候…</p>
        <div class="ph-progress-track"><i id="ph-progress-bar"></i></div>
        <span id="ph-progress-percent">0%</span>
    </div>
</div>

<dialog class="ph-preview" id="ph-preview">
    <div class="ph-preview-head">
        <strong id="ph-preview-title">凭据预览</strong>
        <button type="button" class="ph-icon-btn" data-preview-close aria-label="关闭"><?= icon('close', 18) ?></button>
    </div>
    <div class="ph-preview-body">
        <img id="ph-preview-img" alt="凭据预览" hidden>
        <iframe id="ph-preview-frame" title="PDF 预览" hidden></iframe>
    </div>
    <div class="ph-preview-foot">
        <a id="ph-preview-download" href="#" download>下载原文件</a>
        <button type="button" data-preview-close>关闭</button>
    </div>
</dialog>

<script>
window.PHONE = <?= json_encode([
    'root' => ph_root(),
    'base' => ph_base(),
    'csrf' => csrf_token(),
    'version' => APP_VERSION,
    'page' => $p,
    'unread' => $unread,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
<script src="<?= e(ph_asset('assets/js/phone.js?v=' . APP_VERSION)) ?>" defer></script>
</body>
</html>

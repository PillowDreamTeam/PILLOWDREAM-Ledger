<?php
declare(strict_types=1);
$phFavicon = Branding::favicon() ? ph_root() . 'index.php?r=brand' : ph_asset('assets/icons/icon-192.png');
?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, minimum-scale=1, user-scalable=no, viewport-fit=cover">
    <meta name="format-detection" content="telephone=no">
    <meta name="theme-color" content="#111111">
    <meta name="color-scheme" content="light">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="枕梦记账">
    <title>登录 · 枕梦记账</title>
    <link rel="icon" type="<?= e(Branding::favicon() ? Branding::faviconType() : 'image/png') ?>" href="<?= e($phFavicon) ?>">
    <link rel="apple-touch-icon" href="<?= e($phFavicon) ?>">
    <link rel="manifest" href="<?= e(ph_url('manifest')) ?>">
    <link rel="stylesheet" href="<?= e(ph_asset('assets/css/phone.css?v=' . APP_VERSION)) ?>">
</head>
<body class="ph-body ph-login-body">
<div class="ph-login">
    <div class="ph-login-hero">
        <div class="ph-login-orbit orbit-a"></div>
        <div class="ph-login-orbit orbit-b"></div>
        <div class="ph-login-brand">
            <span class="ph-login-mark">枕</span>
            <div>
                <strong>枕梦记账</strong>
                <small>PILLOWDREAM LEDGER</small>
            </div>
        </div>
        <p class="ph-login-slogan">把每一笔，<br>都放进梦里。</p>
        <span class="ph-login-version">V<?= e(APP_VERSION) ?></span>
    </div>

    <div class="ph-login-sheet">
        <div class="ph-login-heading">
            <h1>欢迎回来</h1>
            <p>登录后继续管理你的账本</p>
        </div>
        <?php if ($loginError !== ''): ?>
            <div class="ph-login-error"><?= icon('close', 14) ?><span><?= e($loginError) ?></span></div>
        <?php endif; ?>
        <form method="post" action="<?= e(ph_url('login')) ?>" class="ph-login-form" data-once>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="login">
            <label class="ph-field">
                <span class="ph-field-label">用户名</span>
                <input type="text" name="username" value="<?= e($loginUsername) ?>" placeholder="用户名或邮箱" autocomplete="username" autocapitalize="none" spellcheck="false" required>
            </label>
            <label class="ph-field">
                <span class="ph-field-label">密码</span>
                <input type="password" name="password" placeholder="输入登录密码" autocomplete="current-password" required>
            </label>
            <button class="ph-btn ph-btn-primary ph-login-btn" type="submit">登录</button>
        </form>
        <p class="ph-login-help">没有账号？请联系系统管理员开通。登录状态仅保存在本机浏览器。</p>
        <div class="ph-login-foot">
            <span>枕梦记账 · 数据自主可控</span>
            <a href="<?= e(ph_root() . 'index.php?r=dashboard') ?>">电脑版</a>
        </div>
    </div>
</div>
<script src="<?= e(ph_asset('assets/js/phone.js?v=' . APP_VERSION)) ?>" defer></script>
</body>
</html>

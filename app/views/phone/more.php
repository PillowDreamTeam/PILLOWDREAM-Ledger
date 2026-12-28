<?php
declare(strict_types=1);
$moreLedgerCount = count($ledgers);
?>
<header class="ph-more-head">
    <div class="ph-more-profile">
        <span class="ph-avatar is-large"><?= e($phAvatar) ?></span>
        <div>
            <p class="ph-kicker"><?= e((string)($me['role_name'] ?? '成员')) ?></p>
            <h1><?= e($phDisplayName) ?></h1>
            <span>@<?= e((string)$me['username']) ?></span>
        </div>
        <a class="ph-round-btn" href="<?= e(ph_url('settings')) ?>" aria-label="设置"><?= icon('gear', 19) ?></a>
    </div>
    <a class="ph-more-ledger" href="<?= e(ph_url('ledgers')) ?>">
        <span class="ph-ledger-dot"></span>
        <span><small>当前账本</small><strong><?= e($phLedgerName) ?></strong></span>
        <span class="ph-more-role"><?= e(ph_role_label($phRole)) ?></span>
        <?= icon('chevron', 13) ?>
    </a>
</header>

<div class="ph-quick-grid">
    <a class="ph-quick" href="<?= e(ph_url('accounts')) ?>"><span><?= icon('wallet', 20) ?></span><strong>账户</strong><small><?= count($accounts ?? []) ?> 个</small></a>
    <a class="ph-quick" href="<?= e(ph_url('categories')) ?>"><span><?= icon('tag', 20) ?></span><strong>分类</strong><small>多级管理</small></a>
    <a class="ph-quick" href="<?= e(ph_url('budgets')) ?>"><span><?= icon('target', 20) ?></span><strong>计划</strong><small>年度目标</small></a>
    <a class="ph-quick" href="<?= e(ph_url('debts')) ?>"><span><?= icon('balance', 20) ?></span><strong>待收待支</strong><small>往来账</small></a>
</div>

<section class="ph-section">
    <div class="ph-section-head"><div><h2>账本与协作</h2><p><?= $moreLedgerCount ?> 个可访问账本</p></div></div>
    <div class="ph-menu">
        <a class="ph-menu-row" href="<?= e(ph_url('ledgers')) ?>">
            <span class="ph-menu-icon"><?= icon('users', 17) ?></span>
            <span><strong>账本与团队</strong><small>创建账本、邀请成员、配置权限</small></span>
            <?= icon('chevron', 13) ?>
        </a>
        <?php if (Auth::can('message.send')): ?>
            <a class="ph-menu-row" href="<?= e(ph_root() . 'index.php?r=messages') ?>">
                <span class="ph-menu-icon"><?= icon('mail', 17) ?></span>
                <span><strong>发消息</strong><small>向站内用户或邮箱发送通知</small></span>
                <?= icon('chevron', 13) ?>
            </a>
        <?php endif; ?>
        <a class="ph-menu-row" href="<?= e(ph_url('notifications')) ?>">
            <span class="ph-menu-icon"><?= icon('bell', 17) ?></span>
            <span><strong>通知中心</strong><small><?= $unread > 0 ? $unread . ' 条未读' : '全部已读' ?></small></span>
            <?php if ($unread > 0): ?><i class="ph-menu-badge"><?= $unread > 99 ? '99+' : $unread ?></i><?php endif; ?>
            <?= icon('chevron', 13) ?>
        </a>
    </div>
</section>

<section class="ph-section">
    <div class="ph-section-head"><div><h2>自动化</h2><p>少一点手工，多一点安心</p></div></div>
    <div class="ph-menu">
        <a class="ph-menu-row" href="<?= e(ph_url('recurring')) ?>">
            <span class="ph-menu-icon"><?= icon('repeat', 17) ?></span>
            <span><strong>定时记账</strong><small>房租、工资、订阅自动入账</small></span>
            <?= icon('chevron', 13) ?>
        </a>
        <?php if (Auth::can('settings.manage')): ?>
        <a class="ph-menu-row" href="<?= e(ph_root() . 'index.php?r=settings&tab=mail') ?>">
            <span class="ph-menu-icon"><?= icon('mail', 17) ?></span>
            <span><strong>月报与邮件推送</strong><small>自动 Excel、SMTP 发信</small></span>
            <?= icon('chevron', 13) ?>
        </a>
        <a class="ph-menu-row" href="<?= e(ph_root() . 'index.php?r=settings&tab=backup') ?>">
            <span class="ph-menu-icon"><?= icon('database', 17) ?></span>
            <span><strong>SQL 备份</strong><small>手动与自动备份</small></span>
            <?= icon('chevron', 13) ?>
        </a>
        <?php endif; ?>
    </div>
</section>

<section class="ph-section">
    <div class="ph-section-head"><div><h2>更多</h2><p>AI、设置与帮助</p></div></div>
    <div class="ph-menu">
        <a class="ph-menu-row" href="<?= e(ph_url('ai')) ?>">
            <span class="ph-menu-icon"><?= icon('spark', 17) ?></span>
            <span><strong>AI 助手</strong><small>问账、记账、生成表格</small></span>
            <?= icon('chevron', 13) ?>
        </a>
        <a class="ph-menu-row" href="<?= e(ph_url('settings')) ?>">
            <span class="ph-menu-icon"><?= icon('gear', 17) ?></span>
            <span><strong>设置</strong><small>AI、账号与系统信息</small></span>
            <?= icon('chevron', 13) ?>
        </a>
        <a class="ph-menu-row" href="<?= e(ph_root() . 'index.php?r=dashboard') ?>">
            <span class="ph-menu-icon"><?= icon('grid', 17) ?></span>
            <span><strong>电脑版</strong><small>完整管理界面</small></span>
            <?= icon('arrow-right', 13) ?>
        </a>
    </div>
</section>

<form method="post" action="<?= e(ph_url('more')) ?>" class="ph-logout-form" data-confirm="退出当前账号？">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="logout">
    <button type="submit" class="ph-btn ph-btn-ghost ph-btn-block"><?= icon('logout', 16) ?> 退出登录</button>
</form>

<div class="ph-home-foot">
    <span class="ph-foot-mark">枕</span>
    <span>枕梦记账 · V<?= e(APP_VERSION) ?></span>
</div>

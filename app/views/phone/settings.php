<?php
declare(strict_types=1);
?>
<div class="ph-page-head">
    <div>
        <p class="ph-kicker">PILLOWDREAM LEDGER</p>
        <h1>设置</h1>
    </div>
</div>

<section class="ph-profile-card">
    <span class="ph-profile-avatar"><?= e($phAvatar) ?></span>
    <div>
        <strong><?= e($phDisplayName) ?></strong>
        <small>@<?= e((string)$me['username']) ?> · <?= e((string)($me['role_name'] ?? '成员')) ?></small>
    </div>
    <a href="<?= e(ph_root() . 'index.php?r=profile') ?>" class="ph-mini-action">资料</a>
</section>

<?php if ($canSettings): ?>
    <section class="ph-section">
        <div class="ph-section-head"><div><h2>AI 助手</h2><p>DeepSeek API · 仅系统管理员可配置</p></div></div>
        <form class="ph-form ph-inline-form" method="post" action="<?= e(ph_url('settings')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="ai_save">
            <div class="ph-ai-status <?= $aiConfigured ? 'is-ready' : '' ?>">
                <span class="ph-ai-status-dot"></span>
                <span><?= $aiConfigured ? '已配置' : '未配置' ?></span>
                <small><?= $aiConfigured ? e($maskedKey) : '填写 Key 后 AI 才能工作' ?></small>
            </div>
            <label class="ph-field">
                <span class="ph-field-label">DeepSeek API Key</span>
                <input type="password" name="deepseek_api_key" value="" placeholder="<?= $aiConfigured ? '留空则不修改' : 'sk-...' ?>" autocomplete="off">
                <small class="ph-field-help">Key 只保存在本站数据库，不会发送到第三方（除 DeepSeek API）。</small>
            </label>
            <label class="ph-field">
                <span class="ph-field-label">模型</span>
                <select name="deepseek_model">
                    <option value="deepseek-chat" <?= $aiModel === 'deepseek-chat' ? 'selected' : '' ?>>deepseek-chat</option>
                    <option value="deepseek-reasoner" <?= $aiModel === 'deepseek-reasoner' ? 'selected' : '' ?>>deepseek-reasoner</option>
                </select>
            </label>
            <label class="ph-field">
                <span class="ph-field-label">接口地址</span>
                <input type="text" name="deepseek_base" value="<?= e($aiBase) ?>" placeholder="https://api.deepseek.com">
            </label>
            <?php if ($aiConfigured): ?>
                <label class="ph-check-row">
                    <input type="checkbox" name="clear_key" value="1">
                    <span>清除已保存的 API Key</span>
                </label>
            <?php endif; ?>
            <button class="ph-btn ph-btn-primary" type="submit">保存 AI 设置</button>
        </form>
    </section>
<?php else: ?>
    <section class="ph-card ph-note-card">
        <span class="ph-note-icon"><?= icon('spark', 19) ?></span>
        <div><strong>AI 助手由管理员配置</strong><p>当前账号可以使用 AI，但只有系统管理员能填写 DeepSeek API Key。</p></div>
    </section>
<?php endif; ?>

<section class="ph-section">
    <div class="ph-section-head"><div><h2>账号与安全</h2><p>电脑版提供更完整的管理</p></div></div>
    <div class="ph-menu">
        <a class="ph-menu-row" href="<?= e(ph_root() . 'index.php?r=profile') ?>">
            <span class="ph-menu-icon"><?= icon('user', 17) ?></span>
            <span><strong>个人资料</strong><small>昵称、邮箱与头像</small></span>
            <?= icon('chevron', 13) ?>
        </a>
        <?php if ($canSettings): ?>
        <a class="ph-menu-row" href="<?= e(ph_root() . 'index.php?r=settings') ?>">
            <span class="ph-menu-icon"><?= icon('gear', 17) ?></span>
            <span><strong>站点设置</strong><small>外观、备份、邮件、更新</small></span>
            <?= icon('chevron', 13) ?>
        </a>
        <?php endif; ?>
        <?php if (Auth::can('user.manage')): ?>
        <a class="ph-menu-row" href="<?= e(ph_root() . 'index.php?r=users') ?>">
            <span class="ph-menu-icon"><?= icon('users', 17) ?></span>
            <span><strong>用户与权限</strong><small>多用户、角色与站点权限</small></span>
            <?= icon('chevron', 13) ?>
        </a>
        <?php endif; ?>
    </div>
</section>

<section class="ph-section">
    <div class="ph-section-head"><div><h2>关于</h2><p>数据掌握在你自己手里</p></div></div>
    <div class="ph-about-card">
        <div class="ph-about-brand"><span>枕</span><strong>枕梦记账</strong><small>PILLOWDREAM Ledger</small></div>
        <div class="ph-about-meta"><span>版本</span><strong>V<?= e(APP_VERSION) ?></strong></div>
        <div class="ph-about-meta"><span>当前账本</span><strong><?= e($phLedgerName) ?></strong></div>
        <div class="ph-about-meta"><span>登录账号</span><strong><?= e((string)$me['username']) ?></strong></div>
        <a class="ph-about-link" href="<?= e(ph_root() . 'index.php?r=dashboard') ?>">回到电脑版 <?= icon('arrow-right', 13) ?></a>
    </div>
</section>

<form method="post" action="<?= e(ph_url('settings')) ?>" class="ph-logout-form" data-confirm="退出当前账号？">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="logout">
    <button type="submit" class="ph-btn ph-btn-ghost ph-btn-block"><?= icon('logout', 16) ?> 退出登录</button>
</form>

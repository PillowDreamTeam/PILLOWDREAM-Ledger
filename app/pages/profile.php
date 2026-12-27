<?php
/** 我的 / 个人设置 */
$uid = (int)Auth::id();
$me = Auth::user();

if (is_post()) {
    verify_csrf();
    $action = (string)input('action');
    try {
        if ($action === 'profile') {
            $display = mb_substr(trim((string)input('display_name')), 0, 50);
            $email = trim((string)input('email'));
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('邮箱格式不正确');
            }
            q('UPDATE users SET display_name = ?, email = ? WHERE id = ?', [$display, $email, $uid]);
            flash('资料已更新');
        }
        if ($action === 'password') {
            $old = (string)($_POST['old_password'] ?? '');
            $new = (string)($_POST['new_password'] ?? '');
            $confirm = (string)($_POST['confirm_password'] ?? '');
            if (!password_verify($old, $me['password_hash'])) {
                throw new InvalidArgumentException('当前密码不正确');
            }
            if (mb_strlen($new) < 8) {
                throw new InvalidArgumentException('新密码至少 8 位');
            }
            if ($new !== $confirm) {
                throw new InvalidArgumentException('两次输入的新密码不一致');
            }
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $uid]);
            flash('密码已修改，请用新密码登录');
        }
    } catch (Throwable $ex) {
        flash($ex->getMessage(), 'err');
    }
    redirect(url('profile'));
}

$accountCount = (int)scalar('SELECT COUNT(*) FROM accounts WHERE ledger_id = ? AND archived = 0', [ledger_id($uid)], 0);
$txCount = (int)scalar('SELECT COUNT(*) FROM transactions WHERE ledger_id = ?', [ledger_id($uid)], 0);
$days = max(1, (int)floor((time() - strtotime($me['created_at'])) / 86400) + 1);
$sym = setting('currency_symbol', '¥', 0);
$assets = total_assets($uid);
$unread = unread_count($uid);
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1>我的</h1>
        <p class="sub">账号资料、安全设置与数据出口</p>
    </div>
</div>

<div class="card" style="margin-bottom:16px">
    <div class="flex items-center gap-16 wrap">
        <span class="avatar" style="width:56px;height:56px;font-size:22px"><?= e(mb_substr($me['display_name'] ?: $me['username'], 0, 1)) ?></span>
        <div style="flex:1;min-width:160px">
            <div style="font-size:19px;font-weight:600"><?= e($me['display_name'] ?: $me['username']) ?></div>
            <div class="small muted">@<?= e($me['username']) ?> · <?= e($me['role_name']) ?> · 已使用 <?= $days ?> 天</div>
        </div>
        <div class="right">
            <div class="small muted">账本资产</div>
            <div class="num" style="font-size:20px;font-weight:600"><?= e($sym) ?> <?= e(money($assets)) ?></div>
        </div>
    </div>
    <div class="divider"></div>
    <div class="stat-inline">
        <div><div class="stat-label">账户</div><div class="stat-value sm"><?= $accountCount ?></div></div>
        <div><div class="stat-label">累计流水</div><div class="stat-value sm"><?= $txCount ?></div></div>
        <div><div class="stat-label">未读通知</div><div class="stat-value sm"><?= $unread ?></div></div>
    </div>
</div>

<div class="grid-2" style="align-items:start">
    <div class="card">
        <div class="card-head"><h2>资料</h2></div>
        <form method="post" action="<?= e(url('profile')) ?>" class="sheet-form" style="padding:0" data-once>
            <?= csrf_field() ?><input type="hidden" name="action" value="profile">
            <label class="field"><span class="field-label">显示名称</span><input type="text" name="display_name" value="<?= e($me['display_name']) ?>" maxlength="50" placeholder="怎么称呼你"></label>
            <label class="field"><span class="field-label">邮箱（用于接收月报）</span><input type="email" name="email" value="<?= e($me['email']) ?>" placeholder="you@example.com"></label>
            <div class="small muted">用户名 <span class="mono"><?= e($me['username']) ?></span> 不可修改。</div>
            <button class="btn btn-dark" type="submit">保存资料</button>
        </form>
    </div>

    <div class="card">
        <div class="card-head"><h2>修改密码</h2></div>
        <form method="post" action="<?= e(url('profile')) ?>" class="sheet-form" style="padding:0" data-once>
            <?= csrf_field() ?><input type="hidden" name="action" value="password">
            <label class="field"><span class="field-label">当前密码</span><input type="password" name="old_password" required autocomplete="current-password"></label>
            <div class="field-row">
                <label class="field"><span class="field-label">新密码（≥8 位）</span><input type="password" name="new_password" required minlength="8" autocomplete="new-password"></label>
                <label class="field"><span class="field-label">确认新密码</span><input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></label>
            </div>
            <button class="btn btn-dark" type="submit">更新密码</button>
        </form>
    </div>
</div>

<div class="card mt-16">
    <div class="card-head"><h2>更多</h2></div>
    <div class="acct-list">
        <a class="acct-item" href="<?= e(url('notifications')) ?>" style="padding:13px 0">
            <?= icon('bell', 17) ?><span class="acct-name">通知中心</span><span class="small muted"><?= $unread ?> 条未读</span><?= icon('arrow-right', 14) ?>
        </a>
        <a class="acct-item" href="<?= e(url('reports')) ?>" style="padding:13px 0">
            <?= icon('chart', 17) ?><span class="acct-name">报表与导出</span><?= icon('arrow-right', 14) ?>
        </a>
        <a class="acct-item" href="<?= e(url('ai')) ?>" style="padding:13px 0">
            <?= icon('spark', 17) ?><span class="acct-name">AI 财务助手</span><?= icon('arrow-right', 14) ?>
        </a>
        <a class="acct-item" href="<?= e('index.php?r=export&what=data') ?>" style="padding:13px 0">
            <?= icon('download', 17) ?><span class="acct-name">导出我的全部数据</span><span class="small muted">JSON</span><?= icon('arrow-right', 14) ?>
        </a>
        <?php if (Auth::can('settings.manage')): ?>
            <a class="acct-item" href="<?= e(url('settings')) ?>" style="padding:13px 0">
                <?= icon('gear', 17) ?><span class="acct-name">系统设置</span><span class="small muted">邮件 · 备份 · AI</span><?= icon('arrow-right', 14) ?>
            </a>
        <?php endif; ?>
        <?php if (Auth::can('user.manage')): ?>
            <a class="acct-item" href="<?= e(url('users')) ?>" style="padding:13px 0">
                <?= icon('users', 17) ?><span class="acct-name">用户与权限</span><?= icon('arrow-right', 14) ?>
            </a>
        <?php endif; ?>
        <a class="acct-item" href="<?= e(url('logout')) ?>" style="padding:13px 0">
            <?= icon('logout', 17) ?><span class="acct-name">退出登录</span>
        </a>
    </div>
</div>
<?php $content = ob_get_clean();
$title = '我的';
include APP_ROOT . '/app/views/layout.php';

<?php
/** 管理员消息推送：站内通知 + 邮件 */
$uid = (int)Auth::id();
$me = Auth::user();
$sent = null;

if (is_post()) {
    verify_csrf();
    $scope = (string)input('scope', 'all');
    $recipientId = (int)input('recipient_id');
    $title = mb_substr(trim((string)input('title')), 0, 120);
    $body = mb_substr(trim((string)input('body')), 0, 4000);
    $link = trim((string)input('link'));
    $level = in_array((string)input('level'), ['info', 'success', 'warn', 'err'], true) ? (string)input('level') : 'info';
    $inApp = input('channel_in') === '1';
    $mail = input('channel_mail') === '1';

    try {
        if ($title === '') {
            throw new InvalidArgumentException('请填写消息标题');
        }
        if (!$inApp && !$mail) {
            throw new InvalidArgumentException('至少选择一种发送方式');
        }
        if ($mail && !Mailer::configured()) {
            throw new InvalidArgumentException('邮件通道尚未配置，请先到「设置 → 邮件与月报」填写 SMTP');
        }
        if ($link !== '' && (strpos($link, 'index.php') === false || strpos($link, ':') !== false || strpos($link, '//') !== false)) {
            $link = '';
        }
        if ($scope === 'one' && $recipientId <= 0) {
            throw new InvalidArgumentException('请选择接收人');
        }

        $sql = 'SELECT id, username, display_name, email FROM users WHERE status = 1 AND id <> ?';
        $params = [$uid];
        if ($scope === 'one') {
            $sql .= ' AND id = ?';
            $params[] = $recipientId;
        }
        $sql .= ' ORDER BY id ASC LIMIT 500';
        $users = all($sql, $params);
        if (!$users) {
            throw new InvalidArgumentException('没有找到可接收消息的用户');
        }

        $inCount = 0;
        $mailCount = 0;
        $failed = [];
        foreach ($users as $u) {
            $targetId = (int)$u['id'];
            if ($inApp) {
                notify($targetId, $title, $body, $link, $level);
                $inCount++;
            }
            if ($mail) {
                $to = trim((string)$u['email']);
                if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
                    $failed[] = ($u['display_name'] ?: $u['username']) . ' 未填写有效邮箱';
                    continue;
                }
                try {
                    $html = '<div style="font-family:-apple-system,Segoe UI,sans-serif;color:#111;line-height:1.7">'
                        . '<h2 style="font-weight:600;margin:0 0 12px">' . e($title) . '</h2>'
                        . '<div style="white-space:pre-wrap">' . nl2br(e($body ?: '（无正文）')) . '</div>'
                        . ($link !== '' ? '<p style="margin-top:18px"><a href="' . e($link) . '">在枕梦记账中查看</a></p>' : '')
                        . '<p style="color:#999;font-size:12px;margin-top:24px">来自 ' . e((string)setting('site_name', '枕梦记账 PILLOWDREAM Ledger', 0)) . ' · ' . e($me['display_name'] ?: $me['username']) . '</p></div>';
                    Mailer::send($to, '【枕梦记账】' . $title, $html);
                    $mailCount++;
                } catch (Throwable $ex) {
                    $failed[] = ($u['display_name'] ?: $u['username']) . '：' . $ex->getMessage();
                }
            }
        }
        $sent = ['in' => $inCount, 'mail' => $mailCount, 'failed' => array_slice($failed, 0, 5), 'total_failed' => count($failed)];
    } catch (Throwable $ex) {
        flash($ex->getMessage(), 'err');
    }
}

$users = all('SELECT id, username, display_name, email, role_id FROM users WHERE status = 1 AND id <> ? ORDER BY id ASC LIMIT 500', [$uid]);
$mailReady = Mailer::configured();
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1>发消息</h1>
        <p class="sub">向其他成员发送站内通知，或用 SMTP 发送邮件；站内消息会进入对方的通知中心</p>
    </div>
</div>

<?php if ($sent): ?>
    <div class="flash flash-ok">
        已发送：站内 <?= (int)$sent['in'] ?> 封，邮件 <?= (int)$sent['mail'] ?> 封<?= $sent['total_failed'] ? '；' . (int)$sent['total_failed'] . ' 个用户发送失败' : '' ?>。
    </div>
    <?php if ($sent['failed']): ?>
        <div class="card" style="margin-bottom:16px">
            <div class="card-head"><h2>发送失败明细</h2><span class="hint">最多显示 5 条</span></div>
            <?php foreach ($sent['failed'] as $f): ?><div class="plan-row"><span class="small muted"><?= e($f) ?></span></div><?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<div class="grid-2" style="align-items:start">
    <div class="card">
        <div class="card-head"><h2>撰写消息</h2><span class="hint">管理员专用</span></div>
        <form method="post" action="<?= e(url('messages')) ?>" class="sheet-form" style="padding:0" data-once>
            <?= csrf_field() ?>
            <div class="field-row">
                <label class="field"><span class="field-label">接收范围</span>
                    <select name="scope" data-msg-scope>
                        <option value="all">全部成员（不含自己）</option>
                        <option value="one">指定成员</option>
                    </select>
                </label>
                <label class="field" data-msg-one hidden><span class="field-label">接收人</span>
                    <select name="recipient_id">
                        <option value="">请选择</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= (int)$u['id'] ?>"><?= e(($u['display_name'] ?: $u['username']) . ' · @' . $u['username'] . ($u['email'] ? ' · ' . $u['email'] : ' · 无邮箱')) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <label class="field"><span class="field-label">标题</span><input type="text" name="title" maxlength="120" required placeholder="例如：本月账本已结算"></label>
            <label class="field"><span class="field-label">正文</span><textarea name="body" rows="6" maxlength="4000" placeholder="支持换行，将原样显示在通知与邮件中"></textarea></label>
            <div class="field-row">
                <label class="field"><span class="field-label">站内链接（可选）</span><input type="text" name="link" maxlength="255" placeholder="例如：index.php?r=reports"></label>
                <label class="field"><span class="field-label">通知级别</span>
                    <select name="level">
                        <option value="info">普通</option>
                        <option value="success">成功</option>
                        <option value="warn">提醒</option>
                        <option value="err">重要</option>
                    </select>
                </label>
            </div>
            <div class="field">
                <span class="field-label">发送方式</span>
                <div class="check-line">
                    <label class="check"><input type="checkbox" name="channel_in" value="1" checked><span>站内通知</span></label>
                    <label class="check"><input type="checkbox" name="channel_mail" value="1" <?= $mailReady ? '' : 'disabled' ?>><span>邮件<?= $mailReady ? '' : '（未配置 SMTP）' ?></span></label>
                </div>
            </div>
            <button class="btn btn-dark" type="submit"><?= icon('mail', 16) ?> 发送消息</button>
        </form>
    </div>

    <div class="card">
        <div class="card-head"><h2>发送说明</h2></div>
        <div class="plan-row"><div class="plan-top"><span class="muted">可接收成员</span><b><?= count($users) ?> 人</b></div></div>
        <div class="plan-row"><div class="plan-top"><span class="muted">站内通道</span><b>通知中心</b></div></div>
        <div class="plan-row"><div class="plan-top"><span class="muted">站外通道</span><b><?= $mailReady ? 'SMTP 邮件' : '未配置' ?></b></div></div>
        <p class="small muted mt-16">邮件只发送给填写了有效邮箱的成员；发送失败会在上方列出原因。站内消息始终保留在对方通知中心，不受邮箱是否填写影响。</p>
        <p class="small muted mt-8">为避免误发，本站不提供“撤回”。发送前请确认接收范围。</p>
    </div>
</div>
<?php $content = ob_get_clean();
$title = '发消息';
include APP_ROOT . '/app/views/layout.php';

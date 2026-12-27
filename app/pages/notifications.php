<?php
/** 通知中心 */
$uid = (int)Auth::id();

if (is_post()) {
    verify_csrf();
    $action = (string)input('action');
    if ($action === 'mark_all') {
        q('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now(), $uid]);
        flash('全部标为已读');
    } elseif ($action === 'clear') {
        q('DELETE FROM notifications WHERE user_id = ? AND read_at IS NOT NULL', [$uid]);
        flash('已清理已读通知');
    } elseif ($action === 'delete') {
        q('DELETE FROM notifications WHERE id = ? AND user_id = ?', [(int)input('id'), $uid]);
        flash('已删除');
    }
    redirect(url('notifications'));
}

$rows = all('SELECT * FROM notifications WHERE user_id = ? ORDER BY (read_at IS NULL) DESC, id DESC LIMIT 100', [$uid]);
$unread = unread_count($uid);
$levelIcon = ['info' => 'bell', 'success' => 'check', 'warn' => 'clock'];
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1>通知</h1>
        <p class="sub"><?= $unread > 0 ? $unread . ' 条未读' : '全部已读' ?> · 备份、月报与 AI 记账都会在这里留痕</p>
    </div>
    <div class="page-actions">
        <form method="post" action="<?= e(url('notifications')) ?>" style="display:inline">
            <?= csrf_field() ?><input type="hidden" name="action" value="mark_all">
            <button class="btn btn-ghost btn-sm" type="submit">全部已读</button>
        </form>
        <form method="post" action="<?= e(url('notifications')) ?>" style="display:inline">
            <?= csrf_field() ?><input type="hidden" name="action" value="clear">
            <button class="btn btn-ghost btn-sm" type="submit">清理已读</button>
        </form>
    </div>
</div>

<div class="card">
    <?php if (!$rows): ?>
        <div class="empty"><strong>还没有通知</strong>开启自动月报或备份后，结果会推送在这里</div>
    <?php else: ?>
        <?php foreach ($rows as $n): ?>
            <div class="notice-item <?= $n['read_at'] ? '' : 'unread' ?>">
                <div class="notice-ic"><?= icon($levelIcon[$n['level']] ?? 'bell', 15) ?></div>
                <div class="notice-body">
                    <strong><?= e($n['title']) ?></strong>
                    <?php if ($n['body'] !== ''): ?><p><?= e($n['body']) ?></p><?php endif; ?>
                    <?php if ($n['link'] !== ''): ?><a class="small" style="text-decoration:underline" href="<?= e($n['link']) ?>">查看详情</a><?php endif; ?>
                </div>
                <div class="flex" style="align-items:flex-start;gap:4px">
                    <span class="notice-time"><?= e(date('m-d H:i', strtotime($n['created_at']))) ?></span>
                    <form method="post" action="<?= e(url('notifications')) ?>" style="display:inline">
                        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                        <button class="icon-btn" type="submit" title="删除" style="width:24px;height:24px"><?= icon('close', 13) ?></button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php $content = ob_get_clean();
$title = '通知';
include APP_ROOT . '/app/views/layout.php';

<?php
declare(strict_types=1);
$levelIcons = ['info' => 'bell', 'success' => 'check', 'warn' => 'clock'];
?>
<div class="ph-page-head">
    <div>
        <p class="ph-kicker"><?= $unread > 0 ? $unread . ' 条未读' : '全部已读' ?></p>
        <h1>通知</h1>
    </div>
    <div class="ph-page-actions">
        <?php if ($notifications): ?>
            <form method="post" action="<?= e(ph_url('notifications')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="notif_read_all">
                <button class="ph-mini-action" type="submit">全部已读</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if (!$notifications): ?>
    <div class="ph-empty-card">
        <span class="ph-empty-mark"><?= icon('bell', 22) ?></span>
        <strong>还没有通知</strong>
        <p>备份、月报、团队邀请与系统消息都会出现在这里。</p>
    </div>
<?php else: ?>
    <div class="ph-notice-list">
        <?php foreach ($notifications as $notice): ?>
            <article class="ph-notice <?= $notice['read_at'] ? '' : 'is-unread' ?>">
                <span class="ph-notice-icon"><?= icon($levelIcons[$notice['level']] ?? 'bell', 17) ?></span>
                <div class="ph-notice-main">
                    <div class="ph-notice-top">
                        <strong><?= e((string)$notice['title']) ?></strong>
                        <span><?= e(date('m-d H:i', strtotime((string)$notice['created_at']))) ?></span>
                    </div>
                    <?php if (trim((string)$notice['body']) !== ''): ?><p><?= nl2br(e((string)$notice['body'])) ?></p><?php endif; ?>
                    <div class="ph-notice-actions">
                        <?php if (trim((string)$notice['link']) !== ''): ?>
                            <a href="<?= e(ph_link((string)$notice['link'])) ?>">查看详情 <?= icon('arrow-right', 12) ?></a>
                        <?php endif; ?>
                        <form method="post" action="<?= e(ph_url('notifications')) ?>" data-confirm="删除这条通知？">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="notif_delete">
                            <input type="hidden" name="id" value="<?= (int)$notice['id'] ?>">
                            <button type="submit" class="ph-text-button is-small">删除</button>
                        </form>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <form method="post" action="<?= e(ph_url('notifications')) ?>" class="ph-clear-read" data-confirm="清理所有已读通知？">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="notif_clear">
        <button class="ph-text-button" type="submit">清理已读通知</button>
    </form>
<?php endif; ?>

<?php
declare(strict_types=1);
$txTypeLabel = tx_type_label((string)$tx['type']);
$txSign = $tx['type'] === 'income' ? '+' : ($tx['type'] === 'expense' ? '-' : '');
$txAmountText = $txSign . $sym . money($tx['amount']);
$canEditTx = Auth::can('tx.edit') && can_ledger('tx.edit');
?>
<section class="ph-detail-hero">
    <span class="ph-type-pill is-<?= e((string)$tx['type']) ?>"><?= e($txTypeLabel) ?></span>
    <div class="ph-detail-amount <?= $tx['type'] === 'income' ? 'is-income' : '' ?>"><?= e($txAmountText) ?></div>
    <p class="ph-detail-title"><?= e(ph_tx_title($tx)) ?></p>
    <span class="ph-detail-date"><?= e(date('Y年n月j日 H:i', strtotime((string)$tx['occurred_at']))) ?> · <?= e(ph_weekday(substr((string)$tx['occurred_at'], 0, 10))) ?></span>
</section>

<div class="ph-card ph-detail-card">
    <div class="ph-detail-row">
        <span>分类</span>
        <strong><?= e($tx['type'] === 'transfer' ? '账户转账' : ($tx['category_name'] ?: '未分类')) ?></strong>
    </div>
    <div class="ph-detail-row">
        <span><?= $tx['type'] === 'transfer' ? '转出账户' : '账户' ?></span>
        <strong><?= e($tx['account_name'] ?: '账户已删除') ?></strong>
    </div>
    <?php if ($tx['type'] === 'transfer'): ?>
        <div class="ph-detail-row">
            <span>转入账户</span>
            <strong><?= e($tx['to_account_name'] ?: '账户已删除') ?></strong>
        </div>
        <?php if ((float)$tx['fee'] > 0): ?>
            <div class="ph-detail-row">
                <span>手续费</span>
                <strong><?= e($sym) ?> <?= e(money($tx['fee'])) ?></strong>
            </div>
        <?php endif; ?>
    <?php endif; ?>
    <div class="ph-detail-row">
        <span>所属账本</span>
        <strong><?= e($tx['ledger_name'] ?: $phLedgerName) ?></strong>
    </div>
    <div class="ph-detail-row">
        <span>记录时间</span>
        <strong><?= e(date('Y-m-d H:i', strtotime((string)$tx['created_at']))) ?></strong>
    </div>
    <?php if (trim((string)$tx['note']) !== ''): ?>
        <div class="ph-detail-note">
            <span>备注</span>
            <p><?= nl2br(e((string)$tx['note'])) ?></p>
        </div>
    <?php endif; ?>
</div>

<section class="ph-section">
    <div class="ph-section-head">
        <div><h2>凭据</h2><p><?= count($attachments) ?> 份附件</p></div>
    </div>
    <?php if (!$attachments): ?>
        <div class="ph-empty-card is-compact">
            <span class="ph-empty-mark"><?= icon('paperclip', 20) ?></span>
            <strong>没有上传凭据</strong>
            <p>小票、发票、转账截图都可以留在这里。</p>
        </div>
    <?php else: ?>
        <div class="ph-attach-grid">
            <?php foreach ($attachments as $att): ?>
                <?php
                $ext = strtolower((string)pathinfo((string)$att['original_name'], PATHINFO_EXTENSION));
                $isImage = in_array($ext, ['png', 'jpg', 'jpeg'], true);
                $inlineUrl = ph_root() . 'index.php?' . http_build_query(['r' => 'attachment', 'id' => (int)$att['id'], 'inline' => 1]);
                $downloadUrl = ph_root() . 'index.php?' . http_build_query(['r' => 'attachment', 'id' => (int)$att['id'], 'download' => 1]);
                ?>
                <button type="button" class="ph-attach <?= $isImage ? 'is-image' : 'is-pdf' ?>"
                        data-preview
                        data-src="<?= e($inlineUrl) ?>"
                        data-kind="<?= $isImage ? 'image' : 'pdf' ?>"
                        data-name="<?= e((string)$att['original_name']) ?>"
                        data-download="<?= e($downloadUrl) ?>">
                    <?php if ($isImage): ?>
                        <img src="<?= e($inlineUrl) ?>" alt="<?= e((string)$att['original_name']) ?>" loading="lazy">
                    <?php else: ?>
                        <span class="ph-pdf-badge">PDF</span>
                    <?php endif; ?>
                    <span class="ph-attach-name"><?= e((string)$att['original_name']) ?></span>
                    <span class="ph-attach-size"><?= e(number_format((int)$att['size'] / 1024, 0)) ?> KB</span>
                </button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php if ($canEditTx): ?>
    <div class="ph-detail-actions">
        <a class="ph-btn ph-btn-ghost" href="<?= e(ph_url('edit', ['id' => (int)$tx['id']])) ?>"><?= icon('edit', 16) ?> 编辑</a>
        <form method="post" action="<?= e(ph_url('tx', ['id' => (int)$tx['id']])) ?>" data-confirm="确定删除这笔记录吗？关联的凭据也会一起删除，且无法恢复。">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="tx_delete">
            <input type="hidden" name="id" value="<?= (int)$tx['id'] ?>">
            <button class="ph-btn ph-btn-danger" type="submit"><?= icon('trash', 15) ?> 删除</button>
        </form>
    </div>
<?php endif; ?>

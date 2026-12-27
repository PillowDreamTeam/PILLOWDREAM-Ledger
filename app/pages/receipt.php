<?php
/** 凭据查看页：一笔流水的所有 PDF / 图片 */
$uid = (int)Auth::id();
$id = (int)input('id');
$tx = one(
    'SELECT t.*, a.name AS account_name, ta.name AS to_account_name, c.name AS category_name
     FROM transactions t
     LEFT JOIN accounts a ON a.id = t.account_id
     LEFT JOIN accounts ta ON ta.id = t.to_account_id
     LEFT JOIN categories c ON c.id = t.category_id
     WHERE t.id = ? AND t.ledger_id = ?',
    [$id, ledger_id($uid)]
);
if (!$tx) {
    http_response_code(404);
    include APP_ROOT . '/app/views/404.php';
    exit;
}
$atts = Attachments::forTransaction($id, $uid);
$sym = setting('currency_symbol', '¥', 0);
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1>记账凭据</h1>
        <p class="sub">#<?= (int)$tx['id'] ?> · <?= e(date('Y年n月j日 H:i', strtotime($tx['occurred_at']))) ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('transactions')) ?>">返回流水</a>
        <?php if (can_ledger('tx.edit')): ?>
            <a class="btn btn-dark btn-sm" href="<?= e(url('transactions', ['action' => 'edit', 'id' => $tx['id']])) ?>"><?= icon('edit', 15) ?> 编辑记录</a>
        <?php endif; ?>
    </div>
</div>

<div class="card" style="max-width:760px">
    <div class="receipt-summary">
        <div>
            <span class="stat-label"><?= e(tx_type_label($tx['type'])) ?></span>
            <div class="receipt-amount <?= e($tx['type']) ?>">
                <?= $tx['type'] === 'income' ? '+' : ($tx['type'] === 'transfer' ? '' : '−') ?><?= e($sym) ?><?= e(money($tx['amount'])) ?>
            </div>
            <p class="muted small"><?= e($tx['category_name'] ?: ($tx['type'] === 'transfer' ? '账户转账' : '未分类')) ?> · <?= e($tx['account_name'] ?: '—') ?><?= $tx['type'] === 'transfer' ? ' → ' . e($tx['to_account_name']) : '' ?></p>
        </div>
        <div class="receipt-info">
            <div><span>时间</span><b><?= e($tx['occurred_at']) ?></b></div>
            <div><span>备注</span><b><?= e($tx['note'] ?: '—') ?></b></div>
            <?php if ((float)$tx['fee'] > 0): ?><div><span>手续费</span><b><?= e($sym) ?><?= e(money($tx['fee'])) ?></b></div><?php endif; ?>
            <div><span>凭据</span><b><?= count($atts) ?> 份</b></div>
        </div>
    </div>

    <?php if (!$atts): ?>
        <div class="empty mt-16"><strong>这笔记录还没有凭据</strong>编辑记录即可上传 PDF、PNG 或 JPG</div>
    <?php else: ?>
        <div class="receipt-gallery">
            <?php foreach ($atts as $att): ?>
                <a class="receipt-file"
                   href="<?= e(url('attachment', ['id' => $att['id'], 'inline' => 1])) ?>"
                   data-preview-url="<?= e(url('attachment', ['id' => $att['id'], 'inline' => 1])) ?>"
                   data-preview-type="<?= str_starts_with((string)$att['mime'], 'image/') ? 'image' : 'pdf' ?>"
                   data-preview-name="<?= e($att['original_name']) ?>"
                   data-preview-download="<?= e(url('attachment', ['id' => $att['id'], 'download' => 1])) ?>">
                    <?php if (str_starts_with((string)$att['mime'], 'image/')): ?>
                        <img src="<?= e(url('attachment', ['id' => $att['id'], 'inline' => 1])) ?>" alt="<?= e($att['original_name']) ?>" loading="lazy">
                    <?php else: ?>
                        <span class="receipt-pdf"><?= icon('file', 30) ?><em>PDF</em></span>
                    <?php endif; ?>
                    <span class="receipt-name"><?= e($att['original_name']) ?></span>
                    <span class="receipt-size"><?= e(Attachments::humanSize((int)$att['size'])) ?> · 点击预览</span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php $content = ob_get_clean();
$title = '记账凭据';
include APP_ROOT . '/app/views/layout.php';

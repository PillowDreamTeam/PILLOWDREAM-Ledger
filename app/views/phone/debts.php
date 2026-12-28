<?php
declare(strict_types=1);
$canManageDebts = can_ledger('debt.manage');
?>
<div class="ph-page-head">
    <div>
        <p class="ph-kicker">借出去 · 欠别人</p>
        <h1>待收待支</h1>
    </div>
    <?php if ($canManageDebts): ?>
        <a class="ph-round-btn" href="<?= e(ph_url('debt')) ?>" aria-label="新增"><?= icon('plus', 20) ?></a>
    <?php endif; ?>
</div>

<section class="ph-debt-summary">
    <div>
        <span><?= icon('down', 13) ?> 待收</span>
        <strong><?= e($sym) ?> <?= e(money($debtSummary['receivable'])) ?></strong>
        <small><?= count(array_filter($debtSummary['items'], static fn($d) => $d['direction'] === 'in')) ?> 笔未结清</small>
    </div>
    <div>
        <span><?= icon('up', 13) ?> 待支</span>
        <strong><?= e($sym) ?> <?= e(money($debtSummary['payable'])) ?></strong>
        <small><?= count(array_filter($debtSummary['items'], static fn($d) => $d['direction'] === 'out')) ?> 笔未结清</small>
    </div>
</section>

<div class="ph-segmented ph-segmented-wide">
    <a class="<?= $debtTab === 'open' ? 'is-active' : '' ?>" href="<?= e(ph_url('debts', ['tab' => 'open'])) ?>">未结清</a>
    <a class="<?= $debtTab === 'done' ? 'is-active' : '' ?>" href="<?= e(ph_url('debts', ['tab' => 'done'])) ?>">已结清</a>
</div>

<?php if ($debtTab === 'open'): ?>
    <?php if (!$debtSummary['items']): ?>
        <div class="ph-empty-card">
            <span class="ph-empty-mark"><?= icon('balance', 22) ?></span>
            <strong>没有未结清的往来</strong>
            <p>借出或欠下的钱，可以单独记在这里。</p>
            <?php if ($canManageDebts): ?><a class="ph-btn ph-btn-small" href="<?= e(ph_url('debt')) ?>">新增一笔</a><?php endif; ?>
        </div>
    <?php else: ?>
        <div class="ph-list">
            <?php foreach ($debtSummary['items'] as $debt): ?>
                <div class="ph-debt-row">
                    <a class="ph-debt-main" href="<?= e(ph_url('debt', ['id' => (int)$debt['id']])) ?>">
                        <span class="ph-debt-icon"><?= icon($debt['direction'] === 'in' ? 'down' : 'up', 18) ?></span>
                        <span class="ph-debt-text">
                            <strong><?= e((string)$debt['counterparty']) ?></strong>
                            <small><?= $debt['direction'] === 'in' ? '待收' : '待支' ?> · <?= e(due_label((string)$debt['due_date'])) ?><?= trim((string)$debt['note']) !== '' ? ' · ' . e((string)$debt['note']) : '' ?></small>
                        </span>
                        <span class="ph-debt-amount"><?= e($sym) ?> <?= e(money($debt['amount'])) ?></span>
                    </a>
                    <form method="post" action="<?= e(ph_url('debts')) ?>" data-confirm="标记为已结清？">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="debt_settle">
                        <input type="hidden" name="id" value="<?= (int)$debt['id'] ?>">
                        <button class="ph-mini-action" type="submit">结清</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php else: ?>
    <?php if (!$debtClosed): ?>
        <div class="ph-empty-card is-compact">
            <span class="ph-empty-mark"><?= icon('check', 20) ?></span>
            <strong>还没有已结清的记录</strong>
        </div>
    <?php else: ?>
        <div class="ph-list">
            <?php foreach ($debtClosed as $debt): ?>
                <div class="ph-debt-row is-done">
                    <a class="ph-debt-main" href="<?= e(ph_url('debt', ['id' => (int)$debt['id']])) ?>">
                        <span class="ph-debt-icon"><?= icon('check', 17) ?></span>
                        <span class="ph-debt-text">
                            <strong><?= e((string)$debt['counterparty']) ?></strong>
                            <small><?= $debt['direction'] === 'in' ? '已收回' : '已还清' ?> · <?= e(date('Y-m-d', strtotime((string)($debt['done_at'] ?: $debt['created_at'])))) ?></small>
                        </span>
                        <span class="ph-debt-amount"><?= e($sym) ?> <?= e(money($debt['amount'])) ?></span>
                    </a>
                    <form method="post" action="<?= e(ph_url('debts')) ?>" data-confirm="重新标记为未结清？">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="debt_settle">
                        <input type="hidden" name="id" value="<?= (int)$debt['id'] ?>">
                        <button class="ph-mini-action" type="submit">撤销</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

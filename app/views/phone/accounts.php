<?php
declare(strict_types=1);
$canManageAccounts = can_ledger('account.manage');
?>
<div class="ph-page-head">
    <div>
        <p class="ph-kicker"><?= count($activeAccounts) ?> 个在用账户</p>
        <h1>账户</h1>
    </div>
    <?php if ($canManageAccounts): ?>
        <a class="ph-round-btn" href="<?= e(ph_url('account')) ?>" aria-label="新增账户"><?= icon('plus', 20) ?></a>
    <?php endif; ?>
</div>

<section class="ph-asset-card">
    <span>账户总余额</span>
    <strong><?= e($sym) ?> <?= e(money($assets)) ?></strong>
    <small>已归档账户不计入总余额</small>
</section>

<?php if (!$activeAccounts): ?>
    <div class="ph-empty-card">
        <span class="ph-empty-mark"><?= icon('wallet', 22) ?></span>
        <strong>还没有账户</strong>
        <p>先建一个现金或银行卡账户，就可以开始记账了。</p>
        <?php if ($canManageAccounts): ?><a class="ph-btn ph-btn-small" href="<?= e(ph_url('account')) ?>">创建账户</a><?php endif; ?>
    </div>
<?php else: ?>
    <div class="ph-list ph-account-list">
        <?php foreach ($activeAccounts as $account): ?>
            <a class="ph-account-row" href="<?= e(ph_url('account', ['id' => (int)$account['id']])) ?>">
                <span class="ph-account-icon"><?= icon($account['type'] === 'bank' ? 'database' : ($account['type'] === 'credit' ? 'receipt' : 'wallet'), 19) ?></span>
                <span class="ph-account-main">
                    <strong><?= e((string)$account['name']) ?></strong>
                    <small><?= e(ph_account_type_label((string)$account['type'])) ?><?= trim((string)$account['note']) !== '' ? ' · ' . e((string)$account['note']) : '' ?></small>
                </span>
                <span class="ph-account-balance <?= (float)$account['balance'] < 0 ? 'is-negative' : '' ?>"><?= e($sym) ?> <?= e(money($account['balance'])) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($archivedAccounts): ?>
    <section class="ph-section">
        <div class="ph-section-head"><div><h2>已归档</h2><p>数据仍保留，不计入总余额</p></div></div>
        <div class="ph-list ph-account-list is-muted">
            <?php foreach ($archivedAccounts as $account): ?>
                <a class="ph-account-row" href="<?= e(ph_url('account', ['id' => (int)$account['id']])) ?>">
                    <span class="ph-account-icon"><?= icon('wallet', 19) ?></span>
                    <span class="ph-account-main">
                        <strong><?= e((string)$account['name']) ?></strong>
                        <small><?= e(ph_account_type_label((string)$account['type'])) ?> · 已归档</small>
                    </span>
                    <span class="ph-account-balance"><?= e($sym) ?> <?= e(money($account['balance'])) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

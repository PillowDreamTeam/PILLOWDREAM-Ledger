<?php
declare(strict_types=1);
$isEditAccount = !empty($account);
$accountAction = $isEditAccount ? ph_url('account', ['id' => (int)$account['id']]) : ph_url('account');
?>
<div class="ph-form-intro">
    <p class="ph-kicker"><?= $isEditAccount ? '调整账户信息' : '新的资金账户' ?></p>
    <h1><?= $isEditAccount ? '编辑账户' : '新增账户' ?></h1>
</div>

<form class="ph-form" method="post" action="<?= e($accountAction) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="account_save">
    <?php if ($isEditAccount): ?><input type="hidden" name="id" value="<?= (int)$account['id'] ?>"><?php endif; ?>

    <label class="ph-field">
        <span class="ph-field-label">账户名称</span>
        <input type="text" name="name" value="<?= e((string)$accountForm['name']) ?>" placeholder="比如：工资卡、微信零钱" maxlength="60" required>
    </label>
    <label class="ph-field">
        <span class="ph-field-label">账户类型</span>
        <select name="type">
            <?php foreach ($accountTypes as $typeKey => $typeLabel): ?>
                <option value="<?= e($typeKey) ?>" <?= $accountForm['type'] === $typeKey ? 'selected' : '' ?>><?= e($typeLabel) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="ph-field">
        <span class="ph-field-label">初始余额</span>
        <input type="number" name="initial_balance" value="<?= e(ph_money_value($accountForm['initial_balance'])) ?>" step="0.01" inputmode="decimal" placeholder="0.00">
        <small class="ph-field-help">只影响账户起点；后续余额随流水自动变化。</small>
    </label>
    <label class="ph-field">
        <span class="ph-field-label">备注</span>
        <textarea name="note" rows="3" maxlength="200" placeholder="这张卡用来做什么？"><?= e((string)$accountForm['note']) ?></textarea>
    </label>
    <label class="ph-field">
        <span class="ph-field-label">排序</span>
        <input type="number" name="sort" value="<?= (int)$accountForm['sort'] ?>" inputmode="numeric" placeholder="0">
    </label>

    <div class="ph-bottom-bar">
        <a class="ph-btn ph-btn-ghost" href="<?= e(ph_url('accounts')) ?>">取消</a>
        <button class="ph-btn ph-btn-primary" type="submit"><?= $isEditAccount ? '保存修改' : '创建账户' ?></button>
    </div>
</form>

<?php if ($isEditAccount): ?>
    <form method="post" action="<?= e(ph_url('account', ['id' => (int)$account['id']])) ?>" class="ph-archive-form" data-confirm="<?= (int)$account['archived'] === 1 ? '恢复这个账户？' : '归档这个账户？归档后不出现在记账选择里，数据仍保留。' ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="account_archive">
        <input type="hidden" name="id" value="<?= (int)$account['id'] ?>">
        <button class="ph-text-button" type="submit"><?= (int)$account['archived'] === 1 ? '恢复账户' : '归档账户' ?></button>
    </form>
<?php endif; ?>

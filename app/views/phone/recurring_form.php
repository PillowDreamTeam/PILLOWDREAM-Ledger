<?php
declare(strict_types=1);
$isEditRule = !empty($rule);
$ruleAction = $isEditRule ? ph_url('recurring_rule', ['id' => (int)$rule['id']]) : ph_url('recurring_rule');
$ruleActive = (int)($ruleForm['active'] ?? 1) === 1;
?>
<div class="ph-form-intro">
    <p class="ph-kicker">让系统替你记住</p>
    <h1><?= $isEditRule ? '编辑规则' : '新增定时记账' ?></h1>
</div>

<form class="ph-form" method="post" action="<?= e($ruleAction) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="recurring_save">
    <?php if ($isEditRule): ?><input type="hidden" name="id" value="<?= (int)$rule['id'] ?>"><?php endif; ?>

    <label class="ph-field">
        <span class="ph-field-label">规则名称</span>
        <input type="text" name="name" value="<?= e((string)$ruleForm['name']) ?>" placeholder="比如：房租、工资、会员续费" maxlength="80" required>
    </label>

    <div class="ph-type-switch" data-type-switch>
        <label class="<?= $ruleType === 'expense' ? 'is-active' : '' ?>">
            <input type="radio" name="type" value="expense" <?= $ruleType === 'expense' ? 'checked' : '' ?>>
            <span>支出</span>
        </label>
        <label class="<?= $ruleType === 'income' ? 'is-active' : '' ?>">
            <input type="radio" name="type" value="income" <?= $ruleType === 'income' ? 'checked' : '' ?>>
            <span>收入</span>
        </label>
        <label class="<?= $ruleType === 'transfer' ? 'is-active' : '' ?>">
            <input type="radio" name="type" value="transfer" <?= $ruleType === 'transfer' ? 'checked' : '' ?>>
            <span>转账</span>
        </label>
    </div>

    <label class="ph-amount-box">
        <span class="ph-amount-symbol"><?= e($sym) ?></span>
        <input type="number" name="amount" value="<?= e(ph_money_value($ruleForm['amount'])) ?>" placeholder="0.00" inputmode="decimal" step="0.01" min="0.01" required>
    </label>

    <div class="ph-field-stack">
        <label class="ph-field">
            <span class="ph-field-label"><?= $ruleType === 'transfer' ? '转出账户' : '账户' ?></span>
            <select name="account_id" required>
                <?php foreach ($accounts as $account): ?>
                    <option value="<?= (int)$account['id'] ?>" <?= (int)$ruleForm['account_id'] === (int)$account['id'] ? 'selected' : '' ?>><?= e($account['name']) ?> · <?= e($sym) ?><?= e(money($account['balance'])) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="ph-field" data-type-panel="normal">
            <span class="ph-field-label">分类</span>
            <select name="category_id">
                <option value="0">未分类</option>
                <?php foreach ($expenseCategories as $cat): ?>
                    <option value="<?= (int)$cat['id'] ?>" data-cat-type="expense" <?= (int)$ruleForm['category_id'] === (int)$cat['id'] ? 'selected' : '' ?>><?= e(($cat['depth'] > 0 ? str_repeat('　', (int)$cat['depth']) . '└ ' : '') . $cat['name']) ?></option>
                <?php endforeach; ?>
                <?php foreach ($incomeCategories as $cat): ?>
                    <option value="<?= (int)$cat['id'] ?>" data-cat-type="income" <?= (int)$ruleForm['category_id'] === (int)$cat['id'] ? 'selected' : '' ?>><?= e(($cat['depth'] > 0 ? str_repeat('　', (int)$cat['depth']) . '└ ' : '') . $cat['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="ph-field" data-type-panel="transfer" hidden>
            <span class="ph-field-label">转入账户</span>
            <select name="to_account_id">
                <option value="0">请选择转入账户</option>
                <?php foreach ($accounts as $account): ?>
                    <option value="<?= (int)$account['id'] ?>" <?= (int)($ruleForm['to_account_id'] ?? 0) === (int)$account['id'] ? 'selected' : '' ?>><?= e($account['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <div class="ph-form-two">
            <label class="ph-field">
                <span class="ph-field-label">频率</span>
                <select name="freq">
                    <?php foreach (['daily' => '每天', 'weekly' => '每周', 'monthly' => '每月', 'yearly' => '每年'] as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $ruleForm['freq'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="ph-field">
                <span class="ph-field-label">间隔</span>
                <input type="number" name="interval_num" value="<?= (int)$ruleForm['interval_num'] ?>" min="1" max="365" inputmode="numeric">
            </label>
        </div>

        <label class="ph-field">
            <span class="ph-field-label">下次执行</span>
            <input type="date" name="next_run" value="<?= e((string)$ruleForm['next_run']) ?>" required>
        </label>

        <label class="ph-field">
            <span class="ph-field-label">备注</span>
            <textarea name="note" rows="3" maxlength="255" placeholder="自动记账时写入的备注"><?= e((string)$ruleForm['note']) ?></textarea>
        </label>

        <label class="ph-toggle-row">
            <span><strong>启用规则</strong><small>暂停后不会自动生成流水</small></span>
            <input type="checkbox" name="active" value="1" <?= $ruleActive ? 'checked' : '' ?>>
            <i></i>
        </label>
    </div>

    <div class="ph-bottom-bar">
        <a class="ph-btn ph-btn-ghost" href="<?= e(ph_url('recurring')) ?>">取消</a>
        <button class="ph-btn ph-btn-primary" type="submit"><?= $isEditRule ? '保存修改' : '创建规则' ?></button>
    </div>
</form>

<?php if ($isEditRule): ?>
    <form method="post" action="<?= e(ph_url('recurring_rule', ['id' => (int)$rule['id']])) ?>" class="ph-archive-form" data-confirm="确定删除这条定时规则吗？不会删除已经生成的流水。">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="recurring_delete">
        <input type="hidden" name="id" value="<?= (int)$rule['id'] ?>">
        <button class="ph-text-button is-danger" type="submit">删除规则</button>
    </form>
<?php endif; ?>

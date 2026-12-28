<?php
declare(strict_types=1);
$isEditBudget = !empty($budget);
$budgetAction = $isEditBudget ? ph_url('budget', ['id' => (int)$budget['id'], 'year' => (int)$budgetYear]) : ph_url('budget', ['year' => (int)$budgetYear]);
$budgetType = $budgetForm['type'] === 'income' ? 'income' : 'expense';
?>
<div class="ph-form-intro">
    <p class="ph-kicker"><?= (int)$budgetYear ?> 年 · <?= $budgetType === 'income' ? '收入' : '支出' ?></p>
    <h1><?= $isEditBudget ? '编辑计划' : '添加计划' ?></h1>
</div>

<form class="ph-form" method="post" action="<?= e($budgetAction) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="budget_save">
    <?php if ($isEditBudget): ?><input type="hidden" name="id" value="<?= (int)$budget['id'] ?>"><?php endif; ?>

    <div class="ph-segmented ph-segmented-wide">
        <label class="<?= $budgetType === 'expense' ? 'is-active' : '' ?>">
            <input type="radio" name="type" value="expense" <?= $budgetType === 'expense' ? 'checked' : '' ?>>
            <span>支出计划</span>
        </label>
        <label class="<?= $budgetType === 'income' ? 'is-active' : '' ?>">
            <input type="radio" name="type" value="income" <?= $budgetType === 'income' ? 'checked' : '' ?>>
            <span>收入计划</span>
        </label>
    </div>

    <div class="ph-form-two">
        <label class="ph-field">
            <span class="ph-field-label">年份</span>
            <input type="number" name="year" value="<?= (int)$budgetYear ?>" min="2000" max="2100" inputmode="numeric" required>
        </label>
        <label class="ph-field">
            <span class="ph-field-label">计划金额</span>
            <input type="number" name="amount" value="<?= e(ph_money_value($budgetForm['amount'])) ?>" placeholder="0.00" step="0.01" min="0.01" inputmode="decimal" required>
        </label>
    </div>

    <label class="ph-field">
        <span class="ph-field-label">对应分类</span>
        <select name="category_id">
            <option value="0">不指定分类（总计划）</option>
            <?php foreach ($budgetExpenseCats as $cat): ?>
                <option value="<?= (int)$cat['id'] ?>" data-cat-type="expense" <?= (int)$budgetForm['category_id'] === (int)$cat['id'] ? 'selected' : '' ?>><?= e(($cat['depth'] > 0 ? str_repeat('　', (int)$cat['depth']) . '└ ' : '') . $cat['name']) ?></option>
            <?php endforeach; ?>
            <?php foreach ($budgetIncomeCats as $cat): ?>
                <option value="<?= (int)$cat['id'] ?>" data-cat-type="income" <?= (int)$budgetForm['category_id'] === (int)$cat['id'] ? 'selected' : '' ?>><?= e(($cat['depth'] > 0 ? str_repeat('　', (int)$cat['depth']) . '└ ' : '') . $cat['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>

    <label class="ph-field">
        <span class="ph-field-label">备注</span>
        <textarea name="note" rows="3" maxlength="200" placeholder="为什么定这个目标？"><?= e((string)$budgetForm['note']) ?></textarea>
    </label>

    <div class="ph-bottom-bar">
        <a class="ph-btn ph-btn-ghost" href="<?= e(ph_url('budgets', ['year' => (int)$budgetYear])) ?>">取消</a>
        <button class="ph-btn ph-btn-primary" type="submit"><?= $isEditBudget ? '保存修改' : '添加计划' ?></button>
    </div>
</form>

<?php if ($isEditBudget): ?>
    <form method="post" action="<?= e(ph_url('budget', ['id' => (int)$budget['id']])) ?>" class="ph-archive-form" data-confirm="确定删除这项年度计划吗？">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="budget_delete">
        <input type="hidden" name="id" value="<?= (int)$budget['id'] ?>">
        <button class="ph-text-button is-danger" type="submit">删除计划</button>
    </form>
<?php endif; ?>

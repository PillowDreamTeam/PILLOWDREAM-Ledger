<?php
declare(strict_types=1);
$isEditDebt = !empty($debt);
$debtAction = $isEditDebt ? ph_url('debt', ['id' => (int)$debt['id']]) : ph_url('debt');
$debtDirection = $debtForm['direction'] === 'out' ? 'out' : 'in';
?>
<div class="ph-form-intro">
    <p class="ph-kicker"><?= $debtDirection === 'in' ? '别人欠我' : '我欠别人' ?></p>
    <h1><?= $isEditDebt ? '编辑往来' : '新增往来' ?></h1>
</div>

<form class="ph-form" method="post" action="<?= e($debtAction) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="debt_save">
    <?php if ($isEditDebt): ?><input type="hidden" name="id" value="<?= (int)$debt['id'] ?>"><?php endif; ?>

    <div class="ph-segmented ph-segmented-wide">
        <label class="<?= $debtDirection === 'in' ? 'is-active' : '' ?>">
            <input type="radio" name="direction" value="in" <?= $debtDirection === 'in' ? 'checked' : '' ?>>
            <span>待收（别人欠我）</span>
        </label>
        <label class="<?= $debtDirection === 'out' ? 'is-active' : '' ?>">
            <input type="radio" name="direction" value="out" <?= $debtDirection === 'out' ? 'checked' : '' ?>>
            <span>待支（我欠别人）</span>
        </label>
    </div>

    <label class="ph-field">
        <span class="ph-field-label">对方</span>
        <input type="text" name="counterparty" value="<?= e((string)$debtForm['counterparty']) ?>" placeholder="姓名 / 昵称" maxlength="80" required>
    </label>
    <label class="ph-field">
        <span class="ph-field-label">金额</span>
        <input type="number" name="amount" value="<?= e(ph_money_value($debtForm['amount'])) ?>" placeholder="0.00" step="0.01" min="0.01" inputmode="decimal" required>
    </label>
    <label class="ph-field">
        <span class="ph-field-label">约定日期</span>
        <input type="date" name="due_date" value="<?= e((string)$debtForm['due_date']) ?>">
        <small class="ph-field-help">可以留空，表示还没约定时间。</small>
    </label>
    <label class="ph-field">
        <span class="ph-field-label">备注</span>
        <textarea name="note" rows="3" maxlength="200" placeholder="借条、原因、约定方式…"><?= e((string)$debtForm['note']) ?></textarea>
    </label>

    <div class="ph-bottom-bar">
        <a class="ph-btn ph-btn-ghost" href="<?= e(ph_url('debts')) ?>">取消</a>
        <button class="ph-btn ph-btn-primary" type="submit"><?= $isEditDebt ? '保存修改' : '添加' ?></button>
    </div>
</form>

<?php if ($isEditDebt): ?>
    <form method="post" action="<?= e(ph_url('debt', ['id' => (int)$debt['id']])) ?>" class="ph-archive-form" data-confirm="确定删除这笔往来吗？">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="debt_delete">
        <input type="hidden" name="id" value="<?= (int)$debt['id'] ?>">
        <button class="ph-text-button is-danger" type="submit">删除记录</button>
    </form>
<?php endif; ?>

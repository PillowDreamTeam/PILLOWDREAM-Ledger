<?php
declare(strict_types=1);
$budgetExpenseItems = [];
$budgetIncomeItems = [];
foreach ($budgetItems as $item) {
    if ($item['type'] === 'income') {
        $budgetIncomeItems[] = $item;
    } else {
        $budgetExpenseItems[] = $item;
    }
}
?>
<div class="ph-page-head">
    <div>
        <p class="ph-kicker"><?= (int)$year ?> 年</p>
        <h1>年度计划</h1>
    </div>
    <a class="ph-round-btn" href="<?= e(ph_url('budget', ['year' => (int)$year, 'type' => 'expense'])) ?>" aria-label="新增计划"><?= icon('plus', 20) ?></a>
</div>

<div class="ph-year-switch">
    <a href="<?= e(ph_url('budgets', ['year' => (int)$year - 1])) ?>"><?= icon('chevron', 16) ?></a>
    <strong><?= (int)$year ?></strong>
    <a href="<?= e(ph_url('budgets', ['year' => (int)$year + 1])) ?>"><?= icon('chevron', 16) ?></a>
</div>

<section class="ph-plan-summary">
    <div>
        <span>支出计划</span>
        <strong><?= e($sym) ?><?= e(money($budgetPlan['plan_expense'])) ?></strong>
        <small>已用 <?= e($sym) ?><?= e(money($budgetPlan['actual_expense'])) ?> · <?= e((string)$budgetPlan['expense_percent']) ?>%</small>
        <div class="ph-plan-track"><i style="width:<?= e((string)max(0, min(100, (float)$budgetPlan['expense_percent']))) ?>%"></i></div>
    </div>
    <div>
        <span>收入计划</span>
        <strong><?= e($sym) ?><?= e(money($budgetPlan['plan_income'])) ?></strong>
        <small>已入 <?= e($sym) ?><?= e(money($budgetPlan['actual_income'])) ?> · <?= e((string)$budgetPlan['income_percent']) ?>%</small>
        <div class="ph-plan-track is-light"><i style="width:<?= e((string)max(0, min(100, (float)$budgetPlan['income_percent']))) ?>%"></i></div>
    </div>
</section>

<?php if (!$budgetItems): ?>
    <div class="ph-empty-card">
        <span class="ph-empty-mark"><?= icon('target', 22) ?></span>
        <strong>还没有年度计划</strong>
        <p>给这一年定一个收支目标，月底回看会更有方向。</p>
        <a class="ph-btn ph-btn-small" href="<?= e(ph_url('budget', ['year' => (int)$year, 'type' => 'expense'])) ?>">添加计划</a>
    </div>
<?php else: ?>
    <?php foreach ([['支出', $budgetExpenseItems, 'expense'], ['收入', $budgetIncomeItems, 'income']] as [$label, $items, $type]): ?>
        <?php if (!$items) { continue; } ?>
        <section class="ph-section">
            <div class="ph-section-head"><div><h2><?= e($label) ?>计划</h2><p><?= count($items) ?> 项</p></div></div>
            <div class="ph-list">
                <?php foreach ($items as $item): ?>
                    <?php $pct = $item['percent'] === null ? null : max(0, (float)$item['percent']); ?>
                    <a class="ph-budget-row" href="<?= e(ph_url('budget', ['id' => (int)$item['id'], 'year' => (int)$year])) ?>">
                        <div class="ph-budget-top">
                            <span class="ph-budget-name"><?= e((string)($item['category_name'] ?: '未指定分类')) ?></span>
                            <strong><?= e($sym) ?> <?= e(money($item['amount'])) ?></strong>
                        </div>
                        <?php if ($pct !== null): ?>
                            <div class="ph-budget-track"><i class="<?= $pct >= 100 ? 'is-over' : '' ?>" style="width:<?= e((string)min(100, $pct)) ?>%"></i></div>
                            <div class="ph-budget-meta">
                                <span>已 <?= e($sym) ?><?= e(money($item['actual'])) ?></span>
                                <span class="<?= $pct >= 100 ? 'is-over-text' : '' ?>"><?= e((string)$item['percent']) ?>%</span>
                            </div>
                        <?php else: ?>
                            <div class="ph-budget-meta"><span>未指定分类，仅作为总计划</span></div>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
<?php endif; ?>

<?php
declare(strict_types=1);
$activeFilterCount = 0;
foreach (['type', 'account_id', 'category_id'] as $filterKey) {
    if (!empty($filters[$filterKey])) {
        $activeFilterCount++;
    }
}
if ($filters['keyword'] !== '') {
    $activeFilterCount++;
}
$moreQuery = $filterQuery;
$moreQuery['offset'] = $offset + 60;
?>
<div class="ph-page-head">
    <div>
        <p class="ph-kicker"><?= e($filterLabel) ?> · <?= (int)$total ?> 笔</p>
        <h1>流水</h1>
    </div>
    <a class="ph-round-btn" href="<?= e(ph_url('add')) ?>" aria-label="记一笔"><?= icon('plus', 20) ?></a>
</div>

<form class="ph-search" method="get" action="<?= e(ph_base()) ?>">
    <input type="hidden" name="p" value="transactions">
    <input type="hidden" name="period" value="<?= e($filters['period']) ?>">
    <input type="hidden" name="type" value="<?= e($filters['type']) ?>">
    <input type="hidden" name="account_id" value="<?= (int)$filters['account_id'] ?>">
    <input type="hidden" name="category_id" value="<?= (int)$filters['category_id'] ?>">
    <span class="ph-search-icon"><?= icon('search', 17) ?></span>
    <input type="search" name="keyword" value="<?= e($filters['keyword']) ?>" placeholder="搜索备注、关键词" enterkeyhint="search">
    <button type="submit" class="ph-search-submit">搜索</button>
    <button type="button" class="ph-filter-btn <?= $activeFilterCount ? 'has-dot' : '' ?>" data-sheet-open="ph-filter-sheet" aria-label="筛选">
        <?= icon('filter', 18) ?>
    </button>
</form>

<div class="ph-chips ph-scroll-x">
    <?php foreach (['today' => '今天', 'week' => '本周', 'month' => '本月', 'year' => '今年', 'all' => '全部'] as $key => $label): ?>
        <a class="ph-chip <?= $filters['period'] === $key ? 'is-active' : '' ?>" href="<?= e(ph_url('transactions', [
            'period' => $key,
            'type' => $filters['type'],
            'account_id' => $filters['account_id'],
            'category_id' => $filters['category_id'],
            'keyword' => $filters['keyword'],
        ])) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<div class="ph-summary-strip">
    <div><span>收入</span><strong>+<?= e($sym) ?><?= e(money($totals['income'])) ?></strong></div>
    <div><span>支出</span><strong>-<?= e($sym) ?><?= e(money($totals['expense'])) ?></strong></div>
    <div><span>结余</span><strong class="<?= $totals['net'] >= 0 ? 'is-positive' : 'is-negative' ?>"><?= ($totals['net'] >= 0 ? '+' : '') . e($sym . money(abs($totals['net']))) ?></strong></div>
</div>

<?php if (!$groups): ?>
    <div class="ph-empty-card">
        <span class="ph-empty-mark"><?= icon('search', 22) ?></span>
        <strong>没有找到流水</strong>
        <p>换个时间范围，或者清掉筛选再看看。</p>
        <a class="ph-btn ph-btn-small" href="<?= e(ph_url('transactions', ['period' => 'all'])) ?>">查看全部</a>
    </div>
<?php else: ?>
    <?php foreach ($groups as $day => $items): ?>
        <div class="ph-day">
            <div class="ph-day-head">
                <span><?= e(ph_date_label((string)$day)) ?></span>
                <span class="ph-day-total">
                    <?php if ($dayTotals[$day]['expense'] > 0): ?>支出 <?= e($sym) ?><?= e(money($dayTotals[$day]['expense'])) ?><?php endif; ?>
                    <?php if ($dayTotals[$day]['income'] > 0): ?><?= $dayTotals[$day]['expense'] > 0 ? ' · ' : '' ?>收入 +<?= e($sym) ?><?= e(money($dayTotals[$day]['income'])) ?><?php endif; ?>
                </span>
            </div>
            <div class="ph-list">
                <?php foreach ($items as $t): ?><?= ph_tx_row($t, $sym) ?><?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>

    <?php if ($hasMore): ?>
        <a class="ph-load-more" href="<?= e(ph_url('transactions', $moreQuery)) ?>">加载更多</a>
    <?php else: ?>
        <p class="ph-list-end">— 已经到底了 —</p>
    <?php endif; ?>
<?php endif; ?>

<div class="ph-sheet-wrap" id="ph-filter-sheet" data-sheet>
    <div class="ph-sheet-backdrop" data-sheet-close></div>
    <section class="ph-sheet-panel" role="dialog" aria-modal="true" aria-label="筛选流水">
        <div class="ph-sheet-grab"></div>
        <div class="ph-sheet-head">
            <strong>筛选</strong>
            <button type="button" class="ph-icon-btn" data-sheet-close aria-label="关闭"><?= icon('close', 18) ?></button>
        </div>
        <form method="get" action="<?= e(ph_base()) ?>" class="ph-sheet-form">
            <input type="hidden" name="p" value="transactions">
            <label class="ph-field">
                <span class="ph-field-label">时间范围</span>
                <select name="period">
                    <?php foreach (['today' => '今天', 'yesterday' => '昨天', 'week' => '本周', 'month' => '本月', 'last_month' => '上月', 'year' => '今年', 'last_year' => '去年', 'all' => '全部时间', 'custom' => '自定义'] as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $filters['period'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="ph-form-two">
                <label class="ph-field">
                    <span class="ph-field-label">开始日期</span>
                    <input type="date" name="from" value="<?= e($filters['from']) ?>">
                </label>
                <label class="ph-field">
                    <span class="ph-field-label">结束日期</span>
                    <input type="date" name="to" value="<?= e($filters['to']) ?>">
                </label>
            </div>
            <div class="ph-form-two">
                <label class="ph-field">
                    <span class="ph-field-label">类型</span>
                    <select name="type">
                        <option value="">全部</option>
                        <option value="expense" <?= $filters['type'] === 'expense' ? 'selected' : '' ?>>支出</option>
                        <option value="income" <?= $filters['type'] === 'income' ? 'selected' : '' ?>>收入</option>
                        <option value="transfer" <?= $filters['type'] === 'transfer' ? 'selected' : '' ?>>转账</option>
                    </select>
                </label>
                <label class="ph-field">
                    <span class="ph-field-label">账户</span>
                    <select name="account_id">
                        <option value="0">全部账户</option>
                        <?php foreach ($accounts as $account): ?>
                            <option value="<?= (int)$account['id'] ?>" <?= (int)$filters['account_id'] === (int)$account['id'] ? 'selected' : '' ?>><?= e($account['name']) ?><?= (int)$account['archived'] === 1 ? '（归档）' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <label class="ph-field">
                <span class="ph-field-label">分类</span>
                <select name="category_id">
                    <option value="0">全部分类</option>
                    <optgroup label="支出">
                        <?php foreach ($expenseCategories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>" <?= (int)$filters['category_id'] === (int)$cat['id'] ? 'selected' : '' ?>><?= e(($cat['depth'] > 0 ? str_repeat('　', (int)$cat['depth']) . '└ ' : '') . $cat['name']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                    <optgroup label="收入">
                        <?php foreach ($incomeCategories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>" <?= (int)$filters['category_id'] === (int)$cat['id'] ? 'selected' : '' ?>><?= e(($cat['depth'] > 0 ? str_repeat('　', (int)$cat['depth']) . '└ ' : '') . $cat['name']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>
            </label>
            <label class="ph-field">
                <span class="ph-field-label">备注关键词</span>
                <input type="text" name="keyword" value="<?= e($filters['keyword']) ?>" placeholder="比如：午餐、房租">
            </label>
            <div class="ph-sheet-actions">
                <a class="ph-btn ph-btn-ghost" href="<?= e(ph_url('transactions', ['period' => 'month'])) ?>">重置</a>
                <button class="ph-btn ph-btn-primary" type="submit">应用筛选</button>
            </div>
        </form>
    </section>
</div>

<?php
declare(strict_types=1);
$canManageCategories = can_ledger('category.manage');
$currentCategories = $categoryTab === 'income' ? $incomeCategories : $expenseCategories;
?>
<div class="ph-page-head">
    <div>
        <p class="ph-kicker">多级分类 · 收支分开</p>
        <h1>分类</h1>
    </div>
    <?php if ($canManageCategories): ?>
        <a class="ph-round-btn" href="<?= e(ph_url('category', ['type' => $categoryTab])) ?>" aria-label="新增分类"><?= icon('plus', 20) ?></a>
    <?php endif; ?>
</div>

<div class="ph-segmented ph-segmented-wide">
    <a class="<?= $categoryTab === 'expense' ? 'is-active' : '' ?>" href="<?= e(ph_url('categories', ['type' => 'expense'])) ?>">支出分类</a>
    <a class="<?= $categoryTab === 'income' ? 'is-active' : '' ?>" href="<?= e(ph_url('categories', ['type' => 'income'])) ?>">收入分类</a>
</div>

<div class="ph-list ph-category-list">
    <?php if (!$currentCategories): ?>
        <div class="ph-empty-card is-compact">
            <span class="ph-empty-mark"><?= icon('tag', 20) ?></span>
            <strong>还没有分类</strong>
            <p>添加一个分类，让流水更清楚。</p>
            <?php if ($canManageCategories): ?><a class="ph-btn ph-btn-small" href="<?= e(ph_url('category', ['type' => $categoryTab])) ?>">添加分类</a><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php foreach ($currentCategories as $cat): ?>
        <div class="ph-category-row" style="--depth:<?= (int)$cat['depth'] ?>">
            <a class="ph-category-main" href="<?= e(ph_url('category', ['id' => (int)$cat['id']])) ?>">
                <span class="ph-category-icon"><?= e(trim((string)$cat['icon']) !== '' ? (string)$cat['icon'] : mb_substr((string)$cat['name'], 0, 1)) ?></span>
                <span class="ph-category-text">
                    <strong><?= e((string)$cat['name']) ?></strong>
                    <small><?= (int)($categoryUsage[(int)$cat['id']] ?? 0) ?> 笔流水</small>
                </span>
                <?= icon('chevron', 13) ?>
            </a>
            <?php if ($canManageCategories): ?>
                <a class="ph-category-add" href="<?= e(ph_url('category', ['type' => $categoryTab, 'parent_id' => (int)$cat['id']])) ?>" aria-label="添加子分类"><?= icon('plus', 15) ?></a>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<p class="ph-foot-note">删除分类前，需要先移走它下面的子分类和相关流水。</p>

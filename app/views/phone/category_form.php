<?php
declare(strict_types=1);
$isEditCategory = !empty($category);
$categoryAction = $isEditCategory ? ph_url('category', ['id' => (int)$category['id']]) : ph_url('category', ['type' => $categoryType, 'parent_id' => (int)$categoryForm['parent_id']]);
?>
<div class="ph-form-intro">
    <p class="ph-kicker"><?= $categoryType === 'income' ? '收入分类' : '支出分类' ?></p>
    <h1><?= $isEditCategory ? '编辑分类' : '新增分类' ?></h1>
</div>

<form class="ph-form" method="post" action="<?= e($categoryAction) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="category_save">
    <?php if ($isEditCategory): ?><input type="hidden" name="id" value="<?= (int)$category['id'] ?>"><?php endif; ?>

    <label class="ph-field">
        <span class="ph-field-label">分类名称</span>
        <input type="text" name="name" value="<?= e((string)$categoryForm['name']) ?>" placeholder="比如：餐饮、交通、工资" maxlength="60" required>
    </label>

    <div class="ph-segmented ph-segmented-wide">
        <label class="<?= $categoryType === 'expense' ? 'is-active' : '' ?>">
            <input type="radio" name="type" value="expense" <?= $categoryType === 'expense' ? 'checked' : '' ?>>
            <span>支出</span>
        </label>
        <label class="<?= $categoryType === 'income' ? 'is-active' : '' ?>">
            <input type="radio" name="type" value="income" <?= $categoryType === 'income' ? 'checked' : '' ?>>
            <span>收入</span>
        </label>
    </div>

    <label class="ph-field">
        <span class="ph-field-label">上级分类</span>
        <select name="parent_id">
            <option value="0">无（作为一级分类）</option>
            <?php foreach ($parentCategories as $parent): ?>
                <?php if (in_array((int)$parent['id'], $excludeIds, true)) { continue; } ?>
                <option value="<?= (int)$parent['id'] ?>" <?= (int)$categoryForm['parent_id'] === (int)$parent['id'] ? 'selected' : '' ?>>
                    <?= e(($parent['depth'] > 0 ? str_repeat('　', (int)$parent['depth']) . '└ ' : '') . $parent['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <small class="ph-field-help">选择上级后，分类类型会跟随上级。</small>
    </label>

    <div class="ph-form-two">
        <label class="ph-field">
            <span class="ph-field-label">图标（可选）</span>
            <input type="text" name="icon" value="<?= e((string)$categoryForm['icon']) ?>" maxlength="4" placeholder="餐 / 🍜">
        </label>
        <label class="ph-field">
            <span class="ph-field-label">排序</span>
            <input type="number" name="sort" value="<?= (int)$categoryForm['sort'] ?>" inputmode="numeric" placeholder="0">
        </label>
    </div>

    <div class="ph-bottom-bar">
        <a class="ph-btn ph-btn-ghost" href="<?= e(ph_url('categories', ['type' => $categoryType])) ?>">取消</a>
        <button class="ph-btn ph-btn-primary" type="submit"><?= $isEditCategory ? '保存修改' : '创建分类' ?></button>
    </div>
</form>

<?php if ($isEditCategory): ?>
    <form method="post" action="<?= e(ph_url('category', ['id' => (int)$category['id']])) ?>" class="ph-archive-form" data-confirm="确定删除这个分类吗？只有没有被流水、计划或子分类引用时才能删除。">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="category_delete">
        <input type="hidden" name="id" value="<?= (int)$category['id'] ?>">
        <button class="ph-text-button is-danger" type="submit">删除分类</button>
    </form>
<?php endif; ?>

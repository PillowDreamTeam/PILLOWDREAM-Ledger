<?php
/** 分类管理（多级树） */
$uid = (int)Auth::id();
$canManage = can_ledger('category.manage');
$action = (string)input('action');
if ($action === 'edit' && !$canManage) {
    flash('没有权限修改分类', 'err');
    redirect(url('categories'));
}
$id = (int)input('id');

if (is_post()) {
    verify_csrf();
    if (!$canManage) {
        http_response_code(403);
        exit('没有权限管理分类');
    }
    try {
        if ($action === 'create' || $action === 'update') {
            $name = trim((string)input('name'));
            if ($name === '') {
                throw new InvalidArgumentException('请填写分类名称');
            }
            $type = input('type') === 'income' ? 'income' : 'expense';
            $parentId = (int)input('parent_id', 0);
            if ($parentId > 0) {
                $parent = one('SELECT * FROM categories WHERE id = ? AND ledger_id = ?', [$parentId, ledger_id($uid)]);
                if (!$parent) {
                    throw new InvalidArgumentException('上级分类不存在');
                }
                $type = $parent['type'];
            }
            if ($action === 'update') {
                if ($parentId === $id) {
                    throw new InvalidArgumentException('上级分类不能是自己');
                }
                $desc = category_with_children($uid, $id);
                if (in_array($parentId, $desc, true)) {
                    throw new InvalidArgumentException('不能把分类移动到自己的子级下');
                }
                q('UPDATE categories SET name=?, type=?, parent_id=?, sort=? WHERE id=? AND ledger_id=?',
                    [$name, $type, $parentId ?: null, (int)input('sort', 0), $id, ledger_id($uid)]);
                flash('分类已更新');
            } else {
                q('INSERT INTO categories (user_id, ledger_id, name, type, parent_id, sort) VALUES (?,?,?,?,?,?)',
                    [$uid, ledger_id($uid), $name, $type, $parentId ?: null, (int)input('sort', 0)]);
                flash('分类已创建');
            }
            redirect(url('categories'));
        }
        if ($action === 'delete' && $id > 0) {
            $lid = ledger_id($uid);
            $children = (int)scalar('SELECT COUNT(*) FROM categories WHERE parent_id = ? AND ledger_id = ?', [$id, $lid], 0);
            $used = (int)scalar('SELECT COUNT(*) FROM transactions WHERE category_id = ? AND ledger_id = ?', [$id, $lid], 0);
            $refs = (int)scalar('SELECT (SELECT COUNT(*) FROM recurring WHERE category_id = ? AND ledger_id = ?) + (SELECT COUNT(*) FROM budgets WHERE category_id = ? AND ledger_id = ?)', [$id, $lid, $id, $lid], 0);
            if ($children > 0) {
                flash('该分类下还有子分类，请先处理子分类。', 'err');
            } elseif ($used > 0) {
                flash('该分类已被 ' . $used . ' 笔流水使用，不能删除。可以改个名字继续用。', 'err');
            } elseif ($refs > 0) {
                flash('该分类已被定时记账或年度计划引用，请先修改相关规则。', 'err');
            } else {
                q('DELETE FROM categories WHERE id = ? AND ledger_id = ?', [$id, $lid]);
                flash('分类已删除');
            }
            redirect(url('categories'));
        }
    } catch (Throwable $ex) {
        flash($ex->getMessage(), 'err');
        redirect(url('categories'));
    }
}

$edit = null;
if ($action === 'edit' && $id > 0) {
    $edit = one('SELECT * FROM categories WHERE id = ? AND ledger_id = ?', [$id, ledger_id($uid)]);
    if (!$edit) {
        flash('分类不存在', 'err');
        redirect(url('categories'));
    }
}
$presetParent = (int)input('parent_id', 0);
$expenseTree = category_tree($uid, 'expense');
$incomeTree = category_tree($uid, 'income');

$usage = [];
foreach (all('SELECT category_id, COUNT(*) c FROM transactions WHERE ledger_id = ? AND category_id IS NOT NULL GROUP BY category_id', [ledger_id($uid)]) as $r) {
    $usage[(int)$r['category_id']] = (int)$r['c'];
}
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1><?= $edit ? '编辑分类' : '分类' ?></h1>
        <p class="sub">支持多级分类，报表会按分类自动汇总</p>
    </div>
    <div class="page-actions">
        <?php if ($edit): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('categories')) ?>">返回列表</a>
        <?php else: ?><?php if ($canManage): ?><button class="btn btn-dark btn-sm" data-dialog="catDialog"><?= icon('plus', 15) ?> 新增分类</button><?php endif; ?><?php endif; ?>
    </div>
</div>

<?php if ($edit): ?>
    <div class="card" style="max-width:560px">
        <form method="post" action="<?= e(url('categories', ['action' => 'update', 'id' => $edit['id']])) ?>" class="sheet-form" style="padding:0" data-once>
            <?= csrf_field() ?>
            <label class="field"><span class="field-label">分类名称</span><input type="text" name="name" value="<?= e($edit['name']) ?>" required maxlength="60"></label>
            <div class="field-row">
                <label class="field"><span class="field-label">收支类型</span>
                    <select name="type">
                        <option value="expense" <?= $edit['type'] === 'expense' ? 'selected' : '' ?>>支出</option>
                        <option value="income" <?= $edit['type'] === 'income' ? 'selected' : '' ?>>收入</option>
                    </select>
                </label>
                <label class="field"><span class="field-label">上级分类</span>
                    <select name="parent_id">
                        <option value="">无（顶级分类）</option>
                        <?php foreach (array_merge($expenseTree, $incomeTree) as $c): ?>
                            <?php if ((int)$c['id'] === (int)$edit['id']) continue; ?>
                            <option value="<?= (int)$c['id'] ?>" <?= (int)$edit['parent_id'] === (int)$c['id'] ? 'selected' : '' ?>>
                                <?= e(($c['depth'] > 0 ? str_repeat('　', $c['depth']) . '└ ' : '') . $c['name']) ?>（<?= $c['type'] === 'income' ? '收' : '支' ?>）
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <label class="field"><span class="field-label">排序（数字小的在前）</span><input type="number" name="sort" value="<?= (int)$edit['sort'] ?>"></label>
            <div class="sheet-actions">
                <a class="btn btn-ghost" href="<?= e(url('categories')) ?>">取消</a>
                <button class="btn btn-dark" type="submit">保存</button>
            </div>
        </form>
    </div>
<?php else: ?>
    <div class="grid-2">
        <?php foreach ([['expense', '支出分类', $expenseTree], ['income', '收入分类', $incomeTree]] as [$type, $label, $tree]): ?>
            <div class="card">
                <div class="card-head">
                    <h2><?= e($label) ?></h2>
                    <span class="hint"><?= count($tree) ?> 个</span>
                </div>
                <?php if (!$tree): ?>
                    <div class="empty">还没有<?= e($label) ?></div>
                <?php else: ?>
                    <?php foreach ($tree as $c): ?>
                        <div class="flex between items-center" style="padding:8px 0;border-bottom:1px solid var(--line)">
                            <div style="min-width:0;padding-left:<?= (int)$c['depth'] * 18 ?>px">
                                <span style="font-size:13.5px"><?= $c['depth'] > 0 ? '<span class="muted">└</span> ' : '' ?><?= e($c['name']) ?></span>
                                <?php if (($usage[(int)$c['id']] ?? 0) > 0): ?><span class="badge" style="margin-left:6px"><?= $usage[(int)$c['id']] ?> 笔</span><?php endif; ?>
                            </div>
                            <div class="flex gap-6">
                                <?php if ($canManage): ?>
                                <a class="icon-btn" href="<?= e(url('categories', ['action' => 'edit', 'id' => $c['id']])) ?>" title="编辑"><?= icon('edit', 14) ?></a>
                                <a class="icon-btn" href="<?= e(url('categories', ['parent_id' => $c['id']])) ?>" title="添加子分类"><?= icon('plus', 14) ?></a>
                                <form method="post" action="<?= e(url('categories', ['action' => 'delete', 'id' => $c['id']])) ?>" data-confirm="确定删除分类「<?= e($c['name']) ?>」吗？" style="display:inline">
                                    <?= csrf_field() ?>
                                    <button class="icon-btn" type="submit" title="删除"><?= icon('trash', 14) ?></button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <p class="small muted mt-8">提示：先建「餐饮」这样的顶级分类，再往里添加「早餐」「外卖」等子分类。</p>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($canManage): ?>
    <dialog class="sheet" id="catDialog">
        <form method="post" action="<?= e(url('categories', ['action' => 'create'])) ?>" class="sheet-form" data-once>
            <?= csrf_field() ?>
            <div class="sheet-head">
                <div><h3>新增分类</h3><p class="muted">可以只建顶级分类，也可以挂到已有分类下面</p></div>
                <button type="button" class="icon-btn" data-close-sheet><?= icon('close', 20) ?></button>
            </div>
            <label class="field"><span class="field-label">名称</span><input type="text" name="name" required maxlength="60" placeholder="例如：餐饮、房租、工资"></label>
            <div class="field-row">
                <label class="field"><span class="field-label">类型</span>
                    <select name="type"><option value="expense">支出</option><option value="income">收入</option></select>
                </label>
                <label class="field"><span class="field-label">上级分类</span>
                    <select name="parent_id">
                        <option value="">无（顶级分类）</option>
                        <?php foreach (array_merge($expenseTree, $incomeTree) as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= $presetParent === (int)$c['id'] ? 'selected' : '' ?>>
                                <?= e(($c['depth'] > 0 ? str_repeat('　', $c['depth']) . '└ ' : '') . $c['name']) ?>（<?= $c['type'] === 'income' ? '收' : '支' ?>）
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <label class="field"><span class="field-label">排序</span><input type="number" name="sort" value="0"></label>
            <div class="sheet-actions">
                <button type="button" class="btn btn-ghost" data-close-sheet>取消</button>
                <button type="submit" class="btn btn-dark">创建</button>
            </div>
        </form>
    </dialog>
    <?php endif; ?>
    <?php if ($presetParent > 0): ?>
        <script>document.addEventListener('DOMContentLoaded',function(){var d=document.getElementById('catDialog');if(d)d.showModal();});</script>
    <?php endif; ?>
<?php endif; ?>
<?php $content = ob_get_clean();
$title = $edit ? '编辑分类' : '分类';
include APP_ROOT . '/app/views/layout.php';

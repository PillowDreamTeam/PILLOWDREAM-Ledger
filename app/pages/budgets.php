<?php
/** 年度计划（预算） */
$uid = (int)Auth::id();
$action = (string)input('action');
$id = (int)input('id');
$canManage = can_ledger('budget.manage');
$year = (int)input('year', (int)date('Y'));
if ($year < 2000 || $year > 2100) {
    $year = (int)date('Y');
}

if ($action === 'edit' && !$canManage) {
    flash('当前账本没有年度计划权限', 'err');
    redirect(url('budgets', ['year' => $year]));
}
if (is_post()) {
    verify_csrf();
    if (!$canManage) {
        http_response_code(403);
        exit('当前账本没有年度计划权限');
    }
    try {
        if ($action === 'create' || $action === 'update') {
            $amount = round((float)input('amount', 0), 2);
            if ($amount <= 0) {
                throw new InvalidArgumentException('计划金额必须大于 0');
            }
            $type = input('type') === 'income' ? 'income' : 'expense';
            $cat = (int)input('category_id', 0);
            $note = mb_substr(trim((string)input('note')), 0, 200);
            if ($action === 'create') {
                q('INSERT INTO budgets (user_id, ledger_id, year, type, category_id, amount, note) VALUES (?,?,?,?,?,?,?)',
                    [$uid, ledger_id($uid), $year, $type, $cat ?: null, $amount, $note]);
                flash('计划已添加');
            } else {
                q('UPDATE budgets SET year=?, type=?, category_id=?, amount=?, note=? WHERE id=? AND ledger_id=?',
                    [$year, $type, $cat ?: null, $amount, $note, $id, ledger_id($uid)]);
                flash('计划已更新');
            }
            redirect(url('budgets', ['year' => $year]));
        }
        if ($action === 'delete' && $id > 0) {
            q('DELETE FROM budgets WHERE id = ? AND ledger_id = ?', [$id, ledger_id($uid)]);
            flash('计划已删除');
            redirect(url('budgets', ['year' => $year]));
        }
    } catch (Throwable $ex) {
        flash($ex->getMessage(), 'err');
        redirect(url('budgets', ['year' => $year]));
    }
}

$edit = null;
if ($action === 'edit' && $id > 0) {
    $edit = one('SELECT * FROM budgets WHERE id = ? AND ledger_id = ?', [$id, ledger_id($uid)]);
    if (!$edit) {
        flash('计划不存在', 'err');
        redirect(url('budgets', ['year' => $year]));
    }
    $year = (int)$edit['year'];
}

$items = all('SELECT b.*, c.name AS category_name FROM budgets b LEFT JOIN categories c ON c.id = b.category_id
              WHERE b.ledger_id = ? AND b.year = ? ORDER BY b.type, b.id', [ledger_id($uid), $year]);
$plan = budget_progress($uid, $year);
$accounts = account_balances($uid);
$sym = setting('currency_symbol', '¥', 0);

$totalPlanExpense = 0.0;
$totalPlanIncome = 0.0;
$byType = ['expense' => [], 'income' => []];
foreach ($items as $it) {
    $actual = $it['category_id'] ? category_actual($uid, (int)$it['category_id'], $it['type'], $year) : null;
    $it['actual'] = $actual;
    $it['percent'] = (float)$it['amount'] > 0 && $actual !== null ? round($actual / (float)$it['amount'] * 100, 1) : null;
    $byType[$it['type']][] = $it;
    if ($it['type'] === 'expense') {
        $totalPlanExpense += (float)$it['amount'];
    } else {
        $totalPlanIncome += (float)$it['amount'];
    }
}
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1><?= $edit ? '编辑计划' : '年度计划' ?></h1>
        <p class="sub"><?= $year ?> 年 · 计划收入 <?= e($sym) ?> <?= e(money($totalPlanIncome)) ?> · 计划支出 <?= e($sym) ?> <?= e(money($totalPlanExpense)) ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('budgets', ['year' => $year - 1])) ?>">← <?= $year - 1 ?></a>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('budgets', ['year' => $year + 1])) ?>"><?= $year + 1 ?> →</a>
        <?php if (!$edit && $canManage): ?><button class="btn btn-dark btn-sm" data-dialog="planDialog"><?= icon('plus', 15) ?> 添加计划</button><?php endif; ?>
    </div>
</div>

<?php if ($edit): ?>
    <div class="card" style="max-width:560px">
        <form method="post" action="<?= e(url('budgets', ['action' => 'update', 'id' => $edit['id'], 'year' => $edit['year']])) ?>" class="sheet-form" style="padding:0" data-once>
            <?= csrf_field() ?>
            <div class="field-row">
                <label class="field"><span class="field-label">类型</span>
                    <select name="type"><option value="expense" <?= $edit['type'] === 'expense' ? 'selected' : '' ?>>支出计划</option><option value="income" <?= $edit['type'] === 'income' ? 'selected' : '' ?>>收入计划</option></select>
                </label>
                <label class="field"><span class="field-label">分类（可选）</span>
                    <select name="category_id"><?= category_options($uid, '', (int)$edit['category_id'], true) ?></select>
                </label>
            </div>
            <label class="field"><span class="field-label">计划金额</span><input type="number" name="amount" step="0.01" min="0.01" value="<?= e(amount_input($edit['amount'])) ?>" required></label>
            <label class="field"><span class="field-label">备注</span><input type="text" name="note" value="<?= e($edit['note']) ?>" maxlength="200"></label>
            <input type="hidden" name="year" value="<?= (int)$edit['year'] ?>">
            <div class="sheet-actions">
                <a class="btn btn-ghost" href="<?= e(url('budgets', ['year' => $year])) ?>">取消</a>
                <button class="btn btn-dark" type="submit">保存</button>
            </div>
        </form>
    </div>
<?php else: ?>
    <div class="dash stats-grid" style="margin-bottom:16px">
        <div class="card span-6">
            <div class="card-head"><h2>收入计划</h2><span class="hint">计划 <?= e($sym) ?><?= e(money($plan['plan_income'])) ?> · 已实现 <?= e(money($plan['actual_income'])) ?></span></div>
            <div class="progress"><i style="width: <?= min(100, $plan['income_percent']) ?>%"></i></div>
            <div class="stat-sub mt-8">完成 <?= e($plan['income_percent']) ?>%<?= $plan['plan_income'] <= 0 ? ' · 尚未设置收入计划' : '' ?></div>
        </div>
        <div class="card span-6">
            <div class="card-head"><h2>支出计划</h2><span class="hint">计划 <?= e($sym) ?><?= e(money($plan['plan_expense'])) ?> · 已支出 <?= e(money($plan['actual_expense'])) ?></span></div>
            <div class="progress"><i style="width: <?= min(100, $plan['expense_percent']) ?>%"></i></div>
            <div class="stat-sub mt-8">已用 <?= e($plan['expense_percent']) ?>%<?= $plan['plan_expense'] <= 0 ? ' · 尚未设置支出计划' : '' ?></div>
        </div>
    </div>

    <div class="grid-2">
        <?php foreach ([['expense', '支出计划'], ['income', '收入计划']] as [$type, $label]): ?>
            <div class="card">
                <div class="card-head"><h2><?= e($label) ?></h2><span class="hint"><?= count($byType[$type]) ?> 项</span></div>
                <?php if (!$byType[$type]): ?>
                    <div class="empty">还没有<?= e($label) ?>，可以按分类设置年度额度</div>
                <?php else: ?>
                    <?php foreach ($byType[$type] as $it): ?>
                        <div class="plan-row">
                            <div class="plan-top">
                                <span><?= e($it['category_name'] ?: '整体' . $label) ?></span>
                                <small>
                                    <?= e($sym) ?> <?= e(money($it['amount'])) ?>
                                    <?php if ($it['actual'] !== null): ?> · 已<?= $type === 'expense' ? '支出' : '收入' ?> <?= e(money($it['actual'])) ?><?php endif; ?>
                                </small>
                            </div>
                            <?php if ($it['percent'] !== null): ?>
                                <div class="progress"><i style="width: <?= max(0, min(100, $it['percent'])) ?>%"></i></div>
                                <div class="plan-top" style="margin-top:6px">
                                    <small class="muted"><?= e($it['percent']) ?>%</small>
                                    <div class="flex gap-6">
                                        <?php if ($canManage): ?>
                                        <a class="small muted" href="<?= e(url('budgets', ['action' => 'edit', 'id' => $it['id'], 'year' => $year])) ?>">编辑</a>
                                        <form method="post" action="<?= e(url('budgets', ['action' => 'delete', 'id' => $it['id'], 'year' => $year])) ?>" data-confirm="确定删除这条计划吗？" style="display:inline">
                                            <?= csrf_field() ?><button class="btn-quiet small" type="submit" style="border:0;background:none;color:var(--ink-3);cursor:pointer">删除</button>
                                        </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <?php if ($it['note'] !== ''): ?><div class="small muted"><?= e($it['note']) ?></div><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <dialog class="sheet" id="planDialog">
        <form method="post" action="<?= e(url('budgets', ['action' => 'create', 'year' => $year])) ?>" class="sheet-form" data-once>
            <?= csrf_field() ?>
            <div class="sheet-head">
                <div><h3>添加 <?= $year ?> 年计划</h3><p class="muted">按分类设额度，概览里的进度条会自动更新</p></div>
                <button type="button" class="icon-btn" data-close-sheet><?= icon('close', 20) ?></button>
            </div>
            <div class="field-row">
                <label class="field"><span class="field-label">类型</span>
                    <select name="type"><option value="expense">支出计划</option><option value="income">收入计划</option></select>
                </label>
                <label class="field"><span class="field-label">分类（可选）</span>
                    <select name="category_id"><?= category_options($uid, '', null, true) ?></select>
                </label>
            </div>
            <label class="field"><span class="field-label">计划金额</span><input type="number" name="amount" step="0.01" min="0.01" required placeholder="例如 30000"></label>
            <label class="field"><span class="field-label">备注</span><input type="text" name="note" maxlength="200" placeholder="可选"></label>
            <div class="sheet-actions">
                <button type="button" class="btn btn-ghost" data-close-sheet>取消</button>
                <button type="submit" class="btn btn-dark">添加</button>
            </div>
        </form>
    </dialog>
<?php endif; ?>
<?php $content = ob_get_clean();
$title = '年度计划';
include APP_ROOT . '/app/views/layout.php';

<?php
/** 待收待支（应收应付） */
$uid = (int)Auth::id();
$action = (string)input('action');
$id = (int)input('id');
$canManage = can_ledger('debt.manage');

if ($action === 'edit' && !$canManage) {
    flash('当前账本没有待收待支权限', 'err');
    redirect(url('debts'));
}
if (is_post()) {
    verify_csrf();
    if (!$canManage) { http_response_code(403); exit('当前账本没有待收待支权限'); }
    try {
        if ($action === 'create' || $action === 'update') {
            $amount = round((float)input('amount', 0), 2);
            if ($amount <= 0) {
                throw new InvalidArgumentException('金额必须大于 0');
            }
            $direction = input('direction') === 'out' ? 'out' : 'in';
            $counterparty = mb_substr(trim((string)input('counterparty')), 0, 80);
            if ($counterparty === '') {
                throw new InvalidArgumentException('请填写对方名称');
            }
            $due = (string)input('due_date');
            $due = $due !== '' ? date('Y-m-d', strtotime($due) ?: time()) : null;
            $note = mb_substr(trim((string)input('note')), 0, 200);
            if ($action === 'create') {
                q('INSERT INTO debts (user_id, ledger_id, direction, counterparty, amount, due_date, note, created_at) VALUES (?,?,?,?,?,?,?,?)',
                    [$uid, ledger_id($uid), $direction, $counterparty, $amount, $due, $note, now()]);
                flash('已添加');
            } else {
                q('UPDATE debts SET direction=?, counterparty=?, amount=?, due_date=?, note=? WHERE id=? AND ledger_id=?',
                    [$direction, $counterparty, $amount, $due, $note, $id, ledger_id($uid)]);
                flash('已更新');
            }
            redirect(url('debts'));
        }
        if ($action === 'settle' && $id > 0) {
            q("UPDATE debts SET status = IF(status='open','done','open'), done_at = IF(status='open', NOW(), NULL) WHERE id = ? AND ledger_id = ?", [$id, ledger_id($uid)]);
            flash('状态已更新');
            redirect(url('debts'));
        }
        if ($action === 'delete' && $id > 0) {
            q('DELETE FROM debts WHERE id = ? AND ledger_id = ?', [$id, ledger_id($uid)]);
            flash('已删除');
            redirect(url('debts'));
        }
    } catch (Throwable $ex) {
        flash($ex->getMessage(), 'err');
        redirect(url('debts'));
    }
}

$edit = null;
if ($action === 'edit' && $id > 0) {
    $edit = one('SELECT * FROM debts WHERE id = ? AND ledger_id = ?', [$id, ledger_id($uid)]);
    if (!$edit) {
        flash('记录不存在', 'err');
        redirect(url('debts'));
    }
}

$summary = debt_summary($uid);
$closed = all("SELECT * FROM debts WHERE ledger_id = ? AND status = 'done' ORDER BY done_at DESC LIMIT 50", [ledger_id($uid)]);
$sym = setting('currency_symbol', '¥', 0);
$form = $edit ?: ['direction' => 'in', 'counterparty' => '', 'amount' => '', 'due_date' => '', 'note' => ''];
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1>待收待支</h1>
        <p class="sub">借出去的、欠别人的，单独记在这里，不混淆日常流水</p>
    </div>
    <div class="page-actions">
        <?php if (!$edit && $canManage): ?><button class="btn btn-dark btn-sm" data-dialog="debtDialog"><?= icon('plus', 15) ?> 新增</button><?php endif; ?>
    </div>
</div>

<div class="dash stats-grid" style="margin-bottom:16px">
    <div class="card span-4"><div class="stat"><span class="stat-label">待收（别人欠我）</span><span class="stat-value"><?= e($sym) ?> <?= e(money($summary['receivable'])) ?></span><span class="stat-sub"><?= count(array_filter($summary['items'], static fn($d) => $d['direction'] === 'in')) ?> 笔未结清</span></div></div>
    <div class="card span-4"><div class="stat"><span class="stat-label">待支（我欠别人）</span><span class="stat-value"><?= e($sym) ?> <?= e(money($summary['payable'])) ?></span><span class="stat-sub"><?= count(array_filter($summary['items'], static fn($d) => $d['direction'] === 'out')) ?> 笔未结清</span></div></div>
    <div class="card span-4"><div class="stat"><span class="stat-label">净额</span><span class="stat-value"><?= e($sym) ?> <?= e(money($summary['receivable'] - $summary['payable'], true)) ?></span><span class="stat-sub">待收 − 待支</span></div></div>
</div>

<div class="grid-2" style="grid-template-columns:minmax(0,1fr) 360px;align-items:start">
    <div class="card">
        <div class="card-head"><h2>未结清</h2><span class="hint"><?= count($summary['items']) ?> 笔</span></div>
        <?php if (!$summary['items']): ?>
            <div class="empty"><strong>没有待处理的项目</strong>借钱、垫付、代购时可以记一笔</div>
        <?php else: ?>
            <?php foreach ($summary['items'] as $d): ?>
                <div class="flex between items-center" style="padding:12px 0;border-bottom:1px solid var(--line);gap:12px">
                    <div style="min-width:0">
                        <div class="flex items-center gap-6">
                            <span class="badge <?= $d['direction'] === 'in' ? 'dark' : 'line' ?>"><?= $d['direction'] === 'in' ? '待收' : '待支' ?></span>
                            <strong style="font-weight:500"><?= e($d['counterparty']) ?></strong>
                        </div>
                        <div class="small muted mt-8">
                            <?= $d['due_date'] ? e($d['due_date']) . ' · ' . e(due_label($d['due_date'])) : '未设期限' ?>
                            <?= $d['note'] !== '' ? ' · ' . e($d['note']) : '' ?>
                        </div>
                    </div>
                    <div class="right nowrap">
                        <div class="num" style="font-size:15px;font-weight:600"><?= e(money($d['amount'])) ?></div>
                        <div class="flex gap-6 mt-8" style="justify-content:flex-end">
                            <form method="post" action="<?= e(url('debts', ['action' => 'settle', 'id' => $d['id']])) ?>" style="display:inline">
                                <?= csrf_field() ?><button class="icon-btn" type="submit" title="标记已结清"><?= icon('check', 15) ?></button>
                            </form>
                            <a class="icon-btn" href="<?= e(url('debts', ['action' => 'edit', 'id' => $d['id']])) ?>" title="编辑"><?= icon('edit', 15) ?></a>
                            <form method="post" action="<?= e(url('debts', ['action' => 'delete', 'id' => $d['id']])) ?>" data-confirm="确定删除这条记录吗？" style="display:inline">
                                <?= csrf_field() ?><button class="icon-btn" type="submit" title="删除"><?= icon('trash', 15) ?></button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-head"><h2><?= $edit ? '编辑记录' : '新增记录' ?></h2><?php if ($edit): ?><a class="card-link" href="<?= e(url('debts')) ?>">取消编辑</a><?php endif; ?></div>
        <form method="post" action="<?= e(url('debts', ['action' => $edit ? 'update' : 'create', 'id' => $edit['id'] ?? 0])) ?>" class="sheet-form" style="padding:0" data-once>
            <?= csrf_field() ?>
            <div class="segment">
                <label><input type="radio" name="direction" value="in" <?= $form['direction'] === 'in' ? 'checked' : '' ?>><span>待收（别人欠我）</span></label>
                <label><input type="radio" name="direction" value="out" <?= $form['direction'] === 'out' ? 'checked' : '' ?>><span>待支（我欠别人）</span></label>
            </div>
            <label class="field"><span class="field-label">对方</span><input type="text" name="counterparty" value="<?= e($form['counterparty']) ?>" required maxlength="80" placeholder="姓名或说明"></label>
            <div class="field-row">
                <label class="field"><span class="field-label">金额</span><input type="number" name="amount" step="0.01" min="0.01" value="<?= $form['amount'] !== '' ? e(amount_input($form['amount'])) : '' ?>" required></label>
                <label class="field"><span class="field-label">期限</span><input type="date" name="due_date" value="<?= e($form['due_date']) ?>"></label>
            </div>
            <label class="field"><span class="field-label">备注</span><input type="text" name="note" value="<?= e($form['note']) ?>" maxlength="200"></label>
            <button class="btn btn-dark btn-block" type="submit"><?= $edit ? '保存修改' : '添加' ?></button>
        </form>
    </div>
</div>

<?php if ($closed): ?>
    <div class="card mt-16">
        <div class="card-head"><h2>已结清</h2><span class="hint">最近 50 条</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>对方</th><th>方向</th><th class="right">金额</th><th>结清时间</th><th class="right">操作</th></tr></thead>
                <tbody>
                <?php foreach ($closed as $d): ?>
                    <tr>
                        <td><?= e($d['counterparty']) ?></td>
                        <td class="muted"><?= $d['direction'] === 'in' ? '待收' : '待支' ?></td>
                        <td class="right num"><?= e(money($d['amount'])) ?></td>
                        <td class="muted"><?= e($d['done_at'] ?: '—') ?></td>
                        <td class="right">
                            <form method="post" action="<?= e(url('debts', ['action' => 'settle', 'id' => $d['id']])) ?>" style="display:inline">
                                <?= csrf_field() ?><button class="btn-quiet small" type="submit" style="border:0;background:none;cursor:pointer;color:var(--ink-3)">恢复</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<dialog class="sheet" id="debtDialog">
    <form method="post" action="<?= e(url('debts', ['action' => 'create'])) ?>" class="sheet-form" data-once>
        <?= csrf_field() ?>
        <div class="sheet-head">
            <div><h3>新增待收 / 待支</h3><p class="muted">提醒自己还有哪些钱要收、要还</p></div>
            <button type="button" class="icon-btn" data-close-sheet><?= icon('close', 20) ?></button>
        </div>
        <div class="segment">
            <label><input type="radio" name="direction" value="in" checked><span>待收</span></label>
            <label><input type="radio" name="direction" value="out"><span>待支</span></label>
        </div>
        <label class="field"><span class="field-label">对方</span><input type="text" name="counterparty" required maxlength="80"></label>
        <div class="field-row">
            <label class="field"><span class="field-label">金额</span><input type="number" name="amount" step="0.01" min="0.01" required></label>
            <label class="field"><span class="field-label">期限</span><input type="date" name="due_date"></label>
        </div>
        <label class="field"><span class="field-label">备注</span><input type="text" name="note" maxlength="200"></label>
        <div class="sheet-actions">
            <button type="button" class="btn btn-ghost" data-close-sheet>取消</button>
            <button type="submit" class="btn btn-dark">添加</button>
        </div>
    </form>
</dialog>
<?php $content = ob_get_clean();
$title = '待收待支';
include APP_ROOT . '/app/views/layout.php';

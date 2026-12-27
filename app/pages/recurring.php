<?php
/** 定时记账 */
$uid = (int)Auth::id();
$canManage = can_ledger('recurring.manage');
$action = (string)input('action');
$id = (int)input('id');

if (is_post() && !$canManage) {
    http_response_code(403);
    exit('没有权限管理定时记账');
}

if (is_post() && $canManage) {
    verify_csrf();
    try {
        if ($action === 'create' || $action === 'update') {
            $name = trim((string)input('name'));
            if ($name === '') {
                throw new InvalidArgumentException('请填写名称');
            }
            $type = in_array(input('type'), ['income', 'expense', 'transfer'], true) ? (string)input('type') : 'expense';
            $amount = round((float)input('amount', 0), 2);
            if ($amount <= 0) {
                throw new InvalidArgumentException('金额必须大于 0');
            }
            $accountId = (int)input('account_id', 0);
            if (!one('SELECT id FROM accounts WHERE id = ? AND ledger_id = ?', [$accountId, ledger_id($uid)])) {
                throw new InvalidArgumentException('请选择账户');
            }
            $toAccountId = null;
            $categoryId = null;
            if ($type === 'transfer') {
                $toAccountId = (int)input('to_account_id', 0);
                if ($toAccountId <= 0 || $toAccountId === $accountId || !one('SELECT id FROM accounts WHERE id = ? AND ledger_id = ?', [$toAccountId, ledger_id($uid)])) {
                    throw new InvalidArgumentException('请选择不同的转入账户');
                }
            } else {
                $cat = (int)input('category_id', 0);
                if ($cat > 0) {
                    if (!one('SELECT id FROM categories WHERE id = ? AND ledger_id = ?', [$cat, ledger_id($uid)])) {
                        throw new InvalidArgumentException('分类不存在');
                    }
                    $categoryId = $cat;
                }
            }
            $freq = in_array(input('freq'), ['daily', 'weekly', 'monthly', 'yearly'], true) ? (string)input('freq') : 'monthly';
            $interval = max(1, min(365, (int)input('interval_num', 1)));
            $nextRun = (string)input('next_run', today());
            $nextRun = date('Y-m-d', strtotime($nextRun) ?: time());
            $active = input('active') === '1' ? 1 : 0;
            $note = mb_substr(trim((string)input('note')), 0, 255);

            if ($action === 'create') {
                q('INSERT INTO recurring (user_id, ledger_id, name, type, account_id, to_account_id, category_id, amount, note, freq, interval_num, next_run, active, created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$uid, ledger_id($uid), $name, $type, $accountId, $toAccountId, $categoryId, $amount, $note, $freq, $interval, $nextRun, $active, now()]);
                flash('定时规则已创建');
            } else {
                q('UPDATE recurring SET name=?, type=?, account_id=?, to_account_id=?, category_id=?, amount=?, note=?, freq=?, interval_num=?, next_run=?, active=?
                   WHERE id=? AND ledger_id=?',
                    [$name, $type, $accountId, $toAccountId, $categoryId, $amount, $note, $freq, $interval, $nextRun, $active, $id, ledger_id($uid)]);
                flash('规则已更新');
            }
            redirect(url('recurring'));
        }
        if ($action === 'toggle' && $id > 0) {
            q('UPDATE recurring SET active = 1 - active WHERE id = ? AND ledger_id = ?', [$id, ledger_id($uid)]);
            redirect(url('recurring'));
        }
        if ($action === 'delete' && $id > 0) {
            q('DELETE FROM recurring WHERE id = ? AND ledger_id = ?', [$id, ledger_id($uid)]);
            flash('规则已删除');
            redirect(url('recurring'));
        }
        if ($action === 'run' && $id > 0) {
            $rule = one('SELECT * FROM recurring WHERE id = ? AND ledger_id = ?', [$id, ledger_id($uid)]);
            if ($rule) {
                run_recurring_rule($rule);
                flash('已生成一笔记录，下次执行顺延');
            }
            redirect(url('recurring'));
        }
    } catch (Throwable $ex) {
        flash($ex->getMessage(), 'err');
        redirect(url('recurring'));
    }
}

$edit = null;
if ($action === 'edit' && $id > 0) {
    $edit = one('SELECT * FROM recurring WHERE id = ? AND ledger_id = ?', [$id, ledger_id($uid)]);
    if (!$edit) {
        flash('规则不存在', 'err');
        redirect(url('recurring'));
    }
}

$rules = all('SELECT r.*, a.name AS account_name, ta.name AS to_account_name, c.name AS category_name
              FROM recurring r
              LEFT JOIN accounts a ON a.id = r.account_id
              LEFT JOIN accounts ta ON ta.id = r.to_account_id
              LEFT JOIN categories c ON c.id = r.category_id
              WHERE r.ledger_id = ?
              ORDER BY r.active DESC, r.next_run ASC', [ledger_id($uid)]);
$accounts = account_balances($uid);
$freqLabels = ['daily' => '每天', 'weekly' => '每周', 'monthly' => '每月', 'yearly' => '每年'];
$a = $edit ?: ['name' => '', 'type' => 'expense', 'account_id' => $accounts[0]['id'] ?? 0, 'to_account_id' => '', 'category_id' => '', 'amount' => '', 'note' => '', 'freq' => 'monthly', 'interval_num' => 1, 'next_run' => today(), 'active' => 1];
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1><?= $edit ? '编辑定时规则' : '定时记账' ?></h1>
        <p class="sub">房租、订阅、工资……到期自动入账，不用手动重复记</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('recurring')) ?>">返回列表</a>
    </div>
</div>

<?php if ($edit): ?>
    <div class="card" style="max-width:640px">
        <form method="post" action="<?= e(url('recurring', ['action' => 'update', 'id' => $edit['id']])) ?>" class="sheet-form" style="padding:0" data-once>
            <?= csrf_field() ?>
            <label class="field"><span class="field-label">名称</span><input type="text" name="name" value="<?= e($edit['name']) ?>" required maxlength="80" placeholder="例如：房租、会员订阅、工资"></label>
            <div class="segment">
                <label><input type="radio" name="type" value="expense" <?= $edit['type'] === 'expense' ? 'checked' : '' ?>><span>支出</span></label>
                <label><input type="radio" name="type" value="income" <?= $edit['type'] === 'income' ? 'checked' : '' ?>><span>收入</span></label>
                <label><input type="radio" name="type" value="transfer" <?= $edit['type'] === 'transfer' ? 'checked' : '' ?>><span>转账</span></label>
            </div>
            <div class="field-row">
                <label class="field"><span class="field-label">金额</span><input type="number" name="amount" step="0.01" min="0.01" value="<?= e(amount_input($edit['amount'])) ?>" required></label>
                <label class="field"><span class="field-label">账户</span>
                    <select name="account_id">
                        <?php foreach ($accounts as $acc): ?><option value="<?= (int)$acc['id'] ?>" <?= (int)$acc['id'] === (int)$edit['account_id'] ? 'selected' : '' ?>><?= e($acc['name']) ?></option><?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="field-row">
                <label class="field"><span class="field-label">分类</span><select name="category_id"><?= category_options($uid, '', (int)$edit['category_id'], true) ?></select></label>
                <label class="field"><span class="field-label">转入账户（转账时）</span>
                    <select name="to_account_id"><option value="">—</option>
                        <?php foreach ($accounts as $acc): ?><option value="<?= (int)$acc['id'] ?>" <?= (int)$acc['id'] === (int)$edit['to_account_id'] ? 'selected' : '' ?>><?= e($acc['name']) ?></option><?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="field-row three">
                <label class="field"><span class="field-label">频率</span>
                    <select name="freq">
                        <?php foreach ($freqLabels as $k => $v): ?><option value="<?= e($k) ?>" <?= $edit['freq'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="field"><span class="field-label">间隔（每 N 次）</span><input type="number" name="interval_num" min="1" max="365" value="<?= (int)$edit['interval_num'] ?>"></label>
                <label class="field"><span class="field-label">下次执行</span><input type="date" name="next_run" value="<?= e($edit['next_run']) ?>" required></label>
            </div>
            <label class="field"><span class="field-label">备注</span><input type="text" name="note" value="<?= e($edit['note']) ?>" maxlength="255"></label>
            <label class="checkbox"><input type="checkbox" name="active" value="1" <?= (int)$edit['active'] === 1 ? 'checked' : '' ?>> 启用这条规则</label>
            <div class="sheet-actions">
                <a class="btn btn-ghost" href="<?= e(url('recurring')) ?>">取消</a>
                <button class="btn btn-dark" type="submit">保存</button>
            </div>
        </form>
    </div>
<?php else: ?>
    <div class="grid-2 recurring-grid">
        <div class="card">
            <div class="card-head"><h2>规则列表</h2><span class="hint">共 <?= count($rules) ?> 条</span></div>
            <?php if (!$rules): ?>
                <div class="empty"><strong>还没有定时规则</strong>在右侧创建一条，例如每月 1 号自动记房租</div>
            <?php else: ?>
                <?php foreach ($rules as $r): ?>
                    <div class="flex between items-center" style="padding:13px 0;border-bottom:1px solid var(--line);gap:12px">
                        <div style="min-width:0">
                            <div class="flex items-center gap-6">
                                <strong style="font-weight:500;font-size:14px"><?= e($r['name']) ?></strong>
                                <span class="badge <?= (int)$r['active'] === 1 ? 'dark' : '' ?>"><?= (int)$r['active'] === 1 ? '运行中' : '已暂停' ?></span>
                            </div>
                            <div class="small muted mt-8">
                                <?= e($freqLabels[$r['freq']] ?? $r['freq']) ?><?= (int)$r['interval_num'] > 1 ? '（每 ' . (int)$r['interval_num'] . ' 次）' : '' ?>
                                · 下次 <?= e($r['next_run']) ?>
                                · <?= e($r['account_name'] ?: '—') ?><?= $r['type'] === 'transfer' ? ' → ' . e($r['to_account_name']) : '' ?>
                                <?= $r['category_name'] ? ' · ' . e($r['category_name']) : '' ?>
                            </div>
                        </div>
                        <div class="right nowrap">
                            <div class="num" style="font-size:14px;font-weight:500"><?= $r['type'] === 'income' ? '+' : ($r['type'] === 'transfer' ? '' : '−') ?><?= e(money($r['amount'])) ?></div>
                            <div class="flex gap-6 mt-8" style="justify-content:flex-end">
                                <form method="post" action="<?= e(url('recurring', ['action' => 'run', 'id' => $r['id']])) ?>" style="display:inline">
                                    <?= csrf_field() ?><button class="icon-btn" type="submit" title="立即执行"><?= icon('check', 15) ?></button>
                                </form>
                                <a class="icon-btn" href="<?= e(url('recurring', ['action' => 'edit', 'id' => $r['id']])) ?>" title="编辑"><?= icon('edit', 15) ?></a>
                                <form method="post" action="<?= e(url('recurring', ['action' => 'toggle', 'id' => $r['id']])) ?>" style="display:inline">
                                    <?= csrf_field() ?><button class="icon-btn" type="submit" title="启用/暂停"><?= icon('clock', 15) ?></button>
                                </form>
                                <form method="post" action="<?= e(url('recurring', ['action' => 'delete', 'id' => $r['id']])) ?>" data-confirm="确定删除这条定时规则吗？" style="display:inline">
                                    <?= csrf_field() ?><button class="icon-btn" type="submit" title="删除"><?= icon('trash', 15) ?></button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            <p class="small muted mt-16">自动执行依赖服务器定时任务，见 README 的 crontab 配置；也可以随时点 ✓ 手动执行一次。</p>
        </div>

        <div class="card">
            <div class="card-head"><h2>新建规则</h2></div>
            <form method="post" action="<?= e(url('recurring', ['action' => 'create'])) ?>" class="sheet-form" style="padding:0" data-once>
                <?= csrf_field() ?>
                <label class="field"><span class="field-label">名称</span><input type="text" name="name" required maxlength="80" placeholder="房租 / 会员订阅 / 工资"></label>
                <div class="segment">
                    <label><input type="radio" name="type" value="expense" checked><span>支出</span></label>
                    <label><input type="radio" name="type" value="income"><span>收入</span></label>
                    <?php if (count($accounts) >= 2): ?><label><input type="radio" name="type" value="transfer"><span>转账</span></label><?php endif; ?>
                </div>
                <div class="field-row">
                    <label class="field"><span class="field-label">金额</span><input type="number" name="amount" step="0.01" min="0.01" required placeholder="0.00"></label>
                    <label class="field"><span class="field-label">账户</span>
                        <select name="account_id"><?php foreach ($accounts as $acc): ?><option value="<?= (int)$acc['id'] ?>"><?= e($acc['name']) ?></option><?php endforeach; ?></select>
                    </label>
                </div>
                <label class="field"><span class="field-label">分类</span><select name="category_id"><?= category_options($uid, '', null, true) ?></select></label>
                <div class="field-row three">
                    <label class="field"><span class="field-label">频率</span>
                        <select name="freq"><?php foreach ($freqLabels as $k => $v): ?><option value="<?= e($k) ?>" <?= $k === 'monthly' ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
                    </label>
                    <label class="field"><span class="field-label">间隔</span><input type="number" name="interval_num" value="1" min="1" max="365"></label>
                    <label class="field"><span class="field-label">下次执行</span><input type="date" name="next_run" value="<?= e(today()) ?>"></label>
                </div>
                <label class="field"><span class="field-label">备注</span><input type="text" name="note" maxlength="255"></label>
                <input type="hidden" name="active" value="1">
                <button class="btn btn-dark btn-block" type="submit">创建规则</button>
            </form>
        </div>
    </div>
<?php endif; ?>
<?php $content = ob_get_clean();
$title = '定时记账';
include APP_ROOT . '/app/views/layout.php';

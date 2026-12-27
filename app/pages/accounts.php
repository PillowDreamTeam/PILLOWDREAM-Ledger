<?php
/** 账户管理 */
$uid = (int)Auth::id();
$action = (string)input('action');
$id = (int)input('id');
$canManage = can_ledger('account.manage');
if ($action === 'edit' && !$canManage) {
    flash('没有权限修改账户', 'err');
    redirect(url('accounts'));
}
$types = ['cash' => '现金', 'bank' => '银行卡', 'alipay' => '支付宝', 'wechat' => '微信', 'credit' => '信用账户', 'investment' => '投资账户', 'other' => '其他'];

if (is_post()) {
    verify_csrf();
    if (!$canManage) {
        http_response_code(403);
        exit('没有权限管理账户');
    }
    try {
        if ($action === 'create' || $action === 'update') {
            $name = trim((string)input('name'));
            if ($name === '') {
                throw new InvalidArgumentException('请填写账户名称');
            }
            $type = array_key_exists((string)input('type'), $types) ? (string)input('type') : 'other';
            $initial = round((float)input('initial_balance', 0), 2);
            $note = mb_substr(trim((string)input('note')), 0, 200);
            $sort = (int)input('sort', 0);
            if ($action === 'create') {
                q('INSERT INTO accounts (user_id, ledger_id, name, type, initial_balance, note, sort, created_at) VALUES (?,?,?,?,?,?,?,?)',
                    [$uid, ledger_id($uid), $name, $type, $initial, $note, $sort, now()]);
                flash('账户已创建');
            } else {
                q('UPDATE accounts SET name=?, type=?, initial_balance=?, note=?, sort=? WHERE id=? AND ledger_id=?',
                    [$name, $type, $initial, $note, $sort, $id, ledger_id($uid)]);
                flash('账户已更新');
            }
            redirect(url('accounts'));
        }
        if ($action === 'archive' && $id > 0) {
            q('UPDATE accounts SET archived = 1 - archived WHERE id = ? AND ledger_id = ?', [$id, ledger_id($uid)]);
            flash('账户状态已切换');
            redirect(url('accounts'));
        }
        if ($action === 'delete' && $id > 0) {
            $lid = ledger_id($uid);
            $used = (int)scalar('SELECT COUNT(*) FROM transactions WHERE ledger_id=? AND (account_id=? OR to_account_id=?)', [$lid, $id, $id], 0);
            if ($used > 0) {
                flash('该账户下还有 ' . $used . ' 笔流水，无法删除。可以改为「归档」。', 'err');
            } else {
                q('DELETE FROM accounts WHERE id = ? AND ledger_id = ?', [$id, $lid]);
                flash('账户已删除');
            }
            redirect(url('accounts'));
        }
    } catch (Throwable $ex) {
        flash($ex->getMessage(), 'err');
        redirect(url('accounts'));
    }
}

$edit = null;
if ($action === 'edit' && $id > 0) {
    $edit = one('SELECT * FROM accounts WHERE id = ? AND ledger_id = ?', [$id, ledger_id($uid)]);
    if (!$edit) {
        flash('账户不存在', 'err');
        redirect(url('accounts'));
    }
}

$accounts = account_balances($uid, true);
$assets = 0.0;
$archivedCount = 0;
foreach ($accounts as $a) {
    if ((int)$a['archived'] === 1) {
        $archivedCount++;
    } else {
        $assets += (float)$a['balance'];
    }
}
$sym = setting('currency_symbol', '¥', 0);
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1><?= $edit ? '编辑账户' : '账户' ?></h1>
        <p class="sub"><?= $edit ? '调整账户信息，余额会随流水自动计算' : '现金、银行卡、支付宝、微信……分开管理更清楚' ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('accounts')) ?>"><?= icon('wallet', 15) ?> 账户列表</a>
        <?php if (!$edit && $canManage): ?><button class="btn btn-dark btn-sm" data-dialog="acctDialog"><?= icon('plus', 15) ?> 新增账户</button><?php endif; ?>
    </div>
</div>

<?php if ($edit): ?>
    <div class="card" style="max-width:600px">
        <form method="post" action="<?= e(url('accounts', ['action' => 'update', 'id' => $edit['id']])) ?>" class="sheet-form" style="padding:0" data-once>
            <?= csrf_field() ?>
            <label class="field"><span class="field-label">账户名称</span><input type="text" name="name" value="<?= e($edit['name']) ?>" required maxlength="60"></label>
            <div class="field-row">
                <label class="field"><span class="field-label">类型</span>
                    <select name="type">
                        <?php foreach ($types as $k => $v): ?><option value="<?= e($k) ?>" <?= $edit['type'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="field"><span class="field-label">初始余额</span><input type="number" step="0.01" name="initial_balance" value="<?= e(amount_input($edit['initial_balance'])) ?>"></label>
            </div>
            <div class="field-row">
                <label class="field"><span class="field-label">排序</span><input type="number" name="sort" value="<?= (int)$edit['sort'] ?>"></label>
                <label class="field"><span class="field-label">备注</span><input type="text" name="note" value="<?= e($edit['note']) ?>" maxlength="200"></label>
            </div>
            <div class="sheet-actions">
                <a class="btn btn-ghost" href="<?= e(url('accounts')) ?>">取消</a>
                <button class="btn btn-dark" type="submit">保存</button>
            </div>
        </form>
    </div>
<?php else: ?>
    <div class="dash stats-grid" style="margin-bottom:16px">
        <div class="card span-4"><div class="stat"><span class="stat-label">账户总余额</span><span class="stat-value"><?= e($sym) ?> <?= e(money($assets)) ?></span><span class="stat-sub"><?= count($accounts) - $archivedCount ?> 个使用中<?= $archivedCount ? ' · ' . $archivedCount . ' 个已归档' : '' ?></span></div></div>
        <div class="card span-4"><div class="stat"><span class="stat-label">账户数量</span><span class="stat-value"><?= count($accounts) ?></span><span class="stat-sub">按类型自动汇总</span></div></div>
        <div class="card span-4"><div class="stat"><span class="stat-label">数据归属</span><span class="stat-value" style="font-size:20px"><?= e(ledger_name()) ?></span><span class="stat-sub">仅当前账本成员可见</span></div></div>
    </div>

    <div class="card">
        <div class="card-head"><h2>全部账户</h2><span class="hint">余额 = 初始余额 + 收入 − 支出 ± 转账</span></div>
        <?php if (!$accounts): ?>
            <div class="empty"><strong>还没有账户</strong>点击右上角「新增账户」创建第一个</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>账户</th><th>类型</th><th class="right">初始余额</th><th class="right">当前余额</th><th>备注</th><th class="right">操作</th></tr></thead>
                    <tbody>
                    <?php foreach ($accounts as $a): ?>
                        <tr>
                            <td>
                                <strong style="font-weight:500"><?= e($a['name']) ?></strong>
                                <?php if ((int)$a['archived'] === 1): ?><span class="badge" style="margin-left:6px">已归档</span><?php endif; ?>
                            </td>
                            <td class="muted"><?= e($types[$a['type']] ?? $a['type']) ?></td>
                            <td class="right num"><?= e(money($a['initial_balance'])) ?></td>
                            <td class="right num"><strong><?= e($sym) ?> <?= e(money($a['balance'])) ?></strong></td>
                            <td class="muted"><?= e($a['note'] ?: '—') ?></td>
                            <td class="right">
                                <?php if ($canManage): ?>
                                <div class="flex gap-6" style="justify-content:flex-end">
                                    <a class="icon-btn" href="<?= e(url('accounts', ['action' => 'edit', 'id' => $a['id']])) ?>" title="编辑"><?= icon('edit', 15) ?></a>
                                    <form method="post" action="<?= e(url('accounts', ['action' => 'archive', 'id' => $a['id']])) ?>" style="display:inline">
                                        <?= csrf_field() ?>
                                        <button class="icon-btn" type="submit" title="<?= (int)$a['archived'] ? '恢复' : '归档' ?>"><?= icon('clock', 15) ?></button>
                                    </form>
                                    <form method="post" action="<?= e(url('accounts', ['action' => 'delete', 'id' => $a['id']])) ?>" data-confirm="确定删除账户「<?= e($a['name']) ?>」吗？若有流水将无法删除。" style="display:inline">
                                        <?= csrf_field() ?>
                                        <button class="icon-btn" type="submit" title="删除"><?= icon('trash', 15) ?></button>
                                    </form>
                                </div>
                                <?php else: ?><span class="muted">—</span><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($canManage): ?><dialog class="sheet" id="acctDialog">
        <form method="post" action="<?= e(url('accounts', ['action' => 'create'])) ?>" class="sheet-form" data-once>
            <?= csrf_field() ?>
            <div class="sheet-head">
                <div><h3>新增账户</h3><p class="muted">为你的钱包、银行卡或电子账户建一个位置</p></div>
                <button type="button" class="icon-btn" data-close-sheet><?= icon('close', 20) ?></button>
            </div>
            <label class="field"><span class="field-label">账户名称</span><input type="text" name="name" required maxlength="60" placeholder="例如：招商银行、微信零钱"></label>
            <div class="field-row">
                <label class="field"><span class="field-label">类型</span>
                    <select name="type"><?php foreach ($types as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select>
                </label>
                <label class="field"><span class="field-label">初始余额</span><input type="number" step="0.01" name="initial_balance" value="0.00"></label>
            </div>
            <label class="field"><span class="field-label">备注</span><input type="text" name="note" maxlength="200" placeholder="可选"></label>
            <div class="sheet-actions">
                <button type="button" class="btn btn-ghost" data-close-sheet>取消</button>
                <button type="submit" class="btn btn-dark">创建账户</button>
            </div>
        </form>
    </dialog>
<?php endif; ?>
<?php endif; ?>
<?php $content = ob_get_clean();
$title = $edit ? '编辑账户' : '账户';
include APP_ROOT . '/app/views/layout.php';

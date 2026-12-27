<?php
/** 流水 · 列表 / 筛选 / 增删改 */
$uid = (int)Auth::id();
$canEdit = can_ledger('tx.edit');
$action = (string)input('action');

function safe_return(string $fallback): string
{
    $r = (string)($_POST['_return'] ?? '');
    if ($r !== '' && strpos($r, 'index.php') !== false && strpos($r, ':') === false && strpos($r, '//') === false) {
        return $r;
    }
    return $fallback;
}

if (is_post() && $canEdit) {
    verify_csrf();
    $id = (int)input('id');
    try {
        if ($action === 'create') {
            $staged = (string)input('upload_token');
            $files = $staged === '' ? Attachments::fromRequest() : [];
            if ($staged === '') {
                Attachments::validate($files);
            }
            $newId = 0;
            try {
                $newId = tx_create($uid, $_POST);
                $saved = $staged !== '' ? Attachments::attachStaged($uid, $newId, $staged) : Attachments::store($uid, $newId, $files);
            } catch (Throwable $ex) {
                // 凭据绑定失败时回滚刚写入的流水，避免用户重试后出现重复账目
                if ($newId > 0) {
                    try { tx_delete($uid, $newId); } catch (Throwable $ignored) {}
                }
                throw $ex;
            }
            flash('已记录 #' . $newId . ($saved > 0 ? ' · 凭据 ' . $saved . ' 份' : ''));
            redirect(safe_return(url('transactions')));
        }
        if ($action === 'update' && $id > 0) {
            $staged = (string)input('upload_token');
            $files = $staged === '' ? Attachments::fromRequest() : [];
            if ($staged === '') {
                Attachments::validate($files);
            }
            tx_update($uid, $id, $_POST);
            $saved = $staged !== '' ? Attachments::attachStaged($uid, $id, $staged) : Attachments::store($uid, $id, $files);
            flash('已更新' . ($saved > 0 ? ' · 新增凭据 ' . $saved . ' 份' : ''));
            redirect(safe_return(url('transactions', ['action' => 'edit', 'id' => $id])));
        }
        if ($action === 'attachment_delete' && $id > 0) {
            $attId = (int)input('attachment_id');
            if (Attachments::delete($attId, $uid)) {
                flash('凭据已删除');
            }
            redirect(url('transactions', ['action' => 'edit', 'id' => $id]));
        }
        if ($action === 'delete' && $id > 0) {
            tx_delete($uid, $id);
            flash('已删除该笔记录');
            redirect(safe_return(url('transactions')));
        }
    } catch (InvalidArgumentException $ex) {
        flash($ex->getMessage(), 'err');
        redirect(safe_return(url('transactions')));
    } catch (Throwable $ex) {
        flash('操作失败：' . $ex->getMessage(), 'err');
        redirect(safe_return(url('transactions')));
    }
}

/* ---------- 编辑页 ---------- */
if ($action === 'edit' && $canEdit) {
    $id = (int)input('id');
    $tx = one('SELECT * FROM transactions WHERE id = ? AND ledger_id = ?', [$id, ledger_id($uid)]);
    if (!$tx) {
        flash('记录不存在', 'err');
        redirect(url('transactions'));
    }
    $accounts = account_balances($uid);
    $cats = category_tree($uid);
    $attachments = Attachments::forTransaction($id, $uid);
    $return = (string)($_SERVER['REQUEST_URI'] ?? '');
    ob_start(); ?>
    <div class="page-head">
        <div>
            <h1>修改记录</h1>
            <p class="sub">#<?= (int)$tx['id'] ?> · 创建于 <?= e($tx['created_at']) ?></p>
        </div>
        <div class="page-actions">
            <a class="btn btn-ghost btn-sm" href="<?= e(url('transactions')) ?>">返回列表</a>
        </div>
    </div>

    <div class="card" style="max-width:640px">
        <form method="post" action="<?= e(url('transactions', ['action' => 'update', 'id' => $id])) ?>" class="sheet-form" style="padding:0" enctype="multipart/form-data" data-once data-tx-form>
            <?= csrf_field() ?>
            <input type="hidden" name="_return" value="<?= e($return) ?>">
            <input type="hidden" name="transaction_id" value="<?= $id ?>">
            <div class="segment">
                <label><input type="radio" name="type" value="expense" <?= $tx['type'] === 'expense' ? 'checked' : '' ?>><span>支出</span></label>
                <label><input type="radio" name="type" value="income" <?= $tx['type'] === 'income' ? 'checked' : '' ?>><span>收入</span></label>
                <label><input type="radio" name="type" value="transfer" <?= $tx['type'] === 'transfer' ? 'checked' : '' ?>><span>转账</span></label>
            </div>
            <label class="field">
                <span class="field-label">金额</span>
                <div class="amount-input"><em>¥</em>
                    <input type="number" name="amount" step="0.01" min="0.01" value="<?= e(amount_input($tx['amount'])) ?>" required>
                </div>
            </label>
            <div class="field-row">
                <label class="field"><span class="field-label">账户</span>
                    <select name="account_id">
                        <?php foreach ($accounts as $a): ?>
                            <option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === (int)$tx['account_id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field"><span class="field-label">转入账户</span>
                    <select name="to_account_id">
                        <option value="">—</option>
                        <?php foreach ($accounts as $a): ?>
                            <option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === (int)$tx['to_account_id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="field-row">
                <label class="field"><span class="field-label">分类</span>
                    <select name="category_id"><?= category_options($uid, '', (int)$tx['category_id'], true) ?></select>
                </label>
                <label class="field"><span class="field-label">手续费（转账）</span>
                    <input type="number" name="fee" step="0.01" min="0" value="<?= e(amount_input($tx['fee'])) ?>">
                </label>
            </div>
            <div class="field-row">
                <label class="field"><span class="field-label">时间</span>
                    <input type="datetime-local" name="occurred_at" value="<?= e(date('Y-m-d\TH:i', strtotime($tx['occurred_at']))) ?>" required>
                </label>
                <label class="field"><span class="field-label">备注</span>
                    <input type="text" name="note" maxlength="255" value="<?= e($tx['note']) ?>">
                </label>
            </div>
            <div class="field">
                <span class="field-label">新增凭据 <span class="muted" style="font-weight:400">PDF / PNG / JPG，单张 ≤10MB，最多 5 份</span></span>
                <label class="file-field">
                    <input type="file" name="attachments[]" accept=".pdf,.png,.jpg,.jpeg,application/pdf,image/png,image/jpeg" multiple>
                    <span class="file-field-btn">选择文件</span>
                    <span class="file-field-name" data-file-name>未选择文件</span>
                </label>
            </div>
            <div class="sheet-actions" style="justify-content:space-between">
                <button type="button" class="btn btn-ghost" style="color:#b3261e" onclick="if(confirm('确定删除这笔记录吗？')){document.getElementById('delForm').submit();}">删除</button>
                <button type="submit" class="btn btn-dark">保存修改</button>
            </div>
        </form>
        <?php if ($attachments): ?>
            <div class="attach-panel">
                <div class="attach-head"><strong>已上传凭据</strong><span class="hint"><?= count($attachments) ?> 份</span></div>
                <div class="attach-list">
                    <?php foreach ($attachments as $att): ?>
                        <div class="attach-item">
                            <?php if (str_starts_with((string)$att['mime'], 'image/')): ?>
                                <img class="attach-thumb" src="<?= e(url('attachment', ['id' => $att['id'], 'inline' => 1])) ?>" alt="" data-preview-url="<?= e(url('attachment', ['id' => $att['id'], 'inline' => 1])) ?>" data-preview-type="image" data-preview-name="<?= e($att['original_name']) ?>" data-preview-download="<?= e(url('attachment', ['id' => $att['id'], 'download' => 1])) ?>">
                            <?php else: ?>
                                <span class="attach-thumb pdf"><?= icon('file', 18) ?></span>
                            <?php endif; ?>
                            <div class="attach-meta">
                                <a href="<?= e(url('attachment', ['id' => $att['id'], 'inline' => 1])) ?>"
                                   data-preview-url="<?= e(url('attachment', ['id' => $att['id'], 'inline' => 1])) ?>"
                                   data-preview-type="<?= str_starts_with((string)$att['mime'], 'image/') ? 'image' : 'pdf' ?>"
                                   data-preview-name="<?= e($att['original_name']) ?>"
                                   data-preview-download="<?= e(url('attachment', ['id' => $att['id'], 'download' => 1])) ?>"><?= e($att['original_name']) ?></a>
                                <small><?= e(Attachments::humanSize((int)$att['size'])) ?> · <?= e(date('Y-m-d H:i', strtotime($att['created_at']))) ?> · <a href="<?= e(url('attachment', ['id' => $att['id'], 'inline' => 1])) ?>"
                                   data-preview-url="<?= e(url('attachment', ['id' => $att['id'], 'inline' => 1])) ?>"
                                   data-preview-type="<?= str_starts_with((string)$att['mime'], 'image/') ? 'image' : 'pdf' ?>"
                                   data-preview-name="<?= e($att['original_name']) ?>"
                                   data-preview-download="<?= e(url('attachment', ['id' => $att['id'], 'download' => 1])) ?>">预览</a></small>
                            </div>
                            <form method="post" action="<?= e(url('transactions', ['action' => 'attachment_delete', 'id' => $id])) ?>" data-confirm="删除这份凭据？" style="display:inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="attachment_id" value="<?= (int)$att['id'] ?>">
                                <button class="icon-btn" type="submit" title="删除凭据"><?= icon('trash', 15) ?></button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
        <form id="delForm" method="post" action="<?= e(url('transactions', ['action' => 'delete', 'id' => $id])) ?>" hidden>
            <?= csrf_field() ?>
            <input type="hidden" name="_return" value="<?= e(url('transactions')) ?>">
        </form>
    </div>
    <?php $content = ob_get_clean();
    $title = '修改记录';
    include APP_ROOT . '/app/views/layout.php';
    exit;
}

/* ---------- 列表 ---------- */
$filters = parse_tx_filters($_GET);
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;
$total = count_transactions($uid, $filters);
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$rows = fetch_transactions($uid, $filters, $perPage, ($page - 1) * $perPage);
$totals = period_totals($uid, $filters['start'], $filters['end'], [
    'type' => $filters['type'],
    'account_id' => $filters['account_id'],
    'category_id' => $filters['category_id'],
    'keyword' => $filters['keyword'],
    'min' => $filters['min'],
    'max' => $filters['max'],
]);
$accounts = account_balances($uid);
$allCats = category_tree($uid);
$keep = $_GET;
unset($keep['r'], $keep['page']);
$exportQuery = http_build_query(array_merge($keep, ['r' => 'export', 'what' => 'transactions']));
$hasAdvanced = $filters['type'] !== '' || $filters['min'] !== null || $filters['max'] !== null || $filters['period'] === 'custom';
$sym = setting('currency_symbol', '¥', 0);
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1>流水</h1>
        <p class="sub"><?= e(period_label($filters['period'], $filters['from'], $filters['to'])) ?> · 共 <?= $total ?> 笔</p>
    </div>
    <div class="page-actions">
        <?php if (Auth::can('report.export')): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e('index.php?' . $exportQuery) ?>"><?= icon('download', 15) ?> 导出 Excel</a>
        <?php endif; ?>
        <?php if ($canEdit): ?>
            <button class="btn btn-dark btn-sm" data-quick-add><?= icon('plus', 15) ?> 记一笔</button>
        <?php endif; ?>
    </div>
</div>

<div class="dash stats-grid" style="margin-bottom:16px">
    <div class="card span-3"><div class="stat"><span class="stat-label">收入</span><span class="stat-value sm"><?= e($sym) ?> <?= e(money($totals['income'])) ?></span></div></div>
    <div class="card span-3"><div class="stat"><span class="stat-label">支出</span><span class="stat-value sm"><?= e($sym) ?> <?= e(money($totals['expense'])) ?></span></div></div>
    <div class="card span-3"><div class="stat"><span class="stat-label">结余</span><span class="stat-value sm"><?= e($sym) ?> <?= e(money($totals['net'], true)) ?></span></div></div>
    <div class="card span-3"><div class="stat"><span class="stat-label">笔数</span><span class="stat-value sm"><?= $total ?> <small style="font-size:12px;color:var(--ink-3);font-weight:400">笔</small></span></div></div>
</div>

<div class="card">
    <form method="get" action="index.php">
        <input type="hidden" name="r" value="transactions">
        <div class="filter-bar">
            <label class="field"><span class="field-label">时间</span>
                <select name="period">
                    <?php foreach (['today' => '今天', 'week' => '本周', 'month' => '本月', 'last_month' => '上月', 'year' => '今年', 'last_year' => '去年', 'all' => '全部', 'custom' => '自定义区间'] as $k => $v): ?>
                        <option value="<?= e($k) ?>" <?= $filters['period'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field"><span class="field-label">从</span><input type="date" name="from" value="<?= e($filters['from']) ?>"></label>
            <label class="field"><span class="field-label">到</span><input type="date" name="to" value="<?= e($filters['to']) ?>"></label>
            <label class="field"><span class="field-label">账户</span>
                <select name="account_id">
                    <option value="">全部账户</option>
                    <?php foreach ($accounts as $a): ?>
                        <option value="<?= (int)$a['id'] ?>" <?= $filters['account_id'] === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field"><span class="field-label">分类</span>
                <select name="category_id">
                    <option value="">全部分类</option>
                    <?php foreach ($allCats as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $filters['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e(($c['depth'] > 0 ? str_repeat('　', $c['depth']) . '└ ' : '') . $c['name']) ?><?= $c['type'] === 'income' ? '（收）' : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field wide"><span class="field-label">备注关键词</span><input type="search" name="keyword" value="<?= e($filters['keyword']) ?>" placeholder="搜索备注…"></label>
            <button type="submit" class="btn btn-dark">筛选</button>
            <a class="btn btn-ghost" href="<?= e(url('transactions')) ?>">重置</a>
        </div>

        <details class="mt-16" <?= $hasAdvanced ? 'open' : '' ?>>
            <summary class="small muted" style="cursor:pointer">更多筛选（类型 / 金额区间）</summary>
            <div class="filter-bar mt-8">
                <label class="field"><span class="field-label">类型</span>
                    <select name="type">
                        <option value="">全部类型</option>
                        <option value="expense" <?= $filters['type'] === 'expense' ? 'selected' : '' ?>>支出</option>
                        <option value="income" <?= $filters['type'] === 'income' ? 'selected' : '' ?>>收入</option>
                        <option value="transfer" <?= $filters['type'] === 'transfer' ? 'selected' : '' ?>>转账</option>
                    </select>
                </label>
                <label class="field"><span class="field-label">金额 ≥</span><input type="number" step="0.01" name="min" value="<?= $filters['min'] !== null ? e(amount_input((float)$filters['min'])) : '' ?>"></label>
                <label class="field"><span class="field-label">金额 ≤</span><input type="number" step="0.01" name="max" value="<?= $filters['max'] !== null ? e(amount_input((float)$filters['max'])) : '' ?>"></label>
            </div>
        </details>
    </form>
</div>

<div class="card mt-16">
    <?php if (!$rows): ?>
        <div class="empty"><strong>这个范围内还没有记录</strong>换个时间范围，或点击「记一笔」开始记账</div>
    <?php else: ?>
        <div class="tx-list">
            <?php foreach ($rows as $t): ?>
                <div class="tx-item">
                    <div class="tx-date"><b><?= e(date('n/j', strtotime($t['occurred_at']))) ?></b><?= e(date('Y', strtotime($t['occurred_at']))) ?></div>
                    <div class="tx-icon"><?= $t['type'] === 'income' ? icon('up', 15) : ($t['type'] === 'transfer' ? icon('repeat', 15) : icon('down', 15)) ?></div>
                    <div class="tx-main">
                        <strong><?= e($t['category_name'] ?: ($t['type'] === 'transfer' ? '账户转账' : '未分类')) ?>
                            <?php if ((int)($t['attachment_count'] ?? 0) > 0): ?>
                                <a class="tx-attach" href="<?= e(url('receipt', ['id' => $t['id']])) ?>" title="查看凭据"><?= icon('paperclip', 13) ?><?= (int)$t['attachment_count'] ?></a>
                            <?php endif; ?>
                        </strong>
                        <small><span class="only-mobile"><?= e(date('n/j', strtotime($t['occurred_at']))) ?> · </span><?= e($t['note'] ?: '无备注') ?> · <?= e(date('H:i', strtotime($t['occurred_at']))) ?></small>
                    </div>
                    <div class="tx-acct"><?= e($t['account_name'] ?: '—') ?><?= $t['type'] === 'transfer' ? ' → ' . e($t['to_account_name']) : '' ?></div>
                    <div class="tx-amount <?= e($t['type']) ?>">
                        <?= $t['type'] === 'income' ? '+' : ($t['type'] === 'transfer' ? '' : '−') ?><?= e(money($t['amount'])) ?>
                        <?php if ((float)$t['fee'] > 0): ?><small>手续费 <?= e(money($t['fee'])) ?></small><?php endif; ?>
                    </div>
                    <div class="tx-ops">
                        <?php if ($canEdit): ?>
                            <a class="icon-btn" href="<?= e(url('transactions', ['action' => 'edit', 'id' => $t['id']])) ?>" title="编辑"><?= icon('edit', 15) ?></a>
                            <form method="post" action="<?= e(url('transactions', ['action' => 'delete', 'id' => $t['id']])) ?>" data-confirm="确定删除这笔记录吗？" style="display:inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="_return" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
                                <button class="icon-btn" type="submit" title="删除"><?= icon('trash', 15) ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($pages > 1): ?>
            <?php
            $qs = $_GET;
            unset($qs['page']);
            $mk = static function (int $p) use ($qs) {
                $q = $qs;
                $q['page'] = $p;
                return 'index.php?' . http_build_query($q);
            };
            ?>
            <div class="flex between items-center mt-16">
                <span class="small muted">第 <?= $page ?> / <?= $pages ?> 页</span>
                <div class="flex gap-6">
                    <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= e($mk($page - 1)) ?>">上一页</a><?php endif; ?>
                    <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= e($mk($page + 1)) ?>">下一页</a><?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php $content = ob_get_clean();
$title = '流水';
include APP_ROOT . '/app/views/layout.php';

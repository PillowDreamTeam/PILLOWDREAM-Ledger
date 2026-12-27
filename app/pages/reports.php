<?php
/** 报表 · 月度账单 / 筛选报表 */
$uid = (int)Auth::id();
$mode = input('mode') === 'range' ? 'range' : 'month';
$month = (string)input('month', date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}
$from = (string)input('from', date('Y-m-01'));
$to = (string)input('to', date('Y-m-d'));
$accountId = (int)input('account_id', 0);
$categoryId = (int)input('category_id', 0);

if ($mode === 'month') {
    [$start, $end] = month_range($month);
    [$prevStart, $prevEnd] = month_range(date('Y-m', strtotime($month . '-01 -1 month')));
    $label = date('Y 年 n 月', strtotime($month . '-01'));
} else {
    $f = parse_tx_filters(['period' => 'custom', 'from' => $from, 'to' => $to, 'account_id' => $accountId, 'category_id' => $categoryId]);
    $start = $f['start'];
    $end = $f['end'];
    $from = substr($start, 0, 10);
    $to = substr($end, 0, 10);
    $prevStart = date('Y-m-d 00:00:00', strtotime($from . ' -' . (max(1, (int)((strtotime($to) - strtotime($from)) / 86400) + 1)) . ' days'));
    $prevEnd = date('Y-m-d 23:59:59', strtotime($from . ' -1 day'));
    $label = $from . ' 至 ' . $to;
}

$extra = ['account_id' => $accountId, 'category_id' => $categoryId];
$cur = period_totals($uid, $start, $end, $extra);
$prev = period_totals($uid, $prevStart, $prevEnd, $extra);
$expenseRows = category_breakdown($uid, 'expense', $start, $end, $accountId);
$incomeRows = category_breakdown($uid, 'income', $start, $end, $accountId);
$daily = daily_series($uid, $start, $end);
$accounts = account_balances($uid);

$accountRows = all("SELECT a.name,
        COALESCE(SUM(CASE WHEN t.type='income' AND t.account_id=a.id THEN t.amount END),0) AS inc,
        COALESCE(SUM(CASE WHEN t.type='expense' AND t.account_id=a.id THEN t.amount END),0) AS exp,
        COALESCE(SUM(CASE WHEN t.type='transfer' AND t.account_id=a.id THEN -(t.amount + t.fee)
                          WHEN t.type='transfer' AND t.to_account_id=a.id THEN t.amount END),0) AS tr
    FROM accounts a
    LEFT JOIN transactions t ON t.ledger_id = a.ledger_id
        AND (t.account_id = a.id OR t.to_account_id = a.id)
        AND t.occurred_at BETWEEN ? AND ?
    WHERE a.ledger_id = ? AND a.archived = 0" . ($accountId ? " AND a.id = " . (int)$accountId : "") . "
    GROUP BY a.id, a.name
    ORDER BY a.sort", [$start, $end, ledger_id($uid)]);

$sym = setting('currency_symbol', '¥', 0);
$maxExpense = $expenseRows ? max(array_column($expenseRows, 'total')) : 1;
$maxIncome = $incomeRows ? max(array_column($incomeRows, 'total')) : 1;
$exportQs = http_build_query(['r' => 'export', 'what' => 'report', 'mode' => $mode, 'month' => $month, 'from' => $from, 'to' => $to, 'account_id' => $accountId ?: '', 'category_id' => $categoryId ?: '']);
$dailyCfg = [
    'labels' => array_column($daily, 'label'),
    'series' => [
        ['name' => '支出', 'values' => array_column($daily, 'expense')],
        ['name' => '收入', 'values' => array_column($daily, 'income')],
    ],
    'height' => 250,
];
$donutCfg = ['items' => array_map(static fn($r) => ['name' => $r['name'], 'value' => $r['total']], $expenseRows), 'centerLabel' => '支出'];
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1>报表</h1>
        <p class="sub"><?= e($label) ?> · 共 <?= (int)$cur['count'] ?> 笔</p>
    </div>
    <div class="page-actions">
        <button class="btn btn-ghost btn-sm" onclick="window.print()">打印</button>
        <?php if (Auth::can('report.export')): ?>
            <a class="btn btn-dark btn-sm" href="<?= e('index.php?' . $exportQs) ?>"><?= icon('download', 15) ?> 导出 Excel</a>
        <?php endif; ?>
    </div>
</div>

<div class="tabs">
    <a class="<?= $mode === 'month' ? 'is-active' : '' ?>" href="<?= e(url('reports', ['mode' => 'month'])) ?>">月度账单</a>
    <a class="<?= $mode === 'range' ? 'is-active' : '' ?>" href="<?= e(url('reports', ['mode' => 'range', 'from' => $from, 'to' => $to])) ?>">筛选报表</a>
</div>

<div class="card mb-12">
    <form method="get" action="index.php" class="filter-bar">
        <input type="hidden" name="r" value="reports">
        <input type="hidden" name="mode" value="<?= e($mode) ?>">
        <?php if ($mode === 'month'): ?>
            <label class="field"><span class="field-label">月份</span><input type="month" name="month" value="<?= e($month) ?>"></label>
        <?php else: ?>
            <label class="field"><span class="field-label">从</span><input type="date" name="from" value="<?= e($from) ?>"></label>
            <label class="field"><span class="field-label">到</span><input type="date" name="to" value="<?= e($to) ?>"></label>
        <?php endif; ?>
        <label class="field"><span class="field-label">账户</span>
            <select name="account_id">
                <option value="">全部账户</option>
                <?php foreach ($accounts as $a): ?><option value="<?= (int)$a['id'] ?>" <?= $accountId === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label class="field"><span class="field-label">分类</span>
            <select name="category_id">
                <option value="">全部分类</option>
                <?php foreach (category_tree($uid) as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $categoryId === (int)$c['id'] ? 'selected' : '' ?>><?= e(($c['depth'] > 0 ? str_repeat('　', $c['depth']) . '└ ' : '') . $c['name']) ?><?= $c['type'] === 'income' ? '（收）' : '' ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="btn btn-dark">生成报表</button>
    </form>
</div>

<div class="dash stats-grid" style="margin-bottom:16px">
    <div class="card span-3"><div class="stat"><span class="stat-label">收入</span><span class="stat-value sm"><?= e($sym) ?> <?= e(money($cur['income'])) ?></span><span class="stat-sub">上期 <?= e(money($prev['income'])) ?></span></div></div>
    <div class="card span-3"><div class="stat"><span class="stat-label">支出</span><span class="stat-value sm"><?= e($sym) ?> <?= e(money($cur['expense'])) ?></span><span class="stat-sub">上期 <?= e(money($prev['expense'])) ?></span></div></div>
    <div class="card span-3"><div class="stat"><span class="stat-label">结余</span><span class="stat-value sm"><?= e($sym) ?> <?= e(money($cur['net'], true)) ?></span><span class="stat-sub">储蓄率 <?= $cur['income'] > 0 ? e(round($cur['net'] / $cur['income'] * 100, 1)) : 0 ?>%</span></div></div>
    <div class="card span-3"><div class="stat"><span class="stat-label">笔数</span><span class="stat-value sm"><?= (int)$cur['count'] ?></span><span class="stat-sub">日均支出 <?= e(money($cur['expense'] / max(1, (int)ceil((strtotime($end) - strtotime($start)) / 86400)))) ?></span></div></div>
</div>

<div class="dash stats-grid" style="margin-bottom:16px">
    <div class="card span-8">
        <div class="card-head"><h2>每日收支</h2><div class="chart-legend"><span><i></i>支出</span><span><i class="light"></i>收入</span></div></div>
        <div class="chart" data-chart="line" data-config="<?= e(json_encode($dailyCfg, JSON_UNESCAPED_UNICODE)) ?>"></div>
    </div>
    <div class="card span-4">
        <div class="card-head"><h2>支出构成</h2><span class="hint"><?= count($expenseRows) ?> 个分类</span></div>
        <div class="chart" data-chart="donut" data-config="<?= e(json_encode($donutCfg, JSON_UNESCAPED_UNICODE)) ?>" style="max-width:210px;margin:0 auto"></div>
        <div class="mt-16">
            <?php foreach (array_slice($expenseRows, 0, 5) as $r): ?>
                <div class="flex between" style="font-size:12.5px;padding:3px 0"><span class="muted"><?= e($r['name']) ?></span><span class="num"><?= e($r['percent']) ?>%</span></div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="grid-2">
    <?php foreach ([['支出分类', $expenseRows, 'expense'], ['收入分类', $incomeRows, 'income']] as [$titleText, $rows, $type]): ?>
        <div class="card">
            <div class="card-head"><h2><?= e($titleText) ?></h2><span class="hint">合计 <?= e($sym) ?> <?= e(money($type === 'expense' ? $cur['expense'] : $cur['income'])) ?></span></div>
            <?php if (!$rows): ?>
                <div class="empty">该时段没有<?= e($type === 'expense' ? '支出' : '收入') ?>记录</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>分类</th><th class="right">金额</th><th class="right">占比</th><th class="right">笔数</th></tr></thead>
                        <tbody>
                        <?php $maxBar = $type === 'expense' ? $maxExpense : $maxIncome; ?>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td>
                                    <div><?= e($r['name']) ?></div>
                                    <div class="progress thin mt-8" style="max-width:120px"><i style="width: <?= $maxBar > 0 ? max(2, $r['total'] / $maxBar * 100) : 0 ?>%"></i></div>
                                </td>
                                <td class="right num"><?= e(money($r['total'])) ?></td>
                                <td class="right num muted"><?= e($r['percent']) ?>%</td>
                                <td class="right num muted"><?= (int)$r['cnt'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<div class="card mt-16">
    <div class="card-head"><h2>账户流动</h2><span class="hint">该时段各账户的收入、支出与净流入</span></div>
    <?php if (!$accountRows): ?>
        <div class="empty">还没有账户数据</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>账户</th><th class="right">收入</th><th class="right">支出</th><th class="right">转账净额</th><th class="right">净变化</th></tr></thead>
                <tbody>
                <?php foreach ($accountRows as $r): ?>
                    <?php $net = (float)$r['inc'] - (float)$r['exp'] + (float)$r['tr']; ?>
                    <tr>
                        <td><?= e($r['name']) ?></td>
                        <td class="right num"><?= e(money($r['inc'])) ?></td>
                        <td class="right num"><?= e(money($r['exp'])) ?></td>
                        <td class="right num muted"><?= (float)$r['tr'] == 0.0 ? '—' : e(money($r['tr'], true)) ?></td>
                        <td class="right num"><strong><?= e(money($net, true)) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <p class="small muted mt-16">需要连续自动归档？在「设置 → 邮件与自动报表」开启后，每月 1 号会自动生成上月账单 Excel 并发送到邮箱。</p>
</div>
<?php $content = ob_get_clean();
$title = '报表';
include APP_ROOT . '/app/views/layout.php';

<?php
/** 概览 · 卡片式仪表盘 */
$uid = (int)Auth::id();
$year = (int)date('Y');
$monthStart = date('Y-m-01 00:00:00');
$monthEnd = date('Y-m-t 23:59:59');
$lastStart = date('Y-m-01 00:00:00', strtotime('-1 month'));
$lastEnd = date('Y-m-t 23:59:59', strtotime('-1 month'));

$cur = period_totals($uid, $monthStart, $monthEnd);
$prev = period_totals($uid, $lastStart, $lastEnd);
$accounts = account_balances($uid);
$assets = 0.0;
foreach ($accounts as $a) {
    $assets += (float)$a['balance'];
}
$plan = budget_progress($uid, $year);
$debts = debt_summary($uid);
$yearSeries = monthly_series($uid, $year);
$breakdown = category_breakdown($uid, 'expense', $monthStart, $monthEnd);
$breakdownTop = array_slice($breakdown, 0, 5);
$recent = fetch_transactions($uid, parse_tx_filters(['period' => 'month']), 7);
$recentAll = fetch_transactions($uid, parse_tx_filters(['period' => 'all']), 7);

// 本月补充指标
$cnt = $cur['count'];
$daysPassed = max(1, (int)date('j'));
$avgDay = $cur['expense'] / $daysPassed;
$maxRow = one("SELECT MAX(amount) AS m FROM transactions WHERE ledger_id = ? AND type='expense' AND occurred_at BETWEEN ? AND ?", [ledger_id($uid), $monthStart, $monthEnd]);
$topCat = $breakdown[0] ?? null;

$sym = setting('currency_symbol', '¥', 0);
$delta = static function (float $now, float $before): array {
    if ($before <= 0.009) {
        return ['flat', '较上月 —'];
    }
    $p = ($now - $before) / $before * 100;
    if (abs($p) < 0.05) {
        return ['flat', '较上月持平'];
    }
    return [$p > 0 ? 'up' : 'down', '较上月 ' . ($p > 0 ? '+' : '') . number_format($p, 1) . '%'];
};
[$incDir, $incText] = $delta($cur['income'], $prev['income']);
[$expDir, $expText] = $delta($cur['expense'], $prev['expense']);

$cards = [];

/* 1. 总资产 */
ob_start(); ?>
<div class="card-head">
    <h2>总资产</h2>
    <a class="card-link" href="<?= e(url('accounts')) ?>">账户 <?= icon('arrow-right', 13) ?></a>
</div>
<div class="stat">
    <div class="stat-value"><?= e($sym) ?> <?= e(money($assets)) ?></div>
    <div class="stat-sub"><?= count($accounts) ?> 个账户 · 本月结余 <strong class="num"><?= e(money($cur['net'], true)) ?></strong></div>
</div>
<div class="acct-list mt-16">
    <?php foreach (array_slice($accounts, 0, 3) as $a): ?>
        <div class="acct-item">
            <i class="acct-dot"></i>
            <?php $typeLabel = ['cash' => '现金', 'bank' => '银行卡', 'alipay' => '支付宝', 'wechat' => '微信', 'credit' => '信用', 'investment' => '投资', 'other' => '其他'][$a['type']] ?? $a['type']; ?>
            <span class="acct-name"><?= e($a['name']) ?><?php if ($typeLabel !== $a['name']): ?><small><?= e($typeLabel) ?></small><?php endif; ?></span>
            <span class="acct-bal"><?= e(money($a['balance'])) ?></span>
        </div>
    <?php endforeach; ?>
</div>
<?php $cards['total'] = ['title' => '总资产', 'html' => ob_get_clean()];

/* 2. 本月收入 */
ob_start(); ?>
<div class="card-head"><h2>本月收入</h2><span class="hint"><?= date('n') ?> 月</span></div>
<div class="stat">
    <div class="stat-value"><?= e($sym) ?> <?= e(money($cur['income'])) ?></div>
    <div class="stat-sub"><span class="trend-<?= $incDir === 'up' ? 'up' : 'down' ?>"><?= icon($incDir === 'down' ? 'down' : 'up', 12) ?> <?= e($incText) ?></span></div>
</div>
<div class="progress mt-16"><i style="width: <?= min(100, $plan['income_percent']) ?>%"></i></div>
<div class="stat-sub mt-8">年度收入计划完成 <?= e($plan['income_percent']) ?>%</div>
<?php $cards['income'] = ['title' => '本月收入', 'html' => ob_get_clean()];

/* 3. 本月支出 */
ob_start(); ?>
<div class="card-head"><h2>本月支出</h2><span class="hint"><?= date('n') ?> 月</span></div>
<div class="stat">
    <div class="stat-value"><?= e($sym) ?> <?= e(money($cur['expense'])) ?></div>
    <div class="stat-sub"><span class="trend-<?= $expDir === 'up' ? 'up' : 'down' ?>"><?= icon($expDir === 'up' ? 'up' : 'down', 12) ?> <?= e($expText) ?></span></div>
</div>
<div class="stat-sub mt-16">日均 <?= e(money($avgDay)) ?> · 共 <?= $cnt ?> 笔</div>
<?php $cards['expense'] = ['title' => '本月支出', 'html' => ob_get_clean()];

/* 4. 本月结余 */
$rate = $cur['income'] > 0 ? round($cur['net'] / $cur['income'] * 100, 1) : 0;
ob_start(); ?>
<div class="card-head"><h2>本月结余</h2><span class="hint">储蓄率 <?= e($rate) ?>%</span></div>
<div class="stat">
    <div class="stat-value"><?= e($sym) ?> <?= e(money($cur['net'], true)) ?></div>
    <div class="stat-sub">收入 <?= e(money($cur['income'])) ?> − 支出 <?= e(money($cur['expense'])) ?></div>
</div>
<div class="progress mt-16"><i style="width: <?= max(0, min(100, $rate)) ?>%"></i></div>
<?php $cards['net'] = ['title' => '本月结余', 'html' => ob_get_clean()];

/* 5. 年度计划 */
ob_start(); ?>
<div class="card-head">
    <h2>当年计划</h2>
    <a class="card-link" href="<?= e(url('budgets')) ?>">管理 <?= icon('arrow-right', 13) ?></a>
</div>
<div class="plan-row">
    <div class="plan-top"><span>收入计划</span><small>计划 <?= e(money($plan['plan_income'])) ?> · 已实现 <?= e(money($plan['actual_income'])) ?></small></div>
    <div class="progress"><i style="width: <?= min(100, $plan['income_percent']) ?>%"></i></div>
</div>
<div class="plan-row">
    <div class="plan-top"><span>支出计划</span><small>计划 <?= e(money($plan['plan_expense'])) ?> · 已实现 <?= e(money($plan['actual_expense'])) ?></small></div>
    <div class="progress"><i style="width: <?= min(100, $plan['expense_percent']) ?>%"></i></div>
</div>
<div class="stat-sub mt-8">
    <?php if ($plan['plan_expense'] <= 0 && $plan['plan_income'] <= 0): ?>
        还没有设置 <?= $year ?> 年计划，去添加一条吧。
    <?php elseif ($plan['expense_percent'] > 100): ?>
        支出已超计划 <?= e(number_format($plan['expense_percent'] - 100, 1)) ?>%，注意节奏。
    <?php else: ?>
        距离支出计划还剩 <?= e($sym) ?> <?= e(money(max(0, $plan['plan_expense'] - $plan['actual_expense']))) ?>
    <?php endif; ?>
</div>
<?php $cards['plan'] = ['title' => '当年计划', 'html' => ob_get_clean()];

/* 6. 待收待支 */
ob_start(); ?>
<div class="card-head">
    <h2>待收待支</h2>
    <a class="card-link" href="<?= e(url('debts')) ?>">明细 <?= icon('arrow-right', 13) ?></a>
</div>
<div class="stat-inline">
    <div>
        <div class="stat-label">待收</div>
        <div class="stat-value sm"><?= e($sym) ?> <?= e(money($debts['receivable'])) ?></div>
    </div>
    <div>
        <div class="stat-label">待支</div>
        <div class="stat-value sm"><?= e($sym) ?> <?= e(money($debts['payable'])) ?></div>
    </div>
</div>
<div class="acct-list mt-16">
    <?php if (!$debts['items']): ?>
        <div class="muted small">暂无待收待支记录。</div>
    <?php else: ?>
        <?php foreach (array_slice($debts['items'], 0, 3) as $d): ?>
            <div class="acct-item">
                <span class="badge line"><?= $d['direction'] === 'in' ? '收' : '支' ?></span>
                <span class="acct-name"><?= e($d['counterparty'] ?: '未填写') ?><small><?= e(due_label($d['due_date'])) ?></small></span>
                <span class="acct-bal"><?= e(money($d['amount'])) ?></span>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php $cards['debts'] = ['title' => '待收待支', 'html' => ob_get_clean()];

/* 7. 账户存余 */
$maxBal = 0.01;
foreach ($accounts as $a) {
    $maxBal = max($maxBal, abs((float)$a['balance']));
}
ob_start(); ?>
<div class="card-head">
    <h2>账户存余</h2>
    <a class="card-link" href="<?= e(url('accounts')) ?>">管理 <?= icon('arrow-right', 13) ?></a>
</div>
<div class="acct-list">
    <?php foreach ($accounts as $a): ?>
        <div class="acct-item" style="display:block">
            <div class="flex between items-center gap-10">
                <span class="acct-name"><?= e($a['name']) ?></span>
                <span class="acct-bal"><?= e(money($a['balance'])) ?></span>
            </div>
            <div class="progress thin mt-8"><i style="width: <?= max(2, min(100, abs((float)$a['balance']) / $maxBal * 100)) ?>%"></i></div>
        </div>
    <?php endforeach; ?>
    <?php if (!$accounts): ?><div class="muted small">还没有账户，先添加一个吧。</div><?php endif; ?>
</div>
<?php $cards['accounts'] = ['title' => '账户存余', 'html' => ob_get_clean()];

/* 8. 收支趋势 */
$trendCfg = [
    'labels' => array_column($yearSeries, 'label'),
    'series' => [
        ['name' => '收入', 'values' => array_column($yearSeries, 'income'), 'opacity' => 1],
        ['name' => '支出', 'values' => array_column($yearSeries, 'expense'), 'opacity' => 0.3],
    ],
    'height' => 240,
    'empty' => '今年还没有流水',
];
ob_start(); ?>
<div class="card-head">
    <h2>收支趋势</h2>
    <div class="chart-legend">
        <span><i></i>收入</span><span><i class="light"></i>支出</span>
    </div>
</div>
<div class="chart" data-chart="bar" data-config="<?= e(json_encode($trendCfg, JSON_UNESCAPED_UNICODE)) ?>"></div>
<?php $cards['trend'] = ['title' => '收支趋势', 'html' => ob_get_clean()];

/* 9. 支出构成 */
$donutItems = array_map(static fn($r) => ['name' => $r['name'], 'value' => $r['total']], $breakdown);
$donutCfg = ['items' => $donutItems, 'centerLabel' => '本月支出', 'empty' => '本月还没有支出'];
ob_start(); ?>
<div class="card-head">
    <h2>支出构成</h2>
    <span class="hint">本月</span>
</div>
<div class="chart" data-chart="donut" data-config="<?= e(json_encode($donutCfg, JSON_UNESCAPED_UNICODE)) ?>" style="max-width:220px;margin:0 auto"></div>
<div class="mt-16">
    <?php foreach (array_slice($breakdown, 0, 5) as $b): ?>
        <div class="flex between items-center" style="padding:4px 0;font-size:12.5px">
            <span class="muted"><?= e($b['name']) ?></span>
            <span class="num"><?= e($b['percent']) ?>%</span>
        </div>
    <?php endforeach; ?>
</div>
<?php $cards['donut'] = ['title' => '支出构成', 'html' => ob_get_clean()];

/* 10. 最近流水 */
ob_start(); ?>
<div class="card-head">
    <h2>最近流水</h2>
    <a class="card-link" href="<?= e(url('transactions', ['period' => 'month'])) ?>">全部 <?= icon('arrow-right', 13) ?></a>
</div>
<?php if (!$recent): ?>
    <div class="empty"><strong>还没有记账</strong>点击右上角「记一笔」开始</div>
<?php else: ?>
    <div class="tx-list">
        <?php foreach ($recent as $t): ?>
            <div class="tx-item">
                <div class="tx-date"><b><?= e(date('n/j', strtotime($t['occurred_at']))) ?></b><?= e(date('D', strtotime($t['occurred_at']))) ?></div>
                <div class="tx-icon"><?= $t['type'] === 'income' ? icon('up', 15) : ($t['type'] === 'transfer' ? icon('repeat', 15) : icon('down', 15)) ?></div>
                <div class="tx-main">
                    <strong><?= e($t['note'] ?: ($t['category_name'] ?: tx_type_label($t['type']))) ?></strong>
                    <small><?= e($t['category_name'] ?: ($t['type'] === 'transfer' ? '账户转账' : '未分类')) ?><?= $t['note'] !== '' && $t['category_name'] ? ' · ' . e($t['note']) : '' ?></small>
                </div>
                <div class="tx-acct"><?= e($t['account_name'] ?: '—') ?><?= $t['type'] === 'transfer' ? ' → ' . e($t['to_account_name']) : '' ?></div>
                <div class="tx-amount <?= e($t['type']) ?>">
                    <?= $t['type'] === 'income' ? '+' : ($t['type'] === 'transfer' ? '' : '−') ?><?= e(money($t['amount'])) ?>
                </div>
                <div class="tx-ops"></div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php $cards['recent'] = ['title' => '最近流水', 'html' => ob_get_clean()];

/* 11. 本月概览 */
ob_start(); ?>
<div class="card-head"><h2>本月概览</h2><span class="hint"><?= date('Y-m') ?></span></div>
<div class="stat-inline" style="gap:22px">
    <div>
        <div class="stat-label">记账笔数</div>
        <div class="stat-value sm"><?= $cnt ?> <small style="font-size:12px;font-weight:400;color:var(--ink-3)">笔</small></div>
    </div>
    <div>
        <div class="stat-label">日均支出</div>
        <div class="stat-value sm"><?= e(money($avgDay)) ?></div>
    </div>
</div>
<div class="divider"></div>
<div class="plan-row">
    <div class="plan-top"><span class="muted">最大单笔支出</span><span class="num"><?= e(money($maxRow['m'] ?? 0)) ?></span></div>
    <div class="plan-top"><span class="muted">支出最多分类</span><span><?= e($topCat['name'] ?? '—') ?><?= $topCat ? ' · ' . e($topCat['percent']) . '%' : '' ?></span></div>
    <div class="plan-top"><span class="muted">待处理事项</span><span><?= count($debts['items']) ?> 条</span></div>
</div>
<?php $cards['overview'] = ['title' => '本月概览', 'html' => ob_get_clean()];

/* ---------- 读取布局 ---------- */
$defaults = dashboard_cards_default();
$saved = setting_json('dashboard_cards', []);
$layout = [];
if ($saved) {
    foreach ($saved as $item) {
        $key = $item['key'] ?? '';
        if (isset($defaults[$key])) {
            $layout[$key] = [
                'key' => $key,
                'show' => !empty($item['show']),
                'width' => in_array((int)($item['width'] ?? 0), [3, 4, 5, 6, 7, 8, 12], true) ? (int)$item['width'] : $defaults[$key]['width'],
            ];
        }
    }
}
foreach ($defaults as $key => $d) {
    if (!isset($layout[$key])) {
        $layout[$key] = ['key' => $key, 'show' => true, 'width' => $d['width']];
    }
}
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1>概览</h1>
        <p class="sub"><?= e(date('Y年n月j日')) ?> · <?= e($cur['count']) ?> 笔本月记录</p>
    </div>
    <div class="page-actions">
        <button class="btn btn-ghost btn-sm" data-dash-edit>自定义</button>
        <?php if (Auth::can('report.export')): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('reports', ['period' => 'month'])) ?>"><?= icon('chart', 15) ?> 月报</a>
        <?php endif; ?>
        <button class="btn btn-ghost btn-sm" data-dialog="dashConfig"><?= icon('grid', 15) ?> 卡片</button>
    </div>
</div>

<div class="dash" data-sortable>
    <?php foreach ($layout as $key => $item): ?>
        <?php if (!$item['show'] || !isset($cards[$key])) continue; ?>
        <section class="card dash-card span-<?= (int)$item['width'] ?>" data-card="<?= e($key) ?>">
            <?= $cards[$key]['html'] ?>
        </section>
    <?php endforeach; ?>
</div>

<dialog class="sheet" id="dashConfig">
    <form id="dashConfigForm" class="sheet-form">
        <div class="sheet-head">
            <div><h3>概览卡片</h3><p class="muted">勾选显示、选择宽度，用 ↑↓ 调整顺序；桌面端也可直接拖动卡片</p></div>
            <button type="button" class="icon-btn" data-close-sheet><?= icon('close', 20) ?></button>
        </div>
        <div class="cfg-list">
            <?php foreach ($layout as $key => $item): ?>
                <div class="cfg-row" data-card-row="<?= e($key) ?>">
                    <label class="checkbox"><input type="checkbox" <?= $item['show'] ? 'checked' : '' ?>></label>
                    <span class="cfg-name"><?= e($defaults[$key]['label'] ?? $key) ?></span>
                    <select>
                        <?php foreach ([3 => '1/4 宽', 4 => '1/3 宽', 5 => '5/12 宽', 6 => '1/2 宽', 7 => '7/12 宽', 8 => '2/3 宽', 12 => '整行'] as $w => $t): ?>
                            <option value="<?= $w ?>" <?= (int)$item['width'] === $w ? 'selected' : '' ?>><?= e($t) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="cfg-move">
                        <button type="button" class="cfg-arrow" data-move="up" aria-label="上移">↑</button>
                        <button type="button" class="cfg-arrow" data-move="down" aria-label="下移">↓</button>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="sheet-actions">
            <button type="button" class="btn btn-ghost" data-close-sheet>取消</button>
            <button type="submit" class="btn btn-dark">保存卡片设置</button>
        </div>
    </form>
</dialog>
<?php $content = ob_get_clean();
$title = '概览';
include APP_ROOT . '/app/views/layout.php';

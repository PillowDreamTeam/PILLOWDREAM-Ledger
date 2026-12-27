<?php
/** 导出：Excel / JSON 数据 / SQL 备份下载 */
require_once APP_ROOT . '/app/XlsxWriter.php';

$uid = (int)Auth::id();
$what = (string)input('what', 'transactions');
$sym = setting('currency_symbol', '¥', 0);

function export_money(float $v): float
{
    return round($v, 2);
}

/* ---------------- 备份 / 数据导出 ---------------- */
if ($what === 'backup' || $what === 'data') {
    if ($what === 'backup' && !Auth::can('settings.manage')) {
        http_response_code(403);
        exit('没有权限');
    }
    if ($what === 'backup') {
        $file = basename((string)input('file'));
        $path = APP_ROOT . '/storage/backups/' . $file;
        if ($file === '' || !is_file($path)) {
            http_response_code(404);
            exit('备份文件不存在');
        }
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    $tables = ['users', 'ledgers', 'ledger_members', 'accounts', 'categories', 'transactions', 'recurring', 'budgets', 'debts', 'notifications', 'settings'];
    $payload = ['exported_at' => now(), 'app' => 'PILLOWDREAM Ledger', 'version' => APP_VERSION, 'data' => []];
    $ledgerIds = array_map(static fn($l) => (int)$l['id'], Ledger::forUser($uid));
    $ledgerIn = $ledgerIds ? implode(',', array_fill(0, count($ledgerIds), '?')) : '0';
    foreach ($tables as $t) {
        if ($t === 'settings') {
            $payload['data'][$t] = all('SELECT * FROM settings WHERE user_id = ?', [$uid]);
        } elseif ($t === 'users') {
            $payload['data'][$t] = all('SELECT id, username, display_name, email, role_id, created_at FROM users WHERE id = ?', [$uid]);
        } elseif ($t === 'ledgers') {
            $payload['data'][$t] = $ledgerIds ? all("SELECT * FROM ledgers WHERE id IN ($ledgerIn)", $ledgerIds) : [];
        } elseif ($t === 'ledger_members') {
            $payload['data'][$t] = $ledgerIds ? all("SELECT * FROM ledger_members WHERE ledger_id IN ($ledgerIn) ORDER BY ledger_id, id", $ledgerIds) : [];
        } elseif (in_array($t, ['accounts', 'categories', 'transactions', 'recurring', 'budgets', 'debts'], true)) {
            $payload['data'][$t] = $ledgerIds ? all("SELECT * FROM `$t` WHERE ledger_id IN ($ledgerIn)", $ledgerIds) : [];
        } else {
            $payload['data'][$t] = all("SELECT * FROM `$t` WHERE user_id = ?", [$uid]);
        }
    }
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="pillowdream-data-' . date('Ymd-His') . '.json"');
    echo $json;
    exit;
}

if (!Auth::can('report.export')) {
    http_response_code(403);
    exit('没有导出权限');
}

/* ---------------- 流水导出 ---------------- */
if ($what === 'transactions') {
    $filters = parse_tx_filters($_GET);
    $rows = fetch_transactions($uid, $filters, 100000, 0);
    $totals = period_totals($uid, $filters['start'], $filters['end'], [
        'type' => $filters['type'], 'account_id' => $filters['account_id'],
        'category_id' => $filters['category_id'], 'keyword' => $filters['keyword'],
        'min' => $filters['min'], 'max' => $filters['max'],
    ]);

    $x = new XlsxWriter(mb_substr(ledger_name(), 0, 24) ?: '流水明细');
    $x->setWidths([14, 16, 22, 16, 16, 14, 12, 30]);
    $x->addRow(['枕梦记账 · 流水明细　·　' . ledger_name()], 'title', 24);
    $x->addRow(['时间范围：' . substr($filters['start'], 0, 10) . ' 至 ' . substr($filters['end'], 0, 10)
        . '　导出时间：' . now()], 'note');
    $x->addBlank();
    $x->addRow(['合计', '收入 ' . $sym . money($totals['income']), '支出 ' . $sym . money($totals['expense']), '结余 ' . $sym . money($totals['net'])], 'section');
    $x->addBlank();
    $x->addRow(['日期', '类型', '分类', '账户', '转入账户', '金额', '手续费', '备注'], 'header', 20);
    foreach ($rows as $t) {
        $x->addRow([
            substr($t['occurred_at'], 0, 16),
            tx_type_label($t['type']),
            $t['category_name'] ?: ($t['type'] === 'transfer' ? '账户转账' : '未分类'),
            $t['account_name'] ?: '',
            $t['to_account_name'] ?: '',
            export_money((float)$t['amount']),
            export_money((float)$t['fee']),
            $t['note'],
        ], 'money');
    }
    $x->addBlank();
    $x->addRow(['共 ' . count($rows) . ' 条记录'], 'note');

    $x->download('枕梦记账-流水-' . date('Ymd') . '.xlsx');
}

/* ---------------- 报表导出 ---------------- */
$mode = input('mode') === 'range' ? 'range' : 'month';
$month = (string)input('month', date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}
$accountId = (int)input('account_id', 0);
$categoryId = (int)input('category_id', 0);
if ($mode === 'month') {
    [$start, $end] = month_range($month);
    $label = date('Y 年 n 月', strtotime($month . '-01'));
    $fileLabel = date('Y-m', strtotime($month . '-01'));
} else {
    $from = (string)input('from', date('Y-m-01'));
    $to = (string)input('to', date('Y-m-d'));
    $f = parse_tx_filters(['period' => 'custom', 'from' => $from, 'to' => $to, 'account_id' => $accountId, 'category_id' => $categoryId]);
    $start = $f['start'];
    $end = $f['end'];
    $label = substr($start, 0, 10) . ' 至 ' . substr($end, 0, 10);
    $fileLabel = substr($start, 0, 10) . '_' . substr($end, 0, 10);
}

$extra = ['account_id' => $accountId, 'category_id' => $categoryId];
$cur = period_totals($uid, $start, $end, $extra);
$expenseRows = category_breakdown($uid, 'expense', $start, $end, $accountId);
$incomeRows = category_breakdown($uid, 'income', $start, $end, $accountId);
$accountRows = all("SELECT a.name,
        COALESCE(SUM(CASE WHEN t.type='income' AND t.account_id=a.id THEN t.amount END),0) AS inc,
        COALESCE(SUM(CASE WHEN t.type='expense' AND t.account_id=a.id THEN t.amount END),0) AS exp,
        COALESCE(SUM(CASE WHEN t.type='transfer' AND t.account_id=a.id THEN t.amount + t.fee
                          WHEN t.type='transfer' AND t.to_account_id=a.id THEN -t.amount END),0) AS tr
    FROM accounts a
    LEFT JOIN transactions t ON t.ledger_id = a.ledger_id
        AND (t.account_id = a.id OR t.to_account_id = a.id)
        AND t.occurred_at BETWEEN ? AND ?
    WHERE a.ledger_id = ? AND a.archived = 0
    GROUP BY a.id, a.name ORDER BY a.sort", [$start, $end, ledger_id($uid)]);
$detail = fetch_transactions($uid, array_merge(parse_tx_filters(['period' => 'custom', 'from' => substr($start, 0, 10), 'to' => substr($end, 0, 10), 'account_id' => $accountId, 'category_id' => $categoryId])), 100000, 0);

$x = new XlsxWriter('月度账单');
$x->setWidths([22, 18, 14, 12, 14, 28]);
$x->addRow(['枕梦记账 · ' . ($mode === 'month' ? '月度账单' : '区间报表') . '　·　' . ledger_name()], 'title', 24);
$x->addRow([$label . '　生成时间：' . now()], 'note');
$x->addBlank();

$x->addRow(['汇总'], 'section');
$x->addRow(['收入', '支出', '结余', '笔数'], 'header');
$x->addRow([export_money($cur['income']), export_money($cur['expense']), export_money($cur['net']), (int)$cur['count']], 'money');
$x->addBlank();

$x->addRow(['支出分类'], 'section');
$x->addRow(['分类', '金额', '占比 %', '笔数'], 'header');
foreach ($expenseRows as $r) {
    $x->addRow([$r['name'], export_money($r['total']), (float)$r['percent'], (int)$r['cnt']], 'money');
}
$x->addRow(['合计', export_money($cur['expense']), 100.0, count($expenseRows)], 'bold');
$x->addBlank();

$x->addRow(['收入分类'], 'section');
$x->addRow(['分类', '金额', '占比 %', '笔数'], 'header');
foreach ($incomeRows as $r) {
    $x->addRow([$r['name'], export_money($r['total']), (float)$r['percent'], (int)$r['cnt']], 'money');
}
$x->addRow(['合计', export_money($cur['income']), 100.0, count($incomeRows)], 'bold');
$x->addBlank();

$x->addRow(['账户流动'], 'section');
$x->addRow(['账户', '收入', '支出', '转账净额', '净变化'], 'header');
foreach ($accountRows as $r) {
    $net = (float)$r['inc'] - (float)$r['exp'] + (float)$r['tr'];
    $x->addRow([$r['name'], export_money((float)$r['inc']), export_money((float)$r['exp']), export_money((float)$r['tr']), export_money($net)], 'money');
}
$x->addBlank();

$x->addRow(['明细（共 ' . count($detail) . ' 条）'], 'section');
$x->addRow(['日期', '类型', '分类', '账户', '金额', '备注'], 'header');
foreach ($detail as $t) {
    $x->addRow([
        substr($t['occurred_at'], 0, 16),
        tx_type_label($t['type']),
        $t['category_name'] ?: ($t['type'] === 'transfer' ? '账户转账' : '未分类'),
        ($t['account_name'] ?: '') . ($t['type'] === 'transfer' ? ' → ' . $t['to_account_name'] : ''),
        export_money((float)$t['amount']),
        $t['note'],
    ], 'money');
}

$x->download('枕梦记账-月报-' . $fileLabel . '.xlsx');

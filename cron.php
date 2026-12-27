<?php
/**
 * 枕梦记账 · 定时任务
 * 用法：
 *   php cron.php --token=你的CRON密钥
 *   https://your.site/cron.php?token=你的CRON密钥
 *
 * 处理内容：定时记账、自动 SQL 备份、自动月度 Excel 邮件。
 */
define('APP_ENTRY', true);
require __DIR__ . '/app/bootstrap.php';
require_once APP_ROOT . '/app/XlsxWriter.php';
require_once APP_ROOT . '/app/Mailer.php';
require_once APP_ROOT . '/app/Backup.php';

$token = '';
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--token=')) {
        $token = substr($arg, 8);
    }
}
if ($token === '') {
    $token = (string)($_GET['token'] ?? '');
}
$expected = (string)($GLOBALS['config']['app']['cron_token'] ?? '');
if ($expected === '' || !hash_equals($expected, $token)) {
    http_response_code(403);
    fwrite(STDERR, "cron token invalid\n");
    exit(1);
}
if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}

$log = static function (string $line): void {
    echo '[' . date('Y-m-d H:i:s') . '] ' . $line . "\n";
};

$log('枕梦记账 cron 开始');

/* ---------- 1. 定时记账 ---------- */
$due = all('SELECT * FROM recurring WHERE active = 1 AND next_run <= ? ORDER BY next_run ASC LIMIT 200', [today()]);
$done = 0;
foreach ($due as $rule) {
    try {
        run_recurring_rule($rule);
        notify((int)$rule['user_id'], '定时记账已执行', $rule['name'] . ' · ' . money($rule['amount']), url('transactions', ['period' => 'month']), 'info');
        $done++;
    } catch (Throwable $ex) {
        $log('规则 #' . $rule['id'] . ' 执行失败：' . $ex->getMessage());
    }
}
$log('定时记账：执行 ' . $done . ' 条');

/* ---------- 2. 自动备份 ---------- */
if (setting('auto_backup_enabled', '0', 0) === '1') {
    $todayCount = (int)scalar("SELECT COUNT(*) FROM backups WHERE kind = 'auto' AND DATE(created_at) = ?", [today()], 0);
    if ($todayCount === 0) {
        try {
            $res = Backup::create('auto', null);
            $log('自动备份完成：' . $res['filename']);
            foreach (all('SELECT id FROM users WHERE status = 1') as $u) {
                notify((int)$u['id'], '每日自动备份完成', $res['filename'], url('settings', ['tab' => 'backup']), 'success');
            }
        } catch (Throwable $ex) {
            $log('自动备份失败：' . $ex->getMessage());
        }
    } else {
        $log('今日已有自动备份，跳过');
    }
}

/* ---------- 3. 自动月度 Excel ---------- */
if (setting('auto_report_enabled', '0', 0) === '1') {
    $day = (int)setting('auto_report_day', 1, 0);
    $hour = (int)setting('auto_report_hour', 7, 0);
    $targetMonth = date('Y-m', strtotime('first day of last month'));
    $already = (string)setting('last_report_month', '', 0);
    $shouldRun = (int)date('j') > $day || ((int)date('j') === $day && (int)date('G') >= $hour);

    if ($shouldRun && $already !== $targetMonth) {
        $log('开始生成 ' . $targetMonth . ' 月度报表');
        [$start, $end] = month_range($targetMonth);
        $sent = 0;
        $forcedTo = trim((string)setting('auto_report_email', '', 0));
        $ledgers = all("SELECT l.*, u.username, u.display_name, u.email FROM ledgers l JOIN users u ON u.id = l.owner_id WHERE l.archived = 0 AND u.status = 1");

        foreach ($ledgers as $ledger) {
            $uid = (int)$ledger['owner_id'];
            $lid = (int)$ledger['id'];
            $ledgerName = (string)$ledger['name'];
            Ledger::useFor($uid, $lid);
            $totals = period_totals($uid, $start, $end);
            if ($totals['count'] === 0) {
                continue;
            }
            $to = $forcedTo !== '' ? $forcedTo : (string)$ledger['email'];
            $file = APP_ROOT . '/storage/reports/report-' . $lid . '-' . $targetMonth . '.xlsx';

            try {
                $x = new XlsxWriter(mb_substr($ledgerName, 0, 24) ?: '月度账单');
                $x->setWidths([22, 16, 14, 12]);
                $x->addRow(['枕梦记账 · ' . $ledgerName . ' · ' . date('Y 年 n 月', strtotime($targetMonth . '-01')) . '账单'], 'title', 24);
                $x->addRow(['账本所有者：' . ($ledger['display_name'] ?: $ledger['username']) . '　生成时间：' . now()], 'note');
                $x->addBlank();
                $x->addRow(['收入', '支出', '结余', '笔数'], 'header');
                $x->addRow([round($totals['income'], 2), round($totals['expense'], 2), round($totals['net'], 2), $totals['count']], 'money');
                $x->addBlank();
                $x->addRow(['支出分类'], 'section');
                $x->addRow(['分类', '金额', '占比 %', '笔数'], 'header');
                foreach (category_breakdown($uid, 'expense', $start, $end) as $r) {
                    $x->addRow([$r['name'], round($r['total'], 2), (float)$r['percent'], (int)$r['cnt']], 'money');
                }
                $x->addBlank();
                $x->addRow(['收入分类'], 'section');
                $x->addRow(['分类', '金额', '占比 %', '笔数'], 'header');
                foreach (category_breakdown($uid, 'income', $start, $end) as $r) {
                    $x->addRow([$r['name'], round($r['total'], 2), (float)$r['percent'], (int)$r['cnt']], 'money');
                }
                $x->addBlank();
                $x->addRow(['明细'], 'section');
                $x->addRow(['日期', '类型', '分类', '账户', '金额', '备注'], 'header');
                foreach (fetch_transactions($uid, parse_tx_filters(['period' => 'custom', 'from' => substr($start, 0, 10), 'to' => substr($end, 0, 10)]), 100000, 0) as $t) {
                    $x->addRow([substr($t['occurred_at'], 0, 16), tx_type_label($t['type']), $t['category_name'] ?: '未分类', $t['account_name'], round((float)$t['amount'], 2), $t['note']], 'money');
                }
                $x->save($file);

                $body = '<div style="font-family:sans-serif;color:#111">'
                    . '<h2 style="font-weight:600">' . $ledgerName . ' · ' . date('Y 年 n 月', strtotime($targetMonth . '-01')) . '账单</h2>'
                    . '<p>收入 <b>¥' . money($totals['income']) . '</b>　支出 <b>¥' . money($totals['expense']) . '</b>　结余 <b>¥' . money($totals['net']) . '</b></p>'
                    . '<p style="color:#777">共 ' . $totals['count'] . ' 笔记录，Excel 见附件。</p>'
                    . '<p style="color:#aaa;font-size:12px">由枕梦记账 PILLOWDREAM Ledger 自动发送</p></div>';

                if ($to !== '' && Mailer::configured()) {
                    Mailer::send($to, '枕梦记账月报 · ' . $ledgerName . ' · ' . $targetMonth, $body, [
                        ['name' => '枕梦记账月报-' . $targetMonth . '.xlsx', 'data' => (string)file_get_contents($file)],
                    ]);
                    $sent++;
                }
                notify($uid, '月度 Excel 已生成', $ledgerName . ' · ' . $targetMonth . ' 账单，' . ($to !== '' ? '已发送至 ' . $to : '未设置邮箱，可在此下载'), url('reports', ['mode' => 'month', 'month' => $targetMonth]), 'success');
            } catch (Throwable $ex) {
                $log('账本 #' . $lid . ' 月报失败：' . $ex->getMessage());
                notify($uid, '月度 Excel 生成失败', $ledgerName . '：' . $ex->getMessage(), url('reports'), 'warn');
            }
        }
        set_setting('last_report_month', $targetMonth, 0);
        $log('月报完成，邮件发送 ' . $sent . ' 封');
    } else {
        $log('月报未到执行时间，或本月已发送（' . $already . '）');
    }
}

$log('枕梦记账 cron 结束');

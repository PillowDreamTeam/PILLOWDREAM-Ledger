<?php
declare(strict_types=1);

/**
 * AI 可调用的账本工具（function calling）
 */
class AiTools
{
    public static function definitions(): array
    {
        $f = static function (string $name, string $desc, array $props, array $required = []): array {
            return [
                'type' => 'function',
                'function' => [
                    'name' => $name,
                    'description' => $desc,
                    'parameters' => [
                        'type' => 'object',
                        'properties' => $props ?: new stdClass(),
                        'required' => $required,
                    ],
                ],
            ];
        };
        $d = static fn(string $desc) => ['type' => 'string', 'description' => $desc];

        return [
            $f('query_overview', '查询某个月的收支概况：收入、支出、结余、笔数、支出前三分类。', [
                'month' => $d('月份，格式 YYYY-MM，默认本月'),
            ]),
            $f('query_transactions', '按条件查询流水明细，返回合计和最多 30 条记录。', [
                'start' => $d('开始日期 YYYY-MM-DD，默认本月 1 日'),
                'end' => $d('结束日期 YYYY-MM-DD，默认今天'),
                'type' => $d('类型：income / expense / transfer，留空表示全部'),
                'account' => $d('账户名称关键词'),
                'category' => $d('分类名称关键词'),
                'keyword' => $d('备注关键词'),
                'limit' => ['type' => 'integer', 'description' => '返回条数，默认 20，最多 30'],
            ]),
            $f('create_transaction', '新增一笔收入或支出流水（写入账本）。', [
                'type' => $d('income 或 expense'),
                'amount' => ['type' => 'number', 'description' => '金额，必须大于 0'],
                'account' => $d('账户名称，例如 微信、银行卡；未提供则使用默认账户'),
                'category' => $d('分类名称，例如 餐饮 / 午饭、工资'),
                'note' => $d('备注'),
                'date' => $d('发生时间 YYYY-MM-DD 或 YYYY-MM-DD HH:MM，默认现在'),
            ], ['type', 'amount']),
            $f('create_transfer', '账户之间的转账（例如银行卡转到微信）。', [
                'from_account' => $d('转出账户名称'),
                'to_account' => $d('转入账户名称'),
                'amount' => ['type' => 'number', 'description' => '转账金额'],
                'fee' => ['type' => 'number', 'description' => '手续费，默认 0'],
                'note' => $d('备注'),
                'date' => $d('日期 YYYY-MM-DD，默认今天'),
            ], ['from_account', 'to_account', 'amount']),
            $f('category_report', '按分类统计某段时间的支出或收入，返回分类金额与占比。', [
                'type' => $d('expense 或 income，默认 expense'),
                'start' => $d('开始日期，默认本月 1 日'),
                'end' => $d('结束日期，默认今天'),
            ]),
            $f('budget_status', '查询年度计划的执行进度。', [
                'year' => ['type' => 'integer', 'description' => '年份，默认今年'],
            ]),
            $f('debt_list', '查询待收待支（应收应付）列表和合计。', []),
            $f('list_accounts', '列出所有账户及其当前余额。', []),
            $f('export_report', '生成某月或某区间的 Excel 报表下载链接。', [
                'month' => $d('月份 YYYY-MM；与 start/end 二选一'),
                'start' => $d('开始日期 YYYY-MM-DD'),
                'end' => $d('结束日期 YYYY-MM-DD'),
            ]),
            $f('list_categories', '列出可用的支出或收入分类，帮助确认分类名称。', [
                'type' => $d('expense 或 income'),
            ]),
        ];
    }

    public static function execute(string $name, array $args, int $userId): array
    {
        switch ($name) {
            case 'query_overview':
                return self::overview($userId, $args);
            case 'query_transactions':
                return self::transactions($userId, $args);
            case 'create_transaction':
                return self::createTransaction($userId, $args);
            case 'create_transfer':
                return self::createTransfer($userId, $args);
            case 'category_report':
                return self::categoryReport($userId, $args);
            case 'budget_status':
                return self::budgetStatus($userId, $args);
            case 'debt_list':
                return self::debtList($userId);
            case 'list_accounts':
                return self::accounts($userId);
            case 'export_report':
                return self::exportReport($userId, $args);
            case 'list_categories':
                return self::categories($userId, $args);
            default:
                return ['error' => '未知工具：' . $name];
        }
    }

    private static function range(array $args): array
    {
        if (!empty($args['month']) && preg_match('/^\d{4}-\d{2}$/', (string)$args['month'])) {
            return month_range((string)$args['month']);
        }
        $start = !empty($args['start']) ? date('Y-m-d', strtotime((string)$args['start']) ?: time()) : date('Y-m-01');
        $end = !empty($args['end']) ? date('Y-m-d', strtotime((string)$args['end']) ?: time()) : date('Y-m-d');
        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }
        return [$start . ' 00:00:00', $end . ' 23:59:59'];
    }

    private static function findAccount(int $userId, string $name): ?array
    {
        $rows = account_balances($userId);
        $name = trim($name);
        foreach ($rows as $a) {
            if ($a['name'] === $name) {
                return $a;
            }
        }
        foreach ($rows as $a) {
            if ($name !== '' && (mb_strpos($a['name'], $name) !== false || mb_strpos($name, $a['name']) !== false)) {
                return $a;
            }
        }
        return $rows[0] ?? null;
    }

    private static function findCategory(int $userId, string $name, string $type): ?array
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        $norm = static function (string $v): string {
            $v = str_replace(['／', '>', '→', '›'], '/', $v);
            $v = preg_replace('/\s*\/\s*/u', '/', $v);
            return trim((string)$v);
        };
        $target = $norm($name);
        $rows = category_tree($userId, $type);
        foreach ($rows as $c) {
            if ($c['name'] === $name || $norm((string)$c['path']) === $target) {
                return $c;
            }
        }
        // 只给了子分类名（父级下同名）时，优先取叶子节点
        foreach ($rows as $c) {
            if ((int)$c['parent_id'] > 0 && $c['name'] === $name) {
                return $c;
            }
        }
        foreach ($rows as $c) {
            if (mb_strpos($name, $c['name']) !== false || mb_strpos((string)$c['path'], $name) !== false) {
                return $c;
            }
        }
        return null;
    }

    private static function overview(int $userId, array $args): array
    {
        [$start, $end] = self::range($args);
        $t = period_totals($userId, $start, $end);
        $cats = array_slice(category_breakdown($userId, 'expense', $start, $end), 0, 3);
        return [
            'range' => substr($start, 0, 10) . ' ~ ' . substr($end, 0, 10),
            'income' => round($t['income'], 2),
            'expense' => round($t['expense'], 2),
            'net' => round($t['net'], 2),
            'count' => $t['count'],
            'top_expense_categories' => array_map(static fn($c) => [
                'name' => $c['name'], 'amount' => round($c['total'], 2), 'percent' => $c['percent'],
            ], $cats),
        ];
    }

    private static function transactions(int $userId, array $args): array
    {
        $month = !empty($args['month']) ? (string)$args['month'] : '';
        $filters = parse_tx_filters([
            'period' => $month !== '' ? 'custom' : (empty($args['start']) && empty($args['end']) ? 'month' : 'custom'),
            'from' => $args['start'] ?? ($month ? $month . '-01' : ''),
            'to' => $args['end'] ?? ($month ? date('Y-m-t', strtotime($month . '-01')) : ''),
            'type' => in_array($args['type'] ?? '', ['income', 'expense', 'transfer'], true) ? $args['type'] : '',
            'keyword' => (string)($args['keyword'] ?? ''),
        ]);
        if (!empty($args['account'])) {
            $acc = self::findAccount($userId, (string)$args['account']);
            if ($acc) {
                $filters['account_id'] = (int)$acc['id'];
            }
        }
        if (!empty($args['category'])) {
            $cat = self::findCategory($userId, (string)$args['category'], 'expense')
                ?: self::findCategory($userId, (string)$args['category'], 'income');
            if ($cat) {
                $filters['category_id'] = (int)$cat['id'];
            }
        }
        $limit = min(30, max(1, (int)($args['limit'] ?? 20)));
        $rows = fetch_transactions($userId, $filters, $limit, 0);
        $totals = period_totals($userId, $filters['start'], $filters['end'], [
            'type' => $filters['type'], 'account_id' => $filters['account_id'],
            'category_id' => $filters['category_id'], 'keyword' => $filters['keyword'],
        ]);
        return [
            'range' => substr($filters['start'], 0, 10) . ' ~ ' . substr($filters['end'], 0, 10),
            'count' => $totals['count'],
            'income' => round($totals['income'], 2),
            'expense' => round($totals['expense'], 2),
            'items' => array_map(static fn($t) => [
                'date' => substr($t['occurred_at'], 0, 10),
                'type' => tx_type_label($t['type']),
                'category' => $t['category_name'] ?: '未分类',
                'account' => $t['account_name'] . ($t['to_account_name'] ? '→' . $t['to_account_name'] : ''),
                'amount' => round((float)$t['amount'], 2),
                'note' => $t['note'],
            ], $rows),
        ];
    }

    private static function createTransaction(int $userId, array $args): array
    {
        $type = ($args['type'] ?? 'expense') === 'income' ? 'income' : 'expense';
        $amount = round((float)($args['amount'] ?? 0), 2);
        if ($amount <= 0) {
            return ['error' => '金额必须大于 0'];
        }
        $account = self::findAccount($userId, (string)($args['account'] ?? ''));
        if (!$account) {
            return ['error' => '还没有任何账户，请先在「账户」页面创建一个。'];
        }
        $category = self::findCategory($userId, (string)($args['category'] ?? ''), $type);
        if ($category === null && trim((string)($args['category'] ?? '')) !== '') {
            $names = array_map(static fn($c) => $c['name'], category_tree($userId, $type));
            return ['error' => '没有找到分类「' . $args['category'] . '」，可用分类：' . implode('、', array_slice($names, 0, 15))];
        }
        $date = (string)($args['date'] ?? '');
        if ($date !== '' && !strtotime($date)) {
            $date = '';
        }
        $id = tx_create($userId, [
            'type' => $type,
            'account_id' => $account['id'],
            'category_id' => $category['id'] ?? 0,
            'amount' => $amount,
            'occurred_at' => $date !== '' ? $date : now(),
            'note' => (string)($args['note'] ?? ''),
        ]);
        notify($userId, 'AI 助手记了一笔', ($type === 'income' ? '收入' : '支出') . ' ' . money($amount)
            . ' · ' . ($category['name'] ?? '未分类'), url('transactions', ['period' => 'month']), 'success');
        return [
            'ok' => true,
            'id' => $id,
            'summary' => ($type === 'income' ? '收入' : '支出') . ' ' . money($amount) . '，账户「' . $account['name'] . '」，分类「' . ($category['name'] ?? '未分类') . '」，已记入账本。',
            '_changed' => true,
        ];
    }

    private static function createTransfer(int $userId, array $args): array
    {
        $from = self::findAccount($userId, (string)($args['from_account'] ?? ''));
        $to = self::findAccount($userId, (string)($args['to_account'] ?? ''));
        if (!$from || !$to) {
            return ['error' => '账户不存在，请先确认账户名称。'];
        }
        if ((int)$from['id'] === (int)$to['id']) {
            return ['error' => '转出与转入账户不能相同。'];
        }
        $amount = round((float)($args['amount'] ?? 0), 2);
        if ($amount <= 0) {
            return ['error' => '金额必须大于 0'];
        }
        $date = (string)($args['date'] ?? '');
        $id = tx_create($userId, [
            'type' => 'transfer',
            'account_id' => $from['id'],
            'to_account_id' => $to['id'],
            'amount' => $amount,
            'fee' => (float)($args['fee'] ?? 0),
            'occurred_at' => $date !== '' ? $date : now(),
            'note' => (string)($args['note'] ?? '账户转账'),
        ]);
        notify($userId, 'AI 助手记了一笔转账', money($amount) . ' · ' . $from['name'] . ' → ' . $to['name'], url('transactions'), 'success');
        return ['ok' => true, 'id' => $id, 'summary' => '已记录转账 ' . money($amount) . '：' . $from['name'] . ' → ' . $to['name'], '_changed' => true];
    }

    private static function categoryReport(int $userId, array $args): array
    {
        $type = ($args['type'] ?? 'expense') === 'income' ? 'income' : 'expense';
        [$start, $end] = self::range($args);
        $rows = category_breakdown($userId, $type, $start, $end);
        return [
            'range' => substr($start, 0, 10) . ' ~ ' . substr($end, 0, 10),
            'type' => $type === 'income' ? '收入' : '支出',
            'total' => round(array_sum(array_column($rows, 'total')), 2),
            'items' => array_map(static fn($r) => [
                'name' => $r['name'], 'amount' => round($r['total'], 2),
                'percent' => $r['percent'], 'count' => (int)$r['cnt'],
            ], array_slice($rows, 0, 20)),
        ];
    }

    private static function budgetStatus(int $userId, array $args): array
    {
        $year = (int)($args['year'] ?? date('Y'));
        $p = budget_progress($userId, $year);
        $items = [];
        foreach ($p['items'] as $b) {
            $cat = $b['category_id'] ? one('SELECT name FROM categories WHERE id = ? AND user_id = ?', [$b['category_id'], $userId]) : null;
            $items[] = [
                'type' => $b['type'] === 'income' ? '收入计划' : '支出计划',
                'category' => $cat['name'] ?? '整体',
                'plan' => round((float)$b['amount'], 2),
                'note' => $b['note'],
            ];
        }
        return [
            'year' => $year,
            'plan_income' => round($p['plan_income'], 2),
            'actual_income' => round($p['actual_income'], 2),
            'income_percent' => $p['income_percent'],
            'plan_expense' => round($p['plan_expense'], 2),
            'actual_expense' => round($p['actual_expense'], 2),
            'expense_percent' => $p['expense_percent'],
            'items' => $items,
        ];
    }

    private static function debtList(int $userId): array
    {
        $d = debt_summary($userId);
        return [
            'receivable' => round($d['receivable'], 2),
            'payable' => round($d['payable'], 2),
            'items' => array_map(static fn($x) => [
                'direction' => $x['direction'] === 'in' ? '待收' : '待支',
                'counterparty' => $x['counterparty'],
                'amount' => round((float)$x['amount'], 2),
                'due' => $x['due_date'],
                'status' => due_label($x['due_date']),
            ], array_slice($d['items'], 0, 20)),
        ];
    }

    private static function accounts(int $userId): array
    {
        $rows = account_balances($userId);
        $total = 0.0;
        foreach ($rows as $r) {
            $total += (float)$r['balance'];
        }
        return [
            'total_assets' => round($total, 2),
            'accounts' => array_map(static fn($r) => ['name' => $r['name'], 'balance' => round((float)$r['balance'], 2)], $rows),
        ];
    }

    private static function exportReport(int $userId, array $args): array
    {
        if (!Auth::can('report.export')) {
            return ['error' => '当前账号没有导出权限。'];
        }
        if (!empty($args['month']) && preg_match('/^\d{4}-\d{2}$/', (string)$args['month'])) {
            $qs = http_build_query(['r' => 'export', 'what' => 'report', 'mode' => 'month', 'month' => $args['month']]);
            $label = $args['month'] . ' 月报';
        } else {
            $start = (string)($args['start'] ?? date('Y-m-01'));
            $end = (string)($args['end'] ?? date('Y-m-d'));
            $qs = http_build_query(['r' => 'export', 'what' => 'report', 'mode' => 'range', 'from' => $start, 'to' => $end]);
            $label = $start . ' 至 ' . $end;
        }
        return [
            'ok' => true,
            'label' => $label,
            'url' => 'index.php?' . $qs,
            'tip' => '把下面的链接用 Markdown 链接格式发给用户：[下载 Excel](index.php?...)，不要改动链接。',
        ];
    }

    private static function categories(int $userId, array $args): array
    {
        $type = ($args['type'] ?? 'expense') === 'income' ? 'income' : 'expense';
        $rows = category_tree($userId, $type);
        return [
            'type' => $type === 'income' ? '收入' : '支出',
            'categories' => array_map(static fn($c) => $c['path'], $rows),
        ];
    }
}

<?php
declare(strict_types=1);

/* ============================================================
 * 枕梦记账 · 通用函数
 * ========================================================== */

function db(): PDO
{
    return Database::pdo();
}

/** 执行语句 */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function scalar(string $sql, array $params = [], $default = null)
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? $default : $v;
}

function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** 金额显示：保留两位、千分位 */
function money($v, bool $sign = false): string
{
    $n = (float)$v;
    $s = number_format(abs($n), 2, '.', ',');
    if ($n < 0) {
        return '-' . $s;
    }
    return $sign && $n > 0 ? '+' . $s : $s;
}

function amount_input($v): string
{
    return number_format((float)$v, 2, '.', '');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** 读取请求参数（POST 优先） */
function input(string $key, $default = '')
{
    if (isset($_POST[$key])) {
        return is_string($_POST[$key]) ? trim($_POST[$key]) : $_POST[$key];
    }
    if (isset($_GET[$key])) {
        return is_string($_GET[$key]) ? trim($_GET[$key]) : $_GET[$key];
    }
    return $default;
}

/** 站点根路径（支持子目录部署） */
function base_url(string $path = ''): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $base = rtrim(dirname($script), '/');
    return ($base === '' ? '' : $base) . '/' . ltrim($path, '/');
}

function url(string $route = 'dashboard', array $params = []): string
{
    $params = array_merge(['r' => $route], $params);
    $params = array_filter($params, static fn($v) => $v !== null && $v !== '');
    return 'index.php?' . http_build_query($params);
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('会话已过期，请刷新页面后重试。');
    }
}

function flash(string $msg, string $type = 'ok'): void
{
    $_SESSION['_flash'][] = ['msg' => $msg, 'type' => $type];
}

function take_flashes(): array
{
    $list = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $list;
}

function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ------------------------------------------------------------
 * 设置（user_id = 0 表示整站设置）
 * ---------------------------------------------------------- */
function setting(string $key, $default = null, ?int $userId = null)
{
    /* 一次性预载站点设置 + 当前用户设置，避免首屏为每个 key 各查一次 */
    if (!isset($GLOBALS['__setting_cache']) || !is_array($GLOBALS['__setting_cache'])) {
        $GLOBALS['__setting_cache'] = [];
    }
    if (!isset($GLOBALS['__setting_preloaded']) || !is_array($GLOBALS['__setting_preloaded'])) {
        $GLOBALS['__setting_preloaded'] = [];
    }
    $cache = &$GLOBALS['__setting_cache'];
    $preloaded = &$GLOBALS['__setting_preloaded'];

    $userId = $userId ?? (int)(Auth::id() ?? 0);
    $ids = [0];
    $authId = (int)(Auth::id() ?? 0);
    foreach ([$userId, $authId] as $id) {
        if ($id > 0 && !in_array($id, $ids, true)) {
            $ids[] = $id;
        }
    }
    $need = array_values(array_filter($ids, static fn($id) => empty($preloaded[$id])));
    if ($need) {
        $ph = implode(',', array_fill(0, count($need), '?'));
        /* 自定义 CSS 可能接近 100KB，按需单独读取，避免 AJAX/接口请求被它拖慢 */
        foreach (all("SELECT user_id, skey, svalue FROM settings WHERE user_id IN ($ph) AND skey <> 'custom_css'", $need) as $row) {
            $cache[(int)$row['user_id'] . ':' . $row['skey']] = $row['svalue'];
        }
        foreach ($need as $id) {
            $preloaded[$id] = true;
        }
    }

    $ck = $userId . ':' . $key;
    if (array_key_exists($ck, $cache)) {
        return $cache[$ck];
    }
    if ($userId !== 0 && array_key_exists('0:' . $key, $cache)) {
        return $cache[$ck] = $cache['0:' . $key];
    }
    if ($key === 'custom_css') {
        $val = scalar('SELECT svalue FROM settings WHERE user_id = ? AND skey = ?', [$userId, $key], null);
        if ($val === null && $userId !== 0) {
            $val = scalar('SELECT svalue FROM settings WHERE user_id = 0 AND skey = ?', [$key], null);
        }
        return $cache[$ck] = $val ?? $default;
    }
    return $cache[$ck] = $default;
}

function setting_json(string $key, $default = [], ?int $userId = null)
{
    $raw = setting($key, null, $userId);
    if ($raw === null || $raw === '') {
        return $default;
    }
    $data = json_decode((string)$raw, true);
    return is_array($data) ? $data : $default;
}

function set_setting(string $key, $value, ?int $userId = null): void
{
    $userId = $userId ?? (Auth::id() ?? 0);
    $value = is_scalar($value) || $value === null ? (string)$value : json_encode($value, JSON_UNESCAPED_UNICODE);
    q(
        'INSERT INTO settings (user_id, skey, svalue) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)',
        [$userId, $key, $value]
    );
    if (!isset($GLOBALS['__setting_cache']) || !is_array($GLOBALS['__setting_cache'])) {
        $GLOBALS['__setting_cache'] = [];
    }
    $GLOBALS['__setting_cache'][$userId . ':' . $key] = $value;
    if ($userId === 0) {
        /* 站点设置更新后，清掉可能缓存了旧站点值的用户级 key */
        foreach (array_keys($GLOBALS['__setting_cache']) as $k) {
            if ($k !== '0:' . $key && str_ends_with($k, ':' . $key)) {
                unset($GLOBALS['__setting_cache'][$k]);
            }
        }
    }
}

function forget_setting(string $key, ?int $userId = null): void
{
    $userId = $userId ?? (Auth::id() ?? 0);
    q('DELETE FROM settings WHERE user_id = ? AND skey = ?', [$userId, $key]);
    unset($GLOBALS['__setting_cache'][$userId . ':' . $key]);
    if ($userId === 0) {
        foreach (array_keys($GLOBALS['__setting_cache'] ?? []) as $k) {
            if (str_ends_with($k, ':' . $key)) {
                unset($GLOBALS['__setting_cache'][$k]);
            }
        }
    }
}

/* ------------------------------------------------------------
 * 时段
 * ---------------------------------------------------------- */
function period_range(string $period, string $from = '', string $to = ''): array
{
    $today = new DateTimeImmutable('today');
    switch ($period) {
        case 'today':
            return [$today->format('Y-m-d 00:00:00'), $today->format('Y-m-d 23:59:59')];
        case 'yesterday':
            $d = $today->modify('-1 day');
            return [$d->format('Y-m-d 00:00:00'), $d->format('Y-m-d 23:59:59')];
        case 'week':
            $start = $today->modify('monday this week');
            return [$start->format('Y-m-d 00:00:00'), $start->modify('+6 days')->format('Y-m-d 23:59:59')];
        case 'last_month':
            $start = $today->modify('first day of last month');
            return [$start->format('Y-m-d 00:00:00'), $start->modify('last day of this month')->format('Y-m-d 23:59:59')];
        case 'year':
            return [$today->format('Y-01-01 00:00:00'), $today->format('Y-12-31 23:59:59')];
        case 'last_year':
            $y = (int)$today->format('Y') - 1;
            return ["$y-01-01 00:00:00", "$y-12-31 23:59:59"];
        case 'all':
            return ['1970-01-01 00:00:00', '2999-12-31 23:59:59'];
        case 'custom':
            $f = $from !== '' ? date('Y-m-d', strtotime($from)) : $today->format('Y-m-01');
            $t = $to !== '' ? date('Y-m-d', strtotime($to)) : $today->format('Y-m-d');
            if ($f > $t) {
                [$f, $t] = [$t, $f];
            }
            return [$f . ' 00:00:00', $t . ' 23:59:59'];
        case 'month':
        default:
            return [$today->format('Y-m-01 00:00:00'), $today->format('Y-m-t 23:59:59')];
    }
}

function month_range(string $ym): array
{
    $first = $ym . '-01';
    $ts = strtotime($first) ?: time();
    return [date('Y-m-01 00:00:00', $ts), date('Y-m-t 23:59:59', $ts)];
}

function period_label(string $period, string $from = '', string $to = ''): string
{
    $map = [
        'today' => '今天', 'yesterday' => '昨天', 'week' => '本周',
        'month' => '本月', 'last_month' => '上月', 'year' => '今年',
        'last_year' => '去年', 'all' => '全部时间',
    ];
    if ($period === 'custom') {
        return ($from ?: '开始') . ' — ' . ($to ?: '今天');
    }
    return $map[$period] ?? '本月';
}

/** 解析交易列表筛选条件 */
function parse_tx_filters(array $src): array
{
    $period = (string)($src['period'] ?? 'month');
    $allowed = ['today', 'yesterday', 'week', 'month', 'last_month', 'year', 'last_year', 'all', 'custom'];
    if (!in_array($period, $allowed, true)) {
        $period = 'month';
    }
    $from = (string)($src['from'] ?? '');
    $to = (string)($src['to'] ?? '');
    [$start, $end] = period_range($period, $from, $to);

    return [
        'period' => $period,
        'from' => $from,
        'to' => $to,
        'start' => $start,
        'end' => $end,
        'type' => in_array($src['type'] ?? '', ['income', 'expense', 'transfer'], true) ? $src['type'] : '',
        'account_id' => (int)($src['account_id'] ?? 0),
        'category_id' => (int)($src['category_id'] ?? 0),
        'keyword' => trim((string)($src['keyword'] ?? '')),
        'min' => is_numeric($src['min'] ?? null) ? (float)$src['min'] : null,
        'max' => is_numeric($src['max'] ?? null) ? (float)$src['max'] : null,
    ];
}

/** 分类及其所有后代 id */
function category_with_children(int $userId, int $categoryId): array
{
    if ($categoryId <= 0) {
        return [];
    }
    static $treeCache = [];
    $lid = ledger_id($userId);
    if (!isset($treeCache[$lid])) {
        $rows = all('SELECT id, parent_id FROM categories WHERE ledger_id = ?', [$lid]);
        $children = [];
        foreach ($rows as $r) {
            $children[(int)$r['parent_id']][] = (int)$r['id'];
        }
        $treeCache[$lid] = $children;
    }
    $children = $treeCache[$lid];
    $ids = [$categoryId];
    $stack = [$categoryId];
    while ($stack) {
        $cur = array_pop($stack);
        foreach ($children[$cur] ?? [] as $cid) {
            if (!in_array($cid, $ids, true)) {
                $ids[] = $cid;
                $stack[] = $cid;
            }
        }
    }
    return $ids;
}

/** 构造交易查询的 WHERE 与参数 */
function build_tx_where(int $userId, array $f): array
{
    $where = ['t.ledger_id = ?'];
    $params = [ledger_id($userId)];

    $where[] = 't.occurred_at BETWEEN ? AND ?';
    $params[] = $f['start'];
    $params[] = $f['end'];

    if ($f['type'] !== '') {
        $where[] = 't.type = ?';
        $params[] = $f['type'];
    }
    if ($f['account_id'] > 0) {
        $where[] = '(t.account_id = ? OR t.to_account_id = ?)';
        $params[] = $f['account_id'];
        $params[] = $f['account_id'];
    }
    if ($f['category_id'] > 0) {
        $ids = category_with_children($userId, $f['category_id']);
        if ($ids) {
            $where[] = 't.category_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            foreach ($ids as $id) {
                $params[] = $id;
            }
        }
    }
    if ($f['keyword'] !== '') {
        $where[] = 't.note LIKE ?';
        $params[] = '%' . $f['keyword'] . '%';
    }
    if ($f['min'] !== null) {
        $where[] = 't.amount >= ?';
        $params[] = $f['min'];
    }
    if ($f['max'] !== null) {
        $where[] = 't.amount <= ?';
        $params[] = $f['max'];
    }
    return [implode(' AND ', $where), $params];
}

/** 交易列表（带账户、分类名） */
function fetch_transactions(int $userId, array $f, int $limit = 50, int $offset = 0): array
{
    [$where, $params] = build_tx_where($userId, $f);
    $sql = "SELECT t.*, a.name AS account_name, ta.name AS to_account_name,
                   c.name AS category_name, c.icon AS category_icon,
                   COALESCE(att.cnt, 0) AS attachment_count
            FROM transactions t
            LEFT JOIN accounts a ON a.id = t.account_id
            LEFT JOIN accounts ta ON ta.id = t.to_account_id
            LEFT JOIN categories c ON c.id = t.category_id
            LEFT JOIN (
                SELECT transaction_id, COUNT(*) AS cnt
                FROM attachments
                WHERE transaction_id IS NOT NULL
                GROUP BY transaction_id
            ) att ON att.transaction_id = t.id
            WHERE $where
            ORDER BY t.occurred_at DESC, t.id DESC
            LIMIT $limit OFFSET $offset";
    return all($sql, $params);
}

function count_transactions(int $userId, array $f): int
{
    [$where, $params] = build_tx_where($userId, $f);
    return (int)scalar("SELECT COUNT(*) FROM transactions t WHERE $where", $params, 0);
}

/** 期间收支合计 */
function period_totals(int $userId, string $start, string $end, array $extra = []): array
{
    [$where, $params] = build_tx_where($userId, array_merge([
        'start' => $start, 'end' => $end, 'type' => '', 'account_id' => 0,
        'category_id' => 0, 'keyword' => '', 'min' => null, 'max' => null,
    ], $extra));

    $row = one("SELECT
            COALESCE(SUM(CASE WHEN t.type='income' THEN t.amount END),0) AS income,
            COALESCE(SUM(CASE WHEN t.type='expense' THEN t.amount END),0) AS expense,
            COALESCE(SUM(CASE WHEN t.type='transfer' THEN t.fee END),0) AS fee,
            COUNT(*) AS cnt
        FROM transactions t WHERE $where", $params);

    $income = (float)($row['income'] ?? 0);
    $expense = (float)($row['expense'] ?? 0) + (float)($row['fee'] ?? 0);
    return [
        'income' => $income,
        'expense' => $expense,
        'net' => $income - $expense,
        'count' => (int)($row['cnt'] ?? 0),
    ];
}

/** 账户余额（含转账） */
function account_balances(int $userId, bool $withArchived = false): array
{
    static $cache = [];
    $lid = ledger_id($userId);
    $ck = $lid . ':' . ($withArchived ? '1' : '0');
    if (isset($cache[$ck])) {
        return $cache[$ck];
    }
    $sql = "SELECT a.*,
        a.initial_balance + COALESCE(SUM(CASE
            WHEN t.type='income' AND t.account_id=a.id THEN t.amount
            WHEN t.type='expense' AND t.account_id=a.id THEN -t.amount
            WHEN t.type='transfer' AND t.account_id=a.id THEN -(t.amount + t.fee)
            WHEN t.type='transfer' AND t.to_account_id=a.id THEN t.amount
            ELSE 0 END), 0) AS balance
        FROM accounts a
        LEFT JOIN transactions t ON t.ledger_id = a.ledger_id AND (t.account_id = a.id OR t.to_account_id = a.id)
        WHERE a.ledger_id = ?" . ($withArchived ? '' : ' AND a.archived = 0') . "
        GROUP BY a.id
        ORDER BY a.sort ASC, a.id ASC";
    return $cache[$ck] = all($sql, [$lid]);
}

function total_assets(int $userId): float
{
    $sum = 0.0;
    foreach (account_balances($userId) as $a) {
        $sum += (float)$a['balance'];
    }
    return $sum;
}

/** 分类汇总（按分类统计金额） */
function category_breakdown(int $userId, string $type, string $start, string $end, int $accountId = 0): array
{
    $where = "t.ledger_id = ? AND t.type = ? AND t.occurred_at BETWEEN ? AND ?";
    $params = [ledger_id($userId), $type, $start, $end];
    if ($accountId > 0) {
        $where .= ' AND (t.account_id = ? OR t.to_account_id = ?)';
        $params[] = $accountId;
        $params[] = $accountId;
    }
    $rows = all("SELECT c.id AS category_id, COALESCE(c.name, '未分类') AS name, c.icon AS icon,
                        COALESCE(p.name, '') AS parent_name,
                        SUM(t.amount) AS total, COUNT(*) AS cnt
                 FROM transactions t
                 LEFT JOIN categories c ON c.id = t.category_id
                 LEFT JOIN categories p ON p.id = c.parent_id
                 WHERE $where
                 GROUP BY c.id, c.name, c.icon, p.name
                 ORDER BY total DESC", $params);
    $sum = array_sum(array_map(static fn($r) => (float)$r['total'], $rows)) ?: 1.0;
    foreach ($rows as &$r) {
        $r['total'] = (float)$r['total'];
        $r['percent'] = round($r['total'] / $sum * 100, 1);
    }
    return $rows;
}

/** 按天汇总（含零值补齐） */
function daily_series(int $userId, string $start, string $end): array
{
    $rows = all("SELECT DATE(t.occurred_at) AS d,
                    COALESCE(SUM(CASE WHEN t.type='income' THEN t.amount END),0) AS income,
                    COALESCE(SUM(CASE WHEN t.type='expense' THEN t.amount END),0) AS expense,
                    COALESCE(SUM(CASE WHEN t.type='transfer' THEN t.fee END),0) AS fee
                 FROM transactions t
                 WHERE t.ledger_id = ? AND t.occurred_at BETWEEN ? AND ?
                 GROUP BY DATE(t.occurred_at)", [ledger_id($userId), $start, $end]);
    $map = [];
    foreach ($rows as $r) {
        $map[$r['d']] = $r;
    }
    $out = [];
    $cur = new DateTimeImmutable(substr($start, 0, 10));
    $last = new DateTimeImmutable(substr($end, 0, 10));
    while ($cur <= $last) {
        $d = $cur->format('Y-m-d');
        $out[] = [
            'date' => $d,
            'label' => $cur->format('n/j'),
            'income' => (float)($map[$d]['income'] ?? 0),
            'expense' => (float)($map[$d]['expense'] ?? 0) + (float)($map[$d]['fee'] ?? 0),
        ];
        $cur = $cur->modify('+1 day');
    }
    return $out;
}

/** 按月汇总（12 个月） */
function monthly_series(int $userId, int $year): array
{
    $rows = all("SELECT MONTH(t.occurred_at) AS m,
                    COALESCE(SUM(CASE WHEN t.type='income' THEN t.amount END),0) AS income,
                    COALESCE(SUM(CASE WHEN t.type='expense' THEN t.amount END),0) AS expense,
                    COALESCE(SUM(CASE WHEN t.type='transfer' THEN t.fee END),0) AS fee
                 FROM transactions t
                 WHERE t.ledger_id = ? AND YEAR(t.occurred_at) = ?
                 GROUP BY MONTH(t.occurred_at)", [ledger_id($userId), $year]);
    $map = [];
    foreach ($rows as $r) {
        $map[(int)$r['m']] = $r;
    }
    $out = [];
    for ($m = 1; $m <= 12; $m++) {
        $out[] = [
            'month' => $m,
            'label' => $m . '月',
            'income' => (float)($map[$m]['income'] ?? 0),
            'expense' => (float)($map[$m]['expense'] ?? 0) + (float)($map[$m]['fee'] ?? 0),
        ];
    }
    return $out;
}

/** 当年计划进度 */
function budget_progress(int $userId, int $year): array
{
    $lid = ledger_id($userId);
    $budgets = all('SELECT * FROM budgets WHERE ledger_id = ? AND year = ? ORDER BY type, id', [$lid, $year]);
    $start = "$year-01-01 00:00:00";
    $end = "$year-12-31 23:59:59";
    $actual = one("SELECT
            COALESCE(SUM(CASE WHEN type='income' THEN amount END),0) AS inc,
            COALESCE(SUM(CASE WHEN type='expense' THEN amount END),0) AS exp,
            COALESCE(SUM(CASE WHEN type='transfer' THEN fee END),0) AS fee
        FROM transactions WHERE ledger_id = ? AND occurred_at BETWEEN ? AND ?", [$lid, $start, $end]);
    $incomeActual = (float)($actual['inc'] ?? 0);
    $expenseActual = (float)($actual['exp'] ?? 0) + (float)($actual['fee'] ?? 0);

    $planIncome = 0.0;
    $planExpense = 0.0;
    foreach ($budgets as $b) {
        if ($b['type'] === 'income') {
            $planIncome += (float)$b['amount'];
        } else {
            $planExpense += (float)$b['amount'];
        }
    }
    return [
        'items' => $budgets,
        'plan_income' => $planIncome,
        'plan_expense' => $planExpense,
        'actual_income' => $incomeActual,
        'actual_expense' => $expenseActual,
        'income_percent' => $planIncome > 0 ? round($incomeActual / $planIncome * 100, 1) : 0,
        'expense_percent' => $planExpense > 0 ? round($expenseActual / $planExpense * 100, 1) : 0,
    ];
}

/** 待收待支 */
function debt_summary(int $userId): array
{
    $rows = all("SELECT * FROM debts WHERE ledger_id = ? AND status = 'open' ORDER BY (due_date IS NULL), due_date ASC, id DESC", [ledger_id($userId)]);
    $in = 0.0;
    $out = 0.0;
    foreach ($rows as $r) {
        if ($r['direction'] === 'in') {
            $in += (float)$r['amount'];
        } else {
            $out += (float)$r['amount'];
        }
    }
    return ['items' => $rows, 'receivable' => $in, 'payable' => $out];
}

/** 分类树（扁平化，带 depth 与 path） */
function category_tree(int $userId, string $type = ''): array
{
    static $cache = [];
    $lid = ledger_id($userId);
    $ck = $lid . ':' . $type;
    if (isset($cache[$ck])) {
        return $cache[$ck];
    }
    $sql = 'SELECT * FROM categories WHERE ledger_id = ? AND archived = 0';
    $params = [ledger_id($userId)];
    if ($type !== '') {
        $sql .= ' AND type = ?';
        $params[] = $type;
    }
    $sql .= ' ORDER BY sort ASC, id ASC';
    $rows = all($sql, $params);

    $byParent = [];
    foreach ($rows as $r) {
        $byParent[(int)$r['parent_id']][] = $r;
    }
    $out = [];
    $walk = static function (int $parent, int $depth, string $prefix) use (&$walk, &$out, $byParent) {
        foreach ($byParent[$parent] ?? [] as $row) {
            $row['depth'] = $depth;
            $row['path'] = $prefix === '' ? $row['name'] : $prefix . ' / ' . $row['name'];
            $out[] = $row;
            $walk((int)$row['id'], $depth + 1, $row['path']);
        }
    };
    $walk(0, 0, '');
    return $cache[$ck] = $out;
}

function category_options(int $userId, string $type, ?int $selected = null, bool $allowEmpty = false): string
{
    $out = $allowEmpty ? '<option value="">未分类</option>' : '';
    foreach (category_tree($userId, $type) as $c) {
        $indent = $c['depth'] > 0 ? str_repeat('　', $c['depth']) . '└ ' : '';
        $sel = ((int)$c['id'] === (int)$selected) ? ' selected' : '';
        $out .= '<option value="' . (int)$c['id'] . '"' . $sel . '>' . e($indent . $c['name']) . '</option>';
    }
    return $out;
}

/* ------------------------------------------------------------
 * 通知
 * ---------------------------------------------------------- */
function notify(int $userId, string $title, string $body = '', string $link = '', string $level = 'info'): void
{
    q('INSERT INTO notifications (user_id, title, body, link, level, created_at) VALUES (?,?,?,?,?,?)',
        [$userId, $title, $body, $link, $level, now()]);
}

function unread_count(int $userId): int
{
    static $cache = [];
    if (isset($cache[$userId])) {
        return $cache[$userId];
    }
    return $cache[$userId] = (int)scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$userId], 0);
}

/* ------------------------------------------------------------
 * 初始化演示数据
 * ---------------------------------------------------------- */
function seed_user_data(int $userId, bool $demo = false): void
{
    $lid = ledger_id($userId);
    seed_ledger_data($lid, $userId, $demo);
}

/** 为一个新账本写入默认账户与多级分类 */
function seed_ledger_data(int $ledgerId, int $userId, bool $demo = false): void
{
    if ($ledgerId <= 0) {
        return;
    }
    $has = (int)scalar('SELECT COUNT(*) FROM accounts WHERE ledger_id = ?', [$ledgerId], 0);
    if ($has > 0) {
        return;
    }
    $accounts = [
        ['现金', 'cash', 0, 1],
        ['微信', 'wechat', 0, 2],
        ['支付宝', 'alipay', 0, 3],
        ['银行卡', 'bank', 0, 4],
    ];
    foreach ($accounts as [$name, $type, $init, $sort]) {
        q('INSERT INTO accounts (user_id, ledger_id, name, type, initial_balance, sort, created_at) VALUES (?,?,?,?,?,?,?)',
            [$userId, $ledgerId, $name, $type, $init, $sort, now()]);
    }

    $expense = [
        '餐饮' => ['早餐', '午餐', '晚餐', '外卖', '咖啡奶茶'],
        '交通' => ['公交地铁', '打车', '加油', '停车'],
        '购物' => ['日用百货', '服饰', '数码'],
        '居住' => ['房租', '水电燃气', '物业'],
        '娱乐' => ['电影', '游戏', '旅行'],
        '医疗' => ['药品', '门诊'],
        '学习' => ['书籍', '课程', '文具'],
        '人情' => ['红包', '礼物'],
    ];
    $income = [
        '工资' => ['基本工资', '加班'],
        '奖金' => [],
        '兼职' => [],
        '理财' => ['利息', '基金'],
        '红包' => [],
        '其他收入' => [],
    ];
    $sort = 0;
    foreach (['expense' => $expense, 'income' => $income] as $type => $groups) {
        foreach ($groups as $parent => $children) {
            $sort += 10;
            q('INSERT INTO categories (user_id, ledger_id, name, type, parent_id, sort) VALUES (?,?,?,?,NULL,?)',
                [$userId, $ledgerId, $parent, $type, $sort]);
            $pid = (int)db()->lastInsertId();
            $cs = 0;
            foreach ($children as $child) {
                $cs += 10;
                q('INSERT INTO categories (user_id, ledger_id, name, type, parent_id, sort) VALUES (?,?,?,?,?,?)',
                    [$userId, $ledgerId, $child, $type, $pid, $cs]);
            }
        }
    }

    if ($demo) {
        seed_demo_transactions($userId, $ledgerId);
    }
}

function seed_demo_transactions(int $userId, int $ledgerId = 0): void
{
    $lid = $ledgerId > 0 ? $ledgerId : ledger_id($userId);
    $accounts = all('SELECT id, name FROM accounts WHERE ledger_id = ? ORDER BY id', [$lid]);
    $cats = all("SELECT id, name, type FROM categories WHERE ledger_id = ? AND parent_id IS NOT NULL", [$lid]);
    if (!$accounts || !$cats) {
        return;
    }
    $expenseCats = array_values(array_filter($cats, static fn($c) => $c['type'] === 'expense'));
    $incomeCats = array_values(array_filter($cats, static fn($c) => $c['type'] === 'income'));
    $notes = ['午饭', '地铁', '超市采购', '外卖', '咖啡', '话费', '电影票', '买书', '水果', '快递'];

    for ($i = 0; $i < 90; $i++) {
        $date = date('Y-m-d H:i:s', strtotime('-' . random_int(0, 120) . ' days ' . random_int(7, 22) . ':00'));
        $acc = $accounts[array_rand($accounts)];
        if ($i % 20 === 0) {
            $cat = $incomeCats[array_rand($incomeCats)];
            q('INSERT INTO transactions (user_id, ledger_id, type, account_id, category_id, amount, occurred_at, note, created_at)
               VALUES (?,?,?,?,?,?,?,?,?)',
                [$userId, $lid, 'income', $acc['id'], $cat['id'], random_int(300, 600) * 10, $date, '兼职收入', now()]);
        } else {
            $cat = $expenseCats[array_rand($expenseCats)];
            q('INSERT INTO transactions (user_id, ledger_id, type, account_id, category_id, amount, occurred_at, note, created_at)
               VALUES (?,?,?,?,?,?,?,?,?)',
                [$userId, $lid, 'expense', $acc['id'], $cat['id'], random_int(8, 260) + 0.5, $date, $notes[array_rand($notes)], now()]);
        }
    }
    // 一个月初工资
    q('INSERT INTO transactions (user_id, ledger_id, type, account_id, category_id, amount, occurred_at, note, created_at)
       VALUES (?,?,?,?,?,?,?,?,?)',
        [$userId, $lid, 'income', $accounts[0]['id'], $incomeCats[0]['id'], 8500, date('Y-m-05 09:00:00'), '工资', now()]);
}

/** 当前登录用户可用的快捷预设 */
function quick_periods(): array
{
    return ['today' => '今天', 'week' => '本周', 'month' => '本月', 'last_month' => '上月', 'year' => '今年', 'all' => '全部'];
}

function tx_type_label(string $type): string
{
    return $type === 'income' ? '收入' : ($type === 'expense' ? '支出' : '转账');
}

function due_label(?string $date): string
{
    if (!$date) {
        return '未设期限';
    }
    $days = (int)floor((strtotime($date) - strtotime(today())) / 86400);
    if ($days < 0) {
        return '逾期 ' . abs($days) . ' 天';
    }
    if ($days === 0) {
        return '今天到期';
    }
    return $days . ' 天后';
}

/** 仪表盘卡片默认布局 */
function dashboard_cards_default(): array
{
    return [
        'total'    => ['label' => '总资产', 'width' => 3],
        'income'   => ['label' => '本月收入', 'width' => 3],
        'expense'  => ['label' => '本月支出', 'width' => 3],
        'net'      => ['label' => '本月结余', 'width' => 3],
        'trend'    => ['label' => '收支趋势', 'width' => 8],
        'donut'    => ['label' => '支出构成', 'width' => 4],
        'plan'     => ['label' => '当年计划', 'width' => 4],
        'debts'    => ['label' => '待收待支', 'width' => 4],
        'accounts' => ['label' => '账户存余', 'width' => 4],
        'recent'   => ['label' => '最近流水', 'width' => 7],
        'overview' => ['label' => '本月概览', 'width' => 5],
    ];
}

/**
 * 新增一笔流水（也供 AI 调用）
 * @throws InvalidArgumentException
 */
function tx_create(int $userId, array $d): int
{
    $lid = (int)($d['ledger_id'] ?? 0);
    if ($lid <= 0) {
        $lid = ledger_id($userId);
    }
    Ledger::assert($lid, $userId, Ledger::ROLE_EDIT);
    $tx = tx_normalize($userId, $d, null, $lid);
    q('INSERT INTO transactions (user_id, ledger_id, type, account_id, to_account_id, category_id, amount, fee, occurred_at, note, created_at)
       VALUES (?,?,?,?,?,?,?,?,?,?,?)', [
        $userId, $lid, $tx['type'], $tx['account_id'], $tx['to_account_id'], $tx['category_id'],
        $tx['amount'], $tx['fee'], $tx['occurred_at'], $tx['note'], now(),
    ]);
    return (int)db()->lastInsertId();
}

/** 修改流水 */
function tx_update(int $userId, int $id, array $d): void
{
    $lid = ledger_id($userId);
    Ledger::assert($lid, $userId, Ledger::ROLE_EDIT);
    $exists = one('SELECT id FROM transactions WHERE id = ? AND ledger_id = ?', [$id, $lid]);
    if (!$exists) {
        throw new InvalidArgumentException('流水不存在');
    }
    $tx = tx_normalize($userId, $d, $id, $lid);
    q('UPDATE transactions SET type=?, account_id=?, to_account_id=?, category_id=?, amount=?, fee=?, occurred_at=?, note=?, updated_at=? WHERE id=? AND ledger_id=?', [
        $tx['type'], $tx['account_id'], $tx['to_account_id'], $tx['category_id'],
        $tx['amount'], $tx['fee'], $tx['occurred_at'], $tx['note'], now(), $id, $lid,
    ]);
}

function tx_delete(int $userId, int $id): void
{
    $lid = ledger_id($userId);
    Ledger::assert($lid, $userId, Ledger::ROLE_EDIT);
    Attachments::deleteForTransaction($id, $userId);
    q('DELETE FROM transactions WHERE id = ? AND ledger_id = ?', [$id, $lid]);
}

/** 校验并规整流水输入 */
function tx_normalize(int $userId, array $d, ?int $id, int $ledgerId = 0): array
{
    $lid = $ledgerId > 0 ? $ledgerId : ledger_id($userId);
    $type = (string)($d['type'] ?? 'expense');
    if (!in_array($type, ['income', 'expense', 'transfer'], true)) {
        throw new InvalidArgumentException('未知的收支类型');
    }
    $amount = round((float)($d['amount'] ?? 0), 2);
    if ($amount <= 0) {
        throw new InvalidArgumentException('金额必须大于 0');
    }
    if ($amount > 999999999) {
        throw new InvalidArgumentException('金额过大');
    }
    $fee = round((float)($d['fee'] ?? 0), 2);
    if ($fee < 0 || $fee > 999999) {
        throw new InvalidArgumentException('手续费不合法');
    }

    $accountId = (int)($d['account_id'] ?? 0);
    if ($accountId <= 0 || !one('SELECT id FROM accounts WHERE id = ? AND ledger_id = ?', [$accountId, $lid])) {
        throw new InvalidArgumentException('请选择有效的账户');
    }

    $toAccountId = null;
    $categoryId = null;
    if ($type === 'transfer') {
        $to = (int)($d['to_account_id'] ?? 0);
        if ($to <= 0 || $to === $accountId || !one('SELECT id FROM accounts WHERE id = ? AND ledger_id = ?', [$to, $lid])) {
            throw new InvalidArgumentException('请选择不同的转入账户');
        }
        $toAccountId = $to;
        $fee = $fee > 0 ? $fee : 0.0;
    } else {
        $fee = 0.0;
        $cat = (int)($d['category_id'] ?? 0);
        if ($cat > 0) {
            $row = one('SELECT id FROM categories WHERE id = ? AND ledger_id = ?', [$cat, $lid]);
            if (!$row) {
                throw new InvalidArgumentException('分类不存在');
            }
            $categoryId = $cat;
        }
    }

    $occurred = (string)($d['occurred_at'] ?? '');
    $ts = $occurred !== '' ? strtotime(str_replace('T', ' ', $occurred)) : time();
    if ($ts === false) {
        $ts = time();
    }
    $note = mb_substr(trim((string)($d['note'] ?? '')), 0, 255);

    return [
        'type' => $type,
        'account_id' => $accountId,
        'to_account_id' => $toAccountId,
        'category_id' => $categoryId,
        'amount' => $amount,
        'fee' => $fee,
        'occurred_at' => date('Y-m-d H:i:s', $ts),
        'note' => $note,
    ];
}

/** 计算下一次执行日期（按月/年时自动对齐月末） */
function advance_next_run(string $date, string $freq, int $interval = 1): string
{
    $d = new DateTimeImmutable($date);
    $interval = max(1, $interval);
    switch ($freq) {
        case 'daily':
            return $d->modify('+' . $interval . ' day')->format('Y-m-d');
        case 'weekly':
            return $d->modify('+' . ($interval * 7) . ' day')->format('Y-m-d');
        case 'yearly':
            $day = (int)$d->format('j');
            $month = (int)$d->format('n');
            $target = $d->modify('first day of +' . $interval . ' year');
            $last = (int)$target->format('t');
            return $target->setDate((int)$target->format('Y'), $month, min($day, $last))->format('Y-m-d');
        case 'monthly':
        default:
            $day = (int)$d->format('j');
            $target = $d->modify('first day of +' . $interval . ' month');
            $last = (int)$target->format('t');
            return $target->setDate((int)$target->format('Y'), (int)$target->format('n'), min($day, $last))->format('Y-m-d');
    }
}

/** 执行一条定时规则：生成流水并顺延 */
function run_recurring_rule(array $rule): int
{
    $uid = (int)$rule['user_id'];
    $id = tx_create($uid, [
        'ledger_id' => (int)($rule['ledger_id'] ?? 0),
        'type' => $rule['type'],
        'account_id' => $rule['account_id'],
        'to_account_id' => $rule['to_account_id'],
        'category_id' => $rule['category_id'],
        'amount' => $rule['amount'],
        'fee' => 0,
        'occurred_at' => $rule['next_run'] . ' 09:00:00',
        'note' => $rule['note'] !== '' ? $rule['note'] : $rule['name'],
    ]);
    $next = advance_next_run($rule['next_run'], $rule['freq'], (int)$rule['interval_num']);
    // 若服务器停机错过多次，顺延到今天之后的第一个周期
    $guard = 0;
    while ($next < today() && $guard < 500) {
        $next = advance_next_run($next, $rule['freq'], (int)$rule['interval_num']);
        $guard++;
    }
    q('UPDATE recurring SET last_run = ?, next_run = ? WHERE id = ?', [$rule['next_run'], $next, $rule['id']]);
    return $id;
}

/** 分类在指定年份的实际金额（含子分类） */
function category_actual(int $userId, int $categoryId, string $type, int $year): float
{
    $ids = category_with_children($userId, $categoryId);
    if (!$ids) {
        return 0.0;
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $params = array_merge([ledger_id($userId), $type, "$year-01-01 00:00:00", "$year-12-31 23:59:59"], $ids);
    return (float)scalar("SELECT COALESCE(SUM(amount),0) FROM transactions
        WHERE ledger_id=? AND type=? AND occurred_at BETWEEN ? AND ? AND category_id IN ($in)", $params, 0);
}

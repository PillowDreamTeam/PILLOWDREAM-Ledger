<?php
declare(strict_types=1);

/**
 * 枕梦记账 · 手机 App 入口（/phone）
 *
 * 这是一个独立的手机界面：底部 Tab、全屏表单、原生感的动线与触控尺寸。
 * 它不影响原有响应式页面；电脑浏览器访问 /phone 会被送回正常后台。
 */

$phoneRootDir = dirname(__DIR__, 2);
if (!is_file($phoneRootDir . '/config/config.php')) {
    $requestPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    $pos = strpos($requestPath, '/phone');
    $base = $pos !== false ? substr($requestPath, 0, $pos) : rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
    header('Location: ' . ($base === '' ? '/' : rtrim($base, '/') . '/') . 'install.php');
    exit;
}

if (!defined('APP_ENTRY')) {
    define('APP_ENTRY', true);
}
require_once $phoneRootDir . '/app/bootstrap.php';
require_once APP_ROOT . '/app/views/phone/helpers.php';

/* ---------- 路径：/phone 可以在根目录，也可以在子目录 ---------- */
$phoneRequestPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
$phoneMarker = null;
if (preg_match('#/phone(?:/|$)#', $phoneRequestPath, $m, PREG_OFFSET_CAPTURE)) {
    $phoneMarker = (int)$m[0][1];
}
if ($phoneMarker !== null) {
    $phoneRootBase = substr($phoneRequestPath, 0, $phoneMarker);
} else {
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $cut = strpos($script, '/phone/');
    $phoneRootBase = $cut !== false ? substr($script, 0, $cut) : rtrim(dirname($script), '/');
}
$phoneRootBase = $phoneRootBase === '' ? '/' : '/' . trim($phoneRootBase, '/') . '/';
$phoneBase = $phoneRootBase . 'phone/';
$GLOBALS['PH_ROOT_BASE'] = $phoneRootBase;
$GLOBALS['PH_BASE'] = $phoneBase;

function ph_root(): string
{
    return (string)$GLOBALS['PH_ROOT_BASE'];
}

function ph_base(): string
{
    return (string)$GLOBALS['PH_BASE'];
}

function ph_asset(string $path): string
{
    return ph_root() . ltrim($path, '/');
}

function ph_url(string $p = 'home', array $query = []): string
{
    $query = array_merge(['p' => $p], $query);
    return ph_base() . '?' . http_build_query($query);
}

function ph_redirect(string $p = 'home', array $query = []): void
{
    header('Location: ' . ph_url($p, $query), true, 302);
    exit;
}

function ph_is_mobile(): bool
{
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (preg_match('/iphone|ipod|ipad|android|mobile|windows phone|blackberry|iemobile|opera mini|harmonyos/i', $ua)) {
        return true;
    }
    $ch = (string)($_SERVER['HTTP_SEC_CH_UA_MOBILE'] ?? '');
    return $ch === '?1';
}

function ph_datetime_value(?string $datetime): string
{
    $ts = $datetime ? strtotime($datetime) : time();
    return date('Y-m-d\TH:i', $ts ?: time());
}

function ph_money_value($value): string
{
    return number_format((float)$value, 2, '.', '');
}

/* ---------- manifest：让手机页可以“添加到主屏幕” ---------- */
$p = strtolower(trim((string)($_GET['p'] ?? 'home')));
$p = preg_replace('/[^a-z0-9_]/', '', $p) ?: 'home';
if ($p === 'manifest') {
    header('Content-Type: application/manifest+json; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo json_encode([
        'id' => ph_base(),
        'name' => '枕梦记账',
        'short_name' => '枕梦记账',
        'description' => 'PILLOWDREAM Ledger · 把每一笔，都放进梦里',
        'start_url' => ph_base(),
        'scope' => ph_base(),
        'display' => 'standalone',
        'orientation' => 'portrait',
        'background_color' => '#f2f2ef',
        'theme_color' => '#111111',
        'icons' => [
            ['src' => ph_asset('assets/icons/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'],
            ['src' => ph_asset('assets/icons/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------- 电脑访问回正常后台 ---------- */
if (!ph_is_mobile()) {
    header('Location: ' . ph_root() . 'index.php?r=dashboard', true, 302);
    exit;
}

/* ---------- 登录 ---------- */
$loginError = '';
$loginUsername = '';
if ($p === 'login' || !Auth::check()) {
    if (Auth::check() && $p === 'login') {
        ph_redirect('home');
    }
    if (is_post() && input('action') === 'login') {
        $loginUsername = trim((string)input('username'));
        $token = (string)($_POST['_csrf'] ?? '');
        if (!hash_equals(csrf_token(), $token)) {
            $loginError = '页面已过期，请重新输入。';
        } elseif ($loginUsername === '' || (string)input('password') === '') {
            $loginError = '请输入用户名和密码。';
        } else {
            [$ok, $message] = Auth::attempt($loginUsername, (string)input('password'));
            if ($ok) {
                ph_redirect('home');
            }
            $loginError = $message;
        }
    }
    require APP_ROOT . '/app/views/phone/login.php';
    exit;
}

$me = Auth::user();
if (!$me) {
    ph_redirect('login');
}
$uid = (int)$me['id'];
$sym = (string)setting('currency_symbol', '¥', 0);
$unread = unread_count($uid);
$ledgerId = (int)Ledger::activeId($uid);
$ledger = Ledger::find($ledgerId);
$phRole = Ledger::role($ledgerId, $uid) ?? '';
$phIsOwner = Ledger::isOwner($ledgerId, $uid);
$phLedgerName = $ledger ? (string)$ledger['name'] : '我的账本';
$phDisplayName = trim((string)($me['display_name'] ?? '')) ?: (string)$me['username'];
$phAvatar = ph_avatar_text($phDisplayName);

/* ---------- POST 动作 ---------- */
$phoneAction = trim((string)input('action'));
$phoneRedirectParams = ['p' => $p];
if (isset($_GET['id'])) {
    $phoneRedirectParams['id'] = (int)$_GET['id'];
}
if (isset($_GET['ym'])) {
    $phoneRedirectParams['ym'] = (string)$_GET['ym'];
}

if ($phoneAction === 'logout') {
    if (!is_post()) {
        ph_redirect('more');
    }
    verify_csrf();
    Auth::logout();
    ph_redirect('login');
}

if (is_post()) {
    verify_csrf();
    try {
        switch ($phoneAction) {
            case 'tx_save':
                if (!Auth::can('tx.edit') || !can_ledger('tx.edit')) {
                    throw new InvalidArgumentException('当前账本没有记账权限');
                }
                $txId = (int)input('id', 0);
                $staged = trim((string)input('upload_token'));
                $files = $staged === '' ? Attachments::fromRequest() : [];
                if ($staged === '') {
                    Attachments::validate($files);
                }
                if ($txId > 0) {
                    tx_update($uid, $txId, $_POST);
                    $saved = $staged !== '' ? Attachments::attachStaged($uid, $txId, $staged) : Attachments::store($uid, $txId, $files);
                    flash('已保存修改' . ($saved > 0 ? ' · 新增凭据 ' . $saved . ' 份' : ''));
                    ph_redirect('tx', ['id' => $txId]);
                }
                $newId = tx_create($uid, $_POST);
                try {
                    $saved = $staged !== '' ? Attachments::attachStaged($uid, $newId, $staged) : Attachments::store($uid, $newId, $files);
                } catch (Throwable $ex) {
                    // 凭据失败则撤回刚写入的流水，避免用户重试后重复
                    tx_delete($uid, $newId);
                    throw $ex;
                }
                flash('记好了' . ($saved > 0 ? ' · 凭据 ' . $saved . ' 份' : ''));
                ph_redirect('tx', ['id' => $newId]);

            case 'tx_delete':
                if (!Auth::can('tx.edit') || !can_ledger('tx.edit')) {
                    throw new InvalidArgumentException('当前账本没有记账权限');
                }
                $txId = (int)input('id', 0);
                if ($txId <= 0) {
                    throw new InvalidArgumentException('记录不存在');
                }
                tx_delete($uid, $txId);
                flash('记录已删除');
                ph_redirect('transactions');

            case 'account_save':
                if (!Auth::can('account.manage') || !can_ledger('account.manage')) {
                    throw new InvalidArgumentException('没有权限管理账户');
                }
                $id = (int)input('id', 0);
                $name = trim((string)input('name'));
                if ($name === '') {
                    throw new InvalidArgumentException('请填写账户名称');
                }
                $types = ['cash', 'bank', 'alipay', 'wechat', 'credit', 'investment', 'other'];
                $type = in_array((string)input('type'), $types, true) ? (string)input('type') : 'other';
                $initial = round((float)input('initial_balance', 0), 2);
                $note = mb_substr(trim((string)input('note')), 0, 200);
                $sort = (int)input('sort', 0);
                if ($id > 0) {
                    if (!one('SELECT id FROM accounts WHERE id = ? AND ledger_id = ?', [$id, $ledgerId])) {
                        throw new InvalidArgumentException('账户不存在');
                    }
                    q('UPDATE accounts SET name=?, type=?, initial_balance=?, note=?, sort=? WHERE id=? AND ledger_id=?',
                        [$name, $type, $initial, $note, $sort, $id, $ledgerId]);
                    flash('账户已更新');
                } else {
                    q('INSERT INTO accounts (user_id, ledger_id, name, type, initial_balance, note, sort, created_at) VALUES (?,?,?,?,?,?,?,?)',
                        [$uid, $ledgerId, $name, $type, $initial, $note, $sort, now()]);
                    flash('账户已创建');
                }
                ph_redirect('accounts');

            case 'account_archive':
                if (!Auth::can('account.manage') || !can_ledger('account.manage')) {
                    throw new InvalidArgumentException('没有权限管理账户');
                }
                $id = (int)input('id', 0);
                q('UPDATE accounts SET archived = 1 - archived WHERE id = ? AND ledger_id = ?', [$id, $ledgerId]);
                flash('账户状态已切换');
                ph_redirect('accounts');

            case 'category_save':
                if (!Auth::can('category.manage') || !can_ledger('category.manage')) {
                    throw new InvalidArgumentException('没有权限管理分类');
                }
                $id = (int)input('id', 0);
                $name = trim((string)input('name'));
                if ($name === '') {
                    throw new InvalidArgumentException('请填写分类名称');
                }
                $type = input('type') === 'income' ? 'income' : 'expense';
                $parentId = (int)input('parent_id', 0);
                if ($parentId > 0) {
                    $parent = one('SELECT * FROM categories WHERE id = ? AND ledger_id = ?', [$parentId, $ledgerId]);
                    if (!$parent) {
                        throw new InvalidArgumentException('上级分类不存在');
                    }
                    $type = (string)$parent['type'];
                }
                $icon = mb_substr(trim((string)input('icon')), 0, 4);
                $sort = (int)input('sort', 0);
                if ($id > 0) {
                    if ($parentId === $id) {
                        throw new InvalidArgumentException('上级分类不能是自己');
                    }
                    $desc = category_with_children($uid, $id);
                    if (in_array($parentId, $desc, true)) {
                        throw new InvalidArgumentException('不能把分类移动到自己的子级下');
                    }
                    q('UPDATE categories SET name=?, type=?, parent_id=?, icon=?, sort=? WHERE id=? AND ledger_id=?',
                        [$name, $type, $parentId ?: null, $icon, $sort, $id, $ledgerId]);
                    flash('分类已更新');
                } else {
                    q('INSERT INTO categories (user_id, ledger_id, name, type, parent_id, icon, sort) VALUES (?,?,?,?,?,?,?)',
                        [$uid, $ledgerId, $name, $type, $parentId ?: null, $icon, $sort]);
                    flash('分类已创建');
                }
                ph_redirect('categories');

            case 'category_delete':
                if (!Auth::can('category.manage') || !can_ledger('category.manage')) {
                    throw new InvalidArgumentException('没有权限管理分类');
                }
                $id = (int)input('id', 0);
                $children = (int)scalar('SELECT COUNT(*) FROM categories WHERE parent_id = ? AND ledger_id = ?', [$id, $ledgerId], 0);
                $used = (int)scalar('SELECT COUNT(*) FROM transactions WHERE category_id = ? AND ledger_id = ?', [$id, $ledgerId], 0);
                $refs = (int)scalar('SELECT (SELECT COUNT(*) FROM recurring WHERE category_id = ? AND ledger_id = ?) + (SELECT COUNT(*) FROM budgets WHERE category_id = ? AND ledger_id = ?)', [$id, $ledgerId, $id, $ledgerId], 0);
                if ($children > 0) {
                    throw new InvalidArgumentException('该分类下还有子分类，请先处理子分类');
                }
                if ($used > 0) {
                    throw new InvalidArgumentException('该分类已被 ' . $used . ' 笔流水使用，不能删除');
                }
                if ($refs > 0) {
                    throw new InvalidArgumentException('该分类已被定时记账或年度计划引用，不能删除');
                }
                q('DELETE FROM categories WHERE id = ? AND ledger_id = ?', [$id, $ledgerId]);
                flash('分类已删除');
                ph_redirect('categories');

            case 'budget_save':
                if (!Auth::can('budget.manage') || !can_ledger('budget.manage')) {
                    throw new InvalidArgumentException('没有权限管理年度计划');
                }
                $id = (int)input('id', 0);
                $year = (int)input('year', (int)date('Y'));
                if ($year < 2000 || $year > 2100) {
                    $year = (int)date('Y');
                }
                $amount = round((float)input('amount', 0), 2);
                if ($amount <= 0) {
                    throw new InvalidArgumentException('计划金额必须大于 0');
                }
                $type = input('type') === 'income' ? 'income' : 'expense';
                $cat = (int)input('category_id', 0);
                if ($cat > 0 && !one('SELECT id FROM categories WHERE id = ? AND ledger_id = ? AND type = ?', [$cat, $ledgerId, $type])) {
                    throw new InvalidArgumentException('分类不属于当前账本或类型不匹配');
                }
                $note = mb_substr(trim((string)input('note')), 0, 200);
                if ($id > 0) {
                    q('UPDATE budgets SET year=?, type=?, category_id=?, amount=?, note=? WHERE id=? AND ledger_id=?',
                        [$year, $type, $cat ?: null, $amount, $note, $id, $ledgerId]);
                    flash('计划已更新');
                } else {
                    q('INSERT INTO budgets (user_id, ledger_id, year, type, category_id, amount, note) VALUES (?,?,?,?,?,?,?)',
                        [$uid, $ledgerId, $year, $type, $cat ?: null, $amount, $note]);
                    flash('计划已添加');
                }
                ph_redirect('budgets', ['year' => $year]);

            case 'budget_delete':
                if (!Auth::can('budget.manage') || !can_ledger('budget.manage')) {
                    throw new InvalidArgumentException('没有权限管理年度计划');
                }
                q('DELETE FROM budgets WHERE id = ? AND ledger_id = ?', [(int)input('id', 0), $ledgerId]);
                flash('计划已删除');
                ph_redirect('budgets');

            case 'debt_save':
                if (!Auth::can('debt.manage') || !can_ledger('debt.manage')) {
                    throw new InvalidArgumentException('没有权限管理待收待支');
                }
                $id = (int)input('id', 0);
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
                if ($id > 0) {
                    q('UPDATE debts SET direction=?, counterparty=?, amount=?, due_date=?, note=? WHERE id=? AND ledger_id=?',
                        [$direction, $counterparty, $amount, $due, $note, $id, $ledgerId]);
                    flash('已更新');
                } else {
                    q('INSERT INTO debts (user_id, ledger_id, direction, counterparty, amount, due_date, note, created_at) VALUES (?,?,?,?,?,?,?,?)',
                        [$uid, $ledgerId, $direction, $counterparty, $amount, $due, $note, now()]);
                    flash('已添加');
                }
                ph_redirect('debts');

            case 'debt_settle':
                if (!Auth::can('debt.manage') || !can_ledger('debt.manage')) {
                    throw new InvalidArgumentException('没有权限管理待收待支');
                }
                q("UPDATE debts SET status = IF(status='open','done','open'), done_at = IF(status='open', NOW(), NULL) WHERE id = ? AND ledger_id = ?", [(int)input('id', 0), $ledgerId]);
                flash('状态已更新');
                ph_redirect('debts');

            case 'debt_delete':
                if (!Auth::can('debt.manage') || !can_ledger('debt.manage')) {
                    throw new InvalidArgumentException('没有权限管理待收待支');
                }
                q('DELETE FROM debts WHERE id = ? AND ledger_id = ?', [(int)input('id', 0), $ledgerId]);
                flash('已删除');
                ph_redirect('debts');

            case 'recurring_save':
                if (!Auth::can('recurring.manage') || !can_ledger('recurring.manage')) {
                    throw new InvalidArgumentException('没有权限管理定时记账');
                }
                $id = (int)input('id', 0);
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
                if (!one('SELECT id FROM accounts WHERE id = ? AND ledger_id = ?', [$accountId, $ledgerId])) {
                    throw new InvalidArgumentException('请选择账户');
                }
                $toAccountId = null;
                $categoryId = null;
                if ($type === 'transfer') {
                    $toAccountId = (int)input('to_account_id', 0);
                    if ($toAccountId <= 0 || $toAccountId === $accountId || !one('SELECT id FROM accounts WHERE id = ? AND ledger_id = ?', [$toAccountId, $ledgerId])) {
                        throw new InvalidArgumentException('请选择不同的转入账户');
                    }
                } else {
                    $cat = (int)input('category_id', 0);
                    if ($cat > 0 && !one('SELECT id FROM categories WHERE id = ? AND ledger_id = ? AND type = ?', [$cat, $ledgerId, $type])) {
                        throw new InvalidArgumentException('分类不存在或类型不匹配');
                    }
                    $categoryId = $cat ?: null;
                }
                $freq = in_array(input('freq'), ['daily', 'weekly', 'monthly', 'yearly'], true) ? (string)input('freq') : 'monthly';
                $interval = max(1, min(365, (int)input('interval_num', 1)));
                $nextRun = (string)input('next_run', today());
                $nextRun = date('Y-m-d', strtotime($nextRun) ?: time());
                $active = input('active') === '1' ? 1 : 0;
                $note = mb_substr(trim((string)input('note')), 0, 255);
                if ($id > 0) {
                    q('UPDATE recurring SET name=?, type=?, account_id=?, to_account_id=?, category_id=?, amount=?, note=?, freq=?, interval_num=?, next_run=?, active=? WHERE id=? AND ledger_id=?',
                        [$name, $type, $accountId, $toAccountId, $categoryId, $amount, $note, $freq, $interval, $nextRun, $active, $id, $ledgerId]);
                    flash('规则已更新');
                } else {
                    q('INSERT INTO recurring (user_id, ledger_id, name, type, account_id, to_account_id, category_id, amount, note, freq, interval_num, next_run, active, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                        [$uid, $ledgerId, $name, $type, $accountId, $toAccountId, $categoryId, $amount, $note, $freq, $interval, $nextRun, $active, now()]);
                    flash('定时规则已创建');
                }
                ph_redirect('recurring');

            case 'recurring_toggle':
                if (!Auth::can('recurring.manage') || !can_ledger('recurring.manage')) {
                    throw new InvalidArgumentException('没有权限管理定时记账');
                }
                q('UPDATE recurring SET active = 1 - active WHERE id = ? AND ledger_id = ?', [(int)input('id', 0), $ledgerId]);
                ph_redirect('recurring');

            case 'recurring_run':
                if (!Auth::can('recurring.manage') || !can_ledger('recurring.manage')) {
                    throw new InvalidArgumentException('没有权限管理定时记账');
                }
                $rule = one('SELECT * FROM recurring WHERE id = ? AND ledger_id = ?', [(int)input('id', 0), $ledgerId]);
                if ($rule) {
                    run_recurring_rule($rule);
                    flash('已生成一笔记录，下次执行顺延');
                }
                ph_redirect('recurring');

            case 'recurring_delete':
                if (!Auth::can('recurring.manage') || !can_ledger('recurring.manage')) {
                    throw new InvalidArgumentException('没有权限管理定时记账');
                }
                q('DELETE FROM recurring WHERE id = ? AND ledger_id = ?', [(int)input('id', 0), $ledgerId]);
                flash('规则已删除');
                ph_redirect('recurring');

            case 'notif_read_all':
                q('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now(), $uid]);
                flash('全部标为已读');
                ph_redirect('notifications');

            case 'notif_clear':
                q('DELETE FROM notifications WHERE user_id = ? AND read_at IS NOT NULL', [$uid]);
                flash('已清理已读通知');
                ph_redirect('notifications');

            case 'notif_delete':
                q('DELETE FROM notifications WHERE id = ? AND user_id = ?', [(int)input('id', 0), $uid]);
                flash('通知已删除');
                ph_redirect('notifications');

            case 'ai_save':
                if (!Auth::can('settings.manage')) {
                    throw new InvalidArgumentException('只有系统管理员可以配置 AI');
                }
                if (input('clear_key') === '1') {
                    forget_setting('deepseek_api_key', 0);
                } else {
                    $key = trim((string)($_POST['deepseek_api_key'] ?? ''));
                    if ($key !== '') {
                        set_setting('deepseek_api_key', $key, 0);
                    }
                }
                $model = (string)input('deepseek_model', 'deepseek-chat');
                if (!in_array($model, ['deepseek-chat', 'deepseek-reasoner'], true)) {
                    $model = 'deepseek-chat';
                }
                set_setting('deepseek_model', $model, 0);
                $base = trim((string)input('deepseek_base', 'https://api.deepseek.com'));
                set_setting('deepseek_base', rtrim($base !== '' ? $base : 'https://api.deepseek.com', '/'), 0);
                flash('AI 设置已保存');
                ph_redirect('settings');

            case 'ledger_create':
                $name = trim((string)input('name'));
                if ($name === '') {
                    throw new InvalidArgumentException('请填写账本名称');
                }
                $kind = input('kind') === 'team' ? 'team' : 'personal';
                $newLedger = Ledger::create($uid, $name, $kind, true);
                Ledger::switchTo($newLedger, $uid);
                flash('账本已创建，默认账户与分类已准备好');
                ph_redirect('ledgers');

            case 'ledger_switch':
                $target = (int)input('ledger_id', 0);
                if (!Ledger::switchTo($target, $uid)) {
                    throw new InvalidArgumentException('无法访问这个账本');
                }
                flash('已切换到「' . ledger_name($target) . '」');
                ph_redirect('home');

            case 'ledger_rename':
                if (!$phIsOwner) {
                    throw new InvalidArgumentException('只有账本所有者可以改名');
                }
                $name = trim((string)input('name'));
                if ($name === '') {
                    throw new InvalidArgumentException('请填写账本名称');
                }
                q('UPDATE ledgers SET name = ? WHERE id = ? AND owner_id = ?', [mb_substr($name, 0, 60), $ledgerId, $uid]);
                flash('账本名称已更新');
                ph_redirect('ledgers');

            case 'ledger_archive':
                if (!$phIsOwner) {
                    throw new InvalidArgumentException('只有账本所有者可以归档账本');
                }
                $mine = Ledger::forUser($uid);
                if (count($mine) <= 1) {
                    throw new InvalidArgumentException('至少保留一个可用账本');
                }
                $nextLedger = null;
                foreach ($mine as $item) {
                    if ((int)$item['id'] !== $ledgerId) {
                        $nextLedger = (int)$item['id'];
                        break;
                    }
                }
                q('UPDATE ledgers SET archived = 1 WHERE id = ? AND owner_id = ?', [$ledgerId, $uid]);
                if ($nextLedger) {
                    Ledger::switchTo($nextLedger, $uid);
                }
                flash('账本已归档，数据仍保留');
                ph_redirect('ledgers');

            case 'member_add':
                if (!$phIsOwner) {
                    throw new InvalidArgumentException('只有账本所有者可以管理成员');
                }
                $needle = trim((string)input('user'));
                if ($needle === '') {
                    throw new InvalidArgumentException('请填写用户名或邮箱');
                }
                $user = one('SELECT * FROM users WHERE status = 1 AND (username = ? OR (email <> "" AND email = ?)) LIMIT 1', [$needle, $needle]);
                if (!$user) {
                    throw new InvalidArgumentException('没有找到这个用户');
                }
                $target = (int)$user['id'];
                if ($target === $uid) {
                    throw new InvalidArgumentException('你已经是这个账本的所有者');
                }
                if (scalar('SELECT id FROM ledger_members WHERE ledger_id = ? AND user_id = ?', [$ledgerId, $target], null)) {
                    throw new InvalidArgumentException('该用户已经是账本成员');
                }
                $role = (string)input('role', Ledger::ROLE_VIEW);
                if (!in_array($role, [Ledger::ROLE_VIEW, Ledger::ROLE_EDIT, Ledger::ROLE_MANAGE], true)) {
                    $role = Ledger::ROLE_VIEW;
                }
                Ledger::addMember($ledgerId, $target, $role);
                notify($target, '你被加入共享账本', $phLedgerName . ' · 角色：' . Ledger::roleLabel($role), url('ledgers'), 'info');
                flash('已邀请 ' . ($user['display_name'] ?: $user['username']));
                ph_redirect('ledgers');

            case 'member_update':
                if (!$phIsOwner) {
                    throw new InvalidArgumentException('只有账本所有者可以管理成员');
                }
                $target = (int)input('user_id', 0);
                if ($target === (int)($ledger['owner_id'] ?? 0)) {
                    throw new InvalidArgumentException('账本所有者的权限不可修改');
                }
                $role = (string)input('role');
                if (!in_array($role, [Ledger::ROLE_VIEW, Ledger::ROLE_EDIT, Ledger::ROLE_MANAGE], true)) {
                    throw new InvalidArgumentException('权限值不合法');
                }
                q('UPDATE ledger_members SET role = ? WHERE ledger_id = ? AND user_id = ? AND role <> ?', [$role, $ledgerId, $target, 'owner']);
                notify($target, '账本权限已更新', $phLedgerName . ' · 新角色：' . Ledger::roleLabel($role), url('ledgers'), 'info');
                flash('成员权限已更新');
                ph_redirect('ledgers');

            case 'member_remove':
                if (!$phIsOwner) {
                    throw new InvalidArgumentException('只有账本所有者可以管理成员');
                }
                $target = (int)input('user_id', 0);
                if ($target === (int)($ledger['owner_id'] ?? 0)) {
                    throw new InvalidArgumentException('不能移除账本所有者');
                }
                Ledger::removeMember($ledgerId, $target);
                notify($target, '你已被移出共享账本', $phLedgerName, url('ledgers'), 'warn');
                flash('成员已移出账本');
                ph_redirect('ledgers');

            default:
                throw new InvalidArgumentException('未知操作');
        }
    } catch (Throwable $ex) {
        flash($ex->getMessage(), 'err');
        ph_redirect($p === 'tx' ? 'transactions' : ($p === 'edit' ? 'transactions' : $p), $phoneRedirectParams);
    }
}

/* ---------- 屏幕权限 ---------- */
$phTitle = '枕梦记账';
$phBack = '';
$phTab = '';
$phHome = false;
$phDenied = '';
$phContent = '';
$phBodyClass = '';
$phFlashError = '';

$screenPermissions = [
    'home' => 'tx.view',
    'transactions' => 'tx.view',
    'tx' => 'tx.view',
    'add' => 'tx.edit',
    'edit' => 'tx.edit',
    'reports' => 'report.view',
    'ai' => 'ai.use',
    'accounts' => 'tx.view',
    'account' => 'account.manage',
    'categories' => 'tx.view',
    'category' => 'category.manage',
    'budgets' => 'budget.manage',
    'budget' => 'budget.manage',
    'debts' => 'debt.manage',
    'debt' => 'debt.manage',
    'recurring' => 'recurring.manage',
    'recurring_rule' => 'recurring.manage',
];
if (isset($screenPermissions[$p]) && !Auth::can($screenPermissions[$p])) {
    $phDenied = '当前账号没有访问这个页面的权限。';
    $p = 'denied';
}
if ($phDenied === '') {
    $ledgerPermissionScreens = [
        'add' => 'tx.edit', 'edit' => 'tx.edit',
        'account' => 'account.manage', 'category' => 'category.manage',
        'budgets' => 'budget.manage', 'budget' => 'budget.manage',
        'debts' => 'debt.manage', 'debt' => 'debt.manage',
        'recurring' => 'recurring.manage', 'recurring_rule' => 'recurring.manage',
    ];
    if (isset($ledgerPermissionScreens[$p]) && !can_ledger($ledgerPermissionScreens[$p])) {
        $phDenied = '当前账本没有这个操作的权限。';
        $p = 'denied';
    }
}

$screenFiles = [
    'home', 'transactions', 'tx', 'add', 'edit', 'reports', 'more',
    'accounts', 'account', 'categories', 'category', 'budgets', 'budget',
    'debts', 'debt', 'recurring', 'recurring_rule', 'notifications',
    'ai', 'settings', 'ledgers', 'denied',
];
if (!in_array($p, $screenFiles, true)) {
    $p = 'home';
}

$titles = [
    'home' => '概览',
    'transactions' => '流水',
    'tx' => '账目详情',
    'add' => '记一笔',
    'edit' => '编辑账目',
    'reports' => '报表',
    'more' => '我的',
    'accounts' => '账户',
    'account' => '账户',
    'categories' => '分类',
    'category' => '分类',
    'budgets' => '年度计划',
    'budget' => '年度计划',
    'debts' => '待收待支',
    'debt' => '待收待支',
    'recurring' => '定时记账',
    'recurring_rule' => '定时记账',
    'notifications' => '通知',
    'ai' => 'AI 助手',
    'settings' => '设置',
    'ledgers' => '账本与团队',
    'denied' => '无法访问',
];
$phTitle = $titles[$p] ?? '枕梦记账';

if ($p === 'home') {
    $phHome = true;
    $phTab = 'home';
} elseif (in_array($p, ['transactions', 'tx', 'add', 'edit'], true)) {
    $phTab = $p === 'transactions' ? 'transactions' : '';
} elseif ($p === 'reports') {
    $phTab = 'reports';
} elseif (in_array($p, ['more', 'settings', 'ledgers', 'notifications'], true)) {
    $phTab = 'more';
} elseif ($p === 'ai') {
    $phTab = '';
}

$backMap = [
    'transactions' => ph_url('home'),
    'tx' => ph_url('transactions'),
    'add' => ph_url('home'),
    'edit' => ph_url('transactions'),
    'reports' => ph_url('home'),
    'more' => ph_url('home'),
    'accounts' => ph_url('more'),
    'account' => ph_url('accounts'),
    'categories' => ph_url('more'),
    'category' => ph_url('categories'),
    'budgets' => ph_url('more'),
    'budget' => ph_url('budgets'),
    'debts' => ph_url('more'),
    'debt' => ph_url('debts'),
    'recurring' => ph_url('more'),
    'recurring_rule' => ph_url('recurring'),
    'notifications' => ph_url('more'),
    'ai' => ph_url('more'),
    'settings' => ph_url('more'),
    'ledgers' => ph_url('more'),
    'denied' => ph_url('home'),
];
$phBack = $backMap[$p] ?? '';

/* ---------- 各屏幕数据 ---------- */
switch ($p) {
    case 'home':
        $accounts = account_balances($uid);
        $assets = 0.0;
        foreach ($accounts as $account) {
            $assets += (float)$account['balance'];
        }
        $monthStart = date('Y-m-01 00:00:00');
        $monthEnd = date('Y-m-t 23:59:59');
        $monthTotals = period_totals($uid, $monthStart, $monthEnd);
        $prevStart = date('Y-m-01 00:00:00', strtotime('-1 month'));
        $prevEnd = date('Y-m-t 23:59:59', strtotime('-1 month'));
        $prevTotals = period_totals($uid, $prevStart, $prevEnd);
        $plan = budget_progress($uid, (int)date('Y'));
        $debts = debt_summary($uid);
        $breakdown = category_breakdown($uid, 'expense', $monthStart, $monthEnd);
        $recent = fetch_transactions($uid, parse_tx_filters(['period' => 'all']), 5, 0);
        $ledgers = Ledger::forUser($uid);
        $monthLabel = date('n 月');
        $greeting = (int)date('G') < 6 ? '夜深了' : ((int)date('G') < 12 ? '早上好' : ((int)date('G') < 18 ? '下午好' : '晚上好'));
        break;

    case 'transactions':
        $filters = parse_tx_filters($_GET);
        $offset = max(0, (int)($_GET['offset'] ?? 0));
        $perPage = 60;
        $rows = fetch_transactions($uid, $filters, $perPage, $offset);
        $total = count_transactions($uid, $filters);
        $totals = period_totals($uid, $filters['start'], $filters['end'], [
            'type' => $filters['type'],
            'account_id' => $filters['account_id'],
            'category_id' => $filters['category_id'],
            'keyword' => $filters['keyword'],
        ]);
        $accounts = account_balances($uid, true);
        $expenseCategories = category_tree($uid, 'expense');
        $incomeCategories = category_tree($uid, 'income');
        $groups = [];
        $dayTotals = [];
        foreach ($rows as $row) {
            $day = substr((string)$row['occurred_at'], 0, 10);
            $groups[$day][] = $row;
            if (!isset($dayTotals[$day])) {
                $dayTotals[$day] = ['income' => 0.0, 'expense' => 0.0];
            }
            if ($row['type'] === 'income') {
                $dayTotals[$day]['income'] += (float)$row['amount'];
            } elseif ($row['type'] === 'expense') {
                $dayTotals[$day]['expense'] += (float)$row['amount'];
            } else {
                $dayTotals[$day]['expense'] += (float)$row['fee'];
            }
        }
        $hasMore = $offset + count($rows) < $total;
        $periodLabels = [
            'today' => '今天', 'yesterday' => '昨天', 'week' => '本周', 'month' => '本月',
            'last_month' => '上月', 'year' => '今年', 'last_year' => '去年', 'all' => '全部', 'custom' => '区间',
        ];
        $filterLabel = $periodLabels[$filters['period']] ?? '本月';
        $filterQuery = $_GET;
        unset($filterQuery['p'], $filterQuery['offset']);
        break;

    case 'tx':
        $txId = (int)($_GET['id'] ?? 0);
        $tx = one("SELECT t.*, a.name AS account_name, ta.name AS to_account_name,
                          c.name AS category_name, c.icon AS category_icon,
                          l.name AS ledger_name
                   FROM transactions t
                   LEFT JOIN accounts a ON a.id = t.account_id
                   LEFT JOIN accounts ta ON ta.id = t.to_account_id
                   LEFT JOIN categories c ON c.id = t.category_id
                   LEFT JOIN ledgers l ON l.id = t.ledger_id
                   WHERE t.id = ? AND t.ledger_id = ?", [$txId, $ledgerId]);
        if (!$tx) {
            flash('这笔记录不存在或已被删除', 'err');
            ph_redirect('transactions');
        }
        $attachments = Attachments::forTransaction($txId, $uid);
        $phBack = ph_url('transactions');
        break;

    case 'add':
    case 'edit':
        $txId = (int)input('id', 0);
        $tx = null;
        if ($p === 'edit' || $txId > 0) {
            if ($txId <= 0) {
                flash('记录不存在', 'err');
                ph_redirect('transactions');
            }
            $tx = one("SELECT t.*, a.name AS account_name, ta.name AS to_account_name, c.name AS category_name
                       FROM transactions t
                       LEFT JOIN accounts a ON a.id = t.account_id
                       LEFT JOIN accounts ta ON ta.id = t.to_account_id
                       LEFT JOIN categories c ON c.id = t.category_id
                       WHERE t.id = ? AND t.ledger_id = ?", [$txId, $ledgerId]);
            if (!$tx) {
                flash('记录不存在', 'err');
                ph_redirect('transactions');
            }
            if (!can_ledger('tx.edit')) {
                $phDenied = '当前账本没有记账权限。';
                $p = 'denied';
                break;
            }
        }
        $accounts = account_balances($uid);
        if (!$accounts) {
            $accounts = all('SELECT * FROM accounts WHERE ledger_id = ? AND archived = 0 ORDER BY sort, id', [$ledgerId]);
        }
        $expenseCategories = category_tree($uid, 'expense');
        $incomeCategories = category_tree($uid, 'income');
        $attachments = $tx ? Attachments::forTransaction($txId, $uid) : [];
        $formType = $tx['type'] ?? input('type', 'expense');
        if (!in_array($formType, ['expense', 'income', 'transfer'], true)) {
            $formType = 'expense';
        }
        $formAccount = (int)($tx['account_id'] ?? ($accounts[0]['id'] ?? 0));
        $formToAccount = (int)($tx['to_account_id'] ?? 0);
        $formCategory = (int)($tx['category_id'] ?? 0);
        $formAmount = $tx ? ph_money_value($tx['amount']) : '';
        $formFee = $tx ? ph_money_value($tx['fee']) : '';
        $formDate = ph_datetime_value($tx['occurred_at'] ?? null);
        $formNote = (string)($tx['note'] ?? '');
        $formReturn = (string)input('return', $tx ? ph_url('tx', ['id' => $txId]) : ph_url('home'));
        if ($p === 'edit') {
            $phBack = ph_url('tx', ['id' => $txId]);
        }
        break;

    case 'reports':
        $ym = (string)input('ym', date('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $ym)) {
            $ym = date('Y-m');
        }
        [$reportStart, $reportEnd] = month_range($ym);
        $reportYear = (int)substr($ym, 0, 4);
        $reportTotals = period_totals($uid, $reportStart, $reportEnd);
        $prevYm = date('Y-m', strtotime($ym . '-01 -1 month'));
        [$prevStart, $prevEnd] = month_range($prevYm);
        $prevTotals = period_totals($uid, $prevStart, $prevEnd);
        $reportBreakdown = category_breakdown($uid, 'expense', $reportStart, $reportEnd);
        $reportIncomeBreakdown = category_breakdown($uid, 'income', $reportStart, $reportEnd);
        $series = monthly_series($uid, $reportYear);
        $maxSeries = 0.0;
        foreach ($series as $item) {
            $maxSeries = max($maxSeries, (float)$item['income'], (float)$item['expense']);
        }
        $topCategories = array_slice($reportBreakdown, 0, 5);
        $reportLabel = date('Y 年 n 月', strtotime($ym . '-01'));
        $prevReportLabel = date('Y 年 n 月', strtotime($prevYm . '-01'));
        $todayYm = date('Y-m');
        $canGoNext = $ym < $todayYm;
        $exportUrl = ph_root() . 'index.php?' . http_build_query(['r' => 'export', 'what' => 'report', 'mode' => 'month', 'month' => $ym]);
        break;

    case 'accounts':
        $accounts = account_balances($uid, true);
        $assets = 0.0;
        $activeAccounts = [];
        $archivedAccounts = [];
        foreach ($accounts as $account) {
            if ((int)$account['archived'] === 1) {
                $archivedAccounts[] = $account;
            } else {
                $activeAccounts[] = $account;
                $assets += (float)$account['balance'];
            }
        }
        break;

    case 'account':
        $accountId = (int)input('id', 0);
        $account = null;
        if ($accountId > 0) {
            $account = one('SELECT * FROM accounts WHERE id = ? AND ledger_id = ?', [$accountId, $ledgerId]);
            if (!$account) {
                flash('账户不存在', 'err');
                ph_redirect('accounts');
            }
        }
        $accountTypes = [
            'cash' => '现金', 'bank' => '银行卡', 'alipay' => '支付宝', 'wechat' => '微信',
            'credit' => '信用账户', 'investment' => '投资账户', 'other' => '其他',
        ];
        $accountForm = $account ?: ['name' => '', 'type' => 'cash', 'initial_balance' => '0', 'note' => '', 'sort' => 0, 'archived' => 0];
        break;

    case 'categories':
        $expenseCategories = category_tree($uid, 'expense');
        $incomeCategories = category_tree($uid, 'income');
        $categoryUsage = [];
        foreach (all('SELECT category_id, COUNT(*) c FROM transactions WHERE ledger_id = ? AND category_id IS NOT NULL GROUP BY category_id', [$ledgerId]) as $row) {
            $categoryUsage[(int)$row['category_id']] = (int)$row['c'];
        }
        $categoryTab = input('type') === 'income' ? 'income' : 'expense';
        break;

    case 'category':
        $categoryId = (int)input('id', 0);
        $category = null;
        if ($categoryId > 0) {
            $category = one('SELECT * FROM categories WHERE id = ? AND ledger_id = ?', [$categoryId, $ledgerId]);
            if (!$category) {
                flash('分类不存在', 'err');
                ph_redirect('categories');
            }
        }
        $categoryForm = $category ?: [
            'name' => '', 'type' => input('type') === 'income' ? 'income' : 'expense',
            'parent_id' => (int)input('parent_id', 0), 'icon' => '', 'sort' => 0,
        ];
        if ($category) {
            $categoryForm['parent_id'] = (int)$category['parent_id'];
        }
        $categoryType = $categoryForm['type'] === 'income' ? 'income' : 'expense';
        $parentCategories = category_tree($uid, $categoryType);
        $excludeIds = $categoryId > 0 ? category_with_children($uid, $categoryId) : [];
        break;

    case 'budgets':
        $year = (int)input('year', (int)date('Y'));
        if ($year < 2000 || $year > 2100) {
            $year = (int)date('Y');
        }
        $budgetItems = all('SELECT b.*, c.name AS category_name FROM budgets b LEFT JOIN categories c ON c.id = b.category_id
                            WHERE b.ledger_id = ? AND b.year = ? ORDER BY b.type, b.id', [$ledgerId, $year]);
        $budgetPlan = budget_progress($uid, $year);
        foreach ($budgetItems as &$budgetItem) {
            $actual = $budgetItem['category_id'] ? category_actual($uid, (int)$budgetItem['category_id'], (string)$budgetItem['type'], $year) : null;
            $budgetItem['actual'] = $actual;
            $budgetItem['percent'] = ((float)$budgetItem['amount'] > 0 && $actual !== null) ? round($actual / (float)$budgetItem['amount'] * 100, 1) : null;
        }
        unset($budgetItem);
        break;

    case 'budget':
        $budgetId = (int)input('id', 0);
        $budget = null;
        if ($budgetId > 0) {
            $budget = one('SELECT * FROM budgets WHERE id = ? AND ledger_id = ?', [$budgetId, $ledgerId]);
            if (!$budget) {
                flash('计划不存在', 'err');
                ph_redirect('budgets');
            }
        }
        $budgetYear = (int)($budget['year'] ?? input('year', (int)date('Y')));
        $budgetForm = $budget ?: ['type' => 'expense', 'category_id' => 0, 'amount' => '', 'note' => '', 'year' => $budgetYear];
        $budgetExpenseCats = category_tree($uid, 'expense');
        $budgetIncomeCats = category_tree($uid, 'income');
        break;

    case 'debts':
        $debtSummary = debt_summary($uid);
        $debtClosed = all("SELECT * FROM debts WHERE ledger_id = ? AND status = 'done' ORDER BY done_at DESC LIMIT 60", [$ledgerId]);
        $debtTab = input('tab') === 'done' ? 'done' : 'open';
        break;

    case 'debt':
        $debtId = (int)input('id', 0);
        $debt = null;
        if ($debtId > 0) {
            $debt = one('SELECT * FROM debts WHERE id = ? AND ledger_id = ?', [$debtId, $ledgerId]);
            if (!$debt) {
                flash('记录不存在', 'err');
                ph_redirect('debts');
            }
        }
        $debtForm = $debt ?: ['direction' => 'in', 'counterparty' => '', 'amount' => '', 'due_date' => '', 'note' => ''];
        $debtTab = $debt && $debt['status'] === 'done' ? 'done' : 'open';
        break;

    case 'recurring':
        $recurringRules = all('SELECT r.*, a.name AS account_name, ta.name AS to_account_name, c.name AS category_name
                              FROM recurring r
                              LEFT JOIN accounts a ON a.id = r.account_id
                              LEFT JOIN accounts ta ON ta.id = r.to_account_id
                              LEFT JOIN categories c ON c.id = r.category_id
                              WHERE r.ledger_id = ? ORDER BY r.active DESC, r.next_run ASC, r.id DESC', [$ledgerId]);
        break;

    case 'recurring_rule':
        $ruleId = (int)input('id', 0);
        $rule = null;
        if ($ruleId > 0) {
            $rule = one('SELECT * FROM recurring WHERE id = ? AND ledger_id = ?', [$ruleId, $ledgerId]);
            if (!$rule) {
                flash('规则不存在', 'err');
                ph_redirect('recurring');
            }
        }
        $accounts = account_balances($uid);
        if (!$accounts) {
            $accounts = all('SELECT * FROM accounts WHERE ledger_id = ? AND archived = 0 ORDER BY sort, id', [$ledgerId]);
        }
        $expenseCategories = category_tree($uid, 'expense');
        $incomeCategories = category_tree($uid, 'income');
        $ruleForm = $rule ?: [
            'name' => '', 'type' => 'expense', 'account_id' => (int)($accounts[0]['id'] ?? 0),
            'to_account_id' => 0, 'category_id' => 0, 'amount' => '', 'note' => '',
            'freq' => 'monthly', 'interval_num' => 1, 'next_run' => date('Y-m-d'), 'active' => 1,
        ];
        $ruleType = in_array($ruleForm['type'], ['income', 'expense', 'transfer'], true) ? $ruleForm['type'] : 'expense';
        break;

    case 'notifications':
        $notifications = all('SELECT * FROM notifications WHERE user_id = ? ORDER BY (read_at IS NULL) DESC, id DESC LIMIT 80', [$uid]);
        break;

    case 'ai':
        $aiConfigured = Ai::configured($uid);
        $aiModel = Ai::model($uid);
        $aiHistory = all('SELECT role, content, created_at FROM ai_messages WHERE user_id = ? ORDER BY id DESC LIMIT 20', [$uid]);
        $aiHistory = array_reverse($aiHistory);
        break;

    case 'settings':
        $canSettings = Auth::can('settings.manage');
        $aiConfigured = Ai::configured($uid);
        $aiModel = Ai::model($uid);
        $aiBase = (string)setting('deepseek_base', 'https://api.deepseek.com', 0);
        $rawKey = (string)setting('deepseek_api_key', '', 0);
        $maskedKey = $rawKey === '' ? '' : (strlen($rawKey) > 10 ? substr($rawKey, 0, 5) . '••••' . substr($rawKey, -4) : '••••');
        break;

    case 'ledgers':
        $ledgers = Ledger::forUser($uid);
        $ledgerMembers = [];
        if ($phIsOwner) {
            $ledgerMembers = all('SELECT m.*, u.username, u.display_name, u.email FROM ledger_members m
                                  JOIN users u ON u.id = m.user_id
                                  WHERE m.ledger_id = ? AND m.user_id <> ?
                                  ORDER BY FIELD(m.role, "manager", "editor", "viewer"), m.id', [$ledgerId, (int)($ledger['owner_id'] ?? 0)]);
        }
        break;

    case 'more':
        $ledgers = Ledger::forUser($uid);
        $accounts = account_balances($uid);
        break;

    case 'denied':
        if ($phDenied === '') {
            $phDenied = '这个页面暂时无法访问。';
        }
        break;
}

$phViewMap = [
    'tx' => 'tx_detail',
    'add' => 'tx_form',
    'edit' => 'tx_form',
    'account' => 'account_form',
    'category' => 'category_form',
    'budget' => 'budget_form',
    'debt' => 'debt_form',
    'recurring_rule' => 'recurring_form',
];
$phView = $phViewMap[$p] ?? $p;
$phViewFile = APP_ROOT . '/app/views/phone/' . $phView . '.php';
if (!is_file($phViewFile)) {
    $phViewFile = APP_ROOT . '/app/views/phone/denied.php';
}
$phBodyClass = 'ph-page-' . $p;
ob_start();
require $phViewFile;
$phContent = (string)ob_get_clean();
require APP_ROOT . '/app/views/phone/layout.php';

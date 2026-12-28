<?php
declare(strict_types=1);

/** 手机 App 视图小工具（仅在 /phone 内使用） */

function ph_weekday(string $date): string
{
    $names = ['日', '一', '二', '三', '四', '五', '六'];
    $ts = strtotime($date);
    return $ts ? '周' . $names[(int)date('w', $ts)] : '';
}

function ph_date_label(string $date): string
{
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    if ($date === $today) {
        return '今天';
    }
    if ($date === $yesterday) {
        return '昨天';
    }
    $ts = strtotime($date);
    return $ts ? date('n月j日', $ts) . ' ' . ph_weekday($date) : $date;
}

function ph_short_date(string $datetime): string
{
    $ts = strtotime($datetime);
    if (!$ts) {
        return '';
    }
    return date('m-d H:i', $ts);
}

function ph_avatar_text(string $name): string
{
    $name = trim($name);
    return $name === '' ? '枕' : mb_substr($name, 0, 1);
}

function ph_role_label(string $role): string
{
    return match ($role) {
        'owner' => '所有者',
        'manager' => '管理员',
        'editor' => '记账成员',
        'viewer' => '只读成员',
        default => '成员',
    };
}

function ph_account_type_label(string $type): string
{
    return match ($type) {
        'cash' => '现金',
        'bank' => '银行卡',
        'alipay' => '支付宝',
        'wechat' => '微信',
        'credit' => '信用账户',
        'investment' => '投资账户',
        default => '其他',
    };
}

function ph_tx_title(array $t): string
{
    if ($t['type'] === 'transfer') {
        return '转账至 ' . ($t['to_account_name'] ?: '账户');
    }
    if (!empty($t['category_name'])) {
        return (string)$t['category_name'];
    }
    return $t['type'] === 'income' ? '收入' : '支出';
}

function ph_tx_amount(array $t, string $sym = '¥'): string
{
    $sign = $t['type'] === 'income' ? '+' : ($t['type'] === 'expense' ? '-' : '');
    return $sign . $sym . money($t['amount']);
}

/** 一条流水；$showDate 用于首页/搜索结果 */
function ph_tx_row(array $t, string $sym = '¥', bool $showDate = false): string
{
    $title = ph_tx_title($t);
    $meta = [];
    if ($showDate) {
        $meta[] = ph_short_date((string)$t['occurred_at']);
    }
    $meta[] = (string)($t['account_name'] ?: '账户');
    if ($t['type'] === 'transfer' && !empty($t['to_account_name'])) {
        $meta[] = '→ ' . $t['to_account_name'];
    }
    $badge = $t['type'] === 'transfer' ? '转' : mb_substr((string)($t['category_name'] ?: ($t['type'] === 'income' ? '收' : '支')), 0, 1);
    $amountClass = $t['type'] === 'income' ? 'is-income' : ($t['type'] === 'expense' ? 'is-expense' : 'is-transfer');
    ob_start();
    ?>
    <a class="ph-tx" href="<?= e(ph_url('tx', ['id' => (int)$t['id']])) ?>">
        <span class="ph-tx-avatar"><?= e($badge) ?></span>
        <span class="ph-tx-main">
            <span class="ph-tx-title"><?= e($title) ?></span>
            <span class="ph-tx-meta"><?= e(implode(' · ', $meta)) ?><?php if ((int)($t['attachment_count'] ?? 0) > 0): ?> <span class="ph-clip"><?= icon('paperclip', 11) ?></span><?php endif; ?></span>
        </span>
        <span class="ph-tx-amount <?= e($amountClass) ?>"><?= e(ph_tx_amount($t, $sym)) ?></span>
    </a>
    <?php
    return (string)ob_get_clean();
}

function ph_progress_bar(float $percent): string
{
    $p = max(0, min(100, $percent));
    return '<span class="ph-bar"><i style="width:' . e((string)$p) . '%"></i></span>';
}

/** 把根路径链接变成 /phone 可用链接（通知里保存的是 index.php?r=...） */
function ph_link(string $link): string
{
    if ($link === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $link)) {
        return $link;
    }
    if (str_starts_with($link, 'index.php')) {
        $query = [];
        $queryString = (string)parse_url($link, PHP_URL_QUERY);
        if ($queryString !== '') {
            parse_str($queryString, $query);
        }
        $route = (string)($query['r'] ?? '');
        $map = [
            'dashboard' => 'home', 'transactions' => 'transactions', 'receipt' => 'tx',
            'ledgers' => 'ledgers', 'accounts' => 'accounts', 'categories' => 'categories',
            'budgets' => 'budgets', 'debts' => 'debts', 'recurring' => 'recurring', 'reports' => 'reports',
            'notifications' => 'notifications', 'ai' => 'ai', 'settings' => 'settings', 'profile' => 'settings',
        ];
        if (isset($map[$route])) {
            $params = [];
            if ($route === 'receipt' && isset($query['id'])) {
                $params['id'] = (int)$query['id'];
            }
            if ($route === 'reports' && isset($query['month'])) {
                $params['ym'] = (string)$query['month'];
            }
            return ph_url($map[$route], $params);
        }
        return ph_root() . ltrim($link, '/');
    }
    return $link;
}

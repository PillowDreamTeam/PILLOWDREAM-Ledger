<?php
declare(strict_types=1);

/**
 * 账本与团队权限。
 *
 * 数据隔离以账本为单位：accounts / categories / transactions 等表都带 ledger_id，
 * 团队成员通过 ledger_members 获得 viewer / editor / manager 角色。
 */
class Ledger
{
    public const ROLE_VIEW = 'viewer';
    public const ROLE_EDIT = 'editor';
    public const ROLE_MANAGE = 'manager';

    private static array $override = [];
    private static array $roleCache = [];
    private static array $ledgerCache = [];
    private static array $forUserCache = [];

    public static function roleLabels(): array
    {
        return [
            self::ROLE_VIEW => '只读',
            self::ROLE_EDIT => '可记账',
            self::ROLE_MANAGE => '可管理',
            'owner' => '所有者',
        ];
    }

    public static function roleLabel(string $role): string
    {
        return self::roleLabels()[$role] ?? $role;
    }

    /** 当前请求使用的账本；没有则自动创建默认账本 */
    public static function activeId(?int $userId = null): int
    {
        $uid = $userId ?? (int)Auth::id();
        if ($uid <= 0) {
            return 0;
        }
        if (isset(self::$override[$uid])) {
            return (int)self::$override[$uid];
        }
        if ($uid === (int)Auth::id() && !empty($_SESSION['ledger_id'])) {
            $sid = (int)$_SESSION['ledger_id'];
            if (self::role($sid, $uid) !== null) {
                return $sid;
            }
        }
        $first = self::forUser($uid)[0] ?? null;
        if ($first) {
            $id = (int)$first['id'];
            if ($uid === (int)Auth::id()) {
                $_SESSION['ledger_id'] = $id;
            }
            return $id;
        }
        $id = self::create($uid, '我的账本', 'personal', true);
        if ($uid === (int)Auth::id()) {
            $_SESSION['ledger_id'] = $id;
        }
        return $id;
    }

    /** cron / 报表任务里临时切换某个用户的上下文 */
    public static function useFor(int $userId, int $ledgerId): void
    {
        self::$override[$userId] = $ledgerId;
    }

    public static function clearOverride(?int $userId = null): void
    {
        if ($userId === null) {
            self::$override = [];
        } else {
            unset(self::$override[$userId]);
        }
    }

    public static function switchTo(int $ledgerId, int $userId): bool
    {
        if (!self::can($ledgerId, $userId, self::ROLE_VIEW)) {
            return false;
        }
        $_SESSION['ledger_id'] = $ledgerId;
        unset(self::$override[$userId]);
        return true;
    }

    /** 某用户可访问的账本（含自己的角色与成员数） */
    public static function forUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        if (isset(self::$forUserCache[$userId])) {
            return self::$forUserCache[$userId];
        }
        return self::$forUserCache[$userId] = all(
            "SELECT l.*,
                    CASE WHEN l.owner_id = ? THEN 'owner' ELSE COALESCE(lm.role, 'viewer') END AS my_role,
                    (SELECT COUNT(*) FROM ledger_members m2 WHERE m2.ledger_id = l.id) AS member_count
             FROM ledgers l
             LEFT JOIN ledger_members lm ON lm.ledger_id = l.id AND lm.user_id = ?
             WHERE l.archived = 0 AND (l.owner_id = ? OR lm.user_id IS NOT NULL)
             ORDER BY (l.owner_id = ?) DESC, l.id ASC",
            [$userId, $userId, $userId, $userId]
        );
    }

    public static function find(int $ledgerId): ?array
    {
        if (array_key_exists($ledgerId, self::$ledgerCache)) {
            return self::$ledgerCache[$ledgerId];
        }
        $row = one('SELECT * FROM ledgers WHERE id = ?', [$ledgerId]);
        self::$ledgerCache[$ledgerId] = $row;
        return $row;
    }

    /** 角色：owner / manager / editor / viewer；无权返回 null */
    public static function role(int $ledgerId, int $userId): ?string
    {
        if ($ledgerId <= 0 || $userId <= 0) {
            return null;
        }
        $key = $ledgerId . ':' . $userId;
        if (array_key_exists($key, self::$roleCache)) {
            return self::$roleCache[$key];
        }
        $ledger = self::find($ledgerId);
        if (!$ledger || (int)$ledger['archived'] === 1) {
            self::$roleCache[$key] = null;
            return null;
        }
        if ((int)$ledger['owner_id'] === $userId) {
            self::$roleCache[$key] = 'owner';
            return 'owner';
        }
        $role = scalar('SELECT role FROM ledger_members WHERE ledger_id = ? AND user_id = ?', [$ledgerId, $userId], null);
        if (!in_array($role, [self::ROLE_VIEW, self::ROLE_EDIT, self::ROLE_MANAGE], true)) {
            $role = null;
        }
        self::$roleCache[$key] = $role;
        return $role;
    }

    public static function isOwner(int $ledgerId, int $userId): bool
    {
        return self::role($ledgerId, $userId) === 'owner';
    }

    public static function level(string $role): int
    {
        return match ($role) {
            'owner', self::ROLE_MANAGE => 3,
            self::ROLE_EDIT => 2,
            self::ROLE_VIEW => 1,
            default => 0,
        };
    }

    public static function can(int $ledgerId, int $userId, string $need = self::ROLE_VIEW): bool
    {
        $role = self::role($ledgerId, $userId);
        return $role !== null && self::level($role) >= self::level($need);
    }

    public static function canActive(int $userId, string $need = self::ROLE_VIEW): bool
    {
        return self::can(self::activeId($userId), $userId, $need);
    }

    /** 当前账本权限不足时抛出可读异常 */
    public static function assert(int $ledgerId, int $userId, string $need = self::ROLE_VIEW): void
    {
        if (!self::can($ledgerId, $userId, $need)) {
            throw new InvalidArgumentException('当前账本没有该操作权限');
        }
    }

    /** 按流水 id 判断是否有权限（附件读取用） */
    public static function roleForTransaction(int $txId, int $userId): ?string
    {
        $ledgerId = (int)scalar('SELECT ledger_id FROM transactions WHERE id = ?', [$txId], 0);
        return self::role($ledgerId, $userId);
    }

    /** 创建账本，并按需生成默认账户与分类 */
    public static function create(int $userId, string $name, string $kind = 'personal', bool $seed = true): int
    {
        $name = mb_substr(trim($name), 0, 60);
        if ($name === '') {
            $name = '我的账本';
        }
        $kind = $kind === 'team' ? 'team' : 'personal';
        q('INSERT INTO ledgers (name, owner_id, kind, currency, note, archived, created_at) VALUES (?,?,?,?,?,0,?)',
            [$name, $userId, $kind, 'CNY', '', now()]);
        $lid = (int)db()->lastInsertId();
        q('INSERT INTO ledger_members (ledger_id, user_id, role, created_at) VALUES (?,?,?,?)',
            [$lid, $userId, 'owner', now()]);
        unset(self::$ledgerCache[$lid]);
        unset(self::$forUserCache[$userId]);
        if ($seed) {
            seed_ledger_data($lid, $userId);
        }
        return $lid;
    }

    /** 所有者/管理员可看的成员列表 */
    public static function members(int $ledgerId): array
    {
        return all(
            "SELECT lm.id AS member_id, lm.role, lm.created_at AS joined_at,
                    u.id, u.username, u.display_name, u.email, u.status, u.role_id,
                    r.name AS site_role
             FROM ledger_members lm
             JOIN users u ON u.id = lm.user_id
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE lm.ledger_id = ?
             ORDER BY (lm.role = 'owner') DESC, lm.id ASC",
            [$ledgerId]
        );
    }

    public static function memberCount(int $ledgerId): int
    {
        return (int)scalar('SELECT COUNT(*) FROM ledger_members WHERE ledger_id = ?', [$ledgerId], 0);
    }

    public static function addMember(int $ledgerId, int $userId, string $role): void
    {
        $role = in_array($role, [self::ROLE_VIEW, self::ROLE_EDIT, self::ROLE_MANAGE], true) ? $role : self::ROLE_VIEW;
        q('INSERT INTO ledger_members (ledger_id, user_id, role, created_at) VALUES (?,?,?,?)
           ON DUPLICATE KEY UPDATE role = VALUES(role)',
            [$ledgerId, $userId, $role, now()]);
        unset(self::$roleCache[$ledgerId . ':' . $userId]);
        self::$forUserCache = [];
    }

    public static function removeMember(int $ledgerId, int $userId): void
    {
        q('DELETE FROM ledger_members WHERE ledger_id = ? AND user_id = ? AND role <> ?', [$ledgerId, $userId, 'owner']);
        unset(self::$roleCache[$ledgerId . ':' . $userId]);
        self::$forUserCache = [];
    }
}

/** 业务查询统一走当前账本 */
function ledger_id(?int $userId = null): int
{
    return Ledger::activeId($userId);
}

function ledger_name(?int $ledgerId = null): string
{
    $ledger = Ledger::find($ledgerId ?? ledger_id());
    return (string)($ledger['name'] ?? '账本');
}

function ledger_role(?int $ledgerId = null, ?int $userId = null): string
{
    return (string)(Ledger::role($ledgerId ?? ledger_id(), $userId ?? (int)Auth::id()) ?? '');
}

function can_ledger(string $permission, string $need = Ledger::ROLE_EDIT): bool
{
    if (!Auth::can($permission)) {
        return false;
    }
    $uid = (int)Auth::id();
    return Ledger::can(ledger_id($uid), $uid, $need);
}

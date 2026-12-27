<?php
/** 账本与团队：创建账本、切换、共享成员与权限 */
$uid = (int)Auth::id();
$me = Auth::user();
$activeId = Ledger::activeId($uid);
$active = Ledger::find($activeId);
$isOwner = Ledger::isOwner($activeId, $uid);
$myRole = Ledger::role($activeId, $uid) ?? '';
$action = (string)input('action');

if (is_post()) {
    verify_csrf();
    try {
        if ($action === 'create') {
            $name = trim((string)input('name'));
            if ($name === '') {
                throw new InvalidArgumentException('请填写账本名称');
            }
            $kind = input('kind') === 'team' ? 'team' : 'personal';
            $newId = Ledger::create($uid, $name, $kind, true);
            Ledger::switchTo($newId, $uid);
            flash('账本已创建，默认账户与分类已准备好');
            redirect(url('ledgers'));
        }

        if ($action === 'rename') {
            if (!$isOwner) {
                throw new InvalidArgumentException('只有账本所有者可以改名');
            }
            $name = trim((string)input('name'));
            if ($name === '') {
                throw new InvalidArgumentException('请填写账本名称');
            }
            q('UPDATE ledgers SET name = ? WHERE id = ? AND owner_id = ?', [mb_substr($name, 0, 60), $activeId, $uid]);
            flash('账本名称已更新');
            redirect(url('ledgers'));
        }

        if ($action === 'archive') {
            if (!$isOwner) {
                throw new InvalidArgumentException('只有账本所有者可以归档账本');
            }
            $mine = Ledger::forUser($uid);
            if (count($mine) <= 1) {
                throw new InvalidArgumentException('至少保留一个可用账本，无法归档当前账本');
            }
            $next = null;
            foreach ($mine as $l) {
                if ((int)$l['id'] !== $activeId) {
                    $next = (int)$l['id'];
                    break;
                }
            }
            q('UPDATE ledgers SET archived = 1 WHERE id = ? AND owner_id = ?', [$activeId, $uid]);
            if ($next) {
                Ledger::switchTo($next, $uid);
            }
            flash('账本已归档，数据仍保留在数据库中');
            redirect(url('ledgers'));
        }

        if (in_array($action, ['member_add', 'member_update', 'member_remove'], true) && !$isOwner) {
            throw new InvalidArgumentException('只有账本所有者可以管理团队成员');
        }

        if ($action === 'member_add') {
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
            if (scalar('SELECT id FROM ledger_members WHERE ledger_id = ? AND user_id = ?', [$activeId, $target], null)) {
                throw new InvalidArgumentException('该用户已经是账本成员，可直接在下方调整权限');
            }
            $role = (string)input('role', Ledger::ROLE_VIEW);
            Ledger::addMember($activeId, $target, $role);
            notify($target, '你被加入共享账本', $active['name'] . ' · 角色：' . Ledger::roleLabel($role), url('ledgers'), 'info');
            flash('已邀请 ' . ($user['display_name'] ?: $user['username']) . '，权限为「' . Ledger::roleLabel($role) . '」');
            redirect(url('ledgers'));
        }

        if ($action === 'member_update') {
            $target = (int)input('user_id');
            if ($target === (int)$active['owner_id']) {
                throw new InvalidArgumentException('账本所有者的权限不可修改');
            }
            $role = (string)input('role');
            if (!in_array($role, [Ledger::ROLE_VIEW, Ledger::ROLE_EDIT, Ledger::ROLE_MANAGE], true)) {
                throw new InvalidArgumentException('权限值不合法');
            }
            q('UPDATE ledger_members SET role = ? WHERE ledger_id = ? AND user_id = ? AND role <> ?', [$role, $activeId, $target, 'owner']);
            notify($target, '账本权限已更新', $active['name'] . ' · 新角色：' . Ledger::roleLabel($role), url('ledgers'), 'info');
            flash('成员权限已更新为「' . Ledger::roleLabel($role) . '」');
            redirect(url('ledgers'));
        }

        if ($action === 'member_remove') {
            $target = (int)input('user_id');
            if ($target === (int)$active['owner_id']) {
                throw new InvalidArgumentException('不能移除账本所有者');
            }
            Ledger::removeMember($activeId, $target);
            notify($target, '你已被移出共享账本', $active['name'], url('ledgers'), 'warn');
            flash('成员已移出账本，历史数据保留在账本内');
            redirect(url('ledgers'));
        }

        if ($action === 'switch') {
            $target = (int)input('ledger_id');
            if (!Ledger::switchTo($target, $uid)) {
                throw new InvalidArgumentException('无法访问该账本');
            }
            flash('已切换到「' . ledger_name($target) . '」');
            redirect(url('ledgers'));
        }
    } catch (Throwable $ex) {
        flash($ex->getMessage(), 'err');
        redirect(url('ledgers'));
    }
}

$ledgers = Ledger::forUser($uid);
$members = Ledger::members($activeId);
$roleLabels = Ledger::roleLabels();
$memberCounts = [];
foreach ($ledgers as $l) {
    $memberCounts[(int)$l['id']] = (int)$l['member_count'];
}
$siteRoles = [];
foreach (all('SELECT id, name FROM roles') as $r) {
    $siteRoles[(int)$r['id']] = $r['name'];
}
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1>账本与团队</h1>
        <p class="sub">每个账本拥有独立的账户与分类；你可以邀请成员并按角色共享</p>
    </div>
    <div class="page-actions">
        <button class="btn btn-dark btn-sm" data-dialog="ledgerDialog"><?= icon('plus', 15) ?> 新建账本</button>
    </div>
</div>

<div class="ledger-grid">
    <?php foreach ($ledgers as $l): ?>
        <?php $lid = (int)$l['id']; $isCurrent = $lid === $activeId; ?>
        <div class="card ledger-card<?= $isCurrent ? ' is-current' : '' ?>">
            <div class="ledger-card-top">
                <span class="ledger-mark"><?= e(mb_substr((string)$l['name'], 0, 1)) ?></span>
                <div class="ledger-card-title">
                    <strong><?= e($l['name']) ?><?php if ($isCurrent): ?><em class="badge badge-dark">当前</em><?php endif; ?></strong>
                    <small><?= $l['kind'] === 'team' ? '团队账本' : '个人账本' ?> · <?= (int)$l['member_count'] ?> 位成员</small>
                </div>
            </div>
            <div class="ledger-card-meta">
                <span>我的权限 <b><?= e(Ledger::roleLabel((string)$l['my_role'])) ?></b></span>
                <span>创建于 <?= e(substr((string)$l['created_at'], 0, 10)) ?></span>
            </div>
            <div class="ledger-card-actions">
                <?php if (!$isCurrent): ?>
                    <form method="post" action="<?= e(url('ledgers')) ?>" data-once>
                        <?= csrf_field() ?><input type="hidden" name="action" value="switch"><input type="hidden" name="ledger_id" value="<?= $lid ?>">
                        <button class="btn btn-dark btn-sm" type="submit">进入账本</button>
                    </form>
                <?php else: ?>
                    <span class="hint">正在使用</span>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="grid-2 mt-16" style="align-items:start">
    <div class="card">
        <div class="card-head">
            <div><h2><?= e($active['name']) ?> · 成员与权限</h2><span class="hint"><?= $isOwner ? '你是所有者，可邀请成员并调整权限' : '只有账本所有者可以管理成员' ?></span></div>
            <span class="badge"><?= count($members) ?> 人</span>
        </div>
        <div class="table-wrap">
            <table class="table team-table">
                <thead><tr><th>成员</th><th class="col-site">站点角色</th><th>账本权限</th><th class="right">操作</th></tr></thead>
                <tbody>
                <?php foreach ($members as $m): ?>
                    <?php $isOwnerRow = $m['role'] === 'owner'; ?>
                    <tr>
                        <td>
                            <div class="member-cell">
                                <span class="avatar sm"><?= e(mb_substr($m['display_name'] ?: $m['username'], 0, 1)) ?></span>
                                <div><strong><?= e($m['display_name'] ?: $m['username']) ?></strong><small>@<?= e($m['username']) ?><?= $m['email'] ? ' · ' . e($m['email']) : '' ?></small></div>
                            </div>
                        </td>
                        <td class="muted col-site"><?= e($m['site_role'] ?: '—') ?></td>
                        <td>
                            <?php if ($isOwner || $isOwnerRow): ?>
                                <span class="badge <?= $isOwnerRow ? 'badge-dark' : '' ?>"><?= e(Ledger::roleLabel((string)$m['role'])) ?></span>
                            <?php else: ?>
                                <form method="post" action="<?= e(url('ledgers')) ?>" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="member_update">
                                    <input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>">
                                    <select name="role" class="compact-select" onchange="this.form.submit()">
                                        <?php foreach ([Ledger::ROLE_VIEW, Ledger::ROLE_EDIT, Ledger::ROLE_MANAGE] as $r): ?>
                                            <option value="<?= e($r) ?>" <?= $m['role'] === $r ? 'selected' : '' ?>><?= e(Ledger::roleLabel($r)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                            <?php endif; ?>
                        </td>
                        <td class="right">
                            <?php if ($isOwner && !$isOwnerRow): ?>
                                <form method="post" action="<?= e(url('ledgers')) ?>" data-confirm="将该成员移出账本？历史数据会保留。" style="display:inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="member_remove">
                                    <input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>">
                                    <button class="icon-btn" type="submit" title="移出账本"><?= icon('trash', 15) ?></button>
                                </form>
                            <?php else: ?><span class="muted">—</span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($isOwner): ?>
            <div class="divider"></div>
            <h3 class="mini-title">邀请成员</h3>
            <form method="post" action="<?= e(url('ledgers')) ?>" class="inline-add" data-once>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="member_add">
                <label class="field" style="flex:1;margin:0"><span class="field-label">用户名或邮箱</span><input type="text" name="user" required placeholder="例如：alice 或 alice@example.com"></label>
                <label class="field" style="width:130px;margin:0"><span class="field-label">账本权限</span>
                    <select name="role">
                        <option value="viewer">只读</option>
                        <option value="editor">可记账</option>
                        <option value="manager">可管理</option>
                    </select>
                </label>
                <button class="btn btn-dark" type="submit">邀请</button>
            </form>
            <p class="small muted mt-8">站点权限与账本权限同时生效：例如站点「只读成员」即使设为账本“可记账”，也不能新增流水。</p>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-head"><h2>账本设置</h2><span class="hint"><?= e(Ledger::roleLabel($myRole)) ?></span></div>
        <?php if ($isOwner): ?>
            <form method="post" action="<?= e(url('ledgers')) ?>" class="sheet-form" style="padding:0" data-once>
                <?= csrf_field() ?><input type="hidden" name="action" value="rename">
                <label class="field"><span class="field-label">账本名称</span><input type="text" name="name" value="<?= e($active['name']) ?>" maxlength="60" required></label>
                <button class="btn btn-dark" type="submit">保存名称</button>
            </form>
            <div class="divider"></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">账本类型</span><b><?= $active['kind'] === 'team' ? '团队账本' : '个人账本' ?></b></div></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">所有者</span><b><?= e($me['display_name'] ?: $me['username']) ?></b></div></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">创建时间</span><b><?= e($active['created_at']) ?></b></div></div>
            <div class="divider"></div>
            <form method="post" action="<?= e(url('ledgers')) ?>" data-confirm="归档后这个账本将从切换列表隐藏，数据不会删除。确定归档？">
                <?= csrf_field() ?><input type="hidden" name="action" value="archive">
                <button class="btn btn-ghost btn-block" type="submit" style="color:#b3261e">归档当前账本</button>
            </form>
        <?php else: ?>
            <div class="plan-row"><div class="plan-top"><span class="muted">账本类型</span><b><?= $active['kind'] === 'team' ? '团队账本' : '个人账本' ?></b></div></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">所有者</span><b><?= e((string)scalar('SELECT display_name FROM users WHERE id = ?', [(int)$active['owner_id']], '—')) ?></b></div></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">我的角色</span><b><?= e(Ledger::roleLabel($myRole)) ?></b></div></div>
            <p class="small muted mt-16">你通过团队共享获得这个账本。改名、归档和成员管理由所有者负责。</p>
        <?php endif; ?>
        <div class="divider"></div>
        <p class="small muted">账本是数据隔离的单位：切换账本后，概览、流水、账户、分类、报表和导出都会只显示该账本的数据。</p>
    </div>
</div>

<dialog class="sheet" id="ledgerDialog">
    <form method="post" action="<?= e(url('ledgers')) ?>" class="sheet-form" data-once>
        <?= csrf_field() ?><input type="hidden" name="action" value="create">
        <div class="sheet-head">
            <div><h3>新建账本</h3><p class="muted">会同时生成一套默认账户与多级分类</p></div>
            <button type="button" class="icon-btn" data-close-sheet><?= icon('close', 20) ?></button>
        </div>
        <label class="field"><span class="field-label">账本名称</span><input type="text" name="name" required maxlength="60" placeholder="例如：家庭账本、工作室账本"></label>
        <div class="field">
            <span class="field-label">类型</span>
            <div class="check-line">
                <label class="check"><input type="radio" name="kind" value="personal" checked><span>个人账本</span></label>
                <label class="check"><input type="radio" name="kind" value="team"><span>团队账本</span></label>
            </div>
            <p class="small muted mt-8">创建后都可以邀请成员；团队账本用于标记共享用途。</p>
        </div>
        <div class="sheet-actions">
            <button type="button" class="btn btn-ghost" data-close-sheet>取消</button>
            <button type="submit" class="btn btn-dark">创建并进入</button>
        </div>
    </form>
</dialog>
<?php $content = ob_get_clean();
$title = '账本与团队';
include APP_ROOT . '/app/views/layout.php';

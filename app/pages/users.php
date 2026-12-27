<?php
/** 用户与权限管理（管理员） */
$uid = (int)Auth::id();
$action = (string)input('action');
$id = (int)input('id');

if (is_post()) {
    verify_csrf();
    try {
        if ($action === 'create') {
            $username = trim((string)input('username'));
            if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
                throw new InvalidArgumentException('用户名需为 3–30 位字母、数字或下划线');
            }
            if (one('SELECT id FROM users WHERE username = ?', [$username])) {
                throw new InvalidArgumentException('用户名已存在');
            }
            $password = (string)($_POST['password'] ?? '');
            if (mb_strlen($password) < 8) {
                throw new InvalidArgumentException('初始密码至少 8 位');
            }
            $roleId = (int)input('role_id', 3);
            if (!one('SELECT id FROM roles WHERE id = ?', [$roleId])) {
                throw new InvalidArgumentException('角色不存在');
            }
            q('INSERT INTO users (username, password_hash, display_name, email, role_id, status, created_at) VALUES (?,?,?,?,?,1,?)', [
                $username, password_hash($password, PASSWORD_DEFAULT),
                mb_substr(trim((string)input('display_name')), 0, 50),
                trim((string)input('email')), $roleId, now(),
            ]);
            $newId = (int)db()->lastInsertId();
            seed_user_data($newId);
            notify($newId, '欢迎使用枕梦记账', '已经为你准备好常用账户与分类，开始记第一笔吧。', url('dashboard'), 'success');
            flash('用户 ' . $username . ' 已创建，并初始化了默认账户与分类');
            redirect(url('users'));
        }
        if ($action === 'update' && $id > 0) {
            $user = one('SELECT * FROM users WHERE id = ?', [$id]);
            if (!$user) {
                throw new InvalidArgumentException('用户不存在');
            }
            $roleId = (int)input('role_id', $user['role_id']);
            if (!one('SELECT id FROM roles WHERE id = ?', [$roleId])) {
                throw new InvalidArgumentException('角色不存在');
            }
            if ($id === $uid && $roleId !== (int)$user['role_id']) {
                throw new InvalidArgumentException('不能修改自己的角色，请让其他管理员操作');
            }
            $status = input('status') === '0' ? 0 : 1;
            if ($id === $uid && $status === 0) {
                throw new InvalidArgumentException('不能停用自己的账号');
            }
            q('UPDATE users SET display_name=?, email=?, role_id=?, status=? WHERE id=?', [
                mb_substr(trim((string)input('display_name')), 0, 50),
                trim((string)input('email')), $roleId, $status, $id,
            ]);
            $newPassword = (string)($_POST['new_password'] ?? '');
            if ($newPassword !== '') {
                if (mb_strlen($newPassword) < 8) {
                    throw new InvalidArgumentException('新密码至少 8 位');
                }
                q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($newPassword, PASSWORD_DEFAULT), $id]);
            }
            flash('用户资料已更新');
            redirect(url('users'));
        }
        if ($action === 'delete' && $id > 0) {
            if ($id === $uid) {
                throw new InvalidArgumentException('不能删除自己');
            }
            $user = one('SELECT * FROM users WHERE id = ?', [$id]);
            if (!$user) {
                throw new InvalidArgumentException('用户不存在');
            }
            $adminRole = (int)scalar("SELECT id FROM roles WHERE slug = 'admin'", [], 0);
            if ((int)$user['role_id'] === $adminRole) {
                $admins = (int)scalar('SELECT COUNT(*) FROM users WHERE role_id = ? AND status = 1', [$adminRole], 0);
                if ($admins <= 1) {
                    throw new InvalidArgumentException('至少需要保留一名管理员');
                }
            }
            foreach (['transactions', 'accounts', 'categories', 'recurring', 'budgets', 'debts', 'notifications', 'ai_messages'] as $t) {
                q("DELETE FROM `$t` WHERE user_id = ?", [$id]);
            }
            q('DELETE FROM settings WHERE user_id = ?', [$id]);
            q('DELETE FROM users WHERE id = ?', [$id]);
            flash('用户及其账本数据已删除');
            redirect(url('users'));
        }
        if ($action === 'role_update') {
            $roleId = (int)input('role_id');
            $role = one('SELECT * FROM roles WHERE id = ?', [$roleId]);
            if (!$role) {
                throw new InvalidArgumentException('角色不存在');
            }
            if ($role['slug'] === 'admin') {
                throw new InvalidArgumentException('管理员角色固定拥有全部权限');
            }
            $perms = $_POST['permissions'] ?? [];
            $perms = array_values(array_intersect(array_keys(Permissions::ALL), is_array($perms) ? $perms : []));
            q('UPDATE roles SET permissions = ? WHERE id = ?', [json_encode($perms, JSON_UNESCAPED_UNICODE), $roleId]);
            flash('角色「' . $role['name'] . '」的权限已更新');
            redirect(url('users'));
        }
        if ($action === 'role_create') {
            $name = trim((string)input('role_name'));
            if ($name === '') {
                throw new InvalidArgumentException('请填写角色名称');
            }
            $slug = 'role_' . substr(md5($name . microtime()), 0, 8);
            $perms = $_POST['permissions'] ?? [];
            $perms = array_values(array_intersect(array_keys(Permissions::ALL), is_array($perms) ? $perms : []));
            q('INSERT INTO roles (name, slug, permissions, is_system) VALUES (?,?,?,0)',
                [mb_substr($name, 0, 50), $slug, json_encode($perms, JSON_UNESCAPED_UNICODE)]);
            flash('角色已创建');
            redirect(url('users'));
        }
    } catch (Throwable $ex) {
        flash($ex->getMessage(), 'err');
        redirect(url('users'));
    }
}

$edit = null;
if ($action === 'edit' && $id > 0) {
    $edit = one('SELECT * FROM users WHERE id = ?', [$id]);
    if (!$edit) {
        flash('用户不存在', 'err');
        redirect(url('users'));
    }
}

$roles = all('SELECT * FROM roles ORDER BY id');
$users = all('SELECT u.*, r.name AS role_name FROM users u LEFT JOIN roles r ON r.id = u.role_id ORDER BY u.id');
$rolePerms = [];
foreach ($roles as $r) {
    $p = json_decode((string)$r['permissions'], true);
    $rolePerms[(int)$r['id']] = is_array($p) ? $p : [];
}
$counts = [];
foreach (all('SELECT user_id, COUNT(*) c FROM transactions GROUP BY user_id') as $row) {
    $counts[(int)$row['user_id']] = (int)$row['c'];
}
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1><?= $edit ? '编辑用户' : '用户与权限' ?></h1>
        <p class="sub">多用户各自独立记账，权限按角色分配</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('users')) ?>">返回列表</a>
        <?php if (!$edit): ?><button class="btn btn-dark btn-sm" data-dialog="userDialog"><?= icon('plus', 15) ?> 新增用户</button><?php endif; ?>
    </div>
</div>

<?php if ($edit): ?>
    <div class="card" style="max-width:600px">
        <form method="post" action="<?= e(url('users', ['action' => 'update', 'id' => $edit['id']])) ?>" class="sheet-form" style="padding:0" data-once>
            <?= csrf_field() ?>
            <div class="field-row">
                <label class="field"><span class="field-label">用户名</span><input type="text" value="<?= e($edit['username']) ?>" disabled></label>
                <label class="field"><span class="field-label">显示名称</span><input type="text" name="display_name" value="<?= e($edit['display_name']) ?>" maxlength="50"></label>
            </div>
            <label class="field"><span class="field-label">邮箱</span><input type="email" name="email" value="<?= e($edit['email']) ?>"></label>
            <div class="field-row">
                <label class="field"><span class="field-label">角色</span>
                    <select name="role_id" <?= (int)$edit['id'] === $uid ? 'disabled' : '' ?>>
                        <?php foreach ($roles as $r): ?><option value="<?= (int)$r['id'] ?>" <?= (int)$r['id'] === (int)$edit['role_id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?>
                    </select>
                    <?php if ((int)$edit['id'] === $uid): ?><input type="hidden" name="role_id" value="<?= (int)$edit['role_id'] ?>"><?php endif; ?>
                </label>
                <label class="field"><span class="field-label">状态</span>
                    <select name="status" <?= (int)$edit['id'] === $uid ? 'disabled' : '' ?>>
                        <option value="1" <?= (int)$edit['status'] === 1 ? 'selected' : '' ?>>正常</option>
                        <option value="0" <?= (int)$edit['status'] === 0 ? 'selected' : '' ?>>停用</option>
                    </select>
                    <?php if ((int)$edit['id'] === $uid): ?><input type="hidden" name="status" value="1"><?php endif; ?>
                </label>
            </div>
            <label class="field"><span class="field-label">重置密码（留空则不修改）</span><input type="password" name="new_password" minlength="8" autocomplete="new-password"></label>
            <div class="sheet-actions">
                <a class="btn btn-ghost" href="<?= e(url('users')) ?>">取消</a>
                <button class="btn btn-dark" type="submit">保存</button>
            </div>
        </form>
    </div>
<?php else: ?>
    <div class="card">
        <div class="card-head"><h2>全部用户</h2><span class="hint"><?= count($users) ?> 人</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>用户</th><th>角色</th><th>状态</th><th class="right">流水</th><th>最后登录</th><th class="right">操作</th></tr></thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td>
                            <strong style="font-weight:500"><?= e($u['display_name'] ?: $u['username']) ?></strong>
                            <div class="muted small">@<?= e($u['username']) ?><?= $u['email'] ? ' · ' . e($u['email']) : '' ?></div>
                        </td>
                        <td><span class="badge line"><?= e($u['role_name'] ?? '—') ?></span></td>
                        <td><?= (int)$u['status'] === 1 ? '<span class="badge dark">正常</span>' : '<span class="badge">停用</span>' ?></td>
                        <td class="right num"><?= $counts[(int)$u['id']] ?? 0 ?></td>
                        <td class="muted small"><?= e($u['last_login_at'] ?: '从未登录') ?></td>
                        <td class="right">
                            <div class="flex gap-6" style="justify-content:flex-end">
                                <a class="icon-btn" href="<?= e(url('users', ['action' => 'edit', 'id' => $u['id']])) ?>" title="编辑"><?= icon('edit', 15) ?></a>
                                <?php if ((int)$u['id'] !== $uid): ?>
                                    <form method="post" action="<?= e(url('users', ['action' => 'delete', 'id' => $u['id']])) ?>" data-confirm="删除用户「<?= e($u['username']) ?>」及其全部账本数据？此操作不可恢复。" style="display:inline">
                                        <?= csrf_field() ?><button class="icon-btn" type="submit" title="删除"><?= icon('trash', 15) ?></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt-16">
        <div class="card-head"><h2>角色权限</h2><span class="hint">勾选即授权，保存后立即生效</span></div>
        <?php foreach ($roles as $r): ?>
            <?php $isAdmin = $r['slug'] === 'admin'; $perms = $rolePerms[(int)$r['id']]; ?>
            <form method="post" action="<?= e(url('users', ['action' => 'role_update'])) ?>" style="border-bottom:1px solid var(--line);padding:14px 0">
                <?= csrf_field() ?>
                <input type="hidden" name="role_id" value="<?= (int)$r['id'] ?>">
                <div class="flex between items-center mb-12">
                    <div>
                        <strong style="font-weight:500"><?= e($r['name']) ?></strong>
                        <span class="muted small" style="margin-left:6px"><?= $isAdmin ? '拥有全部权限' : count($perms) . ' 项权限' ?></span>
                    </div>
                    <?php if (!$isAdmin): ?><button class="btn btn-ghost btn-sm" type="submit">保存权限</button><?php endif; ?>
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px">
                    <?php foreach (Permissions::ALL as $key => $label): ?>
                        <label class="checkbox">
                            <input type="checkbox" name="permissions[]" value="<?= e($key) ?>" <?= $isAdmin || in_array($key, $perms, true) ? 'checked' : '' ?> <?= $isAdmin ? 'disabled' : '' ?>>
                            <?= e($label) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </form>
        <?php endforeach; ?>

        <form method="post" action="<?= e(url('users', ['action' => 'role_create'])) ?>" class="filter-bar mt-16">
            <?= csrf_field() ?>
            <label class="field"><span class="field-label">新角色名称</span><input type="text" name="role_name" placeholder="例如：家庭查看者" maxlength="50"></label>
            <div style="flex:2;display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:6px">
                <?php foreach (Permissions::ALL as $key => $label): ?>
                    <label class="checkbox"><input type="checkbox" name="permissions[]" value="<?= e($key) ?>"> <?= e($label) ?></label>
                <?php endforeach; ?>
            </div>
            <button class="btn btn-ghost" type="submit">创建角色</button>
        </form>
    </div>

    <dialog class="sheet" id="userDialog">
        <form method="post" action="<?= e(url('users', ['action' => 'create'])) ?>" class="sheet-form" data-once>
            <?= csrf_field() ?>
            <div class="sheet-head">
                <div><h3>新增用户</h3><p class="muted">新用户会自动获得一套默认账户与分类</p></div>
                <button type="button" class="icon-btn" data-close-sheet><?= icon('close', 20) ?></button>
            </div>
            <div class="field-row">
                <label class="field"><span class="field-label">用户名</span><input type="text" name="username" required pattern="[a-zA-Z0-9_]{3,30}" placeholder="字母/数字/下划线"></label>
                <label class="field"><span class="field-label">显示名称</span><input type="text" name="display_name" maxlength="50"></label>
            </div>
            <label class="field"><span class="field-label">初始密码（≥8 位）</span><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
            <div class="field-row">
                <label class="field"><span class="field-label">邮箱</span><input type="email" name="email"></label>
                <label class="field"><span class="field-label">角色</span>
                    <select name="role_id"><?php foreach ($roles as $r): ?><option value="<?= (int)$r['id'] ?>" <?= $r['slug'] === 'bookkeeper' ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select>
                </label>
            </div>
            <div class="sheet-actions">
                <button type="button" class="btn btn-ghost" data-close-sheet>取消</button>
                <button type="submit" class="btn btn-dark">创建</button>
            </div>
        </form>
    </dialog>
<?php endif; ?>
<?php $content = ob_get_clean();
$title = $edit ? '编辑用户' : '用户与权限';
include APP_ROOT . '/app/views/layout.php';

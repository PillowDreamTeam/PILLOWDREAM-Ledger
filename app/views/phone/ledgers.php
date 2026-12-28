<?php
declare(strict_types=1);
?>
<div class="ph-page-head">
    <div>
        <p class="ph-kicker"><?= count($ledgers) ?> 个可访问账本</p>
        <h1>账本与团队</h1>
    </div>
</div>

<section class="ph-card ph-ledger-hero">
    <div class="ph-section-head">
        <div><h2>当前账本</h2><p><?= e($phRole === 'owner' ? '你拥有这个账本' : '你是这个账本的' . ph_role_label($phRole)) ?></p></div>
        <span class="ph-type-pill"><?= e($phRole === 'owner' ? '所有者' : ph_role_label($phRole)) ?></span>
    </div>
    <strong class="ph-ledger-hero-name"><?= e($phLedgerName) ?></strong>
    <small><?= $ledger && $ledger['kind'] === 'team' ? '团队账本' : '个人账本' ?> · <?= e((string)($ledger['currency'] ?? 'CNY')) ?></small>
</section>

<section class="ph-section">
    <div class="ph-section-head"><div><h2>切换账本</h2><p>不同账本拥有独立的账户与分类</p></div></div>
    <div class="ph-list">
        <?php foreach ($ledgers as $item): ?>
            <div class="ph-ledger-row <?= (int)$item['id'] === $ledgerId ? 'is-active' : '' ?>">
                <span class="ph-ledger-mark"><?= e(mb_substr((string)$item['name'], 0, 1)) ?></span>
                <span class="ph-ledger-row-main">
                    <strong><?= e((string)$item['name']) ?></strong>
                    <small><?= $item['kind'] === 'team' ? '团队账本' : '个人账本' ?> · <?= e(Ledger::roleLabel((string)($item['role'] ?? ''))) ?></small>
                </span>
                <?php if ((int)$item['id'] === $ledgerId): ?>
                    <span class="ph-current-tag">当前</span>
                <?php else: ?>
                    <form method="post" action="<?= e(ph_url('ledgers')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="ledger_switch">
                        <input type="hidden" name="ledger_id" value="<?= (int)$item['id'] ?>">
                        <button class="ph-mini-action" type="submit">切换</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<?php if ($phIsOwner): ?>
    <section class="ph-section">
        <div class="ph-section-head"><div><h2>账本设置</h2><p>仅所有者可操作</p></div></div>
        <form class="ph-form ph-inline-form" method="post" action="<?= e(ph_url('ledgers')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="ledger_rename">
            <label class="ph-field">
                <span class="ph-field-label">账本名称</span>
                <input type="text" name="name" value="<?= e($phLedgerName) ?>" maxlength="60" required>
            </label>
            <button class="ph-btn ph-btn-primary" type="submit">保存名称</button>
        </form>
        <?php if (count($ledgers) > 1): ?>
        <form method="post" action="<?= e(ph_url('ledgers')) ?>" class="ph-archive-form" data-confirm="归档当前账本？归档后数据保留，但会切换到另一个账本。">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="ledger_archive">
            <button class="ph-text-button" type="submit">归档当前账本</button>
        </form>
        <?php else: ?>
            <p class="ph-field-help ph-archive-form">至少保留一个账本，暂时不能归档。</p>
        <?php endif; ?>
    </section>

    <section class="ph-section">
        <div class="ph-section-head"><div><h2>团队成员</h2><p><?= count($ledgerMembers) ?> 位成员（不含你）</p></div></div>
        <?php if ($ledgerMembers): ?>
            <div class="ph-list">
                <?php foreach ($ledgerMembers as $member): ?>
                    <div class="ph-member-row">
                        <span class="ph-avatar is-small"><?= e(ph_avatar_text((string)($member['display_name'] ?: $member['username']))) ?></span>
                        <span class="ph-member-main">
                            <strong><?= e((string)($member['display_name'] ?: $member['username'])) ?></strong>
                            <small>@<?= e((string)$member['username']) ?></small>
                        </span>
                        <form method="post" action="<?= e(ph_url('ledgers')) ?>" class="ph-member-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="member_update">
                            <input type="hidden" name="user_id" value="<?= (int)$member['user_id'] ?>">
                            <select name="role" onchange="this.form.requestSubmit()">
                                <option value="viewer" <?= $member['role'] === 'viewer' ? 'selected' : '' ?>>只读</option>
                                <option value="editor" <?= $member['role'] === 'editor' ? 'selected' : '' ?>>记账</option>
                                <option value="manager" <?= $member['role'] === 'manager' ? 'selected' : '' ?>>管理</option>
                            </select>
                        </form>
                        <form method="post" action="<?= e(ph_url('ledgers')) ?>" data-confirm="移出这个成员？">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="member_remove">
                            <input type="hidden" name="user_id" value="<?= (int)$member['user_id'] ?>">
                            <button class="ph-icon-btn is-small" type="submit" aria-label="移除"><?= icon('close', 15) ?></button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="ph-empty-card is-compact">
                <span class="ph-empty-mark"><?= icon('users', 20) ?></span>
                <strong>还没有其他成员</strong>
                <p>邀请后，对方可以在自己的手机上共享这个账本。</p>
            </div>
        <?php endif; ?>

        <form class="ph-form ph-inline-form ph-invite-form" method="post" action="<?= e(ph_url('ledgers')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="member_add">
            <div class="ph-section-head"><div><h3>邀请成员</h3><p>填写对方用户名或邮箱</p></div></div>
            <div class="ph-form-two">
                <label class="ph-field">
                    <span class="ph-field-label">用户名 / 邮箱</span>
                    <input type="text" name="user" placeholder="例如：xiaoming" required>
                </label>
                <label class="ph-field">
                    <span class="ph-field-label">权限</span>
                    <select name="role">
                        <option value="viewer">只读</option>
                        <option value="editor" selected>记账</option>
                        <option value="manager">管理</option>
                    </select>
                </label>
            </div>
            <button class="ph-btn ph-btn-primary" type="submit">邀请加入</button>
        </form>
    </section>
<?php endif; ?>

<section class="ph-section">
    <div class="ph-section-head"><div><h2>新建账本</h2><p>会自带一套默认账户与分类</p></div></div>
    <form class="ph-form ph-inline-form" method="post" action="<?= e(ph_url('ledgers')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="ledger_create">
        <label class="ph-field">
            <span class="ph-field-label">账本名称</span>
            <input type="text" name="name" placeholder="比如：家庭账本、工作室" maxlength="60" required>
        </label>
        <label class="ph-field">
            <span class="ph-field-label">类型</span>
            <select name="kind">
                <option value="personal">个人账本</option>
                <option value="team">团队账本</option>
            </select>
        </label>
        <button class="ph-btn ph-btn-primary" type="submit">创建账本</button>
    </form>
</section>

<p class="ph-foot-note">账本不会物理删除，只会归档；共享成员的历史流水会保留在账本内。</p>

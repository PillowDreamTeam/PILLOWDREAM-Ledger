<?php
declare(strict_types=1);
$freqLabels = ['daily' => '每天', 'weekly' => '每周', 'monthly' => '每月', 'yearly' => '每年'];
?>
<div class="ph-page-head">
    <div>
        <p class="ph-kicker">按规则自动入账</p>
        <h1>定时记账</h1>
    </div>
    <a class="ph-round-btn" href="<?= e(ph_url('recurring_rule')) ?>" aria-label="新增规则"><?= icon('plus', 20) ?></a>
</div>

<?php if (!$recurringRules): ?>
    <div class="ph-empty-card">
        <span class="ph-empty-mark"><?= icon('repeat', 22) ?></span>
        <strong>还没有定时规则</strong>
        <p>房租、工资、订阅扣费，都可以交给它自动记。</p>
        <a class="ph-btn ph-btn-small" href="<?= e(ph_url('recurring_rule')) ?>">创建规则</a>
    </div>
<?php else: ?>
    <div class="ph-rule-list">
        <?php foreach ($recurringRules as $rule): ?>
            <?php
            $freqText = $freqLabels[$rule['freq']] ?? '每月';
            if ((int)$rule['interval_num'] > 1) {
                $freqText = '每 ' . (int)$rule['interval_num'] . ' ' . ($rule['freq'] === 'daily' ? '天' : ($rule['freq'] === 'weekly' ? '周' : ($rule['freq'] === 'yearly' ? '年' : '月')));
            }
            $ruleAmount = ($rule['type'] === 'income' ? '+' : ($rule['type'] === 'expense' ? '-' : '')) . $sym . money($rule['amount']);
            ?>
            <article class="ph-rule-card <?= (int)$rule['active'] === 1 ? '' : 'is-paused' ?>">
                <a class="ph-rule-main" href="<?= e(ph_url('recurring_rule', ['id' => (int)$rule['id']])) ?>">
                    <div class="ph-rule-top">
                        <span class="ph-rule-icon"><?= icon($rule['type'] === 'transfer' ? 'repeat' : 'clock', 18) ?></span>
                        <div class="ph-rule-title">
                            <strong><?= e((string)$rule['name']) ?></strong>
                            <small><?= e($freqText) ?> · 下次 <?= e((string)$rule['next_run']) ?></small>
                        </div>
                        <span class="ph-rule-amount"><?= e($ruleAmount) ?></span>
                    </div>
                    <div class="ph-rule-meta">
                        <span><?= e($rule['account_name'] ?: '账户已删除') ?><?= $rule['type'] === 'transfer' ? ' → ' . e($rule['to_account_name'] ?: '账户') : '' ?></span>
                        <span><?= e($rule['type'] === 'transfer' ? '账户转账' : ($rule['category_name'] ?: '未分类')) ?></span>
                        <?php if ((int)$rule['active'] !== 1): ?><span class="ph-paused-tag">已暂停</span><?php endif; ?>
                    </div>
                </a>
                <div class="ph-rule-actions">
                    <form method="post" action="<?= e(ph_url('recurring')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="recurring_toggle">
                        <input type="hidden" name="id" value="<?= (int)$rule['id'] ?>">
                        <button class="ph-mini-action" type="submit"><?= (int)$rule['active'] === 1 ? '暂停' : '启用' ?></button>
                    </form>
                    <form method="post" action="<?= e(ph_url('recurring')) ?>" data-confirm="立即生成这一笔？下次执行日期会顺延。">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="recurring_run">
                        <input type="hidden" name="id" value="<?= (int)$rule['id'] ?>">
                        <button class="ph-mini-action" type="submit">立即执行</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<p class="ph-foot-note">定时任务由服务器 cron 触发；请确保站点已配置 <code>cron.php</code> 定时访问。</p>

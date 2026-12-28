<?php
declare(strict_types=1);
$net = (float)$monthTotals['net'];
$planExpense = (float)$plan['plan_expense'];
$planIncome = (float)$plan['plan_income'];
$expensePercent = (float)$plan['expense_percent'];
$incomePercent = (float)$plan['income_percent'];
$topCats = array_slice($breakdown, 0, 4);
$expenseTotal = (float)$monthTotals['expense'];
$shades = ['#111111', '#5f5f59', '#9b9b93', '#d2d2ca', '#ecece6'];
?>
<header class="ph-home-head">
    <div class="ph-home-meta">
        <span><?= e(date('n月j日')) ?> · <?= e(ph_weekday(date('Y-m-d'))) ?></span>
        <div class="ph-home-tools">
            <a class="ph-round-btn" href="<?= e(ph_url('notifications')) ?>" aria-label="通知">
                <?= icon('bell', 19) ?>
                <?php if ($unread > 0): ?><i class="ph-bell-dot"></i><?php endif; ?>
            </a>
            <a class="ph-avatar" href="<?= e(ph_url('more')) ?>" aria-label="我的"><?= e($phAvatar) ?></a>
        </div>
    </div>
    <div class="ph-home-title">
        <div>
            <p class="ph-kicker"><?= e($greeting) ?>，<?= e($phDisplayName) ?></p>
            <h1>今天也要好好记账</h1>
        </div>
    </div>
    <a class="ph-ledger-chip" href="<?= e(ph_url('ledgers')) ?>">
        <span class="ph-ledger-dot"></span>
        <span><?= e($phLedgerName) ?></span>
        <span class="ph-ledger-role"><?= e(ph_role_label($phRole)) ?></span>
        <?= icon('chevron', 12) ?>
    </a>
</header>

<section class="ph-hero">
    <div class="ph-hero-glow"></div>
    <div class="ph-hero-top">
        <span>总资产</span>
        <span class="ph-hero-tag"><?= e($phLedgerName) ?></span>
    </div>
    <div class="ph-hero-amount"><small><?= e($sym) ?></small><?= e(money($assets)) ?></div>
    <div class="ph-hero-sub">
        <span><?= count($accounts) ?> 个账户</span>
        <span class="ph-hero-divider"></span>
        <span>本月结余 <b class="<?= $net >= 0 ? 'is-positive' : 'is-negative' ?>"><?= ($net >= 0 ? '+' : '') . e($sym . money(abs($net))) ?></b></span>
    </div>
    <div class="ph-hero-actions">
        <a class="ph-hero-btn primary" href="<?= e(ph_url('add')) ?>"><?= icon('plus', 16) ?> 记一笔</a>
        <a class="ph-hero-btn ghost" href="<?= e(ph_url('reports')) ?>">本月报表 <?= icon('arrow-right', 13) ?></a>
    </div>
</section>

<div class="ph-stat-grid">
    <a class="ph-stat" href="<?= e(ph_url('transactions', ['period' => 'month', 'type' => 'income'])) ?>">
        <span class="ph-stat-label"><i class="ph-status-dot is-in"></i>本月收入</span>
        <strong><?= e($sym) ?> <?= e(money($monthTotals['income'])) ?></strong>
        <small><?= (int)$monthTotals['count'] ?> 笔流水 · <?= e($monthLabel) ?></small>
    </a>
    <a class="ph-stat" href="<?= e(ph_url('transactions', ['period' => 'month', 'type' => 'expense'])) ?>">
        <span class="ph-stat-label"><i class="ph-status-dot is-out"></i>本月支出</span>
        <strong><?= e($sym) ?> <?= e(money($monthTotals['expense'])) ?></strong>
        <small><?= (float)$monthTotals['income'] > 0 ? '支出占收入 ' . e((string)round($expenseTotal / (float)$monthTotals['income'] * 100)) . '%' : '本月共 ' . (int)$monthTotals['count'] . ' 笔' ?></small>
    </a>
</div>

<section class="ph-card ph-plan-card">
    <div class="ph-section-head">
        <div>
            <h2>年度计划</h2>
            <p><?= e((string)date('Y')) ?> 年 · 已执行 <?= e((string)$expensePercent) ?>%</p>
        </div>
        <a class="ph-text-link" href="<?= e(ph_url('budgets', ['year' => (int)date('Y')])) ?>">管理 <?= icon('chevron', 12) ?></a>
    </div>
    <?php if ($planExpense <= 0 && $planIncome <= 0): ?>
        <a class="ph-empty-inline" href="<?= e(ph_url('budget', ['year' => (int)date('Y'), 'type' => 'expense'])) ?>">
            <span>还没有设置年度计划</span>
            <strong>去设置 <?= icon('arrow-right', 13) ?></strong>
        </a>
    <?php else: ?>
        <?php if ($planExpense > 0): ?>
        <div class="ph-plan-row">
            <div class="ph-plan-label"><span>支出计划</span><b><?= e($sym) ?> <?= e(money($planExpense)) ?></b></div>
            <div class="ph-plan-track"><i style="width:<?= e((string)max(0, min(100, $expensePercent))) ?>%"></i></div>
            <div class="ph-plan-foot"><span>已用 <?= e($sym) ?> <?= e(money($plan['actual_expense'])) ?></span><span><?= e((string)$expensePercent) ?>%</span></div>
        </div>
        <?php endif; ?>
        <?php if ($planIncome > 0): ?>
        <div class="ph-plan-row">
            <div class="ph-plan-label"><span>收入计划</span><b><?= e($sym) ?> <?= e(money($planIncome)) ?></b></div>
            <div class="ph-plan-track is-light"><i style="width:<?= e((string)max(0, min(100, $incomePercent))) ?>%"></i></div>
            <div class="ph-plan-foot"><span>已入 <?= e($sym) ?> <?= e(money($plan['actual_income'])) ?></span><span><?= e((string)$incomePercent) ?>%</span></div>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<div class="ph-duo">
    <a class="ph-mini-card" href="<?= e(ph_url('debts', ['tab' => 'open'])) ?>">
        <span class="ph-mini-label"><?= icon('down', 13) ?> 待收</span>
        <strong><?= e($sym) ?> <?= e(money($debts['receivable'])) ?></strong>
        <small><?= count(array_filter($debts['items'], static fn($d) => $d['direction'] === 'in')) ?> 笔未结清</small>
    </a>
    <a class="ph-mini-card" href="<?= e(ph_url('debts', ['tab' => 'open'])) ?>">
        <span class="ph-mini-label"><?= icon('up', 13) ?> 待支</span>
        <strong><?= e($sym) ?> <?= e(money($debts['payable'])) ?></strong>
        <small><?= count(array_filter($debts['items'], static fn($d) => $d['direction'] === 'out')) ?> 笔未结清</small>
    </a>
</div>

<?php if ($topCats): ?>
<section class="ph-card">
    <div class="ph-section-head">
        <div><h2>本月支出构成</h2><p>看看钱都去了哪里</p></div>
        <a class="ph-text-link" href="<?= e(ph_url('reports')) ?>">详情 <?= icon('chevron', 12) ?></a>
    </div>
    <div class="ph-stack">
        <?php $stackPos = 0.0; foreach ($topCats as $i => $cat): ?>
            <?php $w = max(0, min(100 - $stackPos, (float)$cat['percent'])); $stackPos += $w; ?>
            <i style="width:<?= e((string)$w) ?>%;background:<?= e($shades[$i] ?? '#ecece6') ?>"></i>
        <?php endforeach; ?>
        <?php if ($stackPos < 100): ?><i style="width:<?= e((string)(100 - $stackPos)) ?>%;background:#f1f1eb"></i><?php endif; ?>
    </div>
    <div class="ph-cat-list">
        <?php foreach ($topCats as $i => $cat): ?>
            <a class="ph-cat-line" href="<?= e(ph_url('transactions', ['period' => 'month', 'type' => 'expense', 'category_id' => (int)($cat['category_id'] ?? 0)])) ?>">
                <span class="ph-cat-dot" style="background:<?= e($shades[$i] ?? '#ecece6') ?>"></span>
                <span class="ph-cat-name"><?= e((string)$cat['name']) ?></span>
                <span class="ph-cat-pct"><?= e((string)$cat['percent']) ?>%</span>
                <strong><?= e($sym) ?> <?= e(money($cat['total'])) ?></strong>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section class="ph-section">
    <div class="ph-section-head">
        <div><h2>最近流水</h2><p>刚刚发生的每一笔</p></div>
        <a class="ph-text-link" href="<?= e(ph_url('transactions')) ?>">全部 <?= icon('arrow-right', 12) ?></a>
    </div>
    <?php if (!$recent): ?>
        <div class="ph-empty-card">
            <span class="ph-empty-mark"><?= icon('receipt', 22) ?></span>
            <strong>还没有流水</strong>
            <p>从第一笔记账开始，慢慢看清自己的生活。</p>
            <a class="ph-btn ph-btn-small" href="<?= e(ph_url('add')) ?>">记第一笔</a>
        </div>
    <?php else: ?>
        <div class="ph-list">
            <?php foreach ($recent as $t): ?><?= ph_tx_row($t, $sym, true) ?><?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<div class="ph-home-foot">
    <span class="ph-foot-mark">枕</span>
    <span>枕梦记账 · V<?= e(APP_VERSION) ?></span>
</div>

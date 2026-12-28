<?php
declare(strict_types=1);
$donutStops = [];
$donutAcc = 0.0;
$donutColors = ['#111111', '#4d4d47', '#85857d', '#bdbdb4', '#e6e6de'];
foreach (array_slice($reportBreakdown, 0, 5) as $i => $cat) {
    $from = $donutAcc;
    $donutAcc += (float)$cat['percent'];
    $donutStops[] = $donutColors[$i] . ' ' . round($from, 1) . '% ' . round(min(100, $donutAcc), 1) . '%';
}
if ($donutAcc < 100) {
    $donutStops[] = '#f0f0e9 ' . round($donutAcc, 1) . '% 100%';
}
$donutCss = $donutStops ? 'conic-gradient(' . implode(',', $donutStops) . ')' : 'conic-gradient(#f0f0e9 0 100%)';
$netDiff = (float)$reportTotals['net'] - (float)$prevTotals['net'];
$maxSeries = max(1.0, (float)$maxSeries);
?>
<div class="ph-report-head">
    <div>
        <p class="ph-kicker">月度账单</p>
        <h1><?= e(date('n', strtotime($ym . '-01'))) ?> 月</h1>
        <p class="ph-report-year"><?= e(date('Y', strtotime($ym . '-01'))) ?> 年 · <?= (int)$reportTotals['count'] ?> 笔流水</p>
    </div>
    <div class="ph-month-switch">
        <a href="<?= e(ph_url('reports', ['ym' => $prevYm])) ?>" aria-label="上个月"><?= icon('chevron', 16) ?></a>
        <?php if ($canGoNext): ?>
            <a href="<?= e(ph_url('reports', ['ym' => date('Y-m', strtotime($ym . '-01 +1 month'))])) ?>" aria-label="下个月"><?= icon('chevron', 16) ?></a>
        <?php else: ?>
            <span class="is-disabled"><?= icon('chevron', 16) ?></span>
        <?php endif; ?>
    </div>
</div>

<section class="ph-report-summary">
    <div class="ph-report-main">
        <span>本月结余</span>
        <strong class="<?= $reportTotals['net'] >= 0 ? 'is-positive' : 'is-negative' ?>"><?= ($reportTotals['net'] >= 0 ? '+' : '') . e($sym) ?><?= e(money(abs((float)$reportTotals['net']))) ?></strong>
        <small>较上月 <?= $netDiff >= 0 ? '多' : '少' ?> <?= e($sym) ?><?= e(money(abs($netDiff))) ?></small>
    </div>
    <div class="ph-report-side">
        <div><span>收入</span><b>+<?= e($sym) ?><?= e(money($reportTotals['income'])) ?></b></div>
        <div><span>支出</span><b>-<?= e($sym) ?><?= e(money($reportTotals['expense'])) ?></b></div>
    </div>
</section>

<?php if (Auth::can('report.export')): ?>
    <a class="ph-export-btn" href="<?= e($exportUrl) ?>">
        <?= icon('download', 17) ?>
        <span><strong>导出这个月的 Excel</strong><small>汇总、分类、账户与明细</small></span>
        <?= icon('arrow-right', 14) ?>
    </a>
<?php endif; ?>

<section class="ph-card">
    <div class="ph-section-head">
        <div><h2><?= e((string)substr($ym, 0, 4)) ?> 年走势</h2><p>每月收入 / 支出</p></div>
        <div class="ph-legend"><span><i class="is-in"></i>收入</span><span><i class="is-out"></i>支出</span></div>
    </div>
    <div class="ph-chart">
        <?php foreach ($series as $item): ?>
            <?php
            $inH = (float)$item['income'] > 0 ? max(3, (float)$item['income'] / $maxSeries * 100) : 0;
            $outH = (float)$item['expense'] > 0 ? max(3, (float)$item['expense'] / $maxSeries * 100) : 0;
            ?>
            <div class="ph-chart-col <?= (int)$item['month'] === (int)date('n', strtotime($ym . '-01')) ? 'is-current' : '' ?>">
                <div class="ph-chart-bars">
                    <i class="is-in" style="height:<?= e((string)round($inH, 1)) ?>%"></i>
                    <i class="is-out" style="height:<?= e((string)round($outH, 1)) ?>%"></i>
                </div>
                <span><?= (int)$item['month'] ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<?php if ($reportBreakdown): ?>
    <section class="ph-card">
        <div class="ph-section-head">
            <div><h2>支出构成</h2><p>按分类统计</p></div>
            <span class="ph-total-note"><?= e($sym) ?> <?= e(money($reportTotals['expense'])) ?></span>
        </div>
        <div class="ph-donut-wrap">
            <div class="ph-donut" style="background:<?= e($donutCss) ?>">
                <div class="ph-donut-hole">
                    <span>支出</span>
                    <strong><?= e($sym) ?><?= e(money($reportTotals['expense'])) ?></strong>
                </div>
            </div>
        </div>
        <div class="ph-cat-list">
            <?php foreach (array_slice($reportBreakdown, 0, 5) as $i => $cat): ?>
                <div class="ph-cat-line">
                    <span class="ph-cat-dot" style="background:<?= e($donutColors[$i]) ?>"></span>
                    <span class="ph-cat-name"><?= e((string)$cat['name']) ?></span>
                    <span class="ph-cat-pct"><?= e((string)$cat['percent']) ?>%</span>
                    <strong><?= e($sym) ?> <?= e(money($cat['total'])) ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php else: ?>
    <div class="ph-empty-card">
        <span class="ph-empty-mark"><?= icon('chart', 22) ?></span>
        <strong>这个月还没有支出</strong>
        <p>记下第一笔，报表就会慢慢长出来。</p>
        <a class="ph-btn ph-btn-small" href="<?= e(ph_url('add')) ?>">去记一笔</a>
    </div>
<?php endif; ?>

<?php if ($reportIncomeBreakdown): ?>
    <section class="ph-card">
        <div class="ph-section-head">
            <div><h2>收入来源</h2><p>按分类统计</p></div>
        </div>
        <div class="ph-cat-list">
            <?php foreach (array_slice($reportIncomeBreakdown, 0, 5) as $cat): ?>
                <div class="ph-cat-line">
                    <span class="ph-cat-dot" style="background:#111"></span>
                    <span class="ph-cat-name"><?= e((string)$cat['name']) ?></span>
                    <span class="ph-cat-pct"><?= e((string)$cat['percent']) ?>%</span>
                    <strong>+<?= e($sym) ?> <?= e(money($cat['total'])) ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<p class="ph-foot-note">自动月报与 Excel 邮件推送已开启的站点，会在每月初自动发送。</p>

<?php
/** AI 财务助手 */
$uid = (int)Auth::id();

if (is_post() && input('action') === 'clear') {
    verify_csrf();
    q('DELETE FROM ai_messages WHERE user_id = ?', [$uid]);
    flash('对话记录已清空');
    redirect(url('ai'));
}

$messages = all('SELECT * FROM ai_messages WHERE user_id = ? ORDER BY id ASC LIMIT 100', [$uid]);
$configured = Ai::configured($uid);
$model = Ai::model($uid);
$key = Ai::apiKey($uid);
$masked = $key !== '' ? (mb_substr($key, 0, 4) . '••••••' . mb_substr($key, -4)) : '未配置';
$suggestions = [
    '这个月花了多少？',
    '本月支出最多的三个分类',
    '帮我记一笔：午饭 28 元，微信',
    '导出上个月的报表',
];
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1>AI 助手</h1>
        <p class="sub">用一句话查账、记账、出报表 · <?= e(ledger_name()) ?> · <?= e($model) ?></p>
    </div>
    <div class="page-actions">
        <span class="badge <?= $configured ? 'dark' : 'line' ?>"><?= $configured ? '已连接 DeepSeek' : '未配置 API Key' ?></span>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('settings', ['tab' => 'ai'])) ?>"><?= icon('gear', 15) ?> 配置</a>
        <?php if ($messages): ?>
            <form method="post" action="<?= e(url('ai', ['action' => 'clear'])) ?>" data-confirm="清空所有对话记录？" style="display:inline">
                <?= csrf_field() ?><input type="hidden" name="action" value="clear">
                <button class="btn btn-ghost btn-sm" type="submit">清空对话</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if (!$configured): ?>
    <div class="card" style="border-style:dashed;margin-bottom:16px">
        <div class="flex between items-center wrap gap-10">
            <div>
                <h2 style="font-size:15px;margin-bottom:4px">先完成一步配置</h2>
                <p class="small muted">在「设置 → AI 助手」填入 DeepSeek API Key，保存后即可对话。Key 只保存在你自己的数据库里。</p>
            </div>
            <a class="btn btn-dark btn-sm" href="<?= e(url('settings', ['tab' => 'ai'])) ?>">去配置</a>
        </div>
    </div>
<?php endif; ?>

<div class="ai-wrap">
    <div class="card ai-chat" id="aiChat" data-greeting="<?= $messages ? '0' : '1' ?>">
        <div class="ai-messages" id="aiMessages">
            <?php foreach ($messages as $m): ?>
                <div class="ai-msg <?= $m['role'] === 'user' ? 'user' : 'assistant' ?>">
                    <div class="who"><?= $m['role'] === 'user' ? '我' : 'AI' ?></div>
                    <div class="bubble"><?= nl2br(e($m['content'])) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="ai-suggest">
            <?php foreach ($suggestions as $s): ?>
                <button type="button" class="chip" data-ai-suggest="<?= e($s) ?>"><?= e($s) ?></button>
            <?php endforeach; ?>
        </div>
        <form class="ai-compose" id="aiForm">
            <textarea id="aiInput" rows="1" placeholder="问点什么，或说「记一笔：地铁 4 元」…" <?= $configured ? '' : 'disabled' ?>></textarea>
            <button class="btn btn-dark" id="aiSend" type="submit" <?= $configured ? '' : 'disabled' ?>><?= icon('arrow-right', 17) ?></button>
        </form>
    </div>

    <aside class="card">
        <div class="card-head"><h2>连接状态</h2></div>
        <div class="plan-row">
            <div class="plan-top"><span class="muted">API Key</span><span class="mono"><?= e($masked) ?></span></div>
            <div class="plan-top"><span class="muted">模型</span><span><?= e($model) ?></span></div>
            <div class="plan-top"><span class="muted">接口地址</span><span class="mono small"><?= e(Ai::baseUrl($uid)) ?></span></div>
        </div>
        <div class="divider"></div>
        <h3 style="font-size:13px;margin-bottom:8px">可以这样问</h3>
        <ul class="small muted" style="display:flex;flex-direction:column;gap:6px">
            <li>· 本月支出最多的是什么？</li>
            <li>· 上周餐饮花了多少？</li>
            <li>· 工资到账 8500，记在银行卡</li>
            <li>· 今年支出计划完成多少了？</li>
            <li>· 把 11 月报表导出来</li>
        </ul>
        <div class="divider"></div>
        <p class="small muted">AI 只能操作你本人的账本。记账前会确认金额与账户，删除历史记录需要你到流水页面手动操作。</p>
    </aside>
</div>
<?php $content = ob_get_clean();
$title = 'AI 助手';
include APP_ROOT . '/app/views/layout.php';

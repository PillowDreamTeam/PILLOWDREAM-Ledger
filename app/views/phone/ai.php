<?php
declare(strict_types=1);
$aiSuggestions = [
    '这个月我花了多少钱？',
    '帮我看看支出最多的分类',
    '本月还有哪些待收待支？',
    '帮我记一笔午餐 28 元',
];
?>
<div class="ph-ai-head">
    <span class="ph-ai-spark"><?= icon('spark', 20) ?></span>
    <div>
        <h1>AI 助手</h1>
        <p><?= $aiConfigured ? '已连接 DeepSeek · ' . e($aiModel) : '还没有配置 DeepSeek API' ?></p>
    </div>
</div>

<?php if (!$aiConfigured): ?>
    <div class="ph-empty-card">
        <span class="ph-empty-mark"><?= icon('spark', 22) ?></span>
        <strong>先配置 AI 助手</strong>
        <p><?= Auth::can('settings.manage') ? '在设置里填入 DeepSeek API Key，就可以用对话查账、记账和生成表格。' : '请联系系统管理员配置 DeepSeek API Key。' ?></p>
        <?php if (Auth::can('settings.manage')): ?><a class="ph-btn ph-btn-small" href="<?= e(ph_url('settings')) ?>">去设置</a><?php endif; ?>
    </div>
<?php else: ?>
    <div class="ph-chat" id="ph-chat">
        <div class="ph-bubble is-ai">
            <span class="ph-bubble-mark">枕</span>
            <div class="ph-bubble-body">
                <p>我是枕梦记账的 AI 助手。你可以直接问我账目情况，也可以让我帮你记一笔、生成报表。</p>
                <p class="ph-bubble-hint">涉及写入的操作，我会先确认再执行。</p>
            </div>
        </div>
        <?php foreach ($aiHistory as $message): ?>
            <div class="ph-bubble <?= $message['role'] === 'user' ? 'is-user' : 'is-ai' ?>">
                <?php if ($message['role'] !== 'user'): ?><span class="ph-bubble-mark">枕</span><?php endif; ?>
                <div class="ph-bubble-body">
                    <p><?= nl2br(e((string)$message['content'])) ?></p>
                </div>
            </div>
        <?php endforeach; ?>
        <div id="ph-chat-typing" class="ph-bubble is-ai" hidden>
            <span class="ph-bubble-mark">枕</span>
            <div class="ph-bubble-body"><span class="ph-typing"><i></i><i></i><i></i></span></div>
        </div>
    </div>

    <div class="ph-ai-suggest" id="ph-ai-suggest">
        <?php foreach ($aiSuggestions as $suggestion): ?>
            <button type="button" data-ai-suggestion="<?= e($suggestion) ?>"><?= e($suggestion) ?></button>
        <?php endforeach; ?>
    </div>

    <form class="ph-ai-composer" id="ph-ai-form" data-ai-form>
        <?= csrf_field() ?>
        <textarea name="message" id="ph-ai-input" rows="1" placeholder="问问这个月的账…" maxlength="2000" enterkeyhint="send"></textarea>
        <button type="submit" class="ph-ai-send" aria-label="发送"><?= icon('arrow-right', 20) ?></button>
    </form>
<?php endif; ?>

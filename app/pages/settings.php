<?php
/** 系统设置 */
require_once APP_ROOT . '/app/Mailer.php';
require_once APP_ROOT . '/app/Backup.php';

$uid = (int)Auth::id();
$tab = (string)input('tab', 'general');
if (!in_array($tab, ['general', 'appearance', 'ai', 'mail', 'backup', 'update'], true)) {
    $tab = 'general';
}

if (is_post()) {
    verify_csrf();
    $action = (string)input('action');
    try {
        switch ($action) {
            case 'save_general':
                set_setting('site_name', mb_substr(trim((string)input('site_name', '枕梦记账 PILLOWDREAM Ledger')), 0, 60), 0);
                set_setting('currency_symbol', mb_substr(trim((string)input('currency_symbol', '¥')), 0, 4), 0);
                set_setting('theme', input('default_theme') === 'dark' ? 'dark' : 'light', 0);
                flash('常规设置已保存');
                redirect(url('settings', ['tab' => 'general']));

            case 'save_appearance':
                Branding::saveCss((string)($_POST['custom_css'] ?? ''));
                Branding::saveFavicon($_FILES['favicon'] ?? null, input('remove_favicon') === '1');
                flash('站点外观已保存，刷新页面即可看到效果');
                redirect(url('settings', ['tab' => 'appearance']));

            case 'save_ai':
                $key = trim((string)($_POST['deepseek_api_key'] ?? ''));
                if ($key !== '') {
                    if (strlen($key) < 12) {
                        throw new InvalidArgumentException('API Key 看起来不完整');
                    }
                    set_setting('deepseek_api_key', $key, 0);
                }
                if (input('clear_key') === '1') {
                    forget_setting('deepseek_api_key', 0);
                }
                $model = (string)input('deepseek_model', 'deepseek-chat');
                if (!in_array($model, ['deepseek-chat', 'deepseek-reasoner'], true)) {
                    $model = 'deepseek-chat';
                }
                set_setting('deepseek_model', $model, 0);
                $base = trim((string)input('deepseek_base', 'https://api.deepseek.com'));
                if ($base !== '' && !preg_match('#^https?://#', $base)) {
                    throw new InvalidArgumentException('接口地址需以 http:// 或 https:// 开头');
                }
                set_setting('deepseek_base', rtrim($base, '/'), 0);
                set_setting('ai_persona', mb_substr(trim((string)input('ai_persona')), 0, 300), 0);
                flash('AI 配置已保存');
                redirect(url('settings', ['tab' => 'ai']));

            case 'test_ai':
                $res = Ai::test($uid);
                flash('连接成功，模型回复：' . mb_substr($res['reply'], 0, 40));
                redirect(url('settings', ['tab' => 'ai']));

            case 'save_mail':
                set_setting('smtp_host', trim((string)input('smtp_host')), 0);
                set_setting('smtp_port', (int)input('smtp_port', 465), 0);
                $secure = (string)input('smtp_secure', 'ssl');
                set_setting('smtp_secure', in_array($secure, ['ssl', 'tls', 'none'], true) ? $secure : 'ssl', 0);
                set_setting('smtp_user', trim((string)input('smtp_user')), 0);
                $pass = (string)($_POST['smtp_pass'] ?? '');
                if ($pass !== '') {
                    set_setting('smtp_pass', $pass, 0);
                }
                if (input('clear_pass') === '1') {
                    forget_setting('smtp_pass', 0);
                }
                set_setting('smtp_from', trim((string)input('smtp_from')), 0);
                set_setting('smtp_from_name', mb_substr(trim((string)input('smtp_from_name', '枕梦记账 PILLOWDREAM Ledger')), 0, 60), 0);
                set_setting('auto_report_enabled', input('auto_report_enabled') === '1' ? '1' : '0', 0);
                set_setting('auto_report_day', max(1, min(28, (int)input('auto_report_day', 1))), 0);
                set_setting('auto_report_hour', max(0, min(23, (int)input('auto_report_hour', 7))), 0);
                set_setting('auto_report_email', trim((string)input('auto_report_email')), 0);
                flash('邮件与自动报表设置已保存');
                redirect(url('settings', ['tab' => 'mail']));

            case 'test_mail':
                $to = trim((string)input('test_to'));
                if ($to === '') {
                    $me = Auth::user();
                    $to = (string)($me['email'] ?? '');
                }
                if ($to === '') {
                    throw new InvalidArgumentException('请填写收件邮箱，或先在个人资料里填写邮箱');
                }
                Mailer::send($to, '枕梦记账 · 测试邮件', '<p style="font-family:sans-serif">这是一封来自你的枕梦记账系统的测试邮件。</p><p style="color:#888;font-family:sans-serif">发送时间：' . now() . '</p>');
                flash('测试邮件已发送到 ' . $to);
                redirect(url('settings', ['tab' => 'mail']));

            case 'save_backup':
                set_setting('auto_backup_enabled', input('auto_backup_enabled') === '1' ? '1' : '0', 0);
                set_setting('backup_keep', max(3, min(200, (int)input('backup_keep', 20))), 0);
                flash('备份设置已保存');
                redirect(url('settings', ['tab' => 'backup']));

            case 'backup_now':
                $res = Backup::create('manual', $uid);
                notify($uid, 'SQL 备份完成', $res['filename'] . ' · ' . number_format($res['size'] / 1024, 1) . ' KB', url('settings', ['tab' => 'backup']), 'success');
                flash('备份完成：' . $res['filename']);
                redirect(url('settings', ['tab' => 'backup']));

            case 'backup_delete':
                $file = basename((string)input('filename'));
                $row = one('SELECT * FROM backups WHERE filename = ?', [$file]);
                if ($row) {
                    @unlink(Backup::dir() . '/' . $file);
                    q('DELETE FROM backups WHERE id = ?', [$row['id']]);
                    flash('备份已删除');
                }
                redirect(url('settings', ['tab' => 'backup']));

            case 'restore':
                if (empty($_FILES['sqlfile']['tmp_name']) || ($_FILES['sqlfile']['error'] ?? 1) !== UPLOAD_ERR_OK) {
                    throw new InvalidArgumentException('请选择要还原的 .sql 文件');
                }
                $size = (int)($_FILES['sqlfile']['size'] ?? 0);
                if ($size <= 0 || $size > 30 * 1024 * 1024) {
                    throw new InvalidArgumentException('文件大小需在 30MB 以内');
                }
                $sql = (string)file_get_contents($_FILES['sqlfile']['tmp_name']);
                Backup::create('pre_restore', $uid);
                $n = Backup::restore($sql);
                flash('数据已还原，共执行 ' . $n . ' 条语句。建议重新登录。');
                redirect(url('settings', ['tab' => 'backup']));

            case 'apply_update':
                $res = Updater::applyUpload($uid);
                $next = url('settings', ['tab' => 'update', 'updated' => time()]);
                // 更新刚写完文件，直接渲染一个不依赖新布局的完成页，避免首个请求读到新旧混合代码而白屏
                header('Content-Type: text/html; charset=utf-8');
                echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                    . '<title>更新完成 · ' . e(setting('site_name', '枕梦记账 PILLOWDREAM Ledger', 0)) . '</title>'
                    . '<style>body{margin:0;background:#f6f6f4;color:#111;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;display:grid;place-items:center;min-height:100vh}'
                    . '.box{background:#fff;border:1px solid #e4e4df;border-radius:20px;padding:40px 36px;max-width:440px;margin:24px;text-align:center;box-shadow:0 18px 60px rgba(0,0,0,.06)}'
                    . '.mark{width:56px;height:56px;border-radius:16px;background:#111;color:#fff;display:grid;place-items:center;margin:0 auto 22px;font-size:26px}'
                    . 'h1{font-size:22px;margin:0 0 10px}p{color:#777;line-height:1.8;font-size:14px;margin:0 0 22px}'
                    . 'a{display:inline-flex;align-items:center;justify-content:center;height:44px;padding:0 22px;border-radius:12px;background:#111;color:#fff;text-decoration:none;font-size:14px}'
                    . '.meta{font-size:12px;color:#999;margin-top:18px}</style></head><body><div class="box"><div class="mark">枕</div>'
                    . '<h1>更新完成</h1><p>已从 v' . e((string)$res['from']) . ' 更新到 <b>v' . e((string)$res['version']) . '</b>，写入 ' . (int)$res['files'] . ' 个文件。<br>正在加载新版本，请稍候…</p>'
                    . '<a href="' . e($next) . '">立即进入</a><div class="meta">代码备份：' . e((string)$res['backup']) . '</div></div>'
                    . '<script>setTimeout(function(){location.href=' . json_encode($next) . ';},2600);</script></body></html>';
                exit;
        }
    } catch (Throwable $ex) {
        flash($ex->getMessage(), 'err');
        redirect(url('settings', ['tab' => $tab]));
    }
}

$backups = all('SELECT * FROM backups ORDER BY id DESC LIMIT 50');
$updates = all('SELECT * FROM updates ORDER BY id DESC LIMIT 20');
$totalBackupSize = 0;
foreach ($backups as $b) {
    $totalBackupSize += (int)$b['size'];
}
$key = Ai::apiKey($uid);
$maskedKey = $key !== '' ? mb_substr($key, 0, 5) . '••••••••' . mb_substr($key, -4) : '';
$mailCfg = Mailer::config();
$mailPass = (string)setting('smtp_pass', '', 0);
$sym = setting('currency_symbol', '¥', 0);
$favicon = Branding::favicon();
$customCss = (string)setting('custom_css', '', 0);
?>
<?php ob_start(); ?>
<div class="page-head">
    <div>
        <h1>设置</h1>
        <p class="sub">整站参数、外观与图标、AI 接入、邮件推送、备份与系统更新</p>
    </div>
</div>

<div class="tabs">
    <a class="<?= $tab === 'general' ? 'is-active' : '' ?>" href="<?= e(url('settings', ['tab' => 'general'])) ?>">常规</a>
    <a class="<?= $tab === 'appearance' ? 'is-active' : '' ?>" href="<?= e(url('settings', ['tab' => 'appearance'])) ?>">外观与图标</a>
    <a class="<?= $tab === 'ai' ? 'is-active' : '' ?>" href="<?= e(url('settings', ['tab' => 'ai'])) ?>">AI 助手</a>
    <a class="<?= $tab === 'mail' ? 'is-active' : '' ?>" href="<?= e(url('settings', ['tab' => 'mail'])) ?>">邮件与月报</a>
    <a class="<?= $tab === 'backup' ? 'is-active' : '' ?>" href="<?= e(url('settings', ['tab' => 'backup'])) ?>">备份与数据</a>
    <a class="<?= $tab === 'update' ? 'is-active' : '' ?>" href="<?= e(url('settings', ['tab' => 'update'])) ?>">系统更新</a>
</div>

<?php if ($tab === 'general'): ?>
    <div class="grid-2" style="align-items:start">
        <div class="card">
            <div class="card-head"><h2>站点信息</h2></div>
            <form method="post" action="<?= e(url('settings', ['tab' => 'general'])) ?>" class="sheet-form" style="padding:0" data-once>
                <?= csrf_field() ?><input type="hidden" name="action" value="save_general">
                <label class="field"><span class="field-label">站点名称</span><input type="text" name="site_name" value="<?= e(setting('site_name', '枕梦记账 PILLOWDREAM Ledger', 0)) ?>" maxlength="60"></label>
                <div class="field-row">
                    <label class="field"><span class="field-label">货币符号</span><input type="text" name="currency_symbol" value="<?= e($sym) ?>" maxlength="4"></label>
                    <label class="field"><span class="field-label">登录页主题</span>
                        <select name="default_theme"><option value="light" <?= setting('theme', 'light', 0) === 'light' ? 'selected' : '' ?>>浅色</option><option value="dark" <?= setting('theme', 'dark', 0) === 'dark' ? 'selected' : '' ?>>深色</option></select>
                    </label>
                </div>
                <button class="btn btn-dark" type="submit">保存</button>
            </form>
        </div>

        <div class="card">
            <div class="card-head"><h2>运行信息</h2></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">程序版本</span><span class="mono">v<?= e(APP_VERSION) ?></span></div></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">PHP 版本</span><span class="mono"><?= e(PHP_VERSION) ?></span></div></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">时区</span><span class="mono"><?= e(date_default_timezone_get()) ?></span></div></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">数据库</span><span class="mono"><?= e($GLOBALS['config']['db']['name']) ?></span></div></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">今日</span><span><?= e(date('Y-m-d H:i')) ?></span></div></div>
            <div class="divider"></div>
            <h3 style="font-size:13px;margin-bottom:6px">服务器定时任务</h3>
            <p class="small muted">建议每天执行一次 crontab，用于定时记账、自动月报与自动备份：</p>
            <pre class="mono" style="background:var(--soft);padding:10px;border-radius:8px;margin-top:8px;white-space:pre-wrap;word-break:break-all">0 3 * * * php <?= e(APP_ROOT) ?>/cron.php --token=你的CRON密钥</pre>
            <p class="small muted mt-8">密钥在安装时生成，保存在 config/config.php 的 cron_token 字段。</p>
        </div>
    </div>

<?php elseif ($tab === 'appearance'): ?>
    <div class="grid-2" style="align-items:start">
        <div class="card">
            <div class="card-head"><h2>站点图标</h2><span class="hint">favicon / 手机桌面图标</span></div>
            <div class="favicon-preview">
                <?php if ($favicon): ?>
                    <img src="<?= e(Branding::faviconUrl()) ?>" alt="站点图标">
                <?php else: ?>
                    <span class="favicon-empty">枕</span>
                <?php endif; ?>
                <div>
                    <strong><?= $favicon ? '已使用自定义图标' : '正在使用默认图标' ?></strong>
                    <small><?= $favicon ? e($favicon['name']) : 'PNG / ICO / JPG，建议 192×192 或 512×512' ?></small>
                </div>
            </div>
            <form method="post" action="<?= e(url('settings', ['tab' => 'appearance'])) ?>" enctype="multipart/form-data" class="sheet-form" style="padding:0;margin-top:16px" data-once>
                <?= csrf_field() ?><input type="hidden" name="action" value="save_appearance">
                <label class="field"><span class="field-label">上传新图标 <span class="muted" style="font-weight:400">PNG / ICO / JPG，≤512KB</span></span>
                    <label class="file-field">
                        <input type="file" name="favicon" accept=".png,.ico,.jpg,.jpeg,image/png,image/x-icon,image/jpeg">
                        <span class="file-field-btn">选择图标</span>
                        <span class="file-field-name" data-file-name><?= $favicon ? '当前：' . e($favicon['name']) : '未选择文件' ?></span>
                    </label>
                </label>
                <?php if ($favicon): ?>
                    <label class="check"><input type="checkbox" name="remove_favicon" value="1"><span>恢复默认图标</span></label>
                <?php endif; ?>
                <label class="field mt-16"><span class="field-label">自定义 CSS <span class="muted" style="font-weight:400">全站生效，最多 100KB</span></span>
                    <textarea name="custom_css" rows="12" class="mono" spellcheck="false" placeholder="/* 例如：&#10;:root { --radius: 18px; }&#10;.card { border-color:#ddd; } */"><?= e($customCss) ?></textarea>
                </label>
                <button class="btn btn-dark" type="submit">保存外观</button>
            </form>
        </div>
        <div class="card">
            <div class="card-head"><h2>样式说明</h2></div>
            <p class="small muted">图标会同时用于浏览器标签页、登录页、手机添加到主屏幕的图标。自定义 CSS 会追加在内置样式之后，可以调整圆角、间距、颜色等。</p>
            <div class="divider"></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">图标地址</span><span class="mono small">index.php?r=brand</span></div></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">样式作用域</span><b>整站 + 登录页</b></div></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">权限</span><b>仅系统管理员</b></div></div>
            <p class="small muted mt-16">自定义 CSS 由管理员直接编写，系统只过滤 <span class="mono">&lt;/style</span> 闭合标签，避免破坏页面结构；请勿粘贴来源不明的样式。</p>
        </div>
    </div>

<?php elseif ($tab === 'ai'): ?>
    <div class="grid-2" style="align-items:start">
        <div class="card">
            <div class="card-head"><h2>DeepSeek 接入</h2><span class="badge <?= $key ? 'dark' : 'line' ?>"><?= $key ? '已配置' : '未配置' ?></span></div>
            <form method="post" action="<?= e(url('settings', ['tab' => 'ai'])) ?>" class="sheet-form" style="padding:0" data-once>
                <?= csrf_field() ?><input type="hidden" name="action" value="save_ai">
                <label class="field"><span class="field-label">API Key</span>
                    <input type="password" name="deepseek_api_key" placeholder="<?= $maskedKey !== '' ? e($maskedKey . '（留空则不修改）') : 'sk-...' ?>" autocomplete="off">
                </label>
                <div class="field-row">
                    <label class="field"><span class="field-label">模型</span>
                        <select name="deepseek_model">
                            <option value="deepseek-chat" <?= setting('deepseek_model', 'deepseek-chat', 0) === 'deepseek-chat' ? 'selected' : '' ?>>deepseek-chat（推荐）</option>
                            <option value="deepseek-reasoner" <?= setting('deepseek_model', 'deepseek-chat', 0) === 'deepseek-reasoner' ? 'selected' : '' ?>>deepseek-reasoner</option>
                        </select>
                    </label>
                    <label class="field"><span class="field-label">接口地址</span><input type="text" name="deepseek_base" value="<?= e(setting('deepseek_base', 'https://api.deepseek.com', 0)) ?>" placeholder="https://api.deepseek.com"></label>
                </div>
                <label class="field"><span class="field-label">回复风格（可选）</span>
                    <textarea name="ai_persona" maxlength="300" placeholder="例如：像朋友一样简短、温和，少用专业术语"><?= e(setting('ai_persona', '', 0)) ?></textarea>
                </label>
                <label class="checkbox"><input type="checkbox" name="clear_key" value="1"> 清空已保存的 Key</label>
                <div class="flex gap-10">
                    <button class="btn btn-dark" type="submit">保存配置</button>
                </div>
            </form>
            <?php if ($key): ?>
                <form method="post" action="<?= e(url('settings', ['tab' => 'ai'])) ?>" class="mt-8">
                    <?= csrf_field() ?><input type="hidden" name="action" value="test_ai">
                    <button class="btn btn-ghost" type="submit">测试连接</button>
                </form>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-head"><h2>说明</h2></div>
            <ul class="small muted" style="display:flex;flex-direction:column;gap:8px">
                <li>· Key 保存在你自己的数据库 `settings` 表中，不会上传到任何第三方。</li>
                <li>· AI 只能读写当前登录用户的账本，所有写操作都会在通知中心留痕。</li>
                <li>· 常用问题：「这个月花了多少」「本月支出分类」「记一笔：地铁 4 元」「导出上月报表」。</li>
                <li>· 如果服务器无法访问外网，AI 功能会提示连接失败，不影响记账与报表。</li>
                <li>· 模型调用按 DeepSeek 官方计费，请留意额度。</li>
            </ul>
            <div class="divider"></div>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('ai')) ?>"><?= icon('spark', 15) ?> 打开 AI 助手</a>
        </div>
    </div>

<?php elseif ($tab === 'mail'): ?>
    <div class="grid-2" style="align-items:start">
        <div class="card">
            <div class="card-head"><h2>SMTP 发信</h2><span class="badge <?= Mailer::configured() ? 'dark' : 'line' ?>"><?= Mailer::configured() ? '已配置' : '未配置' ?></span></div>
            <form method="post" action="<?= e(url('settings', ['tab' => 'mail'])) ?>" class="sheet-form" style="padding:0" data-once>
                <?= csrf_field() ?><input type="hidden" name="action" value="save_mail">
                <div class="field-row">
                    <label class="field"><span class="field-label">SMTP 服务器</span><input type="text" name="smtp_host" value="<?= e($mailCfg['host']) ?>" placeholder="smtp.qq.com"></label>
                    <label class="field"><span class="field-label">端口</span><input type="number" name="smtp_port" value="<?= (int)$mailCfg['port'] ?>"></label>
                </div>
                <div class="field-row">
                    <label class="field"><span class="field-label">加密方式</span>
                        <select name="smtp_secure">
                            <option value="ssl" <?= $mailCfg['secure'] === 'ssl' ? 'selected' : '' ?>>SSL（465）</option>
                            <option value="tls" <?= $mailCfg['secure'] === 'tls' ? 'selected' : '' ?>>STARTTLS（587）</option>
                            <option value="none" <?= $mailCfg['secure'] === 'none' ? 'selected' : '' ?>>不加密</option>
                        </select>
                    </label>
                    <label class="field"><span class="field-label">发件邮箱</span><input type="email" name="smtp_from" value="<?= e($mailCfg['from']) ?>" placeholder="me@example.com"></label>
                </div>
                <label class="field"><span class="field-label">发件人名称</span><input type="text" name="smtp_from_name" value="<?= e($mailCfg['from_name']) ?>"></label>
                <div class="field-row">
                    <label class="field"><span class="field-label">账号</span><input type="text" name="smtp_user" value="<?= e($mailCfg['user']) ?>" autocomplete="off"></label>
                    <label class="field"><span class="field-label">密码 / 授权码</span><input type="password" name="smtp_pass" placeholder="<?= $mailPass !== '' ? '已保存，留空不修改' : '' ?>" autocomplete="new-password"></label>
                </div>
                <label class="checkbox"><input type="checkbox" name="clear_pass" value="1"> 清空已保存的密码</label>

                <div class="divider"></div>
                <h3 style="font-size:13px;margin-bottom:10px">自动月度 Excel</h3>
                <label class="checkbox" style="margin-bottom:10px"><input type="checkbox" name="auto_report_enabled" value="1" <?= setting('auto_report_enabled', '0', 0) === '1' ? 'checked' : '' ?>> 每月自动生成上月账单并邮件推送</label>
                <div class="field-row">
                    <label class="field"><span class="field-label">每月几号发送</span><input type="number" name="auto_report_day" min="1" max="28" value="<?= (int)setting('auto_report_day', 1, 0) ?>"></label>
                    <label class="field"><span class="field-label">几点之后发送</span><input type="number" name="auto_report_hour" min="0" max="23" value="<?= (int)setting('auto_report_hour', 7, 0) ?>"></label>
                </div>
                <label class="field"><span class="field-label">统一收件邮箱（留空则发到各用户自己的邮箱）</span><input type="email" name="auto_report_email" value="<?= e(setting('auto_report_email', '', 0)) ?>" placeholder="可选"></label>
                <button class="btn btn-dark" type="submit">保存设置</button>
            </form>
        </div>

        <div class="card">
            <div class="card-head"><h2>发送测试</h2></div>
            <form method="post" action="<?= e(url('settings', ['tab' => 'mail'])) ?>" class="sheet-form" style="padding:0">
                <?= csrf_field() ?><input type="hidden" name="action" value="test_mail">
                <label class="field"><span class="field-label">收件邮箱</span><input type="email" name="test_to" placeholder="<?= e(Auth::user()['email'] ?: '留空则发到自己资料里的邮箱') ?>"></label>
                <button class="btn btn-ghost" type="submit">发送测试邮件</button>
            </form>
            <div class="divider"></div>
            <p class="small muted">自动月报会生成 `.xlsx` 附件，同时在「通知中心」留一条记录。定时发送依赖 `cron.php` 每天运行一次。</p>
            <p class="small muted mt-8">常用配置：QQ 邮箱 smtp.qq.com + SSL 465 + 授权码；163 邮箱 smtp.163.com + SSL 465。</p>
        </div>
    </div>

<?php elseif ($tab === 'backup'): ?>
    <div class="grid-2" style="align-items:start">
        <div class="card">
            <div class="card-head"><h2>自动备份</h2><span class="hint">纯 PHP 导出，无需 mysqldump</span></div>
            <form method="post" action="<?= e(url('settings', ['tab' => 'backup'])) ?>" class="sheet-form" style="padding:0" data-once>
                <?= csrf_field() ?><input type="hidden" name="action" value="save_backup">
                <label class="checkbox"><input type="checkbox" name="auto_backup_enabled" value="1" <?= setting('auto_backup_enabled', '0', 0) === '1' ? 'checked' : '' ?>> 每天自动备份一次数据库</label>
                <label class="field"><span class="field-label">最多保留份数</span><input type="number" name="backup_keep" min="3" max="200" value="<?= (int)setting('backup_keep', 20, 0) ?>"></label>
                <button class="btn btn-dark" type="submit">保存</button>
            </form>
            <div class="divider"></div>
            <form method="post" action="<?= e(url('settings', ['tab' => 'backup'])) ?>" data-once>
                <?= csrf_field() ?><input type="hidden" name="action" value="backup_now">
                <button class="btn btn-dark btn-block" type="submit"><?= icon('database', 16) ?> 立即备份</button>
            </form>
            <p class="small muted mt-8">备份文件保存在 <span class="mono">storage/backups/</span>，建议定期下载到本地。</p>
        </div>

        <div class="card">
            <div class="card-head"><h2>数据自主</h2></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">我的数据（JSON）</span><a class="small" style="text-decoration:underline" href="<?= e('index.php?r=export&what=data') ?>">下载</a></div></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">备份数量</span><span><?= count($backups) ?> 份</span></div></div>
            <div class="plan-row"><div class="plan-top"><span class="muted">占用空间</span><span><?= e(number_format($totalBackupSize / 1024 / 1024, 2)) ?> MB</span></div></div>
            <div class="divider"></div>
            <h3 style="font-size:13px;margin-bottom:8px">从备份还原</h3>
            <form method="post" action="<?= e(url('settings', ['tab' => 'backup'])) ?>" enctype="multipart/form-data" data-confirm="还原会覆盖当前全部数据（会自动先备份一次），确定继续吗？">
                <?= csrf_field() ?><input type="hidden" name="action" value="restore">
                <label class="file-field">
                    <input type="file" name="sqlfile" accept=".sql" required>
                    <span class="file-field-btn">选择文件</span>
                    <span class="file-field-name" data-file-name>未选择备份 .sql</span>
                </label>
                <button class="btn btn-ghost mt-8" type="submit">上传并还原</button>
            </form>
        </div>
    </div>

    <div class="card mt-16">
        <div class="card-head"><h2>备份记录</h2><span class="hint">最近 <?= count($backups) ?> 份</span></div>
        <?php if (!$backups): ?>
            <div class="empty">还没有备份，点击「立即备份」生成第一份</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>文件名</th><th>类型</th><th class="right">大小</th><th>时间</th><th class="right">操作</th></tr></thead>
                    <tbody>
                    <?php foreach ($backups as $b): ?>
                        <tr>
                            <td class="mono"><?= e($b['filename']) ?></td>
                            <td><span class="badge"><?= $b['kind'] === 'auto' ? '自动' : ($b['kind'] === 'pre_restore' ? '还原前' : '手动') ?></span></td>
                            <td class="right num"><?= e(number_format((int)$b['size'] / 1024, 1)) ?> KB</td>
                            <td class="muted small"><?= e($b['created_at']) ?></td>
                            <td class="right">
                                <div class="flex gap-6" style="justify-content:flex-end">
                                    <a class="icon-btn" href="<?= e('index.php?r=export&what=backup&file=' . rawurlencode($b['filename'])) ?>" title="下载"><?= icon('download', 15) ?></a>
                                    <form method="post" action="<?= e(url('settings', ['tab' => 'backup'])) ?>" data-confirm="删除这份备份文件？" style="display:inline">
                                        <?= csrf_field() ?><input type="hidden" name="action" value="backup_delete"><input type="hidden" name="filename" value="<?= e($b['filename']) ?>">
                                        <button class="icon-btn" type="submit" title="删除"><?= icon('trash', 15) ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php elseif ($tab === 'update'): ?>
    <div class="grid-2" style="align-items:start">
        <div class="card">
            <div class="card-head"><h2>当前版本</h2><span class="hint">PILLOWDREAM Ledger</span></div>
            <div class="stat">
                <span class="stat-label">程序版本</span>
                <span class="stat-value sm">v<?= e(APP_VERSION) ?></span>
                <span class="muted small">数据库结构 v<?= (int)setting('schema_version', 1, 0) ?> · PHP <?= e(PHP_VERSION) ?></span>
            </div>
            <div class="notice-item" style="margin-top:14px">
                <div class="notice-ic"><?= icon('upload', 15) ?></div>
                <div class="notice-body">
                    <strong>上传更新包</strong>
                    <p>更新前会自动备份当前代码与数据库。更新期间请不要关闭页面。</p>
                </div>
            </div>
            <form method="post" action="<?= e(url('settings', ['tab' => 'update'])) ?>" class="sheet-form" style="padding:0;margin-top:12px" enctype="multipart/form-data">
                <?= csrf_field() ?><input type="hidden" name="action" value="apply_update">
                <div class="field"><span class="field-label">更新包（.zip，≤50MB）</span>
                    <label class="file-field">
                        <input type="file" name="update_zip" accept=".zip,application/zip" required>
                        <span class="file-field-btn">选择更新包</span>
                        <span class="file-field-name" data-file-name>未选择文件</span>
                    </label>
                </div>
                <button class="btn btn-dark" type="submit">校验并更新</button>
            </form>
            <p class="small muted mt-8">更新包必须包含 <span class="mono">manifest.json</span>，且只允许写入程序目录，不会覆盖 <span class="mono">config/</span> 与 <span class="mono">storage/</span>。</p>
        </div>

        <div class="card">
            <div class="card-head"><h2>更新包格式</h2><span class="hint">给后续版本用</span></div>
            <pre class="mono" style="white-space:pre-wrap;word-break:break-all;font-size:11.5px;background:var(--bg);padding:12px;border-radius:8px;line-height:1.7">manifest.json
{
  "product": "pillowdream-ledger",
  "version": "1.0.1",
  "notes": "本次更新说明"
}

app/…  assets/…  sql/…
index.php  cron.php  VERSION</pre>
            <p class="small muted mt-8">版本号需大于或等于当前版本；<span class="mono">sql/migrations/*.sql</span> 会在更新后自动执行一次。</p>
        </div>
    </div>

    <div class="card mt-16">
        <div class="card-head"><h2>更新记录</h2><span class="hint">最近 <?= count($updates) ?> 次</span></div>
        <?php if (!$updates): ?>
            <div class="empty">还没有上传过更新包</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>版本</th><th>更新包</th><th>状态</th><th>说明</th><th>时间</th></tr></thead>
                    <tbody>
                    <?php foreach ($updates as $u): ?>
                        <tr>
                            <td class="mono">v<?= e($u['from_version'] ?: '—') ?> → v<?= e($u['to_version'] ?: '—') ?></td>
                            <td class="small"><?= e($u['package']) ?></td>
                            <td><span class="badge <?= $u['status'] === 'success' ? 'dark' : '' ?>"><?= $u['status'] === 'success' ? '成功' : '失败' ?></span></td>
                            <td class="small muted"><?= e($u['note']) ?></td>
                            <td class="muted small"><?= e($u['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php $content = ob_get_clean();
$title = '设置';
include APP_ROOT . '/app/views/layout.php';

<?php
/**
 * 枕梦记账 PILLOWDREAM Ledger · 安装向导
 * 首次访问会自动跳转到这里。安装完成后建议删除本文件。
 */
declare(strict_types=1);
mb_internal_encoding('UTF-8');
date_default_timezone_set('Asia/Shanghai');

$configFile = __DIR__ . '/config/config.php';
$installed = is_file($configFile);
$errors = [];
$success = false;
$cronToken = '';

function h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function split_sql(string $sql): array
{
    $out = [];
    $buf = '';
    $inS = false;
    $len = strlen($sql);
    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        if ($ch === '\\' && $inS) {
            $buf .= $ch . ($sql[$i + 1] ?? '');
            $i++;
            continue;
        }
        if ($ch === "'") {
            $inS = !$inS;
        }
        if ($ch === ';' && !$inS) {
            $out[] = trim($buf);
            $buf = '';
            continue;
        }
        $buf .= $ch;
    }
    if (trim($buf) !== '') {
        $out[] = trim($buf);
    }
    // 去掉纯注释语句
    return array_values(array_filter($out, static function ($s) {
        $lines = preg_split('/\R/', $s);
        $kept = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*(--|#)/', $line)) {
                continue;
            }
            $kept[] = $line;
        }
        return trim(implode("\n", $kept)) !== '';
    }));
}

$defaults = [
    'db_host' => 'localhost',
    'db_port' => '3306',
    'db_name' => 'pillowdream_ledger',
    'db_user' => 'root',
    'db_pass' => '',
    'site_name' => '枕梦记账 PILLOWDREAM Ledger',
    'admin_user' => 'admin',
    'admin_name' => '管理员',
];

if (!$installed && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = array_merge($defaults, array_map(static fn($v) => is_string($v) ? trim($v) : $v, $_POST));
    $adminPass = (string)($_POST['admin_pass'] ?? '');
    $adminPass2 = (string)($_POST['admin_pass2'] ?? '');

    if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', (string)$in['admin_user'])) {
        $errors[] = '管理员用户名需为 3–30 位字母、数字或下划线';
    }
    if (strlen($adminPass) < 8) {
        $errors[] = '管理员密码至少 8 位';
    }
    if ($adminPass !== $adminPass2) {
        $errors[] = '两次输入的密码不一致';
    }
    if (!preg_match('/^[A-Za-z0-9_\-]+$/', (string)$in['db_name'])) {
        $errors[] = '数据库名只能包含字母、数字、下划线和短横线';
    }
    if (!is_dir(__DIR__ . '/config') || !is_writable(__DIR__ . '/config')) {
        $errors[] = 'config 目录不可写，请先设置权限（chmod 755 config）';
    }

    if (!$errors) {
        try {
            $dsn = 'mysql:host=' . $in['db_host'] . ';port=' . (int)$in['db_port'] . ';charset=utf8mb4';
            $pdo = new PDO($dsn, $in['db_user'], $in['db_pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . $in['db_name'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo->exec('USE `' . $in['db_name'] . '`');

            $schema = (string)file_get_contents(__DIR__ . '/sql/schema.sql');
            foreach (split_sql($schema) as $stmt) {
                $pdo->exec($stmt);
            }

            $check = $pdo->prepare('SELECT id FROM users WHERE username = ?');
            $check->execute([$in['admin_user']]);
            if ($check->fetch()) {
                throw new RuntimeException('用户名 ' . $in['admin_user'] . ' 已存在，请换一个');
            }
            $st = $pdo->prepare('INSERT INTO users (username, password_hash, display_name, email, role_id, status, created_at) VALUES (?,?,?,?,1,1,?)');
            $st->execute([
                $in['admin_user'],
                password_hash($adminPass, PASSWORD_DEFAULT),
                $in['admin_name'] !== '' ? $in['admin_name'] : '管理员',
                (string)($in['admin_email'] ?? ''),
                date('Y-m-d H:i:s'),
            ]);
            $uid = (int)$pdo->lastInsertId();

            // 默认账本
            $ledgerStmt = $pdo->prepare('INSERT INTO ledgers (name, owner_id, kind, currency, note, archived, created_at) VALUES (?,?,?,?,?,0,?)');
            $ledgerStmt->execute(['我的账本', $uid, 'personal', 'CNY', '', date('Y-m-d H:i:s')]);
            $lid = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO ledger_members (ledger_id, user_id, role, created_at) VALUES (?,?,?,?)')
                ->execute([$lid, $uid, 'owner', date('Y-m-d H:i:s')]);

            // 默认账户
            $acc = $pdo->prepare('INSERT INTO accounts (user_id, ledger_id, name, type, initial_balance, sort, created_at) VALUES (?,?,?,?,0,?,?)');
            foreach ([['现金', 'cash'], ['微信', 'wechat'], ['支付宝', 'alipay'], ['银行卡', 'bank']] as $i => $a) {
                $acc->execute([$uid, $lid, $a[0], $a[1], ($i + 1) * 10, date('Y-m-d H:i:s')]);
            }
            // 默认分类
            $cat = $pdo->prepare('INSERT INTO categories (user_id, ledger_id, name, type, parent_id, sort) VALUES (?,?,?,?,NULL,?)');
            $sub = $pdo->prepare('INSERT INTO categories (user_id, ledger_id, name, type, parent_id, sort) VALUES (?,?,?,?,?,?)');
            $tree = [
                'expense' => [
                    '餐饮' => ['早餐', '午餐', '晚餐', '外卖', '咖啡奶茶'],
                    '交通' => ['公交地铁', '打车', '加油', '停车'],
                    '购物' => ['日用百货', '服饰', '数码'],
                    '居住' => ['房租', '水电燃气', '物业'],
                    '娱乐' => ['电影', '游戏', '旅行'],
                    '医疗' => ['药品', '门诊'],
                    '学习' => ['书籍', '课程', '文具'],
                    '人情' => ['红包', '礼物'],
                ],
                'income' => [
                    '工资' => ['基本工资', '加班'],
                    '奖金' => [],
                    '兼职' => [],
                    '理财' => ['利息', '基金'],
                    '红包' => [],
                    '其他收入' => [],
                ],
            ];
            $sort = 0;
            foreach ($tree as $type => $groups) {
                foreach ($groups as $parent => $children) {
                    $sort += 10;
                    $cat->execute([$uid, $lid, $parent, $type, $sort]);
                    $pid = (int)$pdo->lastInsertId();
                    $cs = 0;
                    foreach ($children as $child) {
                        $cs += 10;
                        $sub->execute([$uid, $lid, $child, $type, $pid, $cs]);
                    }
                }
            }

            $pdo->prepare('INSERT INTO settings (user_id, skey, svalue) VALUES (0, ?, ?)')
                ->execute(['site_name', $in['site_name'] !== '' ? $in['site_name'] : '枕梦记账']);
            $pdo->prepare('INSERT INTO settings (user_id, skey, svalue) VALUES (0, ?, ?)')
                ->execute(['schema_version', '3']);
            $pdo->prepare('INSERT INTO notifications (user_id, title, body, link, level, created_at) VALUES (?,?,?,?,?,?)')
                ->execute([$uid, '欢迎使用枕梦记账', '安装完成，账户和分类已准备好，开始记第一笔吧。', 'index.php?r=dashboard', 'success', date('Y-m-d H:i:s')]);

            $cronToken = bin2hex(random_bytes(16));
            $config = "<?php\n// 枕梦记账 PILLOWDREAM Ledger 配置文件（由安装向导生成）\nreturn [\n"
                . "    'db' => [\n"
                . "        'host' => " . var_export($in['db_host'], true) . ",\n"
                . "        'port' => " . (int)$in['db_port'] . ",\n"
                . "        'name' => " . var_export($in['db_name'], true) . ",\n"
                . "        'user' => " . var_export($in['db_user'], true) . ",\n"
                . "        'pass' => " . var_export($in['db_pass'], true) . ",\n"
                . "        'charset' => 'utf8mb4',\n"
                . "    ],\n"
                . "    'app' => [\n"
                . "        'name' => " . var_export($in['site_name'] !== '' ? $in['site_name'] : '枕梦记账 PILLOWDREAM Ledger', true) . ",\n"
                . "        'timezone' => 'Asia/Shanghai',\n"
                . "        'debug' => false,\n"
                . "        'cron_token' => " . var_export($cronToken, true) . ",\n"
                . "    ],\n"
                . "];\n";
            if (file_put_contents($configFile, $config) === false) {
                throw new RuntimeException('配置文件写入失败，请检查 config 目录权限');
            }
            foreach (['storage/backups', 'storage/reports', 'storage/logs', 'storage/uploads', 'storage/uploads/pending', 'storage/brand', 'storage/updates'] as $dir) {
                if (!is_dir(__DIR__ . '/' . $dir)) {
                    @mkdir(__DIR__ . '/' . $dir, 0755, true);
                }
            }
            $success = true;
        } catch (Throwable $ex) {
            $errors[] = '安装失败：' . $ex->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>安装 · 枕梦记账 PILLOWDREAM Ledger</title>
<link rel="stylesheet" href="assets/css/app.css">
<style>
body { background: #f6f6f4; }
.install { max-width: 720px; margin: 0 auto; padding: 48px 20px 80px; }
.install .brand { display:flex; align-items:center; gap:12px; margin-bottom: 26px; }
.install .brand-mark { width:40px;height:40px;border-radius:12px;background:#111;color:#fff;display:grid;place-items:center;font-size:19px; }
.install h1 { font-size: 26px; letter-spacing: -.02em; margin-bottom: 6px; }
.install .lead { color:#8c8c88; font-size:13.5px; margin-bottom: 26px; }
.install .card { margin-bottom: 16px; }
.install label.field { margin-bottom: 12px; }
.install .btn { width: 100%; height: 44px; }
.install .grid2 { display:grid;grid-template-columns:1fr 1fr;gap:12px; }
.install .ok-box { border:1px solid #111;border-radius:16px;padding:28px;background:#fff; }
.install pre { background:#f1f1ed;padding:12px;border-radius:10px;overflow-x:auto;font-size:12px; }
@media (max-width: 600px) { .install .grid2 { grid-template-columns:1fr; } }
</style>
</head>
<body>
<div class="install">
    <div class="brand">
        <span class="brand-mark">枕</span>
        <div>
            <strong style="font-size:16px;letter-spacing:.04em">枕梦记账 PILLOWDREAM Ledger</strong>
            <div style="font-size:9.5px;letter-spacing:.22em;color:#8c8c88">PERSONAL FINANCE</div>
        </div>
    </div>

    <?php if ($installed && !$success): ?>
        <div class="ok-box">
            <h1>已经安装过了</h1>
            <p class="lead" style="margin:10px 0 20px">检测到 <span class="mono">config/config.php</span> 已存在。如需重装，请先备份并删除该文件。</p>
            <a class="btn btn-dark" href="index.php?r=login" style="display:flex;align-items:center;justify-content:center">进入登录页</a>
        </div>
    <?php elseif ($success): ?>
        <div class="ok-box">
            <h1>安装完成</h1>
            <p class="lead" style="margin:10px 0 18px">数据库、管理员账号和默认分类都已准备好。</p>
            <p class="small muted">管理员：<b><?= h($_POST['admin_user']) ?></b></p>
            <p class="small muted" style="margin-top:6px">服务器定时任务（每天 3 点执行）：</p>
            <pre>0 3 * * * php <?= h(__DIR__) ?>/cron.php --token=<?= h($cronToken) ?></pre>
            <p class="small muted" style="margin:12px 0 18px">出于安全考虑，请安装完成后删除 <span class="mono">install.php</span>，并为 <span class="mono">config/</span>、<span class="mono">storage/</span> 设置禁止外网访问。</p>
            <a class="btn btn-dark" href="index.php?r=login" style="display:flex;align-items:center;justify-content:center">去登录</a>
        </div>
    <?php else: ?>
        <h1>安装向导</h1>
        <p class="lead">三步完成：填写数据库 → 创建管理员 → 开始记账。所有数据都保存在你自己的 MySQL 里。</p>

        <?php foreach ($errors as $err): ?>
            <div class="flash flash-err"><?= h($err) ?></div>
        <?php endforeach; ?>

        <form method="post" action="install.php">
            <div class="card">
                <div class="card-head"><h2>1. 数据库</h2><span class="hint">MySQL 5.7+ / 8.0</span></div>
                <div class="grid2">
                    <label class="field"><span class="field-label">主机</span><input type="text" name="db_host" value="<?= h($_POST['db_host'] ?? $defaults['db_host']) ?>" required></label>
                    <label class="field"><span class="field-label">端口</span><input type="number" name="db_port" value="<?= h($_POST['db_port'] ?? $defaults['db_port']) ?>" required></label>
                    <label class="field"><span class="field-label">数据库名</span><input type="text" name="db_name" value="<?= h($_POST['db_name'] ?? $defaults['db_name']) ?>" required></label>
                    <label class="field"><span class="field-label">用户名</span><input type="text" name="db_user" value="<?= h($_POST['db_user'] ?? $defaults['db_user']) ?>" required></label>
                </div>
                <label class="field"><span class="field-label">密码</span><input type="password" name="db_pass" value="" autocomplete="off"></label>
                <p class="small muted">若数据库不存在，向导会尝试创建（需要账号有 CREATE 权限）。</p>
            </div>

            <div class="card">
                <div class="card-head"><h2>2. 站点与管理员</h2></div>
                <label class="field"><span class="field-label">站点名称</span><input type="text" name="site_name" value="<?= h($_POST['site_name'] ?? $defaults['site_name']) ?>"></label>
                <div class="grid2">
                    <label class="field"><span class="field-label">管理员用户名</span><input type="text" name="admin_user" value="<?= h($_POST['admin_user'] ?? $defaults['admin_user']) ?>" required></label>
                    <label class="field"><span class="field-label">显示名称</span><input type="text" name="admin_name" value="<?= h($_POST['admin_name'] ?? $defaults['admin_name']) ?>"></label>
                </div>
                <label class="field"><span class="field-label">邮箱（接收月报，可留空）</span><input type="email" name="admin_email" value="<?= h($_POST['admin_email'] ?? '') ?>"></label>
                <div class="grid2">
                    <label class="field"><span class="field-label">密码（≥8 位）</span><input type="password" name="admin_pass" required minlength="8"></label>
                    <label class="field"><span class="field-label">确认密码</span><input type="password" name="admin_pass2" required minlength="8"></label>
                </div>
            </div>

            <button class="btn btn-dark" type="submit">开始安装</button>
        </form>
        <p class="small muted" style="text-align:center;margin-top:16px">安装完成后记得删除 install.php</p>
    <?php endif; ?>
</div>
</body>
</html>

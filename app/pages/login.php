<?php
require_once APP_ROOT . '/app/views/icons.php';

if (Auth::check()) {
    redirect(url('dashboard'));
}

$error = '';
$username = '';
if (is_post()) {
    verify_csrf();
    $username = (string)input('username');
    $password = (string)($_POST['password'] ?? '');
    if ($username === '' || $password === '') {
        $error = '请输入用户名和密码。';
    } else {
        [$ok, $msg] = Auth::attempt($username, $password);
        if ($ok) {
            $intended = $_SESSION['_intended'] ?? '';
            unset($_SESSION['_intended']);
            if (is_string($intended) && strpos($intended, 'index.php') !== false && strpos($intended, 'r=login') === false) {
                redirect($intended);
            }
            redirect(url('dashboard'));
        }
        $error = $msg;
    }
}
$siteName = setting('site_name', '枕梦记账 PILLOWDREAM Ledger', 0);
$brandCss = Branding::customCss();
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?= e(setting('theme', 'light', 0)) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#111111">
<title>登录 · <?= e($siteName) ?></title>
<link rel="manifest" href="<?= e(base_url('manifest.webmanifest')) ?>">
<link rel="icon" type="<?= e(Branding::faviconType()) ?>" href="<?= e(Branding::faviconUrl()) ?>">
<link rel="apple-touch-icon" href="<?= e(Branding::faviconUrl()) ?>">
<link rel="stylesheet" href="<?= e(base_url('assets/css/app.css')) ?>?v=<?= APP_VERSION ?>">
<?php if ($brandCss !== ''): ?><style id="site-custom-css"><?= $brandCss ?></style><?php endif; ?>
</head>
<body>
<div class="auth-wrap">
    <div class="auth-art">
        <div class="mark">PILLOWDREAM · 枕梦记账</div>
        <div>
            <h1>把每一笔<br>都记得清楚。</h1>
            <p>账户、流水、报表与计划，一套干净的黑白账簿。数据留在你自己的服务器上。</p>
        </div>
        <div class="mark">PERSONAL FINANCE · <?= date('Y') ?></div>
        <svg class="lines" viewBox="0 0 600 800" preserveAspectRatio="none">
            <path d="M0 560 C120 520 180 640 300 600 S480 470 600 520" fill="none" stroke="#fff" stroke-width="1"/>
            <path d="M0 600 C120 560 180 680 300 640 S480 510 600 560" fill="none" stroke="#fff" stroke-width="1"/>
            <path d="M0 640 C120 600 180 720 300 680 S480 550 600 600" fill="none" stroke="#fff" stroke-width="1"/>
            <circle cx="300" cy="600" r="4" fill="#fff"/>
        </svg>
    </div>

    <div class="auth-form">
        <div class="auth-form-inner">
            <h2>欢迎回来</h2>
            <p class="hint">登录你的账簿，继续记录。</p>

            <?php if ($error): ?>
                <div class="flash flash-err"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('login')) ?>">
                <?= csrf_field() ?>
                <label class="field">
                    <span class="field-label">用户名</span>
                    <input type="text" name="username" value="<?= e($username) ?>" required autofocus autocomplete="username">
                </label>
                <label class="field">
                    <span class="field-label">密码</span>
                    <input type="password" name="password" required autocomplete="current-password">
                </label>
                <button class="btn btn-dark btn-block mt-16" type="submit">登录</button>
            </form>

            <p class="auth-foot">数据自主托管 · 多用户 · 黑白极简</p>
        </div>
    </div>
</div>
</body>
</html>

<?php
/** 通用错误页（403 / 404），由 require_perm 或路由直接 include */
$code = $code ?? 404;
$title = $title ?? '页面不存在';
$desc = $desc ?? '这个地址可能已经失效，或者链接输错了。';
$back = $back ?? url('dashboard');
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?= e(setting('theme', 'light', 0)) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= (int)$code ?> · <?= e($title) ?> · <?= e(setting('site_name', '枕梦记账 PILLOWDREAM Ledger', 0)) ?></title>
<link rel="stylesheet" href="<?= e(base_url('assets/css/app.css')) ?>?v=<?= APP_VERSION ?>">
</head>
<body>
<div class="auth-wrap" style="grid-template-columns:1fr">
    <div style="display:grid;place-items:center;padding:40px 20px">
        <div style="max-width:440px;width:100%;text-align:center">
            <div class="brand-mark" style="width:44px;height:44px;border-radius:13px;background:var(--solid);color:var(--on-solid);display:grid;place-items:center;font-size:20px;margin:0 auto 22px">枕</div>
            <div style="font-size:64px;font-weight:600;letter-spacing:-.05em;line-height:1"><?= (int)$code ?></div>
            <h1 style="font-size:20px;margin:14px 0 8px;font-weight:600"><?= e($title) ?></h1>
            <p class="muted" style="font-size:13.5px;line-height:1.7;margin-bottom:26px"><?= e($desc) ?></p>
            <a class="btn btn-dark" href="<?= e($back) ?>" style="display:inline-flex;align-items:center;justify-content:center;min-width:160px">返回概览</a>
        </div>
    </div>
</div>
</body>
</html>

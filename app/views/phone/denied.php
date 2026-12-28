<?php
declare(strict_types=1);
?>
<div class="ph-denied">
    <span class="ph-denied-mark"><?= icon('close', 24) ?></span>
    <h1>暂时进不去</h1>
    <p><?= e($phDenied ?: '当前账号没有访问这个页面的权限。') ?></p>
    <a class="ph-btn ph-btn-primary" href="<?= e(ph_url('home')) ?>">回到首页</a>
    <a class="ph-text-button" href="<?= e(ph_url('more')) ?>">返回我的</a>
</div>

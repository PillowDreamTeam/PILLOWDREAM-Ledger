<?php
/** 站点 favicon 输出（公开访问，不需要登录） */
$fav = Branding::favicon();
if (!$fav) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $fav['type']);
header('Content-Length: ' . (string)filesize($fav['path']));
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($fav['path']);
exit;

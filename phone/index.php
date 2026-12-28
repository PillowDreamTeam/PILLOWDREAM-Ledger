<?php
/**
 * 枕梦记账 · /phone 入口存根
 *
 * 真正的手机 App 控制器位于 app/phone/entry.php。
 * 这样更新包（只允许写入 app/ 等目录）也能通过 bootstrap 自动补齐本文件。
 */
define('APP_ENTRY', true);
require dirname(__DIR__) . '/app/phone/entry.php';

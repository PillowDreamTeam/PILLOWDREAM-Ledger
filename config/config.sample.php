<?php
/**
 * 示例配置：复制为 config/config.php 后填写，或直接运行 install.php 自动生成。
 */
return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'pillowdream_ledger',
        'user' => 'root',
        'pass' => '',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'name' => '枕梦记账 PILLOWDREAM Ledger',
        'timezone' => 'Asia/Shanghai',
        'debug' => false,
        // cron.php 的访问密钥，请改成随机字符串
        'cron_token' => 'change-me-to-a-random-token',
    ],
];

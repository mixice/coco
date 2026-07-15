<?php
// router.php — 仅用于 php -S 开发测试，生产环境用 Apache/Nginx
// 用法: cd E:/tool/coco/api && php -S 127.0.0.1:8899 router.php

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$full = __DIR__ . $path;

// 真实文件直接返回给内置服务器处理
if ($path !== '/' && file_exists($full) && is_file($full)) {
    return false;
}

// 其余走 API 单入口
require __DIR__ . '/index.php';

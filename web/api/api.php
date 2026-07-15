<?php
/**
 * CoCo API — 单入口路由
 * 所有请求经过 .htaccess 重写到这里
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
require __DIR__ . '/helper.php';

// CORS
$origins = config()['cors']['origins'] ?? ['*'];
if (in_array('*', $origins)) {
    header('Access-Control-Allow-Origin: *');
} elseif (isset($_SERVER['HTTP_ORIGIN']) && in_array($_SERVER['HTTP_ORIGIN'], $origins)) {
    header('Access-Control-Allow-Origin: ' . $_SERVER['HTTP_ORIGIN']);
}
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Max-Age: 86400');

// 预检
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// 解析路由
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri = rtrim($uri, '/');
$parts = explode('/', trim($uri, '/'));
// 预期格式: /api/auth/login → [api, auth, login]
// 去掉前缀 api
$prefix = [];
while (count($parts) > 0 && $parts[0] === 'api') {
    $prefix[] = array_shift($parts);
}
// 现在 $parts = [模块, 动作, ...]
$module = $parts[0] ?? '';
$action = $parts[1] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

// 路由表
$routes = [
    'auth'   => __DIR__ . '/routes/auth.php',
    'user'   => __DIR__ . '/routes/user.php',
    'credit' => __DIR__ . '/routes/credit.php',
    'pay'    => __DIR__ . '/routes/pay.php',
    'model'  => __DIR__ . '/routes/model.php',
    'admin'  => __DIR__ . '/routes/admin.php',
];

// 健康检查
if ($module === '' || $module === 'health') {
    ok(['status' => 'ok', 'time' => date('c')]);
}

if (!isset($routes[$module])) {
    fail("未知模块: $module", 404);
}

// 传入路由参数
$route_params = array_slice($parts, 2);

// 加载路由处理器
require $routes[$module];

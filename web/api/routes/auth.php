<?php
/**
 * 认证路由
 * POST   /api/v1/auth/register   注册
 * POST   /api/v1/auth/login      登录
 * POST   /api/v1/auth/refresh    刷新令牌
 * GET    /api/v1/auth/me         当前用户
 */

declare(strict_types=1);

// ─── 注册 ───
if ($action === 'register' && $method === 'POST') {
    $d = body();
    $email    = trim(field($d, 'email', ''));
    $password = field($d, 'password', '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fail('邮箱格式不正确');
    }
    if (strlen($password) < 6) {
        fail('密码至少 6 位');
    }

    // 查重
    $stmt = db()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        fail('邮箱已被注册');
    }

    $uid = guid();
    $gift = config()['credit']['register_gift'] ?? 0;
    db()->prepare(
        'INSERT INTO users (id, username, email, password, nickname, credits) VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$uid, $email, $email, hash_password($password), $email, $gift]);

    // 注册赠送积分记录
    if ($gift > 0) {
        db()->prepare(
            'INSERT INTO credit_transactions (id, order_no, user_id, amount, balance_after, action, description) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([guid(), order_no(), $uid, $gift, $gift, 'recharge', '注册赠送']);
    }

    $user = db()->prepare('SELECT * FROM users WHERE id = ?');
    $user->execute([$uid]);
    $u = $user->fetch();

    ok(['user' => user_out($u), ...token_response($u)], '注册成功');
}

// ─── 登录 ───
if ($action === 'login' && $method === 'POST') {
    $d = body();
    $account = trim(field($d, 'account', ''));
    $password = field($d, 'password', '');

    if (!$account || !$password) {
        fail('请输入账号和密码');
    }

    // 邮箱登录
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? AND status != "deleted" LIMIT 1');
    $stmt->execute([$account]);
    $u = $stmt->fetch();

    if (!$u || !verify_password($password, $u['password'])) {
        fail('账号或密码错误', 401);
    }
    if ($u['status'] === 'banned') {
        fail('账号已被封禁', 403);
    }

    ok(['user' => user_out($u), ...token_response($u)], '登录成功');
}

// ─── 刷新令牌 ───
if ($action === 'refresh' && $method === 'POST') {
    $d = body();
    $refreshToken = field($d, 'refresh_token', '');
    if (!$refreshToken) {
        fail('缺少 refresh_token');
    }
    $payload = jwt_decode($refreshToken);
    if (!$payload || ($payload['type'] ?? '') !== 'refresh') {
        fail('refresh_token 无效或已过期', 401);
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? AND status = "active" LIMIT 1');
    $stmt->execute([$payload['uid']]);
    $u = $stmt->fetch();
    if (!$u) {
        fail('用户不存在', 401);
    }

    ok(token_response($u), '令牌已刷新');
}

// ─── 当前用户 ───
if ($action === 'me' && $method === 'GET') {
    $u = require_auth();
    ok(['user' => user_out($u)]);
}

fail('未知认证接口', 404);

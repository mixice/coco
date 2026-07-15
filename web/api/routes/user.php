<?php
/**
 * 用户资料路由
 * GET    /api/v1/user/profile     获取资料
 * PUT    /api/v1/user/profile     更新资料
 * PUT    /api/v1/user/password    修改密码
 */

declare(strict_types=1);

// ─── 获取资料 ───
if ($action === 'profile' && $method === 'GET') {
    $u = require_auth();
    ok(['user' => user_out($u)]);
}

// ─── 更新资料 ───
if ($action === 'profile' && $method === 'PUT') {
    $u = require_auth();
    $d = body();

    $fields = [];
    $values = [];

    $nickname = trim(field($d, 'nickname', ''));
    if ($nickname !== '') {
        if (mb_strlen($nickname) > 64) fail('昵称最长 64 字符');
        $fields[] = 'nickname = ?';
        $values[] = $nickname;
    }

    $avatar = trim(field($d, 'avatar', ''));
    if ($avatar !== '') {
        if (strlen($avatar) > 512) fail('头像 URL 过长');
        $fields[] = 'avatar = ?';
        $values[] = $avatar;
    }

    $bio = field($d, 'bio', '');
    if ($bio !== null) {
        if (mb_strlen($bio) > 2000) fail('简介最长 2000 字符');
        $fields[] = 'bio = ?';
        $values[] = $bio;
    }

    if (empty($fields)) {
        fail('没有需要更新的字段');
    }

    $values[] = $u['id'];
    $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?';
    db()->prepare($sql)->execute($values);

    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$u['id']]);
    ok(['user' => user_out($stmt->fetch())], '资料已更新');
}

// ─── 修改密码 ───
if ($action === 'password' && $method === 'PUT') {
    $u = require_auth();
    $d = body();
    $old = field($d, 'old_password', '');
    $new = field($d, 'new_password', '');

    if (!$old || !$new) fail('请输入旧密码和新密码');
    if (strlen($new) < 6) fail('新密码至少 6 位');
    if (!verify_password($old, $u['password'])) fail('旧密码错误');

    db()->prepare('UPDATE users SET password = ? WHERE id = ?')
        ->execute([hash_password($new), $u['id']]);

    ok([], '密码已修改');
}

fail('未知用户接口', 404);

<?php
/**
 * 后台管理路由（需要管理员权限）
 *
 * GET   /api/v1/admin/stats                   统计概览
 * GET   /api/v1/admin/users                   用户列表
 * GET   /api/v1/admin/users/{id}              用户详情
 * PUT   /api/v1/admin/users/{id}/status       修改用户状态
 * PUT   /api/v1/admin/users/{id}/credits      调整用户积分
 * GET   /api/v1/admin/transactions            全部交易记录
 */

declare(strict_types=1);

// 所有管理接口都需要管理员权限
$admin = require_admin();

// ─── 统计概览 ───
if ($action === 'stats' && $method === 'GET') {
    $pdo = db();
    $totalUsers = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE status != "deleted"')->fetchColumn();
    $activeUsers = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE status = "active"')->fetchColumn();
    $bannedUsers = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE status = "banned"')->fetchColumn();
    $totalCredits = (float)$pdo->query('SELECT COALESCE(SUM(credits), 0) FROM users WHERE status != "deleted"')->fetchColumn();
    $todayConsumed = (float)$pdo->query('SELECT COALESCE(SUM(ABS(amount)), 0) FROM credit_transactions WHERE amount < 0 AND DATE(created_at) = CURDATE()')->fetchColumn();
    $todayRecharged = (float)$pdo->query('SELECT COALESCE(SUM(amount), 0) FROM credit_transactions WHERE amount > 0 AND DATE(created_at) = CURDATE()')->fetchColumn();
    $newUsersToday = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE DATE(created_at) = CURDATE()')->fetchColumn();

    ok([
        'users' => [
            'total'  => $totalUsers,
            'active' => $activeUsers,
            'banned' => $bannedUsers,
            'new_today' => $newUsersToday,
        ],
        'credits' => [
            'total'      => $totalCredits,
            'consumed_today'  => $todayConsumed,
            'recharged_today' => $todayRecharged,
        ],
    ]);
}

// ─── 用户列表 ───
if ($action === 'users' && $method === 'GET' && empty($route_params)) {
    $page = max(1, (int)param('page', 1));
    $limit = min(100, max(1, (int)param('limit', 20)));
    $keyword = trim(param('keyword', ''));
    $status = trim(param('status', ''));
    $offset = ($page - 1) * $limit;

    $where = ['status != "deleted"'];
    $values = [];

    if ($keyword !== '') {
        $where[] = '(email LIKE ?)';
        $kw = "%{$keyword}%";
        array_push($values, $kw);
    }
    if ($status !== '' && in_array($status, ['active', 'banned'])) {
        $where[] = 'status = ?';
        $values[] = $status;
    }

    $whereSql = implode(' AND ', $where);

    $countStmt = db()->prepare("SELECT COUNT(*) FROM users WHERE {$whereSql}");
    $countStmt->execute($values);
    $total = (int)$countStmt->fetchColumn();

    $values[] = $limit;
    $values[] = $offset;
    $stmt = db()->prepare("SELECT * FROM users WHERE {$whereSql} ORDER BY created_at DESC LIMIT ? OFFSET ?");
    $stmt->execute($values);
    $users = array_map('user_out', $stmt->fetchAll());

    ok([
        'items' => $users,
        'pagination' => paginate($total, $page, $limit),
    ]);
}

// ─── 用户详情 ───
if ($action === 'users' && $method === 'GET' && count($route_params) === 1) {
    $targetId = $route_params[0];
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? AND status != "deleted"');
    $stmt->execute([$targetId]);
    $u = $stmt->fetch();
    if (!$u) fail('用户不存在', 404);

    // 附带最近交易
    $txStmt = db()->prepare('SELECT * FROM credit_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 10');
    $txStmt->execute([$targetId]);

    ok(['user' => user_out($u), 'recent_transactions' => $txStmt->fetchAll()]);
}

// ─── 修改用户状态 ───
if ($action === 'users' && $method === 'PUT' && count($route_params) === 2 && $route_params[1] === 'status') {
    $targetId = $route_params[0];
    $d = body();
    $newStatus = field($d, 'status', '');

    if (!in_array($newStatus, ['active', 'banned', 'deleted'])) {
        fail('状态只能为 active、banned 或 deleted');
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? AND status != "deleted"');
    $stmt->execute([$targetId]);
    $target = $stmt->fetch();
    if (!$target) fail('用户不存在', 404);
    if ($target['is_admin']) fail('不能操作管理员账号');

    db()->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newStatus, $targetId]);

    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$targetId]);
    ok(['user' => user_out($stmt->fetch())], $newStatus === 'banned' ? '已封禁' : '已解封');
}

// ─── 调整用户积分 ───
if ($action === 'users' && $method === 'PUT' && count($route_params) === 2 && $route_params[1] === 'credits') {
    $targetId = $route_params[0];
    $d = body();
    $amount = (float)field($d, 'amount', 0);
    $desc = trim(field($d, 'description', ''));

    if ($amount === 0) fail('调整数量不能为 0');

    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? AND status != "deleted"');
    $stmt->execute([$targetId]);
    $target = $stmt->fetch();
    if (!$target) fail('用户不存在', 404);

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $lockStmt = $pdo->prepare('SELECT credits FROM users WHERE id = ? FOR UPDATE');
        $lockStmt->execute([$targetId]);
        $credits = (float)$lockStmt->fetchColumn();

        $balanceAfter = $credits + $amount;
        if ($balanceAfter < 0) {
            $pdo->rollBack();
            fail("调整后余额为负，当前余额 {$credits}");
        }

        $pdo->prepare('UPDATE users SET credits = ? WHERE id = ?')->execute([$balanceAfter, $targetId]);

        $txId = guid();
        $orderNo = order_no();
        $pdo->prepare(
            'INSERT INTO credit_transactions (id, order_no, user_id, amount, balance_after, action, description, admin_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$txId, $orderNo, $targetId, $amount, $balanceAfter, 'admin_adjust', $desc ?: '管理员调整', $admin['id']]);

        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        fail('积分调整失败: ' . $e->getMessage(), 500);
    }

    ok(['credits' => $balanceAfter], '积分已调整');
}

// ─── 全部交易记录 ───
if ($action === 'transactions' && $method === 'GET') {
    $page = max(1, (int)param('page', 1));
    $limit = min(100, max(1, (int)param('limit', 20)));
    $keyword = trim(param('keyword', ''));
    $txAction = trim(param('action', ''));
    $offset = ($page - 1) * $limit;

    $where = ['1=1'];
    $values = [];

    if ($keyword !== '') {
        $where[] = '(t.order_no LIKE ? OR u.email LIKE ?)';
        $kw = "%{$keyword}%";
        array_push($values, $kw, $kw);
    }
    if ($txAction !== '') {
        $where[] = 't.action = ?';
        $values[] = $txAction;
    }

    $whereSql = implode(' AND ', $where);
    $countStmt = db()->prepare("SELECT COUNT(*) FROM credit_transactions t LEFT JOIN users u ON t.user_id = u.id WHERE {$whereSql}");
    $countStmt->execute($values);
    $total = (int)$countStmt->fetchColumn();

    $values[] = $limit;
    $values[] = $offset;
    $stmt = db()->prepare(
        "SELECT t.*, u.username FROM credit_transactions t LEFT JOIN users u ON t.user_id = u.id WHERE {$whereSql} ORDER BY t.created_at DESC LIMIT ? OFFSET ?"
    );
    $stmt->execute($values);

    ok([
        'items' => $stmt->fetchAll(),
        'pagination' => paginate($total, $page, $limit),
    ]);
}

// ─── 大模型列表 ───
if ($action === 'models' && $method === 'GET') {
    $stmt = db()->query('SELECT * FROM ai_models WHERE status = 1 ORDER BY created_at DESC');
    ok(['items' => $stmt->fetchAll()]);
}

// ─── 添加大模型 ───
if ($action === 'models' && $method === 'POST' && empty($route_params)) {
    $d = body();
    $name  = trim(field($d, 'name', ''));
    $model = trim(field($d, 'model', ''));
    $url   = trim(field($d, 'url', ''));
    $price = trim(field($d, 'price', '0.01'));
    $key   = trim(field($d, 'key', ''));

    if (!$name || !$model || !$url) fail('名称、模型、接口不能为空');

    $id = guid();
    db()->prepare('INSERT INTO ai_models (id, name, model, url, api_key, price) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$id, $name, $model, $url, $key, (float)$price]);

    ok(['id' => $id], '添加成功');
}

// ─── 删除大模型 ───
if ($action === 'models' && $method === 'DELETE' && count($route_params) === 1) {
    $modelId = $route_params[0];
    db()->prepare('DELETE FROM ai_models WHERE id = ?')->execute([$modelId]);
    ok([], '已删除');
}

// ─── 修改大模型 ───
if ($action === 'models' && $method === 'PUT' && count($route_params) === 1) {
    $modelId = $route_params[0];
    $d = body();
    $name  = trim(field($d, 'name', ''));
    $model = trim(field($d, 'model', ''));
    $url   = trim(field($d, 'url', ''));
    $price = trim(field($d, 'price', '0.01'));
    $key   = trim(field($d, 'key', ''));

    if (!$name || !$model || !$url) fail('名称、模型、接口不能为空');

    $stmt = db()->prepare('SELECT id FROM ai_models WHERE id = ?');
    $stmt->execute([$modelId]);
    if (!$stmt->fetch()) fail('模型不存在', 404);

    db()->prepare('UPDATE ai_models SET name = ?, model = ?, url = ?, api_key = ?, price = ? WHERE id = ?')
        ->execute([$name, $model, $url, $key, (float)$price, $modelId]);

    ok([], '修改成功');
}

// ─── 开关大模型 ───
if ($action === 'models' && $method === 'POST' && count($route_params) === 2 && $route_params[1] === 'status') {
    $modelId = $route_params[0];
    $status = (int)field(body(), 'status', 0);

    db()->prepare('UPDATE ai_models SET status = ? WHERE id = ?')
        ->execute([$status, $modelId]);

    ok([], $status ? '已开启' : '已关闭');
}

fail('未知管理接口', 404);

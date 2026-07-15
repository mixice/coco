<?php
/**
 * 积分路由
 * GET    /api/v1/credit/balance        查询余额
 * POST   /api/v1/credit/consume        消耗积分
 * POST   /api/v1/credit/recharge       充值积分（预留）
 * GET    /api/v1/credit/transactions   交易记录
 */

declare(strict_types=1);

/**
 * 记录一笔积分交易（在事务内调用）
 */
function record_transaction(string $userId, float $amount, float $balanceAfter, string $action, string $desc = '', ?string $adminId = null): array
{
    $txId = guid();
    $orderNo = order_no();
    db()->prepare(
        'INSERT INTO credit_transactions (id, order_no, user_id, amount, balance_after, action, description, admin_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$txId, $orderNo, $userId, $amount, $balanceAfter, $action, $desc, $adminId]);

    return [
        'id'            => $txId,
        'order_no'      => $orderNo,
        'amount'        => $amount,
        'balance_after' => $balanceAfter,
        'action'        => $action,
        'description'   => $desc,
        'created_at'    => date('Y-m-d H:i:s'),
    ];
}

// ─── 查询余额 ───
if ($action === 'balance' && $method === 'GET') {
    $u = require_auth();
    ok(['credits' => (float)$u['credits']]);
}

// ─── 消耗积分 ───
if ($action === 'consume' && $method === 'POST') {
    $u = require_auth();
    $d = body();
    $amount = (float)field($d, 'amount', 0);
    $act = trim(field($d, 'action', ''));
    $desc = trim(field($d, 'description', ''));

    if ($amount <= 0) fail('消耗数量必须为正整数');
    if (!$act) fail('请指定消耗场景 (action)');
    if (mb_strlen($act) > 32) fail('action 过长');

    $pdo = db();
    try {
        $pdo->beginTransaction();

        // 行锁读取最新余额
        $stmt = $pdo->prepare('SELECT credits FROM users WHERE id = ? FOR UPDATE');
        $stmt->execute([$u['id']]);
        $credits = (float)$stmt->fetchColumn();

        if ($credits < $amount) {
            $pdo->rollBack();
            fail("积分不足，当前余额 {$credits}", 402);
        }

        $balanceAfter = $credits - $amount;
        $pdo->prepare('UPDATE users SET credits = ? WHERE id = ?')
            ->execute([$balanceAfter, $u['id']]);

        $tx = record_transaction($u['id'], -$amount, $balanceAfter, $act, $desc);

        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        fail('积分扣除失败: ' . $e->getMessage(), 500);
    }

    ok(['credits' => $balanceAfter, 'transaction' => $tx], '积分已扣除');
}

// ─── 充值积分（预留接口，实际充值走支付回调） ───
if ($action === 'recharge' && $method === 'POST') {
    $u = require_auth();
    $d = body();
    $amount = (float)field($d, 'amount', 0);
    $desc = trim(field($d, 'description', ''));

    if ($amount <= 0) fail('充值数量必须为正整数');

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT credits FROM users WHERE id = ? FOR UPDATE');
        $stmt->execute([$u['id']]);
        $credits = (float)$stmt->fetchColumn();

        $balanceAfter = $credits + $amount;
        $pdo->prepare('UPDATE users SET credits = ? WHERE id = ?')
            ->execute([$balanceAfter, $u['id']]);

        $tx = record_transaction($u['id'], $amount, $balanceAfter, 'recharge', $desc ?: '用户充值');
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        fail('充值失败: ' . $e->getMessage(), 500);
    }

    ok(['credits' => $balanceAfter, 'transaction' => $tx], '充值成功');
}

// ─── 交易记录 ───
if ($action === 'transactions' && $method === 'GET') {
    $u = require_auth();
    $page = max(1, (int)param('page', 1));
    $limit = min(100, max(1, (int)param('limit', 20)));
    $offset = ($page - 1) * $limit;

    $countStmt = db()->prepare('SELECT COUNT(*) FROM credit_transactions WHERE user_id = ?');
    $countStmt->execute([$u['id']]);
    $total = (int)$countStmt->fetchColumn();

    $stmt = db()->prepare(
        'SELECT * FROM credit_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT ? OFFSET ?'
    );
    $stmt->execute([$u['id'], $limit, $offset]);
    $items = $stmt->fetchAll();

    ok([
        'items' => $items,
        'pagination' => paginate($total, $page, $limit),
    ]);
}

fail('未知积分接口', 404);

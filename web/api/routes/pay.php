<?php
/**
 * 支付路由
 * POST   /api/pay/create       创建充值订单
 * POST   /api/pay/notify       支付宝异步通知
 * GET    /api/pay/status       查询订单状态
 */

declare(strict_types=1);

// ─── 创建充值订单 ───
if ($action === 'create' && $method === 'POST') {
    $user = require_auth();
    $amount = (float)field(body(), 'amount', 0);

    if ($amount <= 0) fail('金额必须大于 0');

    $orderId = guid();
    $orderNo = order_no();
    $pdo = db();

    $pdo->prepare(
        'INSERT INTO recharge_orders (id, order_no, user_id, amount, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL 3 MINUTE)'
    )->execute([$orderId, $orderNo, $user['id'], $amount]);

    $cfg = config()['alipay'] ?? null;
    $payUrl = ($cfg && $cfg['app_id'] && $cfg['private_key'])
        ? alipay_page_pay($orderNo, $amount, 'CoCo 积分充值')
        : '#';

    $pdo->prepare('UPDATE recharge_orders SET qr_code = ? WHERE id = ?')
        ->execute([$payUrl, $orderId]);

    ok([
        'order_no'    => $orderNo,
        'amount'      => $amount,
        'status'      => 'pending',
        'pay_url'     => $payUrl,
        'redirect'    => $payUrl,
    ]);
}

// ─── 支付宝异步通知 ───
if ($action === 'notify' && $method === 'POST') {
    $params = $_POST;
    if (!alipay_verify_sign($params)) {
        echo 'fail';
        exit;
    }

    $orderNo = $params['out_trade_no'] ?? '';
    $tradeNo = $params['trade_no'] ?? '';
    $tradeStatus = $params['trade_status'] ?? '';
    $totalAmount = (float)($params['total_amount'] ?? 0);

    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM recharge_orders WHERE order_no = ? AND status = ? FOR UPDATE');
    $stmt->execute([$orderNo, 'pending']);
    $order = $stmt->fetch();

    if (!$order) {
        echo 'success'; // 已处理过
        exit;
    }

    // 验证金额一致性（纵深防御：防止签名验证被绕过后的金额篡改）
    if (abs($totalAmount - (float)$order['amount']) > 0.001) {
        error_log("CoCo pay notify amount mismatch: order={$orderNo}, expected={$order['amount']}, got={$totalAmount}");
        echo 'fail';
        exit;
    }

    if ($tradeStatus === 'TRADE_SUCCESS') {
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE recharge_orders SET status = ?, trade_no = ?, paid_at = NOW() WHERE id = ?')
                ->execute(['paid', $tradeNo, $order['id']]);

            $lockStmt = $pdo->prepare('SELECT credits FROM users WHERE id = ? FOR UPDATE');
            $lockStmt->execute([$order['user_id']]);
            $credits = (float)$lockStmt->fetchColumn();
            $balanceAfter = $credits + $totalAmount;

            $pdo->prepare('UPDATE users SET credits = ? WHERE id = ?')
                ->execute([$balanceAfter, $order['user_id']]);

            $txId = guid();
            $pdo->prepare(
                'INSERT INTO credit_transactions (id, order_no, user_id, amount, balance_after, action, description) VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([$txId, $order['order_no'], $order['user_id'], $totalAmount, $balanceAfter, 'recharge', '支付宝充值']);

            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            echo 'fail';
            exit;
        }
    }

    echo 'success';
    exit;
}

// ─── 查询订单状态 ───
if ($action === 'status' && $method === 'GET') {
    $user = require_auth();
    $orderNo = param('order_no', '');

    if (!$orderNo) fail('缺少订单号');

    $stmt = db()->prepare('SELECT * FROM recharge_orders WHERE order_no = ? AND user_id = ?');
    $stmt->execute([$orderNo, $user['id']]);
    $order = $stmt->fetch();

    if (!$order) fail('订单不存在', 404);

    // 自动关闭过期订单
    if ($order['status'] === 'pending' && $order['expires_at'] && strtotime($order['expires_at']) < time()) {
        $stmt = db()->prepare('UPDATE recharge_orders SET status = ? WHERE id = ? AND status = ?');
        $stmt->execute(['closed', $order['id'], 'pending']);
        $order['status'] = 'closed';
    }

    ok([
        'order_no' => $order['order_no'],
        'amount'   => (float)$order['amount'],
        'status'   => $order['status'],
        'trade_no' => $order['trade_no'],
        'paid_at'  => $order['paid_at'],
    ]);
}

// ─── 查询订单信息（需认证，仅限本人订单） ───
if ($action === 'info' && $method === 'GET') {
    $user = require_auth();
    $orderNo = param('order_no', '');
    if (!$orderNo) fail('缺少订单号');

    $stmt = db()->prepare('SELECT * FROM recharge_orders WHERE order_no = ? AND user_id = ?');
    $stmt->execute([$orderNo, $user['id']]);
    $order = $stmt->fetch();

    if (!$order) fail('订单不存在', 404);

    // 自动关闭过期订单
    if ($order['status'] === 'pending' && $order['expires_at'] && strtotime($order['expires_at']) < time()) {
        $pdo = db();
        $pdo->prepare('UPDATE recharge_orders SET status = ? WHERE id = ? AND status = ?')
            ->execute(['closed', $order['id'], 'pending']);
        $order['status'] = 'closed';
    }

    ok([
        'order_no' => $order['order_no'],
        'amount'   => (float)$order['amount'],
        'status'   => $order['status'],
        'pay_url'  => $order['qr_code'],
    ]);
}

fail('未知支付接口', 404);

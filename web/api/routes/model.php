<?php
/**
 * 大模型调用路由
 * POST /api/model/chat       对话（桌面程序调用）
 */

declare(strict_types=1);

// ─── 对话 ───
if ($action === 'chat' && $method === 'POST') {
    $user = require_auth();
    $messages = body()['messages'] ?? [];

    if (empty($messages)) fail('消息不能为空');

    $pdo = db();

    // 获取第一个启用的模型
    $stmt = $pdo->query('SELECT * FROM ai_models WHERE status = 1 ORDER BY id LIMIT 1');
    $model = $stmt->fetch();
    if (!$model) fail('暂无可用的大模型');

    // 扣费
    $cost = (float)($model['price'] ?? 1);
    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare('SELECT credits FROM users WHERE id = ? FOR UPDATE');
        $lock->execute([$user['id']]);
        $credits = (float)$lock->fetchColumn();

        if ($credits < $cost) {
            $pdo->rollBack();
            fail('积分不足，请充值');
        }

        $balance = $credits - $cost;
        $pdo->prepare('UPDATE users SET credits = ? WHERE id = ?')->execute([$balance, $user['id']]);

        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        fail('扣费失败: ' . $e->getMessage(), 500);
    }

    // 调用大模型
    $headers = ['Content-Type: application/json'];
    if ($model['api_key']) {
        $headers[] = 'Authorization: Bearer ' . $model['api_key'];
    }

    $body = json_encode([
        'model'    => $model['model'],
        'messages' => $messages,
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init($model['url']);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 60,
    ]);
    $resp = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) {
        // 退还积分
        $pdo->prepare('UPDATE users SET credits = ? WHERE id = ?')->execute([$credits, $user['id']]);
        fail('模型请求失败: ' . $err, 500);
    }

    $data = json_decode($resp, true);
    $content = $data['choices'][0]['message']['content'] ?? ($data['content'] ?? '');

    if (!$content) {
        // 退还积分
        $pdo->prepare('UPDATE users SET credits = ? WHERE id = ?')->execute([$credits, $user['id']]);
        fail('模型返回为空', 500);
    }

    // 记录消费
    $txId = guid();
    $orderNo = order_no();
    $pdo->prepare(
        'INSERT INTO credit_transactions (id, order_no, user_id, amount, balance_after, action, description) VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([$txId, $orderNo, $user['id'], -$cost, $balance, 'chat', $model['name']]);

    ok([
        'content'  => $content,
        'model'    => $model['name'],
        'credits'  => $balance,
    ]);
}

fail('未知大模型接口', 404);

<?php
/**
 * CoCo API — 辅助函数
 */

declare(strict_types=1);

// ─── JSON 响应 ───

function json($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    $s = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    // 保持金额字段2位小数
    $s = preg_replace_callback('/"(credits|amount|balance_after|total|consumed_today|recharged_today)":(-?\d+\.?\d*)/',
        fn($m) => '"' . $m[1] . '":' . number_format((float)$m[2], 2, '.', ''),
        $s
    );
    echo $s;
    exit;
}

function ok($data = [], ?string $msg = null): void
{
    json(array_merge(['ok' => true], $data, $msg ? ['message' => $msg] : []));
}

function fail(string $msg, int $code = 400, $extra = []): void
{
    json(array_merge(['ok' => false, 'error' => $msg], $extra), $code);
}

// ─── 输入获取 ───

function body(): array
{
    $raw = file_get_contents('php://input');
    if (!$raw) return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function param(string $key, $default = null)
{
    return $_GET[$key] ?? $default;
}

function field(array $data, string $key, $default = null)
{
    return $data[$key] ?? $default;
}

// ─── 密码哈希 ───

function hash_password(string $plain): string
{
    return password_hash($plain, PASSWORD_BCRYPT);
}

function verify_password(string $plain, string $hash): bool
{
    return password_verify($plain, $hash);
}

// ─── JWT ───

function base64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64url_decode(string $data): string
{
    return base64_decode(strtr($data, '-_', '+/'));
}

function jwt_encode(array $payload): string
{
    $cfg = config()['jwt'];
    $header = base64url_encode(json_encode(['typ' => 'JWT', 'alg' => 'HS256']));
    $payload['iat'] = time();
    $payload['exp'] = time() + ($payload['exp'] ?? $cfg['expire']);
    $body = base64url_encode(json_encode($payload));
    $sig = base64url_encode(hash_hmac('sha256', "$header.$body", $cfg['secret'], true));
    return "$header.$body.$sig";
}

function jwt_decode(string $token): ?array
{
    $cfg = config()['jwt'];
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;
    [$header, $body, $sig] = $parts;
    $expected = base64url_encode(hash_hmac('sha256', "$header.$body", $cfg['secret'], true));
    if (!hash_equals($expected, $sig)) return null;
    $payload = json_decode(base64url_decode($body), true);
    if (!is_array($payload)) return null;
    if (isset($payload['exp']) && $payload['exp'] < time()) return null;
    return $payload;
}

// ─── 认证 ───

function bearer_token(): ?string
{
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/Bearer\s+(.+)/i', $auth, $m)) {
        return trim($m[1]);
    }
    return null;
}

/**
 * 获取当前登录用户，失败直接 401
 */
function require_auth(): array
{
    $token = bearer_token();
    if (!$token) {
        fail('未提供认证令牌', 401);
    }
    $payload = jwt_decode($token);
    if (!$payload) {
        fail('认证令牌无效或已过期', 401);
    }
    $uid = $payload['uid'] ?? null;
    if (!$uid) {
        fail('令牌载荷无效', 401);
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? AND status != "deleted"');
    $stmt->execute([$uid]);
    $user = $stmt->fetch();
    if (!$user) {
        fail('用户不存在', 401);
    }
    if ($user['status'] === 'banned') {
        fail('账号已被封禁', 403);
    }
    return $user;
}

/**
 * 要求管理员权限
 */
function require_admin(): array
{
    $user = require_auth();
    if (!$user['is_admin']) {
        fail('需要管理员权限', 403);
    }
    return $user;
}

// ─── 用户输出格式化 ───

function user_out(array $u): array
{
    return [
        'id'         => $u['id'],
        'uid'        => (int)$u['uid'],
        'username'   => $u['username'],
        'email'      => $u['email'],
        'nickname'   => $u['nickname'],
        'avatar'     => $u['avatar'],
        'bio'        => $u['bio'],
        'credits'    => (float)$u['credits'],
        'is_admin'   => (bool)$u['is_admin'],
        'status'     => $u['status'],
        'created_at' => $u['created_at'],
        'updated_at' => $u['updated_at'],
    ];
}

function token_response(array $user): array
{
    $cfg = config()['jwt'];
    $access = jwt_encode([
        'uid' => $user['id'],
        'exp' => $cfg['expire'],
    ]);
    $refresh = jwt_encode([
        'uid'   => $user['id'],
        'type'  => 'refresh',
        'exp'   => $cfg['refresh_exp'],
    ]);
    return [
        'access_token'  => $access,
        'refresh_token' => $refresh,
        'token_type'    => 'bearer',
        'expires_in'    => $cfg['expire'],
    ];
}

// ─── UUID ───

function order_no(): string
{
    return date('YmdHis') . str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
}

function guid(): string
{
    $data = random_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40); // version 4
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80); // variant
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

// ─── 分页 ───

function paginate(int $total, int $page, int $limit): array
{
    $pages = max(1, (int)ceil($total / $limit));
    $page = max(1, min($pages, $page));
    return [
        'page'  => $page,
        'limit' => $limit,
        'total' => $total,
        'pages' => $pages,
    ];
}

// ─── 支付宝 ───

function alipay_page_pay(string $orderNo, float $amount, string $subject): string
{
    $cfg = config()['alipay'];
    if (!$cfg['app_id'] || !$cfg['private_key']) return '#';

    $biz = [
        'out_trade_no' => $orderNo,
        'product_code' => 'FAST_INSTANT_TRADE_PAY',
        'total_amount'  => number_format($amount, 2, '.', ''),
        'subject'       => $subject,
    ];
    $params = [
        'app_id'        => $cfg['app_id'],
        'method'        => 'alipay.trade.page.pay',
        'format'        => 'JSON',
        'charset'       => 'utf-8',
        'sign_type'     => 'RSA2',
        'timestamp'     => date('Y-m-d H:i:s'),
        'version'       => '1.0',
        'notify_url'    => $cfg['notify_url'],
        'return_url'    => $cfg['return_url'] ?: $cfg['notify_url'],
        'biz_content'   => json_encode($biz, JSON_UNESCAPED_UNICODE),
    ];
    $params['sign'] = alipay_sign($params, $cfg['private_key']);
    return $cfg['gateway'] . '?' . http_build_query($params);
}

function alipay_precreate(string $orderNo, float $amount, string $subject): string
{
    $cfg = config()['alipay'];
    if (!$cfg['app_id'] || !$cfg['private_key']) return '#';

    $biz = [
        'out_trade_no' => $orderNo,
        'total_amount'  => number_format($amount, 2, '.', ''),
        'subject'       => $subject,
    ];
    $params = [
        'app_id'        => $cfg['app_id'],
        'method'        => 'alipay.trade.precreate',
        'format'        => 'JSON',
        'charset'       => 'utf-8',
        'sign_type'     => 'RSA2',
        'timestamp'     => date('Y-m-d H:i:s'),
        'version'       => '1.0',
        'notify_url'    => $cfg['notify_url'],
        'biz_content'   => json_encode($biz, JSON_UNESCAPED_UNICODE),
    ];
    $params['sign'] = alipay_sign($params, $cfg['private_key']);

    $ch = curl_init($cfg['gateway']);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($params),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);

    if (!$resp) return '#';

    $data = json_decode($resp, true);
    $respData = $data['alipay_trade_precreate_response'] ?? [];

    if (($respData['code'] ?? '') !== '10000') return '#';

    return $respData['qr_code'] ?? '#';
}

function alipay_sign(array $params, string $privateKey): string
{
    ksort($params);
    $str = '';
    foreach ($params as $k => $v) {
        if ($v === '' || $v === null || $k === 'sign') continue;
        $str .= $k . '=' . $v . '&';
    }
    $str = rtrim($str, '&');
    $pk = is_file($privateKey) ? file_get_contents($privateKey) : $privateKey;
    $key = openssl_pkey_get_private($pk);
    openssl_sign($str, $sig, $key, OPENSSL_ALGO_SHA256);
    return base64_encode($sig);
}

function alipay_verify_sign(array $params): bool
{
    $sign = $params['sign'] ?? '';
    $signType = $params['sign_type'] ?? 'RSA2';
    unset($params['sign'], $params['sign_type']);

    ksort($params);
    $str = '';
    foreach ($params as $k => $v) {
        if ($v === '' || $v === null) continue;
        $str .= $k . '=' . $v . '&';
    }
    $str = rtrim($str, '&');

    $cfg = config()['alipay'];
    $pk = is_file($cfg['alipay_public_key']) ? file_get_contents($cfg['alipay_public_key']) : $cfg['alipay_public_key'];
    $key = openssl_pkey_get_public($pk);
    $result = openssl_verify($str, base64_decode($sign), $key, OPENSSL_ALGO_SHA256);
    return $result === 1;
}

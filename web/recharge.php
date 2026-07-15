<?php
include("head.php");
$orderNo = $_GET['order_no'] ?? '';
$amount  = $_GET['amount'] ?? '0';
?>

<space show></space>
<div class="card">
    <div class="error" id="error"></div>
    <div class="amount-box">
        <div class="amount-label">充值金额</div>
        <div class="amount-value"><?php echo number_format((float)$amount, 2, '.', ''); ?></div>
    </div>
    <div class="info-text">点击下方按钮跳转支付宝完成支付</div>
    <button class="btn shadow" id="payBtn" onclick="pay()"><span class="btn-text">正在获取支付链接...</span></button>
    <div class="order-info">订单号：<?php echo htmlspecialchars($orderNo, ENT_QUOTES, 'UTF-8'); ?></div>
</div>

<script type="module">
    const { $ } = Uigg

    const orderNo = '<?php echo htmlspecialchars($orderNo, ENT_QUOTES, 'UTF-8'); ?>'
    let payUrl = null
    const btn = $('#payBtn')
    const err = $('#error')
    const bt = btn.querySelector('.btn-text')

    const error = msg => (
        err && (err.textContent = msg, err.style.display = 'block'),
        btn.style.display = 'none'
    )

    const loading = () => (
        btn.classList.add('loading'),
        btn.disabled = true,
        bt.textContent = '正在获取...'
    )

    const ready = () => (
        btn.classList.remove('loading'),
        btn.disabled = false,
        bt.textContent = '去支付宝支付'
    )

    window.pay = () => {
        if (!payUrl || payUrl === '#') return error('支付通道未配置')
        btn.classList.add('loading'), btn.disabled = true
        bt.textContent = '正在跳转...'
        location.href = payUrl
    }

    if (!orderNo) error('缺少订单号')
    else {
        loading()
        fetch('/api/pay/info?order_no=' + encodeURIComponent(orderNo))
            .then(r => r.ok ? r.json() : Promise.reject(Error('订单不存在或已过期')))
            .then(d => {
                if (!d.ok) throw Error(d.error || '查询失败')
                if (d.status === 'closed') throw Error('订单已过期')
                if (!d.pay_url || d.pay_url === '#') throw Error('支付通道未配置')
                payUrl = d.pay_url
                ready()
            })
            .catch(e => error(e.message))
    }
</script>

<?php include("foot.php") ?>

<?php include("head.php") ?>
<space show></space>
<div class="card">
    <div id="icon"><i class="ico ico-load"></i></div>
    <h4 id="title">支付结果处理中</h4>
    <div class="desc" id="desc">请返回软件查看充值结果</div>
    <div class="info" id="info">
        <div class="info-row"><span class="label">订单号码</span><span class="value" id="orderNo">1111</span></div>
        <div class="info-row"><span class="label">充值金额</span><span class="value" id="amount">111</span></div>
    </div>
</div>

<script type="module">
    const { $ } = Uigg
    const p = new URLSearchParams(location.search)
    const orderNo = p.get('out_trade_no') || p.get('order_no')
    const amount = p.get('total_amount')
    const success = !!p.get('trade_no')

    orderNo && ($('#orderNo').textContent = orderNo, $('#info').style.display = 'block')
    amount && ($('#amount').textContent = parseFloat(amount).toFixed(2))
    success && (
        $('#icon').innerHTML = '<i class="ico ico-task"></i>',
        $('#title').textContent = '支付成功',
        $('#desc').textContent = '请返回软件查看充值结果'
    )
</script>

<?php include("foot.php") ?>
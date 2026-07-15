<?php include 'head.php' ?>

<div class="title"><h4>用户</h4></div>
<div class="contant">
    <div class="title"><h5>用户列表</h5></div>
    <div class="item">
        <form class="form filter" auto>
            <item><cont><input type="text" name="keyword" placeholder="搜索邮箱"></cont></item>
            <item><cont><a class="btn" submit>搜索</a></cont></item>
        </form>
        <table class="table">
            <thead>
                <tr><td>ID</td><td>邮箱</td><td>余额</td><td>注册时间</td><td>操作</td></tr>
            </thead>
            <tbody></tbody>
        </table>
        <page total="0" page="1" limit="10"></page>
    </div>
</div>

</section>
</section>
</section>

</body>
</html>

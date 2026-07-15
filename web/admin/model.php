<?php include 'head.php' ?>

<div class="title"><h4>大模型</h4></div>
<div class="contant">
    <div class="title"><h5>大模型列表</h5><u></u><a class="btn" pop="add">添加</a></div>
    <div class="item">
        <table class="table">
            <thead>
                <tr><td>名称</td><td>模型</td><td>接口</td><td>密钥</td><td>价格</td><td>开关</td><td>控制</td></tr>
            </thead>
            <tbody></tbody>
        </table>
        <page total="0" page="1" limit="10"></page>
    </div>
</div>

<pop pop="add">
    <pop-main>
        <pop-title><h3>添加大模型</h3><a class="close"></a></pop-title>
        <pop-cont>
            <div class="form">
                <item><alia>名称</alia><cont><input type="text" name="name" placeholder="请输入名称"></cont></item>
                <item><alia>模型</alia><cont><input type="text" name="model" placeholder="请输入模型"></cont></item>
                <item><alia>接口</alia><cont><input type="text" name="url" placeholder="请输入接口"></cont></item>
                <item><alia>密钥</alia><cont><input type="text" name="key" placeholder="请输入密钥"></cont></item>
                <item><alia>价格</alia><cont><input type="text" name="price" placeholder="请输入每条信息的价格（0.01）"></cont></item>
            </div>
        </pop-cont>
        <pop-solve>
            <a class="btn save-model">提交</a>
        </pop-solve>
    </pop-main>
</pop>
<pop pop="edit">
    <pop-main>
        <pop-title><h3>修改大模型</h3><a class="close"></a></pop-title>
        <pop-cont>
            <div class="form">
                <item><alia>名称</alia><cont><input type="text" name="name" value="<?php echo $model['name'] ?>"</cont></item>
                <item><alia>模型</alia><cont><input type="text" name="model" value="<?php echo $model['model'] ?>"></cont></item>
                <item><alia>接口</alia><cont><input type="text" name="url" value="<?php echo $model['url'] ?>"</cont></item>
                <item><alia>密钥</alia><cont><input type="text" name="key" value="<?php echo $model['key'] ?>"</cont></item>
                <item><alia>价格</alia><cont><input type="text" name="price" value="<?php echo $model['price'] ?>"</cont></item>
            </div>
        </pop-cont>
        <pop-solve>
            <a class="btn save-model">修改</a>
        </pop-solve>
    </pop-main>
</pop>

</section>
</section>
</section>

</body>
</html>

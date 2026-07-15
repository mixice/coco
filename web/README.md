# CoCo API

CoCo 智能体平台的云端 API 服务 — 用户认证、积分系统、后台管理。

## 技术栈

- **PHP 8.0+**（纯原生，无框架）
- **MySQL 5.7+**
- **JWT** 认证
- **PDO** 数据库抽象层
- **uigg** 后台管理前端

## 目录结构

```
web/                        # DocumentRoot 指向此目录
├── .htaccess               # 网站安全头
├── .gitignore
├── index.html              # 官网首页
├── pay-result.html         # 支付结果页
├── recharge.html           # 充值确认页
├── api/                    # API 子目录（含独立 .htaccess 路由）
│   ├── .htaccess           # URL 重写 → api.php + 安全防护
│   ├── api.php             # API 单入口路由
│   ├── config.php          # 配置 (不提交 git)
│   ├── db.php              # PDO 连接
│   ├── helper.php          # 辅助函数 (JWT/响应/认证)
│   ├── router.php          # php -S 开发服务器入口
│   └── routes/             # 路由处理器
│       ├── .htaccess       # 禁止直接访问
│       ├── auth.php        # 注册/登录/刷新/当前用户
│       ├── user.php        # 资料/密码
│       ├── credit.php      # 余额/消耗/充值/记录
│       ├── pay.php         # 支付创建/通知/查询
│       └── admin.php       # 后台管理
├── admin/                  # 后台管理前端 (uigg)
│   ├── index.php
│   ├── login.php
│   ├── js/admin.js
│   └── styles/admin.css
├── js/uigg.js              # uigg 框架
├── styles/                 # 样式
└── images/                 # 图片资源
```

## 部署

### 1. 导入数据库

```sql
SOURCE /path/to/api/schema.sql;
```

### 2. 配置

```bash
cp config.example.php config.php
# 编辑 config.php 填入数据库信息和 JWT 密钥
```

### 3. Nginx 配置 (推荐)

```nginx
server {
    listen 80;
    server_name coco.mssay.com;
    root /var/www/coco/web;
    index index.html index.php;

    # 后台管理静态文件
    location ~ \.(html|css|js|png|woff2|json)$ {
        try_files $uri =404;
    }

    # API 路由 → api/api.php
    location /api/ {
        try_files $uri $uri/ /api/api.php?$query_string;
    }

    # PHP 处理
    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.1-fpm.sock;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    # 禁止访问敏感文件
    location ~ ^/api/(config|db|helper)\.php$ {
        deny all;
    }
    location ~ \.(sql)$ {
        deny all;
    }
    location /api/routes/ {
        deny all;
    }
}
```

### 4. Apache 配置

确保 `mod_rewrite` 已启用，DocumentRoot 指向 `web/` 目录。根目录 `.htaccess` 和 `api/.htaccess` 会自动生效。

### 5. 创建管理员

注册一个账号后，直接在数据库中提升权限：

```sql
UPDATE users SET is_admin = 1 WHERE username = 'your_username';
```

## API 接口

### 认证

| 方法 | 路径 | 说明 |
|------|------|------|
| POST | `/api/v1/auth/register` | 注册 |
| POST | `/api/v1/auth/login` | 登录 |
| POST | `/api/v1/auth/refresh` | 刷新令牌 |
| GET  | `/api/v1/auth/me` | 当前用户 |

### 用户

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/api/v1/user/profile` | 获取资料 |
| PUT | `/api/v1/user/profile` | 更新资料 |
| PUT | `/api/v1/user/password` | 修改密码 |

### 积分

| 方法 | 路径 | 说明 |
|------|------|------|
| GET  | `/api/v1/credit/balance` | 查询余额 |
| POST | `/api/v1/credit/consume` | 消耗积分 |
| POST | `/api/v1/credit/recharge` | 充值积分 |
| GET  | `/api/v1/credit/transactions` | 交易记录 |

### 后台管理 (需管理员权限)

| 方法 | 路径 | 说明 |
|------|------|------|
| GET  | `/api/v1/admin/stats` | 统计概览 |
| GET  | `/api/v1/admin/users` | 用户列表 |
| GET  | `/api/v1/admin/users/{id}` | 用户详情 |
| PUT  | `/api/v1/admin/users/{id}/status` | 封禁/解封 |
| PUT  | `/api/v1/admin/users/{id}/credits` | 调整积分 |
| GET  | `/api/v1/admin/transactions` | 全部交易记录 |

## 认证方式

除注册/登录外，所有接口需要在请求头中携带 JWT：

```
Authorization: Bearer <access_token>
```

## 请求示例

```bash
# 注册
curl -X POST http://localhost/api/v1/auth/register \
  -H "Content-Type: application/json" \
  -d '{"username":"test","email":"test@example.com","password":"123456"}'

# 登录
curl -X POST http://localhost/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"account":"test","password":"123456"}'

# 查询余额
curl http://localhost/api/v1/credit/balance \
  -H "Authorization: Bearer <token>"

# 消耗积分
curl -X POST http://localhost/api/v1/credit/consume \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer <token>" \
  -d '{"amount":10,"action":"chat","description":"对话消耗"}'
```

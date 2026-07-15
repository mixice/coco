# coco Web Bridge

启动本地桥接服务:

```bash
python cli.py serve --host 127.0.0.1 --port 8765
```

默认地址: `http://127.0.0.1:8765`

## 基础

```http
GET /api/health
GET /api/auth/session
GET /api/agents
```

## 登录注册

本地 Bridge 会转发到 `https://coco.mssay.com`，并把 token 保存在 `.coco/session.yaml`:

```http
POST /api/auth/login
POST /api/auth/register
POST /api/auth/refresh
POST /api/auth/logout
```

登录请求:

```json
{"account":"demo@coco.com","password":"demo123"}
```

注册请求:

```json
{"email":"demo@coco.com","password":"demo123"}
```

登录后用户资料、模型配置和关系记忆会使用 `.coco/users/{user_id}/`。

## 积分

```http
GET  /api/credit/balance
POST /api/credit/consume
POST /api/credit/settle
```

对话由 Bridge 本地挂账，关闭对话模式、退出登录、页面卸载或 Bridge 退出时再通过 `/api/credit/settle` 合并提交到服务器。前端显示的 `credits` 是可用余额，也就是服务器余额减去本地未结算金额。

本地自定义大模型不扣模型分；云端大模型按云端返回的模型单价扣分，并沿用用户输入和模型回复各自每 100 字一档的倍率。语音识别成功固定扣 `0.01`，TTS/语音朗读不扣分。

## 支付

```http
POST /api/pay/create
GET  /api/pay/status?order_no=xxx
POST /api/system/open-url
```

Bridge 会携带当前登录 token 转发支付请求到服务器。前端创建订单后打开官网 `recharge.php?order_no=...&amount=...`，由官网充值页拉起支付宝收银台；软件保留在充值 tab 的 loading 状态并轮询订单状态，查到 `paid` 后弹窗并刷新积分余额。

## 大模型

```http
GET /api/models
```

Bridge 会先读取云端 `GET /api/admin/models` 返回的大模型，原样放在列表最上方，再接上本地自定义模型。云端模型以只读项返回：`can_edit=false`、`can_delete=false`。

## 对话

```http
POST /api/agents/shutong/chat
Content-Type: application/json

{"message":"今天状态怎么样？","save":true}
```

返回:

```json
{"response":"还行，公子直接吩咐。"}
```

## 记忆

```http
GET  /api/agents/shutong/stats
GET  /api/agents/shutong/memories
POST /api/agents/shutong/memory/search
POST /api/agents/shutong/memory/load
POST /api/agents/shutong/memory/unload
POST /api/agents/shutong/memory/remember
```

示例:

```js
await fetch("http://127.0.0.1:8765/api/agents/shutong/memory/search", {
  method: "POST",
  headers: {"Content-Type": "application/json"},
  body: JSON.stringify({query: "Python", limit: 5})
});
```

## 浏览器录音转文字

把 `MediaRecorder` 得到的 Blob 原样上传:

```js
const res = await fetch("http://127.0.0.1:8765/api/agents/shutong/stt?ext=webm", {
  method: "POST",
  headers: {"Content-Type": blob.type || "audio/webm"},
  body: blob
});
const {text} = await res.json();
```

如果前端能录 `wav`，把 `ext=wav` 即可。

## 文字转语音

```js
const res = await fetch("http://127.0.0.1:8765/api/agents/shutong/tts", {
  method: "POST",
  headers: {"Content-Type": "application/json"},
  body: JSON.stringify({text: "公子，办好了。"})
});
const audioBlob = await res.blob();
new Audio(URL.createObjectURL(audioBlob)).play();
```

TTS 会自动清理 Markdown 和括号动作描写。

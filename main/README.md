# coco Agent Framework

独立智能体框架 — 分层长期记忆 + 语音对话 + 记忆热插拔。

## 核心概念

### 记忆分层架构

coco 将智能体记忆分为 **5 层**，按重要性从高到低:

```
┌─────────────────────────────────────────┐
│  Tier 0  身份记忆 (identity)             │  ← 永久加载, 定义人格
│  IDENTITY.md, 核心指令                   │
├─────────────────────────────────────────┤
│  Tier 1  工作记忆 (working)              │  ← 当前会话临时状态
│  上下文、笔记、当前任务                   │     每次会话重置
├─────────────────────────────────────────┤
│  Tier 2  近期情景 (episodic)             │  ← 最近 N 天对话原文
│  按日期存储: 2026-07-04.json             │     超出 N 天后归档
├─────────────────────────────────────────┤
│  Tier 3  归档情景 (archived)             │  ← 旧对话压缩摘要
│  超过 30 天的对话 → LLM 生成 2-3 句摘要   │     可手动加载查看
├─────────────────────────────────────────┤
│  Tier 4  语义记忆 (semantic)             │  ← 提取的事实/知识
│  事实: "公子喜欢用Python"                 │     LLM 从对话中自动提取
│  知识: "秒速微拍是一个摄影SaaS平台"        │
├─────────────────────────────────────────┤
│  Tier 5  程序记忆 (procedural)           │  ← 学到的技能/模式
│  "当公子问天气时, 先查城市再调API"         │     可手动添加或自动学习
└─────────────────────────────────────────┘
```

### 长期记忆如何保持？

这是最关键的问题。coco 使用 **三层机制**:

#### 1. 摘要压缩 (Summarization)

每次会话结束时, LLM 自动将当日对话压缩为 2-3 句摘要。
摘要保留在模块元数据中, 即使原文被归档也能快速了解内容。

```
原文(5000 tokens) → LLM 摘要(50 tokens) → 保留在 manifest.json
```

#### 2. 事实提取 (Fact Extraction)

从对话中自动提取关键事实, 存入独立的语义记忆库:

```
对话: "公子: 我们的秒速微拍平台要加个微信支付"
       "书童: 好的, 微信公众号支付接入需要先申请商户号..."

提取: → "秒速微拍需要接入微信支付"
      → "公子偏好微信支付而非支付宝"
      → "项目使用微信生态"
```

语义记忆不随对话归档而消失 — 它是累积的、独立的。

#### 3. 记忆整理 (Consolidation)

定期(默认每 7 天)触发记忆整理:
- 合并相似事实
- 强化高频访问的记忆(提权)
- 弱化长期未访问的记忆(降权 → 遗忘)
- 归档旧情景记忆(从活跃上下文移除, 保留文件)

### 记忆归属

coco 将记忆按归属拆成三层:

1. **智能体层**: `agents/<name>/IDENTITY.md`、`config.yaml`、`public_memory/`
   - 保存人格、能力、公开知识。
   - 可以随智能体导出和流传。
   - 不自动写入用户隐私。
2. **用户层**: `.coco/users/<account>/`
   - 保存 API key、用户资料、全局偏好。
   - 不随智能体导出。
3. **关系层**: `.coco/users/<account>/relationships/<agent>/memory/`
   - 保存某个用户和某个智能体之间的聊天原文、摘要、语义事实和工作记忆。
   - 原始对话超过 `summary_threshold_days` 后从活跃上下文移除。
   - 摘要写入 `summaries/`, 默认保留 `summary_retention_days`。
   - 长期未使用的低价值事实会在 `semantic_decay_days` 后降权, 在 `semantic_forget_days` 后软遗忘。

这样智能体可以下载流传, 但用户与智能体之间的私密关系记忆默认留在本机用户目录。

### 加载/卸载机制

记忆模块可随时热插拔, 不影响已存储的数据:

```python
# 加载模块到活跃上下文
agent.load_memory("episodic_2026-06-15")

# 卸载模块(不删除文件)
agent.unload_memory("episodic_2026-06-15")

# 查看所有模块
agent.list_memories()
# ● episodic_2026-07-04 [episodic] - 公子讨论了智能体架构...
# ○ episodic_2026-06-15 [episodic] - 微信支付接入相关讨论
```

加载 = 该模块内容出现在下次上下文组装中
卸载 = 从上下文移除, 但文件和数据完整保留

### 上下文组装策略

每次对话开始, coco 从活跃模块中智能组装上下文, 控制在 token 预算内:

优先级顺序:
1. **身份记忆** — 优先级 10.0, 100% 包含
2. **工作记忆** — 当前会话状态
3. **情景记忆** — 按时间倒序, 用多少算多少
4. **语义记忆** — 按优先级 + 访问频率
5. **程序记忆** — 按成功率排序

当 token 预算不足时, 低优先级的记忆被截断。

---

## 快速开始

### 安装

```bash
cd coco
pip install -r requirements.txt
```

### 配置 API Key

```bash
export OPENAI_API_KEY="sk-..."
```

也可以在用户级模型配置 `.coco/users/local/models.yaml` 中填入 `api_key`。

### 创建智能体

```bash
python cli.py create shutong
```

### 对话

```bash
# 文字对话
python cli.py chat shutong

# 对话中的命令:
#   /memories    列出记忆模块
#   /load <id>   加载记忆
#   /unload <id> 卸载记忆
#   /search <q>  搜索记忆
#   /remember <事实>  记住一条事实
#   /stats       记忆统计
#   /reset       重置会话
#   /quit        退出
```

### Python API

```python
from coco.agent import Agent

# 创建/加载智能体
agent = Agent("agents/shutong")

# 对话
response = agent.chat("公子今天天气怎么样")
print(response)

# 流式对话
for chunk in agent.chat_stream("讲个笑话"):
    print(chunk, end="", flush=True)

# 记忆操作
agent.remember_this("公子喜欢用 Python", tags=["偏好", "编程"])
agent.list_memories()
agent.search_memory("Python")

# 热插拔记忆
agent.load_memory("episodic_2026-06-15")
agent.unload_memory("episodic_2026-06-15")

# 关闭(自动保存)
agent.close()
```

### 语音对话

在 `config.yaml` 中启用语音:

```yaml
voice:
  enabled: true
  stt_provider: tencent
  stt_region: ap-guangzhou
  stt_engine_model_type: 16k_zh
```

语音识别使用腾讯云一句话识别。密钥放在环境变量:

```powershell
$env:TENCENTCLOUD_SECRET_ID="..."
$env:TENCENTCLOUD_SECRET_KEY="..."
```

也可以放在 `.coco/config.yaml`:

```yaml
tencent_asr:
  secret_id: ...
  secret_key: ...
  region: ap-guangzhou
  engine_model_type: 16k_zh
```

```bash
python cli.py voice shutong
```

---

## 目录结构

```
coco/
├── cli.py                    # CLI 工具
├── requirements.txt
├── coco/                     # 框架核心
│   ├── agent.py              # Agent 主类(对话循环)
│   ├── config.py             # 配置管理
│   ├── memory/               # 记忆系统
│   │   ├── engine.py         # 记忆引擎(核心)
│   │   ├── episodic.py       # 情景记忆
│   │   ├── semantic.py       # 语义记忆
│   │   ├── working.py        # 工作记忆
│   │   └── procedural.py     # 程序记忆
│   └── voice/                # 语音模块
│       ├── stt.py            # 语音识别
│       └── tts.py            # 语音合成
└── agents/                   # 智能体实例
    └── shutong/
        ├── config.yaml       # 配置(模型/API/策略)
        ├── IDENTITY.md       # 身份定义(永久加载)
        └── public_memory/    # 可随智能体流传的公开人格/知识

.coco/
├── config.yaml              # 用户级服务配置(如腾讯云 ASR)
└── users/
    └── local/
        ├── models.yaml       # 用户级模型/API 配置
        ├── profile.yaml      # 用户资料与偏好
        └── relationships/
            └── shutong/
                └── memory/   # 用户与该智能体的私有关系记忆
                    ├── manifest.json
                    ├── episodic/
                    ├── summaries/
                    ├── semantic/
                    ├── working/
                    └── procedural/
```

---

## 与 WorkBuddy 的关系

coco 不是替代 WorkBuddy, 而是 WorkBuddy 的**独立分身**:

- coco 的智能体拥有独立于 WorkBuddy 的身份和记忆
- 可以在 coco 的对话中调用 WorkBuddy 的能力(计划中)
- 记忆互不污染 — 智能体记的事情不会混入你的 WorkBuddy 对话
- 可随时创建多个智能体, 各有各的性格和记忆

---

## 进阶

### 自定义记忆策略

修改 `config.yaml`:

```yaml
memory:
  max_recent_episodes: 20         # 保留更多近期记忆
  summary_threshold_days: 60      # 60 天后才归档
  summary_retention_days: 180     # 摘要保留 180 天
  semantic_decay_days: 90         # 低访问事实 90 天后降权
  semantic_forget_days: 180       # 低价值事实 180 天后软遗忘
  consolidate_interval: 3         # 每 3 天整理一次
  max_context_tokens: 16000       # 更大的上下文窗口
```

### 接入语义搜索

未来可接入向量数据库(如 ChromaDB)实现语义级记忆检索:

```python
# 计划中的接口
agent.memory.enable_semantic_search(
    backend="chromadb",
    embedding_model="text-embedding-3-small"
)
```

### 多智能体协作

```python
helper = Agent("agents/helper")
reviewer = Agent("agents/reviewer")

# helper 干活, reviewer 检查
code = helper.chat("写一个 Python 排序函数")
review = reviewer.chat(f"审查这段代码:\n{code}")
```

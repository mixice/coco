# coco GUI Implementation Plan

This plan is based on the current GUI files:

- `main/gui/index.html`
- `main/gui/js/index.js`
- `main/gui/styles/styles.css`
- `main/coco/web_bridge.py`

It also incorporates the product decisions already discussed.

## Current GUI Shape

The main control area has two groups.

Left control group:

- `control-user` -> `cont-user`
- `control-history` -> `cont-history`
- `control-agent` -> `cont-agent`
- `control-model` -> `cont-model`

Right work-mode group:

- `control-other` -> `cont-other`
- `control-text` -> `cont-text`
- `control-frenzy` -> `cont-frenzy`
- `control-voice` -> `cont-voice`

Current prototype behavior in `main/gui/js/index.js`:

- Hover/focus shows `.info`.
- `groupToggle()` opens one panel in each button group.
- Model list selection is local-only.
- Agent list selection is local-only.
- Model add form and agent edit form only show/hide local markup.

## Confirmed Product Rules

Login is not implemented in this stage because it needs a web server. Keep `cont-login`
as a future panel only.

Tool mode is canceled. `control-other` remains a placeholder and is not implemented now.

Work mode can be empty. Startup state is no work mode.

Switching or closing a running work mode must not happen instantly. It needs confirmation,
a transition lock, and a loading overlay while the backend stops or starts runtime work.

Use loading overlay scheme A everywhere:

- Add a temporary `<load>` element as a floating overlay inside the target `.cont`.
- Remove the `<load>` element after success.
- Do not restructure every `.cont` with `Uigg.state()`.

Settings panels normally do not interrupt the current work mode. However, settings that
change runtime-critical resources must ask to close the active work mode first.

Runtime-critical settings include:

- switching agent
- deleting current agent
- importing/selecting agent
- changing current model
- deleting current model
- saving agent personality settings

If the current work mode can be safely stopped, show:

```text
修改 xxx 需要关闭当前 xxx 模式，是否关闭并继续？
```

If it cannot be safely stopped because another transition or long task is running, show:

```text
当前任务正在处理中，请稍后关闭工作模式后再修改。
```

After settings are applied, do not automatically restart the old work mode. Return to
resting state and let the user start a mode manually.

## Resource Boundaries

coco software level:

- desktop window settings
- local cache
- current account pointer
- local bridge/server settings

Account user level:

- profile
- balance
- account preferences
- model API credentials or authorizations

Recommended local layout before web sync exists:

```text
.coco/users/local/profile.yaml
.coco/users/local/models.yaml
```

When server login is added, replace `local` with an account id:

```text
.coco/users/{user_id}/profile.yaml
.coco/users/{user_id}/models.yaml
```

Agent level:

- identity
- personality config
- agent memories
- optional agent assets
- optional seed knowledge

Agent package files:

```text
coco-agent.json
config.yaml
IDENTITY.md
assets/
memory/
README.md
```

Agent packages must not include account password, model API keys, or private user
billing data.

## Frontend State

Introduce one explicit state object:

```js
const state = {
    loggedIn: false,
    accountId: 'local',
    mode: null,
    modeChanging: false,
    panel: null,
    agent: null,
    model: null,
    contextLevel: 0,
}
```

Meanings:

- `mode`: `null`, `text`, `voice`, `frenzy`, or future `other`
- `panel`: `null`, `user`, `history`, `agent`, or `model`
- `modeChanging`: blocks repeated work-mode clicks
- `contextLevel`: 0-8 context volume indicator

Split current `groupToggle()` into:

- `togglePanel(panelName)`
- `requestMode(nextMode)`
- `setMode(nextMode)`
- `closeMode()`
- `withLoad(cont, asyncTask)`

## Loading Overlay Helper

Use one helper for all panel-level loading.

Expected behavior:

- Ensure `.cont` is visible before showing load.
- Insert a direct child `<load>`.
- Overlay the panel content.
- Remove it in `finally`.

CSS requirement:

```css
.cont {
    position: absolute;
}

.cont > load {
    position: absolute;
    inset: 0;
    z-index: 5;
    min-height: 0;
    background: rgba(255,255,255,.85);
    border-radius: inherit;
}
```

## Bridge Layer

Add a GUI bridge wrapper instead of calling `fetch()` throughout UI code.

Suggested file:

```text
main/gui/js/bridge.js
```

Responsibilities:

- base URL management
- JSON request helper
- binary upload helper
- consistent error handling
- return normalized payloads

Existing backend endpoints:

- `GET /api/health`
- `GET /api/agents`
- `GET /api/agents/{name}/stats`
- `GET /api/agents/{name}/memories`
- `POST /api/agents/{name}/chat`
- `POST /api/agents/{name}/memory/search`
- `POST /api/agents/{name}/memory/load`
- `POST /api/agents/{name}/memory/unload`
- `POST /api/agents/{name}/memory/remember`
- `POST /api/agents/{name}/stt?ext=wav`
- `POST /api/agents/{name}/tts`

Needed backend endpoints:

```text
GET  /api/user/profile
POST /api/user/profile

GET    /api/models
POST   /api/models
POST   /api/models/{id}/select
DELETE /api/models/{id}

POST   /api/agents/import
GET    /api/agents/{name}/export
POST   /api/agents/{name}/select
POST   /api/agents/{name}/config
DELETE /api/agents/{name}

POST /api/session/mode
POST /api/session/mode/stop
```

## Feature Plan

### Phase 1: GUI State Foundation

Implement:

- `bridge.js`
- state object
- `togglePanel()`
- `requestMode()`
- load overlay helper
- transition lock
- mode confirmation prompts

Acceptance:

- Startup has no work mode.
- Clicking the same work mode can close it after confirmation.
- Switching between work modes asks for confirmation when required.
- Rapid clicking cannot start multiple transitions.

### Phase 2: User Profile

Implement:

- profile read/write
- local account directory under `.coco/users/local/`

Ignore:

- login
- password change
- balance recharge

Acceptance:

- Profile form persists.

### Phase 3: Agent Management

Implement:

- list installed agents
- select agent
- import agent zip
- export agent zip
- delete agent
- edit current agent config and identity

Safety:

- zip path traversal protection
- package size limit
- file count limit
- reject secrets in exported package
- do not delete active agent without confirmation

Acceptance:

- Agent zip can be imported.
- Imported agent appears in list.
- Selected agent is used by text mode.
- Exported package can be re-imported.

### Phase 4: Model Management

Implement:

- list models
- select active model
- add model
- edit model
- delete model

Storage:

```text
.coco/users/{account_id}/models.yaml
```

Acceptance:

- Model config persists.
- Active model is reflected in Agent runtime.
- Switching model while work mode runs asks to close current mode.

### Phase 5: Text Mode

Implement:

- send text message
- render user message
- render agent response
- file upload icon behavior
- context volume indicator 0-8
- chat busy state

The current `ico-file` is upload file.

The current `ico-circular-pie-3` is context volume. It should become a dynamic 0-8
indicator based on context usage.

If `ico-knowledge` is reintroduced later, route it to history or memory archive search.

Acceptance:

- Text chat works through `/api/agents/{name}/chat`.
- Messages are appended without reloading the panel.
- Sending is locked while a response is pending.
- Context level updates.

### Phase 6: History Panel

Implement:

- history index grouped by month/day
- read selected day/session
- render conversation in `history-cont`
- optional memory search entry

Source:

- agent episodic memory files
- memory manifest

Acceptance:

- Left side lists available days.
- Clicking a day shows archived conversation.
- History is read-only and does not start a work mode.

### Phase 7: Voice Mode

Implement:

- microphone permission request
- frontend audio analyser
- dynamic audio strength in `voice-listen`
- record chunk
- send to `/stt`
- send transcript to `/chat`
- send response to `/tts`
- play returned audio
- stop all media on mode close

Acceptance:

- Voice strength display moves with microphone input.
- Closing voice mode releases microphone.
- STT -> chat -> TTS loop works once.
- Repeated clicks do not create duplicate recorders.

### Phase 8: Frenzy Mode

Frenzy is an enhanced voice mode.

Behavior:

- can actively speak
- can proactively joke or tease
- can sing or make playful remarks
- has fewer conversational constraints
- still obeys user stop command and mode close

Implementation:

- reuse voice mode media pipeline
- add proactive loop
- add stricter stop/cancel handling
- add a frenzy-specific prompt/personality overlay

Acceptance:

- Frenzy can initiate speech without direct user message.
- Closing frenzy immediately stops recording, playback, and queued proactive tasks.
- It does not block the UI.

## Deferred Features

Do not implement in current local-only phase:

- login against web server
- password reset
- balance recharge
- full account sync
- tool mode
- remote agent marketplace

## Suggested Order

1. GUI state foundation and load overlay
2. User profile
3. Agent management and zip packaging
4. Model management
5. Text mode
6. History panel
7. Voice mode
8. Frenzy mode

Each phase should be validated independently before moving to the next one.

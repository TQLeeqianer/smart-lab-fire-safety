# SmartLab Safety Drill Studio 设计规格（中文版）

**日期：** 2026-10-04

**状态：** 已批准、实施并完成独立验证

**范围：** Laravel API 与领域逻辑、Livewire/Blade 后台、Flutter 手机应用，以及 Incident Replay 集成

> 这是供用户审阅的中文主版本。数据库字段、程序状态、路由、权限名称及系统必须显示的英文标签会保留英文，避免开发歧义。本文没有改变冻结合同、评分权重或验收标准。

## 1. 目的与展示故事

SmartLab Safety Drill Studio 把现有 2.5D Digital Twin 和模拟器组合成一套有证据支持、可向评审完整展示的安全演练系统，包括：

1. **Emergency Drill Director：** 使用模拟资料启动演练、分配任务、让值班人员通过手机响应，并生成评分与 Replay。
2. **Guided Digital Twin Builder（C3）：** 通过五个步骤上传平面图、标记区域和出口、放置 sensor 与 asset、检查 readiness，再发布 2.5D Digital Twin。

比赛展示是一条连续流程：Builder 配置 Main Laboratory -> Readiness Check -> 从 Command Centre 启动 drill -> Digital Twin 高亮受影响区域 -> Flutter 值班人员处理任务 -> 生成 Evidence Scorecard -> 以相同 Alert ID 打开 Incident Replay。

系统必须延续现有 SmartLab Command Centre 的样式。它不可以暗示实体 IoT 已完成调试，也不能把 camera scan、computer vision 或演练分数包装成已实现或认证的能力。

## 2. 范围边界

### 本阶段包括

- 五步骤 Guided Twin Builder。
- 发布和启动 drill 前共用的 Readiness Check。
- High Temperature、High Smoke、Flame Detected、Sensor Offline 四种模拟演练。
- Drill lifecycle、任务分配、状态历史、备注和 outcome evidence。
- 沿用 `cc-*` 视觉语言的 Command Centre drill 画面。
- Flutter responder 任务流程。
- 有版本记录的 Evidence Scorecard 与 100 分制 Demo Rating。
- 通过同一个 AlertEvent 接入 Incident Replay。
- Permissions、area isolation、audit logs，以及 Telegram/offline failure handling。

### 本阶段明确不包括

- 真实 Camera Scan、computer vision、自动 floor-plan recognition 或 auto-3D。
- Physical Mini Lab、实体 sensor commissioning 或 calibration。
- 火灾预测、AI safety decisions 或 evacuation simulation。
- 安全认证、员工考核或真实工作表现评分。
- AR、WebXR、voice control、新 JavaScript framework 或 Command Centre/Replay redesign。

Builder 可以显示不可点击的 **Camera Scan - Future Enhancement**，但不得开启 camera、上传影像、发出网络请求或建立资料。

## 3. 设计原则与架构

1. **一个 incident truth：** 每次 drill 关联现有 `AlertEvent`，不建立第二套 incident。
2. **Simulation 清楚可见：** 所有相关页面显示 `DRILL`、`SIMULATION`、drill reference 与 Alert ID。
3. **Evidence first：** 动画不能代替 task、alert、notification 或 server-time evidence。
4. **任务安全：** 不得指示人员进入火场或自行灭火。
5. **评分可解释：** 每一分及每个失分原因都有 evidence。
6. **沿用现有系统：** 扩展 area、simulator、alert、audit、permission、notification 和 replay 服务。

| 单元 | 责任 | 主要依赖 |
|---|---|---|
| Twin Readiness | 判断 floor plan 是否可发布及启动 drill | Area、FloorPlan、FloorPlanZone、SensorNode、Asset |
| Drill Orchestration | 建立、启动、完成或取消 drill | DemoSimulationService、AlertEvent、audit service |
| Drill Tasking | 分配任务、限制状态转换、保留历史 | User、Role、DutyRoster、task events |
| Drill Scoring | 根据已保存 evidence 建立 score snapshot | Alert lifecycle、notification logs、task events、outcome |
| Drill Presentation | Web、Flutter、Scorecard 与 Replay | Command Centre、mobile API、IncidentReplayService |

Readiness、task transition、score calculation 和 completion 的最终判断都由 Laravel server 执行。Client 不计算 authoritative score。

## 4. Guided Digital Twin Builder

入口为 `/admin/areas/{area}/twin/builder`，并沿用现有 canvas、zone geometry、markers、字体和颜色，只增加 step rail 与 inspector。

### Step 1：Floor Plan

- 上传支持的平面图，或确认现有平面图。
- 使用现有 floor-plan storage。
- Replace 已有 coordinate 的 plan 前必须再次确认，因为 zone 和 marker 可能失准。

### Step 2：Zones and Exit

- 使用 normalized coordinates 绘制或编辑 polygon zone。
- 每个 zone 必须有名称与 `zone_type`。
- 类型为 `Operational`、`Hazard`、`Exit`。
- 至少一个 `Exit` zone；旧 zone migration 后默认 `Operational`。

### Step 3：Sensors

- 显示该 area 的全部 sensors。
- 将 sensor 拖到 zone 和 normalized position。
- 区分 positioned、unpositioned、active 和 inactive。
- 每个受监控的 `Operational` 或 `Hazard` zone 至少有一个 positioned sensor。

### Step 4：Assets

- 按 asset type 显示该 area 的 assets。
- 将 asset 拖到 zone 和 normalized position。
- Draft 时可暂时不定位；active asset 未定位时不得 Publish。

### Step 5：Readiness and Publish

- Checklist 分成 Plan、Zones、Sensors、Assets、Safety。
- 失败项目可返回相应步骤，并高亮要处理的资料。
- 全部 mandatory checks 通过后才启用 Publish。
- Publish audit 保存 actor、server timestamp、plan version 与 readiness result。

### Readiness Rules

Plan 必须同时满足：

1. 有 floor-plan image。
2. 至少有一个 zone。
3. 至少一个 `Exit` zone。
4. 每个 active area sensor 已有 zone 和合法 normalized position。
5. 每个 monitored `Operational`/`Hazard` zone 至少有一个 positioned sensor。
6. 每个 active area asset 已有 zone 和合法 normalized position。
7. 所有 polygons 和 marker coordinates 位于 plan bounds 内。

Builder、Publish、Start Drill 与 API 必须调用同一个 `TwinReadinessService`，防止 UI 与 server 判断不一致。

### Staged Scan/Reveal

打开已保存 plan 后，依次显示 plan、zones、sensors、assets。整个 reveal 最多 900ms，每次进入只运行一次；reduced-motion 时立即显示。不得 shake、rotate、持续 zoom 或快速闪烁。这里的 scan 只是视觉 reveal，不代表 computer vision。

## 5. 四种演练模板

每种 template 产生固定的安全任务。管理员可分配合格 responder，但本阶段不可把模板改成危险指令。

### High Temperature

1. Acknowledge simulated alert。
2. 确认 duty responder assignment。
3. 从安全位置确认受影响区已限制进入，并核对人员状态。
4. 远程检查 reading、threshold、affected zone 和 nearby assets。
5. 记录 observations、actions taken 和 training outcome。

### High Smoke

1. Acknowledge simulated alert。
2. 通知或确认 responsible duty personnel。
3. 从安全位置确认 evacuation 与 personnel accountability。
4. 远程检查 zone、smoke evidence 和 exposed assets。
5. 记录 observations、actions taken 和 training outcome。

### Flame Detected

1. Acknowledge simulated alert。
2. 启动训练 emergency communication，并确认 evacuation。
3. 确认人员留在 detected risk area 之外。
4. 远程检查 zone、exposed assets 和 exit guidance。
5. 记录 handover details 和 training outcome。

### Sensor Offline

1. Acknowledge simulated offline alert。
2. 只在安全情况下确认 redundant monitoring 或 manual watch。
3. 查看 last heartbeat、last valid reading 和 maintenance history。
4. 建立或关联 maintenance ticket。
5. 记录 monitoring 已恢复或已 escalation，并填写 outcome。

Sensor Offline drill 不得修改实体 node 的真实 health state，只产生标注 simulation 的 evidence。

## 6. 资料模型

### `safety_drills`

- `reference`，例如 `DRL-0001`
- `area_id`、`floor_plan_id`、`alert_event_id`
- `scenario`：`high_temperature`、`high_smoke`、`flame_detected`、`sensor_offline`
- `status`：`Draft`、`Ready`、`Running`、`Completed`、`Cancelled`
- `source` 固定为 `simulation`
- scenario inputs、threshold snapshot、scoring profile version、target snapshot
- completion outcome、resolution remarks、scorecard snapshot、Demo Rating
- creator、starter、completer、cancellation actor 与 server timestamps

`alert_event_id` 在 Draft 可为空，Running 后必须存在。

### `safety_drill_tasks`

- sequence、stable task code、title、safety note、required flag
- assigned responder
- status：`Pending`、`Assigned`、`In Progress`、`Completed`、`Skipped`、`Unable to Complete`
- assignment/start/completion server timestamps
- outcome note

`Skipped` 与 `Unable to Complete` 必须填写 note。它们是 terminal state，但不得取得 required-task completion points。

### `safety_drill_task_events`

Append-only 保存 task、previous/new status、actor、server timestamp 和 note snapshot，用于 audit、scoring 与 Replay，不能覆盖历史。

### 现有模型扩展

- `floor_plan_zones` 增加默认 `Operational` 的 `zone_type`。
- `AlertEvent` 增加 optional one-to-one drill relationship。
- 现有 notifications、acknowledgements、alert lifecycle、asset snapshot 和 activity log 继续是 authoritative evidence。

## 7. Lifecycle 与状态规则

Drill lifecycle：`Draft -> Ready -> Running -> Completed`。

`Draft`、`Ready` 或 `Running` 可在填写原因后变成 `Cancelled`。Completed/Cancelled 的核心 evidence 不可修改。每个 area 同时只允许一个 `Running` drill。

Task 只允许：

- `Pending -> Assigned`
- `Assigned -> In Progress / Skipped / Unable to Complete`
- `In Progress -> Completed / Skipped / Unable to Complete`

Task 在 `Assigned` 时可以 reassign，并记录 event/audit。开始后不可倒退。误操作只允许增加 annotation，不可重写历史。

### Start Drill transaction

1. 重跑 Twin readiness。
2. 检查 area 没有其他 Running drill。
3. Snapshot plan、scenario、targets、rubric version 与 assignments。
4. 通过 simulation service 建立 simulated reading 或 offline event。
5. 建立 simulation-labelled `AlertEvent` 并执行正常 delivery attempts。
6. Link Alert ID 与 drill。
7. Drill 变成 Running，并写入 audit。

Alert creation 失败时，drill 保持 Ready，不可留下 partial Running drill。

## 8. Command Centre 与 Flutter

### Command Centre

Start Drill 选择 scenario、published plan、需要时的 target sensor、active duty responders，以及 acknowledgement/response-start targets。确认画面说明会建立 simulation data，并可能尝试 push/Telegram。

Running layout：

- Top bar：`DRILL`、`SIMULATION`、`DRL-xxxx`、`ALT-xxxx`、scenario、elapsed time、delivery state。
- Main stage：2.5D Twin，高亮 affected zone 与 sensor。
- Right rail：task、assignee、status、timestamp、note indicator。
- Bottom strip：acknowledgement、response-start、task progress、delivery 与 resolution state。

Twin 必须是视觉主体。Task details 只在 rail 打开；所有 required tasks 变成 terminal 后才允许 End Drill。

### Flutter responder

Mobile Operations 增加 **Safety Drills** 跳转入口，不再增加首页大 card。页面显示 active assigned-drill banner、task list、drill ref、Alert ID、area、scenario、elapsed time、SIMULATION label、safety note 和 permitted controls。

Responder 只能更新分配给自己的 task。`Skipped` 与 `Unable to Complete` 必须填写 note。Flutter 没有 Twin Builder，也不在本地计算 score。Notification 通过 auth/permission 后 deep-link 到 active task list。

## 9. Evidence Scorecard 与 Demo Rating

总分固定称为 **Demo Rating**，并显示准确标签：

> Training metric — not a safety certification

完成时保存 score snapshot，之后 settings 改变也不能修改历史结果。

| 项目 | 分数 | 得分规则 | Evidence |
|---|---:|---|---|
| Alert acknowledgement | 25 | 在 snapshot target 内 acknowledge 得 25，否则 0 | acknowledgement server timestamp |
| Response started | 20 | required task 在 target 内首次进入 `In Progress` 得 20，否则 0 | first qualifying task event |
| Required tasks | 35 | `35 x completed / total required`，四舍五入 | tasks 与 task events |
| Notification delivery | 10 | 至少一个 configured drill notification 为 sent 得 10，否则 0 | notification log |
| Resolution evidence | 10 | 保存 final outcome 与非空 remarks 得 10，否则 0 | completion record |

没有 evidence 必须得 0 分。Scorecard 显示 target、actual、points、evidence reference 与 gap；不得 invented value、hidden credit 或隐藏 partial credit。

Rubric 权重固定。管理员只能配置 training targets，初始为 acknowledgement 60 秒、response-start 120 秒。使用 SystemSetting 保存 profile/version，每次 Start Drill snapshot 该版本与 targets。

## 10. Incident Replay

Replay 保持 read-only。当 AlertEvent 有 linked drill 时，timeline 增加 drill started、task assigned/reassigned、task started、task terminal、drill completed/cancelled、Demo Rating generated。

Readings、alert lifecycle、notifications、acknowledgements 与 asset exposure 继续从原有 authoritative source 读取。Replay 只显示保存的 score snapshot，不重新算分。

## 11. Permissions 与 Audit

- `drill.view`：查看 drill、scorecard 与 replay link。
- `drill.respond`：查看和更新 assigned mobile tasks。
- `drill.manage`：create、assign、start、complete、cancel drill。

Twin editing/publishing 沿用 area/floor-plan management permission；targets 沿用 settings permission；Super Admin 依现有 role model 拥有所有权限。

必须 audit builder marker/zone changes、plan publish/readiness、drill lifecycle、task transitions/notes 和 target changes。普通 view/refresh 不写 audit。

## 12. Failure 与 Offline

- Telegram/push 失败不终止 drill；delivery 得分按实际 evidence，并显示 failure。
- 没有 internet 但本机 Laravel 可连接时，本地 Web/手机演示仍可使用，external delivery 显示 unavailable。
- Client 加载后失去 Laravel：保留最后画面、显示 Offline、停用 mutation；本阶段无 offline write queue。
- Inactive responder 阻止 Start 或要求 reassign。
- Plan 不再 ready 时 server 阻止 Start 并返回失败项目。
- Stale concurrent task update 必须被拒绝并刷新，不可覆盖 evidence。
- Score generation 失败时 completion rollback 或 pending，不显示未验证总分。

## 13. UI 要求

- 沿用 `cc-*` colors、typography、line weights、chips 和 motion。
- Twin 保持 full-width 主体，不使用 nested decorative cards。
- 支持 reduced-motion 和 keyboard navigation。
- 不快速闪烁；affected zone 只可慢速 pulse，并有 static fallback。
- Status 同时使用文字/icon，不只靠颜色。
- Desktop 1280x720 可用；Flutter 390x844 不 overflow。
- 每个 drill 页面明显区分 training data 与 live data。

## 14. Service Boundaries

- `TwinReadinessService::evaluate(area, plan)`：grouped checks 与 `is_ready`。
- `SafetyDrillService::create/start/complete/cancel`：drill lifecycle。
- `SafetyDrillTaskService::assign/transition`：task rules 与 history。
- `SafetyDrillScoreService::calculate`：dimension evidence 与 total snapshot。
- 扩展或封装 `DemoSimulationService` 产生四种 scenario，但不改变 physical-node truth。
- `IncidentReplayService` 读取 linked task events。

API 明确返回 simulation label、references、permissions 与 server timestamps。Flutter 不可从 role name 或 cache 猜测权限。

## 15. Verification Strategy

### Backend

- 每条 readiness rule 的 pass/fail。
- Publish 与 Start 使用同一个 readiness result。
- 四种 scenario、simulation alert 与安全 tasks。
- One-running-drill-per-area、全部合法/非法 transitions、authorization。
- Skipped/Unable note validation。
- Rubric 边界、missing evidence 为 0、总权重 100、旧 snapshot 不受 settings 改变。
- Notification failure 不终止 drill。
- Replay task events 的 server-time 顺序与 mutation audit。

### Web

- Builder step navigation、Publish blocking。
- Camera Scan disabled、Future Enhancement、零 network/data mutation。
- Start、Running、Completion、Scorecard。
- SIMULATION 与 references 始终可见。
- Unauthorized UI 隐藏，server 同时拒绝。

### Flutter

- Assigned banner、task list、permission/assignee controls。
- Note validation、deep link、offline state。
- 390x844 viewport 无 overflow。

### Visual

- 1920x1080、1440x900、1024x768、Flutter 390x844。
- Reduced-motion、keyboard navigation。
- 无 overlap；reveal 无 shake、rotation、continuous zoom。

## 16. 实施顺序

1. Schema、models、permissions、readiness service。
2. Builder 与 Publish gating。
3. Drill templates、orchestration、task history、API。
4. Command Centre presentation。
5. Flutter responder。
6. Scorecard snapshot 与 completion。
7. Replay integration。
8. Full regression、browser E2E 与 visual QA。

## 17. 验收标准 AC-01 至 AC-18

| ID | 必须通过的验收标准 |
|---|---|
| AC-01 | 上传 floor plan 并进入 guided builder；browser verify。 |
| AC-02 | 引导 zone、exit、sensor、asset placement 并保存 step state；browser/DB。 |
| AC-03 | Publish 前指出 no exit、unzoned sensor、unpositioned asset、monitored zone without sensor；tests。 |
| AC-04 | `cc-*` staged reveal 无 shake、rotation、continuous zoom；检查 1920x1080、1440x900、1024x768、reduced-motion。 |
| AC-05 | Camera Scan 标示 Future Enhancement/not implemented，零资料和 network request；DOM/network。 |
| AC-06 | 四种 drill 都可运行；tests/browser。 |
| AC-07 | 显示 `DRILL`、`SIMULATION`、unique drill ref、authoritative Alert ID；API/DB/browser。 |
| AC-08 | Safe predefined tasks，不指示进入 hazard 或 firefighting；content review。 |
| AC-09 | 分配 active duty staff，支持六种 task status 与 server times；lifecycle/browser/DB。 |
| AC-10 | Command Centre 显示 stage、elapsed、responder、progress、unresolved tasks；Twin dominant；viewports。 |
| AC-11 | Flutter 显示同一 ref、Alert ID、tasks、permitted controls，无 desktop builder；tests/390x844。 |
| AC-12 | Scorecard 显示 acknowledgement、response start、tasks、delivery、resolution、gaps；fixtures/API/DB。 |
| AC-13 | Deterministic 100-point Demo Rating 显示 rubric、targets 和 `Training metric — not a safety certification`；tests/browser。 |
| AC-14 | Missing evidence 被命名并得 0；无 invented value/hidden credit；missing-data tests。 |
| AC-15 | Completed drill 以同一 Alert ID/source/tasks/resolution 打开 Replay；browser/API/DB。 |
| AC-16 | Permissions、area isolation、audit 保护 mutation，Replay read-only；auth/audit。 |
| AC-17 | Telegram failure/offline 不破坏 drill，loaded demo 可用并显示 unavailable delivery；failure/offline。 |
| AC-18 | Laravel、Livewire、Twin、Replay、Simulator、notification、audit、Flutter、Vite regressions 全部通过。 |

## 18. 完成定义

只有 fresh local database 可以完整验证以下路径时才算完成：

1. 建立并发布 ready 的 Main Laboratory Twin。
2. 分别启动四种 drill，并确认 simulation-labelled alert。
3. 至少一项 drill 通过 Flutter responder 完成。
4. 产生 deterministic 100-point Evidence Scorecard。
5. 以相同 Alert ID 打开 Replay，并按时间看到 alert、notification、tasks、resolution 和 score。
6. AC-01 至 AC-18 都有独立证据，且现有 regressions 全部通过。

只完成漂亮画面、局部测试或单独 Twin，都不能代替完整 `Builder -> Drill -> Mobile -> Scorecard -> Replay` 验收路径。

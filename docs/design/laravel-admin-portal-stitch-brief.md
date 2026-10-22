# SafeLab Fire Safety - Laravel Web Admin Portal UI Brief

## 1. 设计目标

为 `System Administrator` 设计一个桌面优先的 Laravel Web Admin Portal。它是企业内部管理后台，不是营销网站，也不是 Flutter 手机 App 的放大版。

管理员需要在这个 Portal 管理用户、感测器、资产、值班、警报、Telegram 通知记录和报表。所有资料与 Flutter App 共用同一个 Laravel API 和 MySQL database。

## 2. 使用者与权限

- **System Administrator**：可看见并管理全部模块。
- **Duty Personnel**：不使用本 Portal；他们主要使用 Flutter mobile app 处理现场警报。

Portal 必须在页面顶部清楚显示当前登入管理员名称、角色、头像或 initials，以及 Logout 功能。

## 3. 设计方向

- 风格：企业级 safety operations console，冷静、清晰、适合长时间管理资料。
- 平台：desktop first，至少支援 1280px 宽度；tablet 可收合 sidebar；手机只需显示受限的 responsive layout，不作为主要工作环境。
- 结构：固定左侧 sidebar、顶端 utility bar、中央内容区。
- 颜色：浅色背景；危险和未确认警报使用 red；warning 使用 amber；正常和已完成使用 teal/green；不要使用大面积渐层或营销风格 hero。
- 卡片：只用于 Dashboard KPI、alert summary、详情抽屉与确认 modal；资料管理页以 table 为主。
- 图示：使用 Lucide 风格图示；按钮配合图示与 tooltip。
- 所有 UI 文案使用英文，说明文字保持简短专业。

## 4. 全局导航

Sidebar 项目：

1. `Dashboard`
2. `Alerts`
3. `Sensor Nodes`
4. `Assets`
5. `Duty Roster`
6. `Users & Roles`
7. `Notification Logs`
8. `Reports`
9. `System Settings`

Sidebar 底部：当前管理员、`Profile`、`Logout`。

顶端 utility bar：全域搜索、未处理 alert bell（显示数量）、最近刷新时间、手动 refresh icon。

## 5. 必须设计的页面

### A. Admin Login

- `Email address`、`Password`、show/hide password、`Log in`。
- Login error state：invalid credentials / inactive account。
- 简洁的 SafeLab Fire Safety 标识，不做营销式 landing page。

### B. Dashboard

目的：管理员打开后，在 10 秒内知道系统有没有危险、哪个区域需要处理。

- 顶部 KPI：`Open Alerts`、`Critical / High Alerts`、`Active Sensor Nodes`、`Personnel on Duty`。
- `Active Alerts` table：Severity、Type、Location、Sensor Node、Triggered At、Status、Actions。
- `Sensor Health`：节点状态、最新温度、烟雾读数、最后上传时间。
- `Recent Activity`：sensor reading received、alert created、notification sent、incident acknowledged。
- 快捷动作：`Add Sensor Node`、`Create Duty Roster`、`View Alerts`。

### C. Alerts

目的：管理所有 fire safety incident。

- Table columns：Alert ID、Severity、Type、Location、Sensor Node、Triggered At、Status、Acknowledged By、Actions。
- Filters：status、severity、sensor node、date range、search。
- Status chips：`New` 红色、`Acknowledged` amber、`Resolved` teal/green。
- 点击 row 打开 alert detail drawer 或 detail page。
- Detail 内容：alert summary、sensor snapshot、affected assets、duty personnel、acknowledgement remarks、Telegram notification history、timeline。
- Actions：`View in Mobile Response Centre`（概念性 link）、`Export Incident Summary`、`Mark Resolved`（只在业务规则允许时显示）。

### D. Sensor Nodes

目的：管理 ESP32 / sensor installation。

- Table columns：Node Code、Location、Temperature Threshold、Smoke Threshold、Flame Detection、Node Status、Last Reading、Last Seen、Actions。
- `Add Sensor Node` modal/page：node code、location、thresholds、status。
- Edit threshold form：明确显示当前数值、单位、validation error。
- Node detail：latest readings chart、reading history、related assets、related alerts。
- Danger action：删除 node 需二次确认，并说明关联资料影响。

### E. Assets

目的：记录需要保护的实验室资产。

- Table columns：Asset Name、Asset Type、Location、Linked Sensor Node、Estimated Value、Asset Status、Actions。
- Filters：asset type、sensor node、status、search。
- Create/Edit 表单：资产名称、类别、位置、关联节点、估值、状态。
- Asset detail：相关 alert history 和风险资讯。

### F. Duty Roster

目的：安排与检查值班人员。

- 默认使用 week view；同时提供 table/list view。
- 每个 shift 显示姓名、日期、开始/结束时间、roster status。
- `Assign Personnel` action。
- Conflict state：同一人重叠 shift 时显示 validation error。
- Filters：date range、personnel、status。

### G. Users & Roles

目的：企业后台最重要的权限管理页面。

- Users table：Full Name、Email、Phone、Role、Account Status、Last Updated、Actions。
- Actions：`Create User`、`Edit`、`Deactivate / Activate`、`Reset Password`。
- Role page：至少展示 `System Administrator` 与 `Duty Personnel` 的权限摘要。
- 禁止在列表直接显示 password；使用安全状态与确认 modal。

### H. Notification Logs

目的：确认 Telegram 是否真的把警报送达。

- Table columns：Notification ID、Alert ID、Channel、Recipient/Chat、Message Status、Sent At、Actions。
- Filters：status、date range、alert ID。
- Detail drawer：完整讯息 preview、关联 alert、retry status。
- Status：`Sent` green、`Pending` amber、`Failed` red。

### I. Reports

- Date range 与 Sensor Node filters。
- KPI：total alerts、open alerts、most frequent alert type、average response time（future metric 可以 visual placeholder 标记）。
- Charts：alert trend、alerts by severity、sensor reading trend。
- Clear commands：`Export PDF`、`Export Excel`。

### J. System Settings

- Telegram configuration status：connected / not configured；不要在 UI 显示 bot token 原文。
- Device ingestion API status：enabled / disabled；不要让一般用户看见 secret key。
- Data retention and notification preferences placeholders。
- Future section: `Building Layouts`，标记为 `Planned`，为未来房屋平面图、camera-assisted capture 与 sensor location mapping 预留入口。

## 6. 必须包含的状态设计

每个 table / page 都需设计：loading skeleton、empty state、API error state、success toast、validation error、delete confirmation、unsaved changes warning。

高风险动作（delete sensor node、deactivate user、mark alert resolved）必须使用 confirmation modal。

## 7. 核心管理员流程

### 新增感测器

`Sensor Nodes` -> `Add Sensor Node` -> 填写 node code/location/threshold -> validation -> save -> success toast -> 新 row 出现在 table。

### 处理警报

`Dashboard` 或 `Alerts` -> 点击 `New` alert -> 看地点、读数、资产、人员、Telegram log -> 进入 detail -> review -> 由授权人员确认或 resolve。

### 安排值班

`Duty Roster` -> `Assign Personnel` -> 选择人员与 shift -> conflict validation -> save -> week view 更新。

## 8. Stitch 输出要求

请生成 10 个互相一致的 desktop web screens：Login、Dashboard、Alerts list、Alert detail、Sensor Nodes、Sensor Node detail、Assets、Duty Roster、Users & Roles、Notification Logs/Reports。

请展示真实状态样例：一笔 `High Temperature` at `Chemical Storage`、node `NODE-002`、temperature `55.00 C`、smoke `500`、status `New`、Telegram `Sent`。

不要设计消费者首页、定价页、宣传 hero、API 文档页或 Sub Agent 页面。

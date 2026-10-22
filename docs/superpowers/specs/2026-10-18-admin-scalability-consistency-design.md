# SafeLab 管理后台扩展性与一致性设计规格

## 1. 设计目的

本轮调整解决三个直接影响演示与日常使用的问题：Actions 栏与资料列脱离、不同页面像来自不同系统，以及 Room、Sensor、Asset、User、Access Request 数量增加后难以查找。设计继续使用已批准的 `Graphite Copper`，并参考 Admin Profile 的安静白色信息卡与清晰层级。

本规格是实现依据，但不是实现证明。正式产品代码只能在设计模拟视频获得批准后开始修改。

## 2. 范围与边界

### 本轮包含

- Asset Inventory 的 Table / Tree 双视图与固定三级分类。
- Duty Roster 的 Week Timeline、Month Grid、List View。
- Add Sensor 的 Building → Searchable Room 分级选择与现实设备登记资料。
- Users & Roles、Role Profiles、Access Requests 的布局和大数据筛选。
- Alerts、Logs、Sensor Nodes、Assets、Users、Access Requests、Reports 的统一工具栏。
- Reports / Logs 的统一日期范围控件。
- System Settings、Role Profiles 与管理表单的统一视觉语言。
- Web 后台字体、按钮、表格与 Actions 的响应式规则。

### 本轮不包含

- Flutter App 重设计。
- 实体 ESP32 接线、校准或硬件可靠性声明。
- 无限层级分类、AI 自动分类、Digital Twin 新功能或 Telegram 新功能。
- Super Admin 权限规则与现有业务含义的改变。

## 3. 视觉系统

### 颜色

- Canvas：`#F2F3F4`
- Surface：`#FFFFFF`
- Graphite：`#334752`
- Graphite Dark：`#26323A`
- Copper：`#B66A3C`
- Border：`#D8DEE2`
- Muted：`#687780`
- Sensor Cyan：`#0891B2`
- Danger / Warning / Success：继续使用红 / 琥珀 / 绿语义色。

Copper 只用于选中、focus、品牌细节与少量关键图标；不能代替危险或成功状态。

### 字体与尺寸

- 全站字体链：`Inter, ui-sans-serif, system-ui, sans-serif`。
- 页面标题：32px / 700；紧凑页面可降至 28px。
- Section title：20px / 650。
- Body：14px / 400；Table：13px；Label：12px / 650。
- Button 高度统一为 40px；icon-only action 为 36×36px。
- Card radius 以 8px 为上限，避免所有区域都变成漂浮卡片。

## 4. 页面结构

后台页面使用共同骨架：Page Header → Unified Toolbar → Primary Content。搜索、筛选、日期、视图切换与主要动作只能出现在这三个稳定位置，不能每页重新发明排版。

统一 Toolbar 顺序：Search → Scope / Status filters → Date range（需要时）→ Reset。页面主要动作固定在 Page Header 右侧，结果数量放在内容标题或分页区域。桌面 Toolbar 保持单行；平板允许两行；手机改为 Search + Filters 按钮，筛选内容进入抽屉。

## 5. Asset Inventory

### 固定三级结构

`Category → Asset Type → Asset Item`

示例：`CHEM → CHEM-FLAM → CHEM-FLAM-001`

- Category：广义管控类别，例如 Chemical。
- Asset Type：该类别下的受控类型，例如 Flammable Chemical。
- Asset Item：现实中的单一资产，例如 Acetone Stock。
- Building、Room、Zone、Sensor Node 是位置与监测关系，不属于分类树。

### 双视图

- Table View：默认视图，适合快速搜索、比较、批量检查和日常维护。
- Tree View：左侧固定三级树，右侧显示所选节点的资料表；适合演示结构和浏览上下文。
- 两个视图共享相同查询、筛选、分页和 Actions，不复制业务状态。

### Add Asset

表单先选 Category，再显示该 Category 的可搜索 Asset Type。Asset Name 是具体物品名称。表单顶部持续显示 breadcrumb：`Chemical / Flammable Chemical / Acetone Stock`。位置另以 `Building → Room → Zone` 选择，并可关联 Sensor Node。

### Actions

Edit 与 Delete 必须位于所属 `<tr>` 内的固定 Actions cell。桌面使用 icon button + tooltip；手机以 row menu 呈现。不得使用独立浮动容器，也不得以 `overflow: hidden` 掩盖错位。

## 6. Duty Roster

顶部使用三段式视图选择：Week、Month、List。

- Week Timeline：查看每天时间段与冲突。
- Month Grid：快速查看覆盖日期与人员密度。
- List View：搜索、排序、分页和手机使用。
- 三个视图使用同一数据源；Edit、Cancel 与状态必须一致。

## 7. Sensor Registration

先选择 Building，再以可搜索 Room picker 选择 Room。Picker 必须能处理至少 100 个 Room，并显示 `Room Code + Room Name + Floor`，不能使用一个不断增长的原生下拉框。

登记资料包括：

- Node Code。
- Hardware Profile，默认 `ESP32 + DHT22 + MQ-2 + Flame Sensor`。
- Node Status。
- Threshold Policy（Global 或 Room Override）。
- Device credential：只在创建成功后显示一次，不进入列表或日志。
- Commissioning：Firmware、安装位置、校准状态与最后 heartbeat。

## 8. Users、Roles 与 Access Requests

Role Profiles 改为标准 section header + table，Protection 与 Locked 为稳定状态列，Actions 永远留在所属 row。Super Admin 继续不可删除且始终拥有全部权限。

Access Requests 默认显示 Pending，并提供 Pending / Approved / Rejected 分类、姓名 / Email / Staff ID 搜索、日期范围和服务器端分页。Approve / Reject 后保留当前筛选上下文并更新计数。

## 9. Reports、Logs 与其他列表

Reports 与 Logs 共用 Date Range 控件：Start date、End date、Apply、Reset。Label 不换行，Start 不可晚于 End，错误显示在控件下方且不移动其他按钮。

Alerts、Logs、Sensor Nodes、Assets、Users、Access Requests、Reports 共用 Toolbar 组件与相同的 input、select、date、button、empty、loading 和 pagination 状态。

## 10. System Settings

移除与其他页面不一致的大型深色 hero。改为 Admin Profile 同系页面标题、S 标识、白色信息卡和清楚的 section navigation。Telegram、AI 与 Sensor Policy 各自成为完整 information section，但现有 secret protection 与保存行为不变。

## 11. 响应式与无障碍

- 1440px：完整 toolbar、标准 table、固定 Actions 列。
- 1024px：toolbar 可换行，非关键 table column 可收敛，但 Actions 仍在 row 内。
- 390px：table 变为有语义的 record list；Actions 放入每笔资料菜单。
- hover、focus、active 不改变尺寸；所有 icon-only button 有可读 tooltip 与 accessible name。
- 不允许横向页面溢出、文字遮挡、不可达操作或 console error。

## 12. 验收方式

1. 先批准完整 `DESIGN SIMULATION` 视频。
2. 实现从失败测试开始，并分别验证 1440px、1024px、390px。
3. 使用至少 100 个 Room、多页 Access Requests、多 Category / Type / Item 数据验证扩展性。
4. 运行 Laravel、Flutter、Vite 与静态分析完整回归。
5. 最终证据必须标记为 `REAL SYSTEM DEMONSTRATION`，不可用概念视频代替。

## 13. Frozen Acceptance Criteria 对照

| AC | 设计决定 | 实现后的验证证据 |
|---|---|---|
| AC-01 | 本中文规格 + 永久标注的完整设计模拟视频 | 用户明确批准视频后才进入代码阶段 |
| AC-02 | Actions 固定在所属 row，桌面 icon button，手机 record menu | 1440 / 1024 / 390 截图与点击测试 |
| AC-03 | Week Timeline、Month Grid、List View 共用数据与动作 | Livewire 测试与三视图真实系统演示 |
| AC-04 | Building → Searchable Room；完整 hardware、credential、commissioning 资料 | 100+ Room fixture 与注册流程测试 |
| AC-05 | Role Profiles 标准表格、Locked 与 Protection 固定列 | 权限编辑、保存与 Super Admin 保护测试 |
| AC-06 | Pending 优先，状态分类、三字段搜索、日期与服务器分页 | 多页数据上的搜索、分页、Approve / Reject 测试 |
| AC-07 | 七类页面共用 Toolbar 结构与控件 tokens | 并排截图、computed styles 与过滤测试 |
| AC-08 | 共用 Date Range，Start ≤ End，Apply / Reset | 错误状态测试与响应式截图 |
| AC-09 | 全站统一 Inter 字体链与 typography tokens | CSS token 与 computed style 检查 |
| AC-10 | 固定三级 Asset Tree、cascading form、breadcrumb、Table / Tree | 多类别资料的视图、搜索、路径与代码测试 |
| AC-11 | Settings、Roles、表单使用 Profile 系白卡和 Graphite Copper | 并排视觉证据 |
| AC-12 | 保留状态语义色；响应式不溢出、不遮挡、无 console error | Playwright 多尺寸检查 |
| AC-13 | 只重塑呈现与查询体验，不改变既有业务语义 | Laravel、Flutter、Vite 与静态分析完整回归 |

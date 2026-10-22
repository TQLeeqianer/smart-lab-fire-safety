# Smart Floor Plan to 3D Room 设计规格

## 1. 目的

为 SafeLab Sentinel 增加具有比赛展示价值、同时能连接真实系统资料的 3D Digital Twin。管理员上传一张清晰的楼层平面图，系统提出 Room 轮廓，管理员确认或修正后生成可旋转、可缩放的 3D 房间。3D 场景必须显示现有 Asset、Sensor、Alert 和风险资料，而不是独立的装饰模型。

第一版比赛 Demo 只使用两个 Room，以控制演示时间和实施风险：

- `R01 Chemical Preparation Room`：演示火灾、烟雾、高温和受影响资产。
- `R02 Instrument Room`：演示正常监控、设备和资产价值。

## 2. 成功标准

1. 管理员可上传一张包含两个封闭 Room 的 PNG、JPG 或 WebP 楼层平面图。
2. 系统可对清晰、高对比度的平面图提出两个封闭轮廓，不宣称适用于任意模糊图片。
3. 管理员可检查、拖动轮廓节点、删除错误轮廓或手动重画，再确认结果。
4. 确认后系统把轮廓与现有 `Building -> Room` 资料对应，并生成具有墙壁高度的 3D 场景。
5. Building Digital Twin 可点击 Room，并以镜头过渡进入该 Room 的 3D View。
6. 3D View 可旋转、缩放、重置视角，并提供 `Live`、`Assets`、`Risk` 三种模式。
7. Asset 与 Sensor 使用现有 `map_x`、`map_y` 坐标出现在正确位置；点击 Asset 可查看类型、价值、状态和关联 Sensor。
8. `Risk` 模式可显示异常 Room、危险范围、触发读数及受影响资产，不制造 CCTV 或物理校准证据。
9. 系统保留现有 2D View，WebGL 不可用或性能不足时可回退。
10. Demo 从上传平面图到展示两个 Room 的流程控制在约 90 秒。

## 3. 非目标

- 第一版不从普通房间照片、视频或单张透视图重建空间。
- 第一版不实现 LiDAR、摄像头扫描、真实纹理重建或毫米级测量。
- 第一版不自动判断所有门、窗、家具和设备；管理员必须确认结果。
- 第一版不制作照片级 3D 模型，Asset 使用清楚且一致的简化模型。
- 第一版不把 3D 编辑器复制到 Flutter；Flutter 保留现有只读监控、Asset 和风险资料。完整 3D Builder 只在管理员 Web Portal 提供。
- 不移除或取代现有 Building/Room 2D Digital Twin。

## 4. 管理员流程

### 4.1 Room 建立

管理员先在 `Operations -> Buildings & Rooms` 创建 Building 与 Room。Room 保留现有字段：

- `building_id`
- `room_code`
- `code`（System Code）
- `name`
- `area_type`
- `floor`
- `status`

增加 `ceiling_height_m`，预设为 `3.2m`，管理员可修改。

### 4.2 上传与轮廓识别

1. 管理员选择 Building 与 Floor Label。
2. 上传 PNG、JPG 或 WebP。
3. 系统在浏览器端对图像进行灰阶、二值化、线条闭合和封闭轮廓检测。
4. 识别结果只作为 Proposal，以半透明颜色覆盖在原图上。
5. 管理员为每个轮廓指定已经创建的 Room；第一版不在识别流程中创建新 Room。
6. 管理员可拖动节点、删除轮廓或使用点击描点重新绘制。
7. 点击 `Confirm Room Outlines` 后才保存。

自动识别采用本地浏览器处理，不把平面图传送到外部 AI 服务。第一版针对清晰、高对比度、闭合墙线的平面图优化；低质量图片必须进入人工修正流程。

### 4.3 3D 生成

- 沿用 `floor_plan_zones.polygon` 保存 Room 的标准化平面轮廓，并以 `area_id` 关联 Room。
- Three.js 通过本地 npm dependency 打包，根据 Polygon 建立 Floor，并按照 `ceiling_height_m` 生成墙壁；比赛现场不依赖 CDN。
- 门和紧急出口由管理员在 Builder 放置，不依赖自动识别。第一版以带方向的 3D Marker 表示，不切割真正的墙体门洞。
- Asset 与 Sensor 沿用现有 `map_x`、`map_y`；简化模型类型由 `asset_type` 或 Category 决定。
- 保存位置后，2D 与 3D 使用同一份坐标，避免出现两套不同布局。

## 5. 3D 使用体验

### 5.1 Building View

- 维持现有楼层平面图和 Room Polygon。
- 3D Building 可使用鼠标左键拖动旋转、滚轮缩放、右键拖动平移，并提供 Reset View。
- 提供 `Show roof / Hide roof` 控制；隐藏屋顶后显示 Room Boundary、Asset 与 Sensor，不把屋顶动画当作真实建筑状态。
- 点击 Room 后突出该 Room，并出现 `Enter 3D Room`。
- 进入时使用短镜头过渡，不做过长动画。
- Room 未确认轮廓时显示 `3D layout not generated`，并提供 Builder 入口。

### 5.2 Room 3D View

- 左侧：同一 Building 的 Room 列表、资产和 Sensor 数量。
- 中央：全幅 Three.js 3D Scene，不放入装饰卡片。
- 右侧：Room 状态、资产价值、Sensor、Alert 和选中 Asset 的详细资料。
- 顶部：`Live / Assets / Risk` segmented control、Reset View 和 2D/3D 切换。
- 拖动旋转、滚轮缩放、点击 Asset/Sensor 查看详情。
- 触控板与触屏使用等价的单指旋转、双指缩放/平移操作；界面不要求拖动 Asset 才能完成查看。

### 5.3 三种模式

- `Live`：突出 Sensor 状态和最新读数；正常情况下减少 Asset 标签干扰。
- `Assets`：显示所有 Asset 标签、类别、价值和关联 Sensor。
- `Risk`：显示 `Affected Zone Visualization`、触发类型、温度/烟雾/火焰读数、受影响资产和紧急出口。此视觉范围不代表经过物理模型计算的火势传播预测。

## 6. 数据设计

优先复用现有资料，避免建立第二套 Digital Twin 数据：

- `areas`：增加 `ceiling_height_m`。
- `floor_plan_zones`：继续保存 Polygon 和 `area_id`，但明确区分 `Room Boundary` 与 Room 内部的 `Hazard/Operational/Exit Zone`；只有 Room Boundary 用于生成外墙。
- `assets`、`sensor_nodes`：继续使用 `floor_plan_zone_id`、`map_x`、`map_y`。
- 新增 `floor_plan_features`：保存 `door`、`emergency_exit` 等人工放置项目，字段包含 `floor_plan_id`、`area_id`、`feature_type`、`map_x`、`map_y`、`rotation_deg`、`label`。

不在第一版加入 Asset 的任意 `Z` 轴位置。Asset 固定在地面或由模型类型决定高度；这样可避免用户把设备悬空并减少编辑复杂度。

## 7. Demo 资料

准备一张专用的 `Science Block Ground Floor` 平面图，包含：

- 两个清楚闭合的 Room。
- 一段走廊。
- 两个房门。
- 一个紧急出口。
- 没有复杂阴影、照片背景或模糊线条。

Demo 预载 R01 和 R02、Asset、Sensor 与一个 R01 模拟 Alert。现场上传后，系统应正确提出两个轮廓；编辑控制存在，但 Demo 只检查并确认，不现场慢慢修正。

## 8. 展示顺序

1. 打开 `Operations -> Buildings & Rooms`。
2. 上传示例楼层图。
3. 显示两个自动识别的 Room Proposal。
4. 将轮廓对应 R01 与 R02，点击 `Confirm Room Outlines`。
5. 点击 `Generate 3D Twin`。
6. 从 Building View 进入 R01。
7. 切换 `Risk`，显示高温、烟雾和受影响资产。
8. 返回 Building View 并进入 R02，显示正常监控。

## 9. 错误与回退

- 找不到闭合轮廓：显示原图与手动画区工具，不生成空白 3D。
- 检测出过多小区域：过滤低于最小面积的轮廓，管理员仍可删除。
- Room 未指定：不能确认保存，并清楚标示缺少关联。
- WebGL 不可用：保留 2D View，并显示浏览器不支持 3D 的说明。
- 平面图更换：要求确认，并提醒原有位置可能需要重新对齐。
- 3D Scene 加载失败：不影响 Alert、Asset、Sensor 的普通管理页面。

## 10. 权限与审计

- 只有具有 `settings.manage` 的管理员可上传、修改轮廓、放置 Feature 和生成 3D。
- 只读用户可查看已经发布的 3D Twin，但不能修改。
- 记录上传、轮廓确认、Room 关联、Feature 放置、3D 发布和重新生成的 Activity Log。

## 11. 验证

- 单元测试：轮廓 Proposal 过滤、Polygon 标准化、Room 关联和权限。
- Feature 测试：上传、确认、修改、发布、回退和 Activity Log。
- 浏览器测试：点击 Room、进入 3D、三种模式、Asset 选择和错误状态。
- 视觉测试：桌面和较窄笔电画面不重叠，Canvas 非空，Asset/Sensor 标记可见。
- 性能目标：Demo 场景在一般笔电保持流畅，首次生成后再次打开不重复识别图片。

## 12. 实施前展示门槛

在修改正式产品代码前，先提供一段完整概念视频，至少展示：上传平面图、两个轮廓 Proposal、确认、生成 3D、进入 R01、切换 Risk、进入 R02。用户确认视频中的流程、节奏与 UI 后才进入正式实施计划。

本轮待批准视频为 `artifacts/smart-floor-plan-3d-room/video/SafeLab_Diorama_3D_Twin_Design_Simulation.mp4`。视频必须持续显示 `DESIGN SIMULATION · NOT YET IMPLEMENTED`，并展示 Floor Plan Proposal、厚底座、Room Structure、实验室 Asset、Sensor、Room Label 与 Removable Roof 的组装过程，以及 Building 拖动旋转、屋顶显示/隐藏和 `Live / Assets / Risk` 模式变化。

最终视觉采用已确认的实体微缩模型方向：温白色留白画布、厚实分层底座、低多边形实验室设备、开放式剖面房间和右侧紧凑控制面板。默认隐藏屋顶，保证两个 Room 与 Asset 一眼可读；只有用户操作屋顶开关时才把屋顶装回。加载过程由模型本体从底座逐层建立，不使用机器人、深色指挥中心或照片级建筑渲染。

## 13. 已采用的设计选择

- 使用整层平面图，不使用普通房间照片。
- Demo 只展示两个 Room。
- 保留轮廓编辑，但示例图预期一次正确识别。
- 采用真正可旋转的 Three.js 场景，同时保留 2D 回退。
- 3D 数据必须来自现有 Room、Asset、Sensor 与 Alert。
- 自动识别只承诺专用 Demo 图和相同规范的清晰、高对比度图片；复杂 CAD、扫描 PDF 和任意平面图留到下一阶段。
- R01 与 R02 必须在导入前创建，识别流程只做关联。
- Room Boundary 与内部 Hazard Zone 保持两层结构。
- Door 与 Emergency Exit 第一版使用 Marker，不建立真正门洞。
- 风险范围统一称为 `Affected Zone Visualization`，不宣称为物理传播预测。
- 视觉语言使用独立的实体微缩模型，而不是嵌在普通后台卡片里的白色几何方块。
- 3D 模型是实际 Three.js Canvas；拖动、缩放、模式切换和屋顶开关必须真实响应，不以预录视频冒充互动。

## 14. 已批准的第一版边界

- 第一版完整 3D Builder 只放在 Web Admin Portal；Flutter 不实现 Three.js 等价编辑器。
- Demo 采用 R01 Chemical Preparation Room 与 R02 Instrument Room。
- 自动识别只承诺清晰、高对比度楼层图，并始终要求管理员确认。
- 导入前必须存在 Room；导入流程不创建 Room。
- Room Boundary 与内部 Zone 分开保存和解释。
- Door/Exit 使用带方向 Marker。
- Risk 使用 `Affected Zone Visualization`，不作物理预测声明。

## 15. 实施前必须先修复的现有缺口

1. Building Floor Plan 目前以 `area_id = null` 保存，但部分 Room Builder 查询只从 `$area->floorPlans()` 读取；必须统一 Building Plan 的查找与 Room 关联方式。
2. Floor Plan API 发布或更换 Building Plan 时不能假设 `$floorPlan->area` 一定存在，必须正确处理 Building 级 Floor Plan。
3. 只读用户只能看到 `Published` Twin；Building Twin 查询必须按权限过滤未发布版本。

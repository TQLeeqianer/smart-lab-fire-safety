# Smart Floor Plan to 3D Room Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 将一张包含 R01、R02 的清晰楼层平面图转换成经过管理员确认的 Room Boundary，并生成连接现有 Asset、Sensor、Alert 的可旋转 3D Digital Twin。

**Architecture:** 继续使用现有 `Building -> FloorPlan -> FloorPlanZone -> Area` 与 `map_x/map_y` 数据，不建立第二套 Twin。浏览器端以纯 JavaScript 对高对比度图片产生轮廓 Proposal，Laravel 只保存管理员确认后的 Polygon；Three.js 通过 Vite 本地打包，并由服务端输出只读 Scene Payload。

**Tech Stack:** Laravel 12、Livewire、MySQL、Vite 6、Three.js、原生 Canvas/ImageData、Node `node:test`、PHPUnit。

**Spec:** `docs/superpowers/specs/2026-10-17-smart-floor-plan-to-3d-room-design.md`

## Global Constraints

- 先生成完整概念视频并获得用户确认，之后才能修改正式产品代码。
- 第一版只承诺专用 Demo 图和同规范的高对比度 PNG/JPG/WebP。
- R01、R02 必须预先存在；导入流程只关联 Room，不创建 Room。
- Room Boundary 与内部 `Operational/Hazard/Exit` Zone 必须分开。
- Door/Exit 第一版只使用带方向 Marker，不切割真正门洞。
- 红色区域统一称为 `Affected Zone Visualization`，不能声称为火势传播预测。
- 3D Builder 只在 Web Admin Portal；Flutter 维持现有只读功能。
- Three.js 与识别代码必须本地打包，比赛现场不得依赖 CDN。
- 保留现有 2D Twin 与 WebGL fallback。
- 不覆盖或提交工作区中与本功能无关的现有修改。

## Review Focus

- Building Plan 的 `area_id = null`：Room Builder、API 与 Viewer 均应正确读取，不得空值异常。
- 未发布 FloorPlan：只读用户不可查看，`settings.manage` 管理员仍可预览。
- 低质量或无封闭空间图片：必须进入人工绘制流程，不能保存空 Polygon。
- Room Boundary 与内部 Hazard Zone：只有前者生成墙体，后者只参与 Risk Overlay。
- WebGL 不支持或初始化失败：2D Twin 与普通管理页面仍可使用。

---

### Task 0: 实施前概念视频与 Demo 平面图门槛

**Files:**
- Create: `artifacts/smart-floor-plan-3d-room/demo/science-block-ground-floor.png`
- Create: `artifacts/smart-floor-plan-3d-room/demo/science-block-ground-floor-source.svg`
- Create: `artifacts/smart-floor-plan-3d-room/video/SafeLab_Diorama_3D_Twin_Design_Simulation.mp4`
- Reference: `.superpowers/brainstorm/2048-1792173026/content/room-3d-concept.html`

**Interfaces:**
- Produces: 一张可稳定识别的双 Room 平面图，以及一段不依赖正式产品代码的完整流程视频。

- [x] **Step 1: 建立双 Room Demo 平面图**

  图像固定包含 `R01 Chemical Preparation Room`、`R02 Instrument Room`、走廊、两扇门与一个 Emergency Exit；墙线使用纯黑、背景纯白、无阴影、无文字穿越墙线。

- [x] **Step 2: 渲染并检查 PNG**

  Verify: PNG 可在 100% 缩放下清楚看到两个闭合 Room；分辨率至少 `1600x900`，没有透明背景。

- [x] **Step 3: 录制完整概念视频**

  视频依次展示 Upload、两个 Proposal、Confirm、Generate 3D、进入 R01、Risk、返回并进入 R02；长度目标 `60-90 seconds`。

- [x] **Step 4: 视觉 QA**

  Verify: 视频中没有 Canvas 空白、控件重叠、CDN 加载提示或把 `Affected Zone Visualization` 称为物理预测的文案。

- [ ] **Step 5: 用户确认门槛**

  停止执行并让用户确认视频；未明确批准前不得开始 Task 1。

- [ ] **Step 6: Commit**

```bash
git add artifacts/smart-floor-plan-3d-room
git commit -m "docs: add floor plan to 3d demo proof"
```

### Task 1: 统一 Building FloorPlan 查询、发布与权限 ✅

**Files:**
- Modify: `backend/app/Models/FloorPlan.php`
- Modify: `backend/app/Livewire/Admin/AreaTwinBuilder.php`
- Modify: `backend/app/Livewire/Admin/BuildingDigitalTwin.php`
- Modify: `backend/app/Http/Controllers/Api/FloorPlanController.php`
- Test: `backend/tests/Feature/FloorPlanApiTest.php`
- Test: `backend/tests/Feature/Web/AreaTwinBuilderTest.php`
- Test: `backend/tests/Feature/Web/BuildingDigitalTwinTest.php`

**Interfaces:**
- Produces: `FloorPlan::scopeVisibleTo(Builder $query, User $user): Builder` 与现有 `scopeCoveringArea()` 的一致使用方式。

- [ ] **Step 1: 写失败测试覆盖三个现有缺口**

  Tests: Building Plan (`area_id = null`) 可被 Room Builder 找到；发布/更换 Building Plan 不访问 null `$floorPlan->area`；只读用户只能读取 `Published`，管理员可预览 `Draft`。

- [ ] **Step 2: 运行测试确认失败**

  Run: `C:\xampp\php\php.exe artisan test --filter="FloorPlanApiTest|AreaTwinBuilderTest|BuildingDigitalTwinTest"`

- [ ] **Step 3: 实现统一查询与 null-safe 更新**

  `scopeVisibleTo()` 依据 `settings.manage` 决定是否包含 Draft；更换 Building Plan 时按其 Zones 的 `area_id` 清理关联 Marker，不假设单一 Area。

- [ ] **Step 4: 运行目标测试确认通过**

  Expected: 所有上述测试 PASS，且无 `Attempt to read property on null`。

- [ ] **Step 5: Commit**

```bash
git add backend/app/Models/FloorPlan.php backend/app/Livewire/Admin/AreaTwinBuilder.php backend/app/Livewire/Admin/BuildingDigitalTwin.php backend/app/Http/Controllers/Api/FloorPlanController.php backend/tests/Feature
git commit -m "fix: unify building floor plan access"
```

### Task 2: 3D Room 与 Floor Plan Feature 数据结构 ✅

**Files:**
- Create: `backend/database/migrations/2026_10_17_000000_add_3d_room_geometry.php`
- Create: `backend/app/Models/FloorPlanFeature.php`
- Modify: `backend/app/Models/Area.php`
- Modify: `backend/app/Models/FloorPlan.php`
- Modify: `backend/app/Models/FloorPlanZone.php`
- Test: `backend/tests/Feature/ThreeDRoomGeometryMigrationTest.php`

**Interfaces:**
- Produces: `Area::ceiling_height_m`、`FloorPlanZone::ROLE_ROOM_BOUNDARY`、`FloorPlanZone::ROLE_INTERNAL_ZONE`、`FloorPlanFeature` 及 `FloorPlan::features()`。

- [ ] **Step 1: 写失败的 migration/model 测试**

  Assertions: `ceiling_height_m` 默认 `3.20`；Zone 默认 `InternalZone`；Door/Exit Feature 可保存 `map_x/map_y/rotation_deg` 并关联 Building Plan 与 Room。

- [ ] **Step 2: 运行测试确认 schema 尚不存在**

  Run: `C:\xampp\php\php.exe artisan test tests/Feature/ThreeDRoomGeometryMigrationTest.php`

- [ ] **Step 3: 建立最小 schema 与 relationships**

  `floor_plan_features` 字段固定为 `floor_plan_id`、nullable `area_id`、`feature_type`、`label`、`map_x`、`map_y`、`rotation_deg`、timestamps；坐标使用 `decimal(8,6)`。

- [ ] **Step 4: 运行 migration/model 测试确认通过**

- [ ] **Step 5: Commit**

```bash
git add backend/database/migrations/2026_10_17_000000_add_3d_room_geometry.php backend/app/Models backend/tests/Feature/ThreeDRoomGeometryMigrationTest.php
git commit -m "feat: add 3d room geometry data"
```

### Task 3: 浏览器端 Floor Plan 轮廓 Proposal 引擎 ✅

**Files:**
- Create: `backend/resources/js/floor-plan-contour-detector.js`
- Create: `backend/resources/js/__tests__/floor-plan-contour-detector.test.js`
- Modify: `backend/package.json`

**Interfaces:**
- Produces: `detectRoomContours({ width, height, data }, options): Array<{ id: string, polygon: Array<[number, number]>, confidence: number }>`。
- Consumes: RGBA `Uint8ClampedArray`；输出 `0..1` 标准化坐标。

- [ ] **Step 1: 写失败的 Node 测试**

  Tests: 两个闭合矩形返回两个 Proposal；小噪点被 `minAreaRatio` 过滤；开放墙线返回空数组；Polygon 点位均在 `0..1`。

- [ ] **Step 2: 加入 Node test script 并确认失败**

  Run: `npm run test:js -- resources/js/__tests__/floor-plan-contour-detector.test.js`

- [ ] **Step 3: 实现灰阶、阈值、墙线闭合、背景 flood-fill 与内部区域 Polygon 简化**

  Options 固定支持 `threshold`、`minAreaRatio`、`simplifyTolerance`；不得调用外部 API。

- [ ] **Step 4: 使用 Task 0 PNG 做 fixture 验证**

  Expected: 恰好两个主要 Proposal，面积顺序稳定，执行时间低于 2 秒。

- [ ] **Step 5: 运行全部 JS 测试**

  Run: `npm run test:js`

- [ ] **Step 6: Commit**

```bash
git add backend/resources/js/floor-plan-contour-detector.js backend/resources/js/__tests__ backend/package.json backend/package-lock.json
git commit -m "feat: detect room contour proposals"
```

### Task 4: Floor Plan Importer、轮廓修正与 Room 关联

**Files:**
- Create: `backend/app/Livewire/Admin/BuildingFloorPlanImporter.php`
- Create: `backend/resources/views/admin/building-floor-plan-importer.blade.php`
- Create: `backend/resources/views/livewire/admin/building-floor-plan-importer.blade.php`
- Create: `backend/resources/js/floor-plan-importer.js`
- Modify: `backend/resources/js/app.js`
- Modify: `backend/resources/css/digital-twin.css`
- Modify: `backend/routes/web.php`
- Test: `backend/tests/Feature/Web/BuildingFloorPlanImporterTest.php`

**Interfaces:**
- Consumes: Task 3 `detectRoomContours()`。
- Produces: Livewire `setProposals(array $proposals): void`、`confirmRoomBoundaries(array $assignments): void`；保存 `geometry_role = RoomBoundary` 的 Zones。

- [ ] **Step 1: 写失败的 Feature tests**

  Tests: 只有 `settings.manage` 可打开；只接受 PNG/JPG/WebP；两个 Proposal 必须分别关联 Building 内现有 Room；跨 Building Room、空 Polygon、重复 Room assignment 被拒绝；确认操作写 Activity Log。

- [ ] **Step 2: 运行测试确认 importer 不存在**

  Run: `C:\xampp\php\php.exe artisan test tests/Feature/Web/BuildingFloorPlanImporterTest.php`

- [ ] **Step 3: 实现上传、Proposal Overlay 与节点编辑 UI**

  画布必须支持拖动节点、删除 Proposal、点击描点重画；未完成 Room assignment 时禁用 `Confirm Room Outlines`。

- [ ] **Step 4: 实现服务端验证与事务保存**

  保存前再次验证 Polygon、Room ownership 与唯一 assignment；只保存 confirmed Proposal。

- [ ] **Step 5: 运行 Feature tests 与 Vite build**

  Run: `C:\xampp\php\php.exe artisan test tests/Feature/Web/BuildingFloorPlanImporterTest.php`

  Run: `npm run build`

- [ ] **Step 6: Commit**

```bash
git add backend/app/Livewire/Admin/BuildingFloorPlanImporter.php backend/resources backend/routes/web.php backend/tests/Feature/Web/BuildingFloorPlanImporterTest.php
git commit -m "feat: confirm detected room boundaries"
```

### Task 5: Door 与 Emergency Exit Marker Builder

**Files:**
- Modify: `backend/app/Livewire/Admin/BuildingFloorPlanImporter.php`
- Modify: `backend/resources/views/livewire/admin/building-floor-plan-importer.blade.php`
- Modify: `backend/resources/js/floor-plan-importer.js`
- Test: `backend/tests/Feature/Web/BuildingFloorPlanImporterTest.php`

**Interfaces:**
- Produces: `saveFeature(string $type, int $areaId, float $x, float $y, float $rotation): void`，仅接受 `door`、`emergency_exit`。

- [ ] **Step 1: 添加失败测试**

  Tests: Door/Exit 必须在 `0..1` 坐标内并属于同一 FloorPlan/Building；其他 type 被拒绝；保存写 Activity Log。

- [ ] **Step 2: 实现带方向 Marker 放置与旋转**

  不实现墙体 Boolean Cut，不新增门宽或开门动画。

- [ ] **Step 3: 运行 importer tests 与 JS tests**

- [ ] **Step 4: Commit**

```bash
git add backend/app/Livewire/Admin/BuildingFloorPlanImporter.php backend/resources backend/tests/Feature/Web/BuildingFloorPlanImporterTest.php
git commit -m "feat: place floor plan door and exit markers"
```

### Task 6: 3D Scene Payload 与授权路由

**Files:**
- Create: `backend/app/Services/RoomThreeDSceneService.php`
- Create: `backend/app/Livewire/Admin/RoomThreeDTwin.php`
- Create: `backend/resources/views/admin/room-three-d-twin.blade.php`
- Create: `backend/resources/views/livewire/admin/room-three-d-twin.blade.php`
- Modify: `backend/routes/web.php`
- Test: `backend/tests/Unit/RoomThreeDSceneServiceTest.php`
- Test: `backend/tests/Feature/Web/RoomThreeDTwinTest.php`

**Interfaces:**
- Produces: `RoomThreeDSceneService::build(Area $room, FloorPlan $plan): array`，payload 包含 `room`、`boundary`、`internalZones`、`assets`、`sensors`、`features`、`activeAlert`、`affectedAssetIds`。
- Produces route: `admin.buildings.rooms.twin-3d` at `/admin/buildings/{building}/rooms/{area}/3d`。

- [ ] **Step 1: 写失败的 service 与 authorization tests**

  Tests: Room 必须属于 Building；只有 Room Boundary 用作墙体；坐标转换为 Room-local `0..1`；Draft 对只读用户 404/403；Published 对 `dashboard.view` 可见；管理员可预览 Draft。

- [ ] **Step 2: 运行测试确认失败**

- [ ] **Step 3: 实现 payload service、Livewire component 与最小 view**

  View 只输出安全 JSON 到 `data-room-three-d-scene`，不在 Blade 内写 Three.js 逻辑。

- [ ] **Step 4: 运行目标测试确认通过**

  Run: `C:\xampp\php\php.exe artisan test --filter="RoomThreeDSceneServiceTest|RoomThreeDTwinTest"`

- [ ] **Step 5: Commit**

```bash
git add backend/app/Services/RoomThreeDSceneService.php backend/app/Livewire/Admin/RoomThreeDTwin.php backend/resources/views backend/routes/web.php backend/tests
git commit -m "feat: expose authorized 3d room scene"
```

### Task 7: Three.js Room Renderer 与 Live/Assets/Risk 模式

**Files:**
- Create: `backend/resources/js/room-three-d-twin.js`
- Create: `backend/resources/js/__tests__/room-three-d-geometry.test.js`
- Modify: `backend/resources/js/app.js`
- Modify: `backend/resources/css/digital-twin.css`
- Modify: `backend/resources/views/livewire/admin/room-three-d-twin.blade.php`
- Modify: `backend/package.json`

**Interfaces:**
- Consumes: Task 6 Scene Payload。
- Produces: `initializeRoomThreeDTwins(scope = document): void`、`buildExtrudedRoomGeometry(boundary, ceilingHeight)`、`toRoomLocalPosition(point, boundaryBounds)`。

- [ ] **Step 1: 写失败的 geometry 与 fallback tests**

  Tests: Rectangle 与非矩形 Boundary 都产生 Floor/Wall segments；内部 Hazard Zone 不产生墙；Asset 坐标正确转换；空/退化 Polygon 返回 invalid scene result；`isWebGLAvailable()` 为 false 或 renderer 初始化抛错时返回 `3D unavailable` fallback state，并保留 `Open 2D Twin` action。

- [ ] **Step 2: 安装本地 `three` 并确认测试失败**

  Run: `npm install three@0.180.0`

  Run: `npm run test:js -- resources/js/__tests__/room-three-d-geometry.test.js`

- [ ] **Step 3: 实现全幅 Three.js Scene**

  使用 OrbitControls、固定等距初始视角、0.5-0.8 秒 Room entry transition、Reset View、programmatic Asset models、Sensor pulse 与 Feature markers。

- [ ] **Step 4: 实现三种模式与详情选择**

  `Live` 突出 Sensor；`Assets` 显示 Asset labels；`Risk` 显示内部 Affected Zone、触发读数、受影响 Asset 与 Exit。不得使用“预测半径”等文案。

- [ ] **Step 5: 实现 WebGL fallback 与 reduced motion**

  WebGL 初始化失败时显示 `3D unavailable` 和 `Open 2D Twin`；`prefers-reduced-motion` 禁用镜头动画与 pulse。

- [ ] **Step 6: 运行 JS tests 与 Vite build**

  Run: `npm run test:js`

  Run: `npm run build`

- [ ] **Step 7: Commit**

```bash
git add backend/resources backend/package.json backend/package-lock.json
git commit -m "feat: render interactive 3d room twin"
```

### Task 8: Building Twin 入口、Readiness 与管理流程整合

**Files:**
- Modify: `backend/resources/views/livewire/admin/building-digital-twin.blade.php`
- Modify: `backend/app/Livewire/Admin/BuildingDigitalTwin.php`
- Modify: `backend/app/Livewire/Admin/OperationsManagement.php`
- Modify: `backend/resources/views/livewire/admin/operations-management.blade.php`
- Modify: `backend/app/Services/TwinReadinessService.php`
- Test: `backend/tests/Feature/Web/BuildingDigitalTwinTest.php`
- Test: `backend/tests/Unit/TwinReadinessServiceTest.php`

**Interfaces:**
- Consumes: Task 6 route `admin.buildings.rooms.twin-3d`。
- Produces: `Enter 3D Room`、`Import Floor Plan`、Room `3D Ready / Needs Setup` 状态。

- [ ] **Step 1: 写失败的 integration tests**

  Tests: 有 Published Room Boundary 才显示 `Enter 3D Room`；未生成时显示 Builder 入口；内部 Hazard Zone 不满足 Room Boundary readiness；只读用户看不到编辑入口。

- [ ] **Step 2: 实现入口、状态与 readiness distinction**

- [ ] **Step 3: 运行目标测试**

  Run: `C:\xampp\php\php.exe artisan test --filter="BuildingDigitalTwinTest|TwinReadinessServiceTest"`

- [ ] **Step 4: Commit**

```bash
git add backend/app/Livewire/Admin/BuildingDigitalTwin.php backend/app/Livewire/Admin/OperationsManagement.php backend/app/Services/TwinReadinessService.php backend/resources/views backend/tests
git commit -m "feat: integrate 3d room twin workflow"
```

### Task 9: Competition Demo Seeder 与端到端验证

**Files:**
- Create: `backend/database/seeders/SmartFloorPlanThreeDDemoSeeder.php`
- Modify: `backend/database/seeders/DatabaseSeeder.php`
- Create: `backend/tests/Feature/SmartFloorPlanThreeDDemoTest.php`
- Create: `artifacts/smart-floor-plan-3d-room/video/real-system-demonstration.mp4`

**Interfaces:**
- Consumes: Task 0 PNG、Task 2 schema、Task 4 importer semantics、Task 6 scene payload。
- Produces: 可重复执行且不会产生重复 R01/R02、Asset、Sensor、Alert 的 Demo 数据。

- [ ] **Step 1: 写失败的 Seeder idempotence test**

  两次运行 Seeder 后，R01/R02、Room Boundary、Features、Asset、Sensor 和 Demo Alert 数量不增加。

- [ ] **Step 2: 实现 Seeder 与本地图片安装**

  R01 预载异常 Alert，R02 保持正常；不得将模拟资料标成真实硬件读数。

- [ ] **Step 3: 运行完整 backend 与 JS 测试**

  Run: `C:\xampp\php\php.exe artisan test`

  Run: `npm run test:js`

  Run: `npm run build`

- [ ] **Step 4: 浏览器视觉 QA**

  Verify desktop `1440x900`、laptop `1024x768`：Canvas 非空、Room 完整入镜、标签不重叠、右侧详情不遮挡 Risk banner、Asset/Sensor 可点击。

- [ ] **Step 5: 录制真实系统 Demo 视频**

  与 Task 0 概念视频逐段对照，明确标记 `REAL SYSTEM DEMONSTRATION`；流程控制在 90 秒内。

- [ ] **Step 6: 更新项目说明**

  在 `README.md` 记录本地 dependency、Seeder、Demo 路径、浏览器要求与 2D fallback。

- [ ] **Step 7: Commit**

```bash
git add backend/database/seeders backend/tests/Feature/SmartFloorPlanThreeDDemoTest.php artifacts/smart-floor-plan-3d-room/video/real-system-demonstration.mp4 README.md
git commit -m "test: verify smart floor plan 3d demo"
```

## Final Verification

- [ ] `C:\xampp\php\php.exe artisan migrate --force` 完成且没有资料遗失。
- [ ] `C:\xampp\php\php.exe artisan test` 全部通过。
- [ ] `npm run test:js` 全部通过。
- [ ] `npm run build` 成功且没有远端 Three.js/CDN request。
- [ ] Task 0 概念视频已经在产品代码实施前获得用户批准。
- [ ] 真实系统视频展示两个 Room、R01 Risk、R02 Normal、2D fallback 与明确的 `Affected Zone Visualization` 文案。
- [ ] `git status --short` 只包含用户原有的未提交修改，不包含本计划产生但未处理的文件。

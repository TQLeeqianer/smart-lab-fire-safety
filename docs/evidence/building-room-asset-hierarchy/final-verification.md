# Building / Room / Asset Hierarchy 最终验证

**日期：** 2026-10-12

**分支：** `codex/safety-drill-studio`

**本地系统：** `http://127.0.0.1:8000`

## 1. 自动化结果

| 检查 | 结果 |
|---|---|
| Laravel Pint | PASS |
| Building Twin route | `GET admin/buildings/{building}/twin` |
| Laravel full suite | **304 passed, 1676 assertions** |
| Dart format | **86 files checked, 0 changed** |
| Flutter analyze | **No issues found** |
| Flutter full suite | **93 passed** |
| Vite production build | PASS，1814 modules transformed |

## 2. 真实 MySQL 非破坏性验证

执行方式：`php artisan migrate --force`，然后只执行 `AreaDigitalTwinDemoSeeder`；没有使用 `migrate:fresh`。

### 执行前

- `Science Block` 已存在，原 code 为 `BLD-SCIENCE-BLOCK`，ID 为 2。
- 指定的三项 Asset 数量为 3，总值为 **RM 8,970**。
- 三项 Asset 都仍指向旧的 Main Laboratory 资料。

首次执行发现同名 Building 的 unique constraint；修复后，Seeder 会先按 `BLD-SCI` 查找，再复用同名 `Science Block`，不会复制 Building。回归测试为 `DatabaseSeederTest::test_area_demo_seeder_reuses_a_legacy_science_block_name`。

### 执行后

| 实体 | ID / 对应资料 |
|---|---|
| Building | ID 2，`BLD-SCI`，Science Block |
| Room R01 | Area ID 3，`LAB-01`，Chemical Preparation Room |
| Room R02 | Area ID 4，`STORE-01`，Instrument Room |
| Room C01 | Area ID 5，`COMMON-01`，Common Safety Area |
| Building Floor Plan | ID 3，Ground，Science Block Ground Floor |
| Zone R01 / R02 / C01 | ID 4 / 5 / 6，分别指向 Area 3 / 4 / 5 |
| Sensor NODE-001 | ID 1，Area 3，Zone 4 |
| Sensor NODE-003 | ID 3，Area 4，Zone 5 |
| Acetone Stock | ID 2，Area 3，Asset Type 3，NODE-001，RM 120 |
| Centrifuge 5810 | ID 3，Area 4，Asset Type 4，NODE-003，RM 8,500 |
| Fire Extinguisher | ID 4，Area 5，Asset Type 6，NODE-001，RM 350 |

Seeder 连续执行第二次后，上述 ID、Asset 数量 3 与总值 **RM 8,970** 完全不变，证明 demonstration data 可重复执行。

旧的 `Main Laboratory Plan`（ID 2）仍保留作兼容资料；新页面以 Building-owned Ground Plan（ID 3）为来源，没有删除用户的旧 plan。

## 3. API 实际响应

`GET /api/assets` 的真实响应已保存为 `real-system/11-api-assets.json`。三项资料均同时含有：

- legacy：`area_id`、`location`、`asset_type`；
- structured：`building`、`room`、`asset_type_details`、`floor_plan_zone`。

Acetone Stock 的实际链路为：

`Science Block (ID 2) -> R01 Chemical Preparation Room (Area ID 3) -> Chemical -> Flammable Chemical -> Acetone Stock (ID 2) -> NODE-001 -> Zone ID 4`

## 4. 浏览器与 Flutter 证据

Playwright 检查的 desktop 和 mobile 页面均为 `overflowX=false`。

1. `01-building-inventory-1440x900.png`：整栋 Asset Inventory。
2. `02-r01-inventory-1440x900.png`：Science Block / R01 筛选。
3. `03-add-asset-dependent-fields.png`：dependent Add Asset 表单。
4. `04-building-twin-overview-1440x900.png`：整栋 2.5D Digital Twin。
5. `05-r01-twin-focus-1440x900.png`：R01、Acetone Stock 与 linked NODE-001 marker 同时高亮。
6. `06-building-inventory-390x844.png`：手机宽度 portal。
7. `07-building-twin-390x844.png`：手机宽度 Digital Twin。
8. `08-unmapped-room-state-1440x900.png`：真实 `Not mapped` 状态；用于触发证据的临时 QA Room 已在截图后删除。
9. `09-flutter-phone-390x844.png`：Flutter phone hierarchy。
10. `10-flutter-tablet-768x1024.png`：Flutter tablet hierarchy。

## 5. 真实系统视频

`SmartLab_Building_Room_Asset_Real_System_Demo.mp4`：

- 48 秒；
- 1920x1080；
- 30 fps；
- H.264 video + AAC audio；
- 每个真实系统画面固定 6 秒；
- 没有缩放、平移或相机抖动；
- 全程标示 `REAL SYSTEM DEMONSTRATION`，不会与批准前的 Design Simulation 混淆。

## 6. 最终边界

本次只完成批准的 Building / Room / Asset hierarchy、2.5D Digital Twin、API、Flutter read view 与验证资料。采购、depreciation、QR / RFID、live camera scan、自动 3D reconstruction 和 fire-spread prediction 仍属于明确 non-goals。

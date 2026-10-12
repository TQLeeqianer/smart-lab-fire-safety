# Building / Room / Asset Hierarchy 验收矩阵

**验收日期：** 2026-10-12

**规格：** `docs/superpowers/specs/2026-10-11-building-room-asset-hierarchy-design.md`

**结论：** 全部已验证通过，没有以设计模拟代替真实系统证据。

| # | 验收条件 | 状态 | 自动化 / 数据证据 | 视觉证据 |
|---|---|---|---|---|
| 1 | 统一层级为 `Building -> Floor Plan -> Room -> Category -> Type -> Asset` | PASS | `BuildingRoomMigrationTest`、`AssetManagementTest::test_assets_are_filtered_by_building_room_and_related_type_category` | `01-building-inventory-1440x900.png`、`02-r01-inventory-1440x900.png` |
| 2 | 迁移保留既有 `area_id`、Asset、Sensor 和资产总值 | PASS | `BuildingRoomMigrationTest::test_migration_preserves_room_ids_assets_sensors_and_value`；真实 MySQL 前后均为 3 项、RM 8,970 | `final-verification.md` 的 MySQL 对照表 |
| 3 | 管理员可建立、编辑、停用 Building 与 Room，Room code 仅在同一 Building 内唯一 | PASS | `BuildingRoomManagementTest` 三项测试 | Operations 页面沿用同一层级；路由与权限见最终验证 |
| 4 | Add Asset 依序选择 Building、Room、Asset Type、同 Room Sensor，并拒绝跨 Building / Room 关系 | PASS | `AssetManagementTest::test_asset_form_rejects_a_room_and_sensor_from_another_building`、`AssetApiTest::test_asset_api_rejects_cross_area_sensor_and_clears_map_when_area_changes` | `03-add-asset-dependent-fields.png` |
| 5 | Asset Inventory 可按 Building、Room、Category / Type 分类浏览 | PASS | `AssetManagementTest::test_assets_are_filtered_by_building_room_and_related_type_category` | `01-building-inventory-1440x900.png`、`02-r01-inventory-1440x900.png`、`06-building-inventory-390x844.png` |
| 6 | Building Digital Twin 可从整栋视图聚焦 Room | PASS | `BuildingDigitalTwinTest::test_building_twin_focuses_one_room_and_excludes_other_buildings` | `04-building-twin-overview-1440x900.png`、`05-r01-twin-focus-1440x900.png` |
| 7 | 选择 Asset 后，同时高亮 Asset marker 与 linked Sensor marker | PASS | 同一测试断言 `data-selected-asset-marker` 与 `data-linked-sensor-marker` | `05-r01-twin-focus-1440x900.png` |
| 8 | 没有 polygon 的 Room 显示 `Not mapped`；删除 polygon 不删除 Room / Asset | PASS | `BuildingDigitalTwinTest::test_unmapped_rooms_are_listed_and_zone_deletion_keeps_room_and_asset` | `08-unmapped-room-state-1440x900.png` |
| 9 | API 同时保留 legacy fields，并返回结构化 `building`、`room`、`asset_type_details`、`floor_plan_zone` | PASS | `AssetApiTest::test_an_authenticated_user_can_manage_assets` | `11-api-assets.json` |
| 10 | Flutter 以 Building、Room、Category 浏览，legacy payload 有 fallback，320px 不 overflow | PASS | `asset_inventory_screen_test.dart`；完整 Flutter suite 93 passed | `09-flutter-phone-390x844.png`、`10-flutter-tablet-768x1024.png` |
| 11 | 只读用户可看 Building Twin，但不可管理；修改行为保留 audit 与历史 replay | PASS | `BuildingRoomAuthorizationTest`、`EnterpriseAuditCoverageTest`、`IncidentReplayApiTest`、`SafetyDrillReplayTest` | 路由 `/admin/buildings/{building}/twin` 已列出 |
| 12 | 桌面与手机宽度无全页水平溢出、空白地图或不稳定 layout | PASS | Playwright 在 `1440x900`、`390x844` 的 `overflowX=false` | `real-system/` 内 10 张 PNG |
| 13 | 提供与 Design Simulation 分开的真实系统视频 | PASS | `ffprobe`：48 秒、1920x1080、30 fps、H.264 + AAC | `SmartLab_Building_Room_Asset_Real_System_Demo.mp4` |

## 证据位置

- 截图与 API：`artifacts/building-room-asset-hierarchy/real-system/`
- 真实系统视频：`artifacts/building-room-asset-hierarchy/SmartLab_Building_Room_Asset_Real_System_Demo.mp4`
- 设计模拟：`artifacts/building-room-asset-hierarchy/SmartLab_Building_Room_Asset_Design_Simulation.mp4`

设计模拟仅记录批准前的视觉方向；本矩阵的 PASS 只引用自动化、真实数据库、实际浏览器、Flutter widget 与真实系统视频证据。

# Graphite Copper 全系统主题设计规格

## 1. 目的

把已批准的 `Graphite Copper` 视觉方向统一应用于 SafeLab Sentinel Laravel 管理后台与 Flutter App。此次变更只调整视觉与交互控件层级，不改变业务流程、权限、数据库或 API。

## 2. 核心颜色

- 页面背景：`#F3F4F5`
- 侧栏背景：`#E7EAEC`
- 主要文字：`#26323A`
- 主操作与深色表面：`#334752`
- 品牌焦点铜色：`#B66A3C`
- Sensor / Live 数据：`#0891B2`
- Danger / Critical：沿用红色语义
- Warning：沿用琥珀色语义
- Success / Online：沿用绿色语义

铜色只用于当前导航、选中指示、focus ring 与少量品牌细节，不作为危险、警告或成功状态色。

## 3. 控件规则

- Primary button：深石墨底、白字；可使用细铜色图标或边缘细节。
- Secondary button：白底、浅灰边框、石墨文字。
- Danger button：红色语义，不使用铜色。
- Select / Input：白底描边；focus 时使用铜色边框和低透明度 focus ring。
- Segmented control：共享浅灰底座；当前项使用深石墨底与细铜色下划线，其他项透明。
- Active navigation：浅铜色背景、左侧铜色指示线、深石墨文字。
- Card radius：桌面以 `6-8px` 为主；Flutter 从原本 `16-28px` 收敛为 `8-12px`。

## 4. Web 范围

全局覆盖 Dashboard、Alerts、Sensor Nodes、Assets、Duty Roster、Users & Roles、Logs、Reports、Settings、Demo Simulator、Operations、Admin Profile 与 Digital Twin。旧页面中写死的蓝色通过集中式主题兼容层映射，不逐页重构。

Digital Twin 的 3D viewport 继续使用深蓝灰背景；`Area` 选择器必须是白底描边字段，`Live / Assets / Risk` 必须是单一 segmented control，不得显示为三个互相竞争的按钮。

## 5. Flutter 范围

集中修改 `AppColors` 与 `AppTheme`，让现有使用主题的页面自动继承 Graphite Copper。保留火警、警告、在线和 Sensor 数据的语义颜色。移动端表面与按钮圆角收敛，避免大量过度圆润卡片。

## 6. 无障碍与状态

- 文字与背景保持可读对比度。
- `:focus-visible` 必须清楚，但铜色 ring 不应覆盖错误状态。
- Disabled 控件仍可辨识且不使用危险色。
- Hover、active、focus 不得改变元素尺寸。
- `prefers-reduced-motion` 继续生效。

## 7. 验收

1. Web 生产构建通过。
2. Laravel 测试通过。
3. Flutter format、analyze 与 test 通过。
4. Digital Twin 的 Area selector 与 mode segmented control 符合已批准视频。
5. Alerts、Assets、Settings、Digital Twin 在桌面与手机宽度没有重叠或裁切。
6. Critical、Warning、Success、Sensor 状态保持正确语义色。
7. 生成实际系统截图，和概念视频方向一致但明确区分设计图与真实实现。


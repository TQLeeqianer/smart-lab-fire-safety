# Graphite Copper System Theme Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 将已批准的 Graphite Copper 设计系统一致地应用于 Laravel Web Portal 与 Flutter App，同时保留所有语义状态色和业务行为。

**Architecture:** Web 通过 `app.css` 尾部集中主题 token 与兼容覆盖层映射现有组件，Digital Twin 在 `digital-twin.css` 使用专用控件规则。Flutter 通过 `AppColors` 与 `AppTheme` 集中传播颜色和形状，避免逐页重构。

**Tech Stack:** Laravel 12、Blade、Livewire、Tailwind/Vite、Flutter Material 3、Dart。

**Spec:** `docs/superpowers/specs/2026-10-17-graphite-copper-system-theme-design.md`

## Global Constraints

- 不改变业务逻辑、权限、数据库或 API。
- 铜色只表示品牌焦点与选中状态；Critical、Warning、Success、Sensor 状态保留独立语义色。
- 修改必须集中且可回退，不逐页进行无关重构。
- 不覆盖工作区已有的无关修改。
- 正式截图必须标记为真实系统验证，不能把概念图当作实现证据。

## Review Focus

- 写死蓝色的旧组件仍需继承新主题，且不会覆盖红橙绿青语义色。
- Focus ring 在键盘导航时可见，不改变控件尺寸。
- Digital Twin 的选择器与 segmented control 在窄屏不会溢出。
- Flutter 大量依赖 `AppColors.primary` 的页面必须自动获得新主题且保持可读性。
- 页面主题切换不能影响已有 Livewire 与 Flutter 点击行为。

---

### Task 1: Web 全局 Graphite Copper Token 与兼容层

**Files:**
- Modify: `backend/resources/css/app.css`
- Test: `backend/tests/Feature/Web/GraphiteCopperThemeTest.php`

**Interfaces:**
- Produces: `--gc-*` CSS custom properties，以及 Web 共享按钮、导航、输入、卡片的主题映射。

- [ ] **Step 1:** 写 Feature test，断言 CSS 包含核心 token、primary/secondary/focus/active-nav 规则以及不重定义语义 danger token。
- [ ] **Step 2:** 运行测试确认失败。
- [ ] **Step 3:** 在 `app.css` 尾部加入最小 Graphite Copper token 与共享组件覆盖层。
- [ ] **Step 4:** 运行目标测试与 Vite build。

### Task 2: Digital Twin 控件层级

**Files:**
- Modify: `backend/resources/css/digital-twin.css`
- Modify: `backend/resources/views/livewire/admin/building-digital-twin.blade.php`
- Test: `backend/tests/Feature/Web/BuildingDigitalTwinTest.php`

**Interfaces:**
- Produces: `building-twin-area-picker` 白底选择器与 `building-twin-modes` 单一 segmented control。

- [ ] **Step 1:** 增加结构测试，断言 selector 与 segmented control class/ARIA。
- [ ] **Step 2:** 运行目标测试确认失败。
- [ ] **Step 3:** 最小修改 Blade class 与 CSS；保留 Livewire 方法和字段。
- [ ] **Step 4:** 运行 Digital Twin tests 与 Vite build。

### Task 3: Flutter Graphite Copper Theme

**Files:**
- Modify: `mobile/lib/core/theme/app_colors.dart`
- Modify: `mobile/lib/core/theme/app_theme.dart`
- Test: `mobile/test/app_theme_test.dart`

**Interfaces:**
- Produces: 集中的 Graphite Copper `ColorScheme`、button/input/card/navigation themes。

- [ ] **Step 1:** 写 theme test，断言颜色值、8-12px shape、语义状态色与 focus border。
- [ ] **Step 2:** 运行测试确认失败。
- [ ] **Step 3:** 更新 `AppColors` 与 `AppTheme`，不逐页替换现有业务 Widget。
- [ ] **Step 4:** 运行 format、目标 test、全部 test 与 analyze。

### Task 4: 实际系统视觉验证

**Files:**
- Create: `docs/evidence/graphite-copper-theme/acceptance-matrix.md`
- Create: `backend/test-results/graphite-copper-theme/*.png`

**Interfaces:**
- Consumes: Tasks 1-3 的实现。
- Produces: 桌面与手机真实系统截图和验收矩阵。

- [ ] **Step 1:** 启动现有 Laravel 与 Flutter 测试/预览环境。
- [ ] **Step 2:** 捕获 Alerts、Assets、Settings、Digital Twin 的桌面与窄屏截图。
- [ ] **Step 3:** 捕获 Flutter 主要页面截图。
- [ ] **Step 4:** 检查溢出、重叠、语义颜色与控件一致性，修复本任务引入的问题。
- [ ] **Step 5:** 运行 Laravel、Vite、Flutter 全套验证并记录结果。


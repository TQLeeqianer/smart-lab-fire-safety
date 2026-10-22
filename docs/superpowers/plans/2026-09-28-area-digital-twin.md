# Area 2.5D Digital Twin Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build a usable Labs & Areas registry and 2.5D floor-plan viewer/editor that locates sensors, assets, zones, and active alerts.

**Architecture:** Extend the existing Laravel domain with controlled Area and AssetType records plus normalized map coordinates. Keep Livewire responsible for persisted changes and use an HTML image with an SVG overlay and small JavaScript interaction layer for drawing and placement.

**Tech Stack:** Laravel 12, Livewire 3, Blade, vanilla JavaScript, SVG, CSS, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-09-25-area-digital-twin-design.md`

## Global Constraints

- Camera/LiDAR reconstruction remains future work and must not be presented as implemented.
- Coordinates are normalized from `0` to `1` and validated server-side.
- Preserve legacy location and asset-type labels while migrating to controlled records.
- No continuous canvas movement; respect reduced motion and provide a flat mobile view.
- Every persisted management action is audited.

## Review Focus

- Cross-area zone placement must be rejected without changing the entity.
- Replacing/deleting an uploaded image must clean its previous storage object.
- Missing readings and stale sensors must never appear healthy.
- Malformed polygons and coordinates outside 0..1 must be rejected.
- A plan without an image or zones must remain usable and explain the next action.

---

### Task 1: Controlled Area Domain

**Files:**
- Create: `backend/database/migrations/2026_09_28_000000_create_area_digital_twin_tables.php`
- Create: `backend/app/Models/Area.php`
- Create: `backend/app/Models/AssetType.php`
- Modify: `backend/app/Models/Asset.php`
- Modify: `backend/app/Models/SensorNode.php`
- Modify: `backend/app/Models/FloorPlan.php`
- Modify: `backend/app/Models/FloorPlanZone.php`
- Test: `backend/tests/Feature/AreaDigitalTwinDomainTest.php`

**Interfaces:**
- Produces: `Area`, `AssetType`, area relationships, normalized `map_x`/`map_y`, zone baseline risk and plan status.

- [x] Write tests for schema, legacy label migration, normalized coordinate constraints, and cross-area placement rules.
- [x] Run the focused test and confirm it fails because the domain does not exist.
- [x] Add the migration, model relationships, casts, and validation helpers.
- [x] Run the focused test and existing asset/sensor tests until green.

### Task 2: Labs, Asset Types, and Upload Management

**Files:**
- Create: `backend/app/Services/AreaDigitalTwinService.php`
- Modify: `backend/app/Livewire/Admin/OperationsManagement.php`
- Modify: `backend/resources/views/livewire/admin/operations-management.blade.php`
- Modify: `backend/app/Livewire/Admin/Assets.php`
- Modify: `backend/resources/views/livewire/admin/assets.blade.php`
- Test: `backend/tests/Feature/Web/AreaManagementTest.php`

**Interfaces:**
- Consumes: Task 1 models and relationships.
- Produces: area/type CRUD, image upload/replacement, controlled selectors, audited placement methods.

- [x] Write Livewire tests for area/type CRUD, valid image upload, replacement cleanup, controlled asset fields, and audit actions.
- [x] Run the focused tests and confirm the missing UI/actions fail.
- [x] Implement the minimum Livewire state/actions and compact Labs & Areas interface.
- [x] Run focused tests plus existing operations and asset tests until green.

### Task 3: 2.5D Viewer and Layout Editor

**Files:**
- Create: `backend/app/Livewire/Admin/AreaDigitalTwin.php`
- Create: `backend/resources/views/livewire/admin/area-digital-twin.blade.php`
- Create: `backend/resources/views/admin/area-digital-twin.blade.php`
- Modify: `backend/routes/web.php`
- Modify: `backend/resources/css/app.css`
- Modify: `backend/resources/js/app.js`
- Test: `backend/tests/Feature/Web/AreaDigitalTwinViewerTest.php`

**Interfaces:**
- Consumes: published plan, zones, positioned assets/sensors, current alerts/readings.
- Produces: `/admin/areas/{area}/twin`, Live/Assets/Risk modes, SVG polygons/markers, selection drawer, zone drawing and entity placement.

- [x] Write tests for rendering, view modes, alert-zone resolution, affected assets, polygon save, and cross-area placement rejection.
- [x] Run focused tests and confirm the viewer/actions are missing.
- [x] Implement the stable viewer, accessible markers, editor tray, normalized draw/place JavaScript, and server validation.
- [x] Run focused tests and all backend tests until green.

### Task 4: Production-Path Demonstration and Visual Verification

**Files:**
- Create: `backend/public/images/main-laboratory-floor-plan.png`
- Modify: `backend/database/seeders/DatabaseSeeder.php`
- Test: `backend/tests/Feature/DatabaseSeederTest.php`

**Interfaces:**
- Consumes: Tasks 1-3 production models and viewer.
- Produces: Main Laboratory, three zones, NODE-001, Acetone Stock, Centrifuge 5810, Fire Extinguisher, and normal/fire demo states.

- [x] Write a seeder test for the complete Main Laboratory twin.
- [x] Run it and confirm the production-path demo records are absent.
- [x] Seed the plan, polygons, positions, assets, and sensor without duplicating reruns.
- [x] Run the full backend suite.
- [x] Build frontend assets and visually verify the available desktop-responsive/mobile canvas states for blank content, overlap, marker drift, and continuous animation.

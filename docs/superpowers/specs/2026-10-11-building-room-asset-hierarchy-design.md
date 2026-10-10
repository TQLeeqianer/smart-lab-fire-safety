# SmartLab Building, Room and Asset Hierarchy Design

**Date:** 2026-10-11
**Status:** Awaiting written-spec approval
**Scope:** Laravel administration portal, asset API, Building Digital Twin and Flutter asset inventory

## 1. Objective

The asset inventory must describe where every protected item is located without confusing a physical room with a drawing region. The approved hierarchy is:

`Building -> Building Floor Plan -> Room -> Asset Category -> Asset Type -> Asset`

Example:

`Science Block -> Ground Floor Plan -> Chemical Preparation Room (R01) -> Chemical -> Flammable Chemical -> Acetone Stock`

The administrator must be able to start from the whole building, enter a room and then inspect the categories, asset types, sensors and individual assets inside that room. The same hierarchy must be used by the administration portal, Digital Twin, API and Flutter application.

## 2. Domain Decisions

### 2.1 Building

A new `Building` entity owns the building identity and its floor plans. Its minimum fields are `code`, `name`, `address_or_block`, `status` and timestamps. A building can have one or more floor plans. Each plan represents a whole building level or, for a single-level building, the whole building.

### 2.2 Room

The existing `Area` model already contains `building`, `floor`, `room_code`, `area_type` and `status`, and is referenced by assets, sensors, drills and reports. To avoid a duplicate location table and a high-risk migration, it remains the internal model and database table. In the user interface and API presentation it is treated as a **Room**.

`areas` gains a nullable `building_id` relationship during migration. New and edited rooms require a building. Existing `area_id` identifiers continue to work so alerts, drills, reports and integrations do not break.

Room types remain controlled by the current values:

- `Laboratory`
- `Storage`
- `Server Room`
- `Workshop`
- `Other`

The pair `building_id + room_code` must be unique when a room code is present.

### 2.3 Floor Plan and FloorPlanZone

`FloorPlan` belongs to `Building`, not to a single room. It includes a plan name and floor label. The existing `area_id` is retained temporarily only for migration compatibility and must not remain the source of truth after migration.

`FloorPlanZone` is a polygon on the building plan. It receives an optional `area_id` linking the polygon to one Room. A Room remains valid if a plan is replaced or a zone is redrawn. Deleting a polygon removes only the map relationship and coordinates; it does not delete the Room, Sensor or Asset.

Non-room map regions such as an exit corridor may remain zones without an `area_id`. Assets in shared spaces are assigned to a controlled Room record such as `Common Safety Area`, while the zone records the exact map position.

### 2.4 Asset Classification

No new category table is required. The existing model already provides two controlled levels:

- `AssetType.category`: broad category, for example `Chemical` or `Safety Equipment`.
- `AssetType.name`: specific type, for example `Flammable Chemical` or `Fire Safety Equipment`.

`Asset.asset_name` is the individual item. Therefore the complete classification is Room -> Category -> Type -> Asset, without adding unnecessary tables.

## 3. Administration Experience

### 3.1 Building Inventory Overview

The page begins with a compact Building selector. Selecting a building shows its floor-plan preview and a Room navigator. The room list displays room code, room type, asset count, sensor count and current risk state. `All Rooms` remains available for building-wide review.

The main inventory area uses a breadcrumb such as:

`Science Block / Ground Floor / R01 Chemical Preparation Room`

Below it, compact category segments filter the selected room. The data table displays Asset Name, Category, Asset Type, Room, Linked Sensor, Estimated Value, Status and Actions.

### 3.2 Room Management

Administrators can add, edit and deactivate rooms. The form contains Building, Room Code, Room Name, Room Type, Floor and Status. A room containing active assets or sensors cannot be deleted; it must first be emptied or deactivated.

### 3.3 Asset Form

The Add/Edit Asset drawer uses dependent selections in this order:

1. Building
2. Room
3. Asset Category and Asset Type
4. Sensor Node available in that Room
5. Asset details and status

The server validates every relationship. A Room must belong to the selected Building, and a Sensor must belong to the selected Room. A client cannot create a cross-building or cross-room link by altering the request.

## 4. Building Digital Twin

The Digital Twin opens on the whole Building Floor Plan. Rooms appear as selectable polygons with room code, room name and current state. Selecting a room performs a stable focus transition and reveals:

- room identity and type;
- active sensors;
- assets grouped by category;
- total estimated value;
- current alerts and risk state.

Selecting an Asset highlights its position and linked Sensor. This is a 2.5D operational visualization, not a simulated fire-spread model. The future camera-scan control remains explicitly labelled as a future enhancement and does not claim real scanning capability.

## 5. Flutter Experience

The Flutter Asset Inventory is read-focused. It presents Building and Room selectors, followed by grouped Category sections. Every asset card shows `Building > Room`, Asset Type, status and estimated value. Selecting an asset opens details including the linked Sensor and current risk state.

Administrative Room creation remains in the Laravel portal. Flutter does not receive duplicate management forms unless a later requirement explicitly adds them.

## 6. API Contract

Asset responses expose structured location data while retaining existing scalar fields during compatibility migration:

```json
{
  "id": 1,
  "asset_name": "Acetone Stock",
  "area_id": 3,
  "location": "Chemical Preparation Room",
  "building": { "id": 1, "code": "BLD-SCI", "name": "Science Block" },
  "room": { "id": 3, "code": "R01", "name": "Chemical Preparation Room", "type": "Laboratory" },
  "asset_type": { "id": 2, "category": "Chemical", "name": "Flammable Chemical" },
  "floor_plan_zone": { "id": 5, "name": "Chemical Workbench" }
}
```

Existing consumers may continue reading `area_id`, `location` and the legacy asset type string during the migration window. New UI code uses the structured objects.

## 7. Migration and Demonstration Data

Migration creates `buildings`, links existing Areas to a Building and moves Floor Plans to the Building relationship. Existing assets retain their `area_id`; therefore their Room assignment and alert history remain intact.

The demonstration dataset becomes:

| Building | Floor | Room | Category | Type | Asset |
|---|---|---|---|---|---|
| Science Block | Ground | R01 Chemical Preparation Room | Chemical | Flammable Chemical | Acetone Stock |
| Science Block | Ground | R02 Instrument Room | Laboratory Equipment | Laboratory Equipment | Centrifuge 5810 |
| Science Block | Ground | C01 Common Safety Area | Safety Equipment | Fire Safety Equipment | Fire Extinguisher |

The migration must preserve total asset count and total estimated value. Ambiguous legacy records are assigned to `Common Area` and reported rather than guessed silently.

## 8. Permissions, Audit and Failure Behaviour

Only users with the existing asset/operations management permission can create or modify Buildings and Rooms. Read-only users can browse the hierarchy but do not see management actions.

Building, Room and asset create/update/deactivate/move actions are written to the Activity Log with before and after values. Invalid cross-building or cross-room relationships return validation errors and do not partially update data.

If a Floor Plan image is unavailable, the Room navigator and asset inventory remain usable. If a Room has no mapped polygon, the Digital Twin labels it `Not mapped` instead of hiding it.

## 9. Visual Direction and Pre-implementation Simulation

The design remains consistent with the current Safety Operations Portal: white and soft-grey surfaces, restrained blue selection states, compact typography, Lucide icons, eight-pixel-or-less radii and dense operational information. It does not introduce a separate science-fiction theme.

Before product code is modified, a Chinese-captioned Design Simulation MP4 will demonstrate:

1. selecting Science Block;
2. viewing the whole Building Floor Plan;
3. entering R01 Chemical Preparation Room;
4. filtering Chemical -> Flammable Chemical;
5. opening Acetone Stock and seeing its linked Sensor;
6. switching to the corresponding Digital Twin room focus;
7. viewing the matching hierarchy on Flutter.

The simulation is labelled `DESIGN SIMULATION - NOT YET IMPLEMENTED` and uses stable frames without camera shake or misleading live-data claims.

## 10. Verification

- Laravel feature tests cover Building and Room management, dependent validation, migration preservation, filters, permissions and audit entries.
- API tests cover structured Building/Room/Asset Type responses and legacy-field compatibility.
- Digital Twin tests cover room polygon mapping, unmapped rooms and room persistence when a polygon is deleted.
- Flutter model, service and widget tests cover structured parsing, Building/Room filters and grouped category display.
- Browser verification covers desktop and mobile-width layouts with no overflow or overlapping controls.
- Regression includes Asset CRUD, Sensor Node management, alert affected-assets, Incident Replay, Safety Drill, reports and Digital Twin readiness.

## 11. Non-goals

- procurement, depreciation, stock quantities or asset borrowing;
- QR, barcode or RFID tracking;
- live camera room scanning;
- automatic 3D reconstruction;
- fire-spread prediction;
- a new Building management subsystem beyond the fields and relationships needed for this hierarchy.

## 12. Completion Criteria

The feature is complete only when the approved hierarchy is consistent across Laravel, API, Digital Twin and Flutter; existing records are migrated without count or value loss; required automated and browser checks pass; and a separate real-system demonstration confirms the implemented flow. The Design Simulation alone is not implementation evidence.

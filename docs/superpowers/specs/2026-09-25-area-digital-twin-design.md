# Area 2.5D Digital Twin Design

**Date:** 2026-09-25  
**Project:** Smart Lab Fire Safety & Asset Protection System  
**Status:** Proposed for implementation review

## 1. Purpose

Upgrade the existing Floor Plans and Asset Inventory features into an operational Area Digital Twin. An administrator must be able to define laboratories and other operational areas, upload a floor-plan image, draw zones, and position sensor nodes and assets. The resulting 2.5D view must make it immediately clear which area is affected by an alert and which assets are located there.

The feature must look advanced enough for a competition demonstration while remaining usable as an administration tool. Visual effects support comprehension; they must not obscure data, continually move the canvas, or imply that camera scanning is already implemented.

## 2. Agreed Direction

- Use a 2.5D digital-twin presentation rather than a flat table or a full 3D engine.
- Preserve the existing light administration shell.
- Place the digital-twin canvas on a dark neutral surface with cyan structure lines, amber warnings, and red critical states.
- Allow administrators to upload a plan, draw zones, and drag assets and sensor nodes into position.
- Include a seeded Main Laboratory example that shows exactly how an uploaded plan appears in normal and fire-alert states.
- Treat camera or LiDAR-assisted mapping as a future phase. The present system may retain `camera` as a planned source value but must not claim automatic scanning is available.

## 3. Scope

### In scope

1. Structured Labs / Areas and Asset Types.
2. Floor-plan image upload and replacement.
3. Polygon zone editor using normalized coordinates.
4. Asset and sensor placement using normalized coordinates.
5. Read-only 2.5D live viewer with Live, Assets, and Risk modes.
6. Selection drawer for a zone, asset, or sensor.
7. Alert visualization that identifies the affected zone and its assets.
8. Audit logs for map, zone, placement, area, and asset-type changes.
9. Responsive desktop and tablet presentation, with a simplified mobile viewer.
10. A complete seeded demonstration plan and uploaded-plan visual example.

### Out of scope

- Automatic room reconstruction from a camera feed.
- LiDAR capture, photogrammetry, SLAM, or computer-vision asset recognition.
- Accurate building measurements or evacuation-route certification.
- A free-roaming 3D camera, first-person navigation, or continuous rotation.
- Replacing the existing incident-response workflow.

## 4. Domain Model

### Area

An Area is the controlled location entity. It covers laboratories as well as locations such as chemical stores, server rooms, and workshops.

Suggested fields:

- `code`
- `name`
- `area_type`: Laboratory, Storage, Server Room, Workshop, Other
- `building`
- `floor`
- `room_code`
- `person_in_charge_id`, nullable
- `status`: Active, Restricted, Inactive

### Asset Type

Asset Types replace uncontrolled `asset_type` text.

Suggested fields:

- `name`
- `category`: Chemical, Laboratory Equipment, Electrical / IT, Safety Equipment, General
- `default_risk_level`: Low, Medium, High, Critical
- `description`, nullable
- `is_active`

### Existing model extensions

- A Floor Plan belongs to one Area and stores the uploaded image metadata and active/draft status.
- A Floor Plan Zone belongs to one Floor Plan and stores a normalized polygon plus optional risk metadata.
- An Asset belongs to one Area and one Asset Type. It may belong to one Floor Plan Zone and store normalized `map_x` and `map_y` coordinates.
- A Sensor Node belongs to one Area. It may belong to one Floor Plan Zone and store normalized `map_x` and `map_y` coordinates.
- Existing string `location` and `asset_type` values are migrated into controlled records. They remain temporarily readable during migration but new writes use foreign keys.

Normalized coordinates range from `0` to `1`. They remain correct when the plan is resized for different screens.

## 5. Information Relationships

```text
Area
|-- has one or more Floor Plans
|-- has many Assets
|-- has many Sensor Nodes

Floor Plan
|-- has many Zones

Zone
|-- contains positioned Assets
|-- contains positioned Sensor Nodes

Asset Type
|-- classifies many Assets
```

The application must reject placements when the selected Asset or Sensor belongs to another Area. Moving an Asset to another Area clears its previous zone and map coordinates until it is placed again.

## 6. User Experience

### 6.1 Labs & Areas index

The current Floor Plans tab becomes **Labs & Areas**. It shows a compact list of Areas with:

- Area name, code, and type
- number of assets
- number of sensors and online count
- active alert indicator
- plan readiness: No Plan, Draft, Ready
- Open Twin, Edit, and Delete actions

Asset Inventory receives Lab / Area, Asset Category, Asset Type, Risk, and Status filters. Asset creation and editing use controlled selectors instead of free-text location and type fields.

### 6.2 Digital Twin viewer

The page retains the normal administration header and uses a stable full-width map workspace beneath it.

Toolbar controls:

- Area selector
- Live / Assets / Risk segmented view
- Edit Layout, available only with management permission
- Reset View
- Fullscreen
- Last updated timestamp

Canvas behavior:

- The uploaded floor-plan image is rendered below an SVG interaction layer.
- A restrained CSS perspective transform creates the 2.5D effect.
- Opening the page plays one 600-900 ms scan reveal.
- The canvas does not shake, float, rotate automatically, or resize when markers change.
- Selecting a zone, asset, or sensor opens a right-side details drawer.
- Keyboard focus and a flat 2D fallback remain available.

### 6.3 View modes

**Live**

- Shows sensor health and the latest temperature, humidity, smoke, and flame state.
- Uses a small status halo around sensor markers.
- Offline sensors show a dashed neutral marker rather than appearing safe.

**Assets**

- Shows positioned assets grouped by category.
- The drawer shows type, status, risk, estimated value, maintenance information, and linked sensor.
- Unpositioned assets appear in an editor tray, not at arbitrary coordinates.

**Risk**

- Shades zones according to their current evaluated state.
- Shows affected asset count, high-risk materials, and total estimated value.
- Risk coloring does not replace textual status labels.

## 7. Layout Editor

The editor uses the same canvas so the preview matches the final viewer.

Workflow:

1. Create or select an Area.
2. Upload a PNG, JPG, or WebP plan image up to the configured size limit.
3. Enter Draw Zone mode and click at least three points to create a polygon.
4. Name the zone and optionally set its baseline risk.
5. Drag unpositioned Assets and Sensor Nodes from the tray onto the plan.
6. Adjust marker positions and zone membership.
7. Save Draft or Publish Layout.

Editor safeguards:

- Image replacement requires confirmation because existing coordinates may no longer align.
- Unsaved changes display a clear dirty-state warning.
- Delete actions require confirmation.
- Coordinates and polygons are validated server-side.
- Every persisted edit produces an audit event.

## 8. Alert Behavior

When an alert is active:

1. The system resolves the alert's Sensor Node to its Area and Zone.
2. The relevant zone receives a red border and a slow, accessible pulse.
3. The viewer performs one smooth focus transition to the affected zone.
4. The incident panel states the trigger explicitly, for example `48.0 C exceeds the 45.0 C threshold`.
5. The panel lists affected assets using the alert-time asset snapshot where available.
6. The panel provides View Alert, Acknowledge Incident, and Open Incident Workspace commands according to permission.

The map is a situational-awareness aid. It must not claim to calculate the actual spread of fire unless a future validated model is added.

## 9. Demonstration Example

The implementation must seed a demonstrable Area named **Main Laboratory** and include a plan image that behaves exactly like an administrator-uploaded file.

Example zones:

- Chemical Workbench
- Equipment Area
- Safety / Exit Area

Example positioned entities:

- NODE-001 in Chemical Workbench
- Acetone Stock in Chemical Workbench
- Centrifuge 5810 in Equipment Area
- Fire Extinguisher in Safety / Exit Area

The example must support two presentation states:

1. **Normal state:** all zones neutral, NODE-001 operational, asset markers visible in Assets mode.
2. **Fire demonstration:** Chemical Workbench becomes critical, NODE-001 displays the triggering values, and affected assets appear in the incident drawer.

The example is not a separate mockup. It uses the same database records, upload storage path, renderer, and alert rules as a user-created plan. This verifies what a newly uploaded plan will look like.

## 10. Technical Presentation

Use an HTML image plus SVG overlay instead of a full 3D engine. This provides precise polygon and marker interaction, scalable rendering, accessible DOM elements, and a low browser-performance cost. CSS perspective supplies the visual depth. A full Three.js scene is unnecessary for this scope because no volumetric geometry or free camera is required.

Livewire owns persisted state and server actions. A small JavaScript controller owns transient editor interactions such as drawing, dragging, zoom, and pan, then sends normalized geometry to Livewire for validation and persistence.

## 11. Permissions and Audit

- Users with view access may open published twins and inspect entities.
- Users with the relevant management permission may create Areas, Asset Types, plans, zones, and placements.
- Super Admin retains unrestricted access through the existing role model.
- Audit events include actor, timestamp, Area, affected entity, previous values, and new values where applicable.
- Upload, publish, image replacement, zone edit, entity move, and deletion are all auditable actions.

## 12. Responsive and Accessibility Requirements

- Desktop: full canvas plus right details drawer.
- Tablet: drawer overlays the right side without resizing the map.
- Mobile: flat top-down map with a bottom sheet; editor controls are unavailable or simplified.
- Support reduced-motion preferences by disabling reveal, focus animation, and pulsing.
- Status is communicated through text and icons as well as color.
- All interactive markers have accessible names and keyboard focus.

## 13. Error and Empty States

- No uploaded plan: show an unframed setup prompt with Upload Plan.
- Uploaded plan but no zones: show the image with a Draw First Zone prompt.
- Unpositioned entities: show their count in the editor tray.
- Missing latest reading: show No recent data, never a misleading normal state.
- Broken image: show plan metadata and a Replace Image action.
- Stale sensor: show offline or stale status using the existing health policy.

## 14. Validation and Verification

Automated coverage must include:

- Area and Asset Type CRUD authorization and validation.
- Migration of existing distinct location and asset-type values.
- Cross-Area placement rejection.
- Polygon validation and normalized coordinate validation.
- Upload validation, storage, replacement, and deletion behavior.
- Alert-to-zone resolution and affected-asset listing.
- Audit events for all management operations.
- Livewire rendering and editor save behavior.
- Existing Asset, Sensor, Alert, and Operations tests remain passing.

Visual verification must cover:

- normal and active-alert example states;
- Live, Assets, and Risk modes;
- desktop, tablet, and mobile viewports;
- no blank canvas, text overlap, unstable dimensions, or continual movement;
- uploaded plan and markers remain aligned after resizing;
- reduced-motion behavior.

## 15. Acceptance Criteria

The feature is complete when:

1. An administrator can create an Area and controlled Asset Type.
2. An administrator can upload a plan image and see it in the same viewer used by the demonstration.
3. An administrator can draw, rename, edit, and remove zones.
4. An administrator can position valid Assets and Sensor Nodes and save their locations.
5. A viewer can switch among Live, Assets, and Risk modes.
6. An active alert identifies and focuses the correct zone without continuous animation.
7. The incident drawer lists the relevant sensor trigger and affected assets.
8. Existing records are migrated without silently losing their location or type labels.
9. Every management change is recorded in the audit log.
10. The seeded Main Laboratory example demonstrates both normal and fire states using production paths and components.
11. The interface passes automated tests and visual checks at the required viewports.


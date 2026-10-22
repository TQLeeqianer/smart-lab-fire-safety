# Fire Command Station Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the incident card grid with a vertically scrollable, tappable, data-driven 2.5D Fire Command Station sub-agent workspace.

**Architecture:** Keep API loading in `IncidentResponseWorkspaceScreen`. Map `AlertEvent` and `DutyRoster` data into immutable zone state, draw a complete original 2.5D isometric scene for each agent card with `CustomPainter`, and expose each card through a semantic tap target and bottom sheet. No Laravel contract or package changes are required.

**Tech Stack:** Flutter, Dart, Material 3, `CustomPainter`, `AnimationController`, existing GoRouter routes, Flutter widget tests.

## Global Constraints

- Use no new runtime package or external game engine.
- Keep Laravel API routes and JSON contracts unchanged.
- Render an original visual; do not bundle or reproduce the supplied reference image.
- Keep all data-changing actions in existing screens; station taps only navigate or reveal current data.
- Preserve existing loading, failure, and no-active-incident states.

---

## File Structure

- Create: `mobile/lib/features/incidents/models/command_station_state.dart` - zone ids, display state, and pure mapper.
- Modify: `mobile/lib/features/incidents/widgets/fire_command_station.dart` - vertical agent-card interaction surface and animation.
- Modify: `mobile/lib/features/incidents/widgets/fire_command_station_painter.dart` - 2.5D isometric room drawing primitives.
- Modify: `mobile/lib/features/incidents/screens/incident_response_workspace_screen.dart` - compact header and map integration.
- Create: `mobile/test/command_station_state_test.dart` - mapper unit coverage.
- Modify: `mobile/test/incident_response_workspace_screen_test.dart` - active/standby/tap coverage.

### Task 1: Add command station state mapping

**Files:**
- Create: `mobile/lib/features/incidents/models/command_station_state.dart`
- Create: `mobile/test/command_station_state_test.dart`

**Interfaces:**
- Consumes: `AlertEvent`, `DutyRoster`.
- Produces: `CommandStationState.fromIncident(AlertEvent alert, List<DutyRoster> rosters)` and `CommandStationZoneState`.

- [ ] **Step 1: Write failing mapper tests**

```dart
expect(state[CommandStationZone.asset].status, CommandStationStatus.completed);
expect(state[CommandStationZone.duty].status, CommandStationStatus.attention);
expect(state[CommandStationZone.report].status, CommandStationStatus.waiting);
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `flutter test test/command_station_state_test.dart`

Expected: FAIL because `CommandStationState` is not defined.

- [ ] **Step 3: Implement the immutable mapper**

```dart
enum CommandStationStatus { attention, processing, completed, waiting }

class CommandStationState {
  const CommandStationState(this.zones);
  final Map<CommandStationZone, CommandStationZoneState> zones;
}
```

Use the alert status, affected assets, date-matching roster, notification statuses, and remarks to populate six zones.

- [ ] **Step 4: Run mapper tests**

Run: `flutter test test/command_station_state_test.dart`

Expected: PASS.

### Task 2: Draw the Fire Command Station

**Files:**
- Create: `mobile/lib/features/incidents/widgets/fire_command_station_painter.dart`
- Create: `mobile/lib/features/incidents/widgets/fire_command_station.dart`
- Modify: `mobile/test/incident_response_workspace_screen_test.dart`

**Interfaces:**
- Consumes: `CommandStationState`, `ValueChanged<CommandStationZone>`.
- Produces: `FireCommandStation` with six fixed zone hit regions.

- [ ] **Step 1: Write the failing station widget test**

```dart
expect(find.byKey(const Key('command-station')), findsOneWidget);
expect(find.byKey(const Key('station-zone-sensor')), findsOneWidget);
await tester.tap(find.byKey(const Key('station-zone-sensor')));
expect(find.text('Sensor Wall'), findsOneWidget);
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `flutter test test/incident_response_workspace_screen_test.dart`

Expected: FAIL because `FireCommandStation` is not defined.

- [ ] **Step 3: Implement original painter and hit targets**

```dart
class FireCommandStation extends StatefulWidget {
  const FireCommandStation({
    super.key,
    required this.state,
    required this.onZoneAction,
  });
  final CommandStationState state;
  final ValueChanged<CommandStationZone> onZoneAction;
}
```

Use an `InteractiveViewer` for panning, a `CustomPaint` scene of 1180 x 760, and six 44px-or-larger invisible semantic buttons positioned over their stations. Animate each figure with a subtle repeating offset that changes by status.

- [ ] **Step 4: Run station widget tests**

Run: `flutter test test/incident_response_workspace_screen_test.dart`

Expected: PASS.

### Task 3: Integrate the map with real incident data and routes

**Files:**
- Modify: `mobile/lib/features/incidents/screens/incident_response_workspace_screen.dart`
- Modify: `mobile/test/incident_response_workspace_screen_test.dart`

**Interfaces:**
- Consumes: existing `_alert`, `_rosters`, `CommandStationState`, `FireCommandStation`.
- Produces: station view in active and standby incident states.

- [ ] **Step 1: Write failing integration tests**

```dart
await tester.tap(find.byKey(const Key('station-zone-alert')));
expect(find.text('Open alert details'), findsOneWidget);
await tester.tap(find.text('Open alert details'));
expect(mockRouter.location, '/alerts/12');
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `flutter test test/incident_response_workspace_screen_test.dart`

Expected: FAIL because the workspace still renders `_WorkflowGrid`.

- [ ] **Step 3: Replace the grid with the station and map actions**

Map alert/report/notification zones to `/alerts/<id>`, sensor to `/sensors`, asset to `/assets`, and duty to `/roster`. Open a Material bottom sheet with current zone details and a single action button before navigation.

- [ ] **Step 4: Preserve standby handling**

Render `FireCommandStation.standby()` below the existing `No active incident` text and disable action buttons when no alert exists.

- [ ] **Step 5: Run integration tests**

Run: `flutter test test/incident_response_workspace_screen_test.dart`

Expected: PASS.

### Task 4: Verify behaviour and visual constraints

**Files:**
- Modify: `mobile/test/incident_response_workspace_screen_test.dart`

**Interfaces:**
- Consumes: final active and standby station widgets.
- Produces: desktop and mobile regression checks.

- [ ] **Step 1: Add narrow viewport coverage**

```dart
await tester.binding.setSurfaceSize(const Size(390, 844));
expect(find.byKey(const Key('command-station')), findsOneWidget);
```

- [ ] **Step 2: Run the complete Flutter test suite**

Run: `flutter test`

Expected: all tests pass.

- [ ] **Step 3: Run static analysis**

Run: `flutter analyze`

Expected: `No issues found!`.

- [ ] **Step 4: Manual browser verification**

Run: `flutter run -d chrome --dart-define=API_BASE_URL=http://127.0.0.1:8000/api`

Verify: map paints at desktop and phone widths; all six zones are selectable; each action opens the correct existing page; refresh reflects live alert changes.

---

## Future Enhancement: Camera-Assisted Building Layout and Fire Location

**Status:** Planned only. Do not implement in the current FYP scope.

**Purpose:** Let a home or laboratory user understand where an incident occurs without reading a sensor node code. The user captures a room or home layout with a camera, then the system presents a simple floor-plan view with rooms, sensor locations, assets, and a highlighted fire location.

### User Flow

1. The administrator creates a building or home profile.
2. The administrator scans rooms with a phone camera, or uploads a room-layout image.
3. The system creates an editable simplified layout. It must not claim centimetre-accurate 3D reconstruction.
4. The administrator places each Sensor Node on the relevant room or area in the layout.
5. When an alert is created, the system finds the Sensor Node's mapped area and highlights that area in red on the layout.
6. The alert screen and Telegram message continue to show the existing textual location as a fallback.

### Delivery Phases

| Phase | Scope | Why it comes first |
| --- | --- | --- |
| Phase A - Manual layout | Upload a floor-plan image or choose a simple room template; manually draw rooms and place Sensor Nodes. | Reliable, low cost, and suitable for the current Flutter/Laravel system. |
| Phase B - Camera-guided capture | Use the phone camera to collect room images and help the user create or refine the layout. | Improves convenience, but requires camera permissions, image storage, and validation. |
| Phase C - Automatic layout generation | Explore on-device or approved cloud vision to suggest room boundaries and a floor-plan image. | This is research-heavy and must be validated before users rely on it for safety decisions. |

### Required Data Model for a Future Phase

- `building_layouts`: owner, title, reference image or generated map, revision date.
- `layout_zones`: layout id, zone name, polygon or coordinates, display label.
- `sensor_node_layout_positions`: sensor node id, layout id, x/y coordinate, optional zone id.

### Safety and Privacy Constraints

- The displayed fire location is an estimated sensor location, not proof of the exact origin of a fire.
- Keep the textual alert type, Sensor Node code, and location visible even when a map is available.
- Request camera permission clearly and allow the user to delete captured images and layouts.
- Do not send home images to an external AI service without explicit user consent and a documented privacy policy.
- The manual layout must remain available when camera scanning or internet access is unavailable.

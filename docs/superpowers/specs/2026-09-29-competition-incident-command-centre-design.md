# SmartLab Competition Incident Command Centre Design

**Date:** 2026-09-29

**Project:** Smart Lab Fire Safety & Asset Protection System

**Status:** Approved by user on 2026-09-29
**Approved direction:** A+B — JARVIS-style Incident Command Centre with a simplified physical Mini Lab

## 1. Purpose

Transform the existing Area Digital Twin into the main competition demonstration. The result should create an immediate visual response when a real ESP32 node or the Demo Simulator produces an incident, while preserving the existing alert, asset, sensor-health, permission, audit, Telegram, and mobile workflows.

The visual impact must come from a clear state transition and synchronized physical/digital behavior. It must not come from continuous canvas movement, decorative effects that hide data, or claims that the system can calculate real fire spread.

## 2. Demonstration Story

The primary presentation is one continuous sequence:

1. The Main Laboratory appears in a calm live-monitoring state.
2. The presenter triggers a Flame Detected scenario from the Demo Simulator, or later exposes the physical flame sensor to a controlled test source.
3. The affected zone enters Critical state and receives a single focus transition.
4. The Command Centre reveals the triggering sensor values, threshold evidence, affected asset snapshot, elapsed response time, and available response command.
5. The physical Mini Lab changes the matching zone LED to red while the Flutter app displays the same incident.
6. A duty user acknowledges the incident. The display changes to Response in Progress without removing the risk visualization.
7. The incident is resolved with remarks. The display enters a short Resolved state before returning to live monitoring.

The presenter can explain the flow as: **physical condition -> sensor reading -> Laravel verification -> shared incident record -> Web, Mobile, Telegram, and Mini Lab response**.

## 3. Product Boundaries

The Command Centre visualizes facts already known to the system:

- area and floor plan;
- zone containing the triggering sensor;
- sensor values and threshold snapshot;
- alert type, severity, source, status, and timestamps;
- alert-time affected asset snapshot;
- sensor health;
- acknowledgement and resolution state.

The interface must not label an animated overlay as predicted fire spread. A restrained radial field may indicate the **detected incident zone**, but its label and accessible text must say `Detected risk area`, not `Fire spread`.

The planned physical Mini Lab is a presentation output, not a second safety controller. The ESP32's local buzzer and LED remain the offline safety response described by the firmware. The model lighting mirrors server-known area state when connectivity is available.

## 4. Presentation Mode

Add an explicit **Presentation Mode** to the existing Digital Twin route. Normal administration and layout editing remain available outside this mode.

Presentation Mode should:

- hide the administration sidebar and nonessential editing controls;
- use the full browser viewport without opening a separate fake application;
- preserve the current area selector, fullscreen command, and exit command;
- place the 2.5D stage first, with incident intelligence visible without scrolling;
- use one stable composition at 1440x900 and 1920x1080;
- remain usable at 1024x768 with reduced secondary information;
- expose a clear `SIMULATION` label whenever the active incident source is simulation.

Suggested desktop composition:

```text
+---------------------------------------------------------------+
| SAFELAB / MAIN LAB       LIVE 12:42:08       PRESENTATION EXIT |
+------------------------------------------+--------------------+
|                                          | INCIDENT COMMAND   |
|      2.5D FLOOR PLAN + ZONE OVERLAY      | Severity / Status  |
|                                          | Trigger evidence   |
|      sensors, assets, route, risk field  | Response timer     |
|                                          | Affected assets    |
|                                          | Action button      |
+------------------------------------------+--------------------+
| NODE-001 | TEMP | SMOKE | FLAME | NETWORK | PHYSICAL LINK     |
+---------------------------------------------------------------+
```

The plan remains the dominant visual. Metrics support it; they do not become a dashboard of equally weighted cards.

## 5. Visual Language

The interface uses a dark neutral command surface with restrained cyan structure lines. It must not become a one-color blue UI.

- **Normal:** cyan structure, green operational indicators, neutral white text.
- **Warning:** amber zone edge and amber evidence strip.
- **Critical:** red incident zone, red command rail, white evidence text.
- **Response in Progress:** critical red remains on the zone; action surfaces shift to amber to show human handling.
- **Resolved:** green confirmation trace appears once, then the viewer returns to the current live state.

Visual effects are limited to:

- one 700-900 ms scan reveal when Presentation Mode opens;
- one 500-700 ms viewport focus when an incident first appears;
- a slow opacity pulse on the active zone, never stage translation or rotation;
- a short route-draw animation for the nearest configured safety/exit zone;
- sequential reveal of evidence rows and affected assets;
- a single resolution sweep after successful resolution.

There is no persistent shake, floating canvas, automatic orbit, flashing full-screen background, particle smoke, or decorative random data.

## 6. Incident State Model

The visual state is derived from existing records rather than stored in a parallel presentation table.

| Display state | Authoritative condition | Required presentation |
| --- | --- | --- |
| Normal | No active `New` or `Acknowledged` alert | Live sensors, neutral zones, latest update time |
| Warning | Latest reading is below an enabled threshold but reaches a configured visual caution ratio | Amber evidence only; do not create or imply an alert |
| Critical | Active alert with `New` status | Focus zone, critical treatment, trigger evidence, response timer |
| Response in Progress | Active alert with `Acknowledged` status | Preserve incident zone; show handler and elapsed response state |
| Resolved | A just-resolved incident selected from the current session | Brief confirmation and resolution evidence, then return to live state |

The Warning ratio is a presentation aid and defaults to 80% of temperature or smoke threshold. It must be labelled `Approaching threshold`. Flame has no Warning state: detected flame creates the existing Critical alert.

If a sensor is Offline or No Data, its marker must use the existing health status and cannot appear green. Missing readings never produce Warning calculations.

## 7. Command Centre Data Contract

Extend the existing Digital Twin response only with fields that already exist or can be derived from existing records:

- incident `status`, `source`, `triggered_at`, `acknowledged_at`, `resolved_at`;
- acknowledgement actor display name where permitted;
- trigger reading and threshold snapshot;
- selected safety/exit zone and a presentation route between zone centroids;
- per-sensor threshold proximity and reading age;
- physical display connection state, when the Mini Lab adapter exists.

The alert remains the only incident authority. Presentation Mode does not create alerts and does not bypass `HazardEvaluationService` or `AlertLifecycleService`.

Polling or event refresh must update the shared response without duplicating alerts. The first implementation may use a bounded five-second refresh because the physical node currently uploads every fifteen seconds. Real-time WebSocket transport is not required for the competition version.

## 8. Zone Focus and Evacuation Route

The existing SVG polygon remains the source of zone geometry. When an incident appears:

1. Determine the active zone from the triggering sensor.
2. Draw a focus frame around that polygon.
3. Display the zone name and `Detected risk area` label.
4. Identify a zone whose name or future metadata marks it as Safety / Exit.
5. Draw one non-navigational guidance line from the incident-zone centroid to the exit-zone centroid.

The line is a competition visualization of configured zones, not a certified evacuation calculation. The interface must say `Configured exit guidance` and must not claim `Safest route`.

If no safety/exit zone exists, omit the route and show `No exit zone configured`; never draw a fabricated route.

## 9. Incident Intelligence Rail

The right command rail contains, in this order:

1. severity and lifecycle status;
2. simulation/physical source badge;
3. area, zone, sensor, and triggered time;
4. trigger evidence such as `60.0 C exceeds 45.0 C`;
5. response timer calculated from `triggered_at`;
6. affected assets from the alert-time snapshot;
7. total affected estimated value, labelled as inventory context rather than loss;
8. acknowledgement or incident-workspace command allowed by permission.

The rail does not include unrelated charts. Selecting an affected asset highlights its stored position and opens its existing inventory details.

## 10. Physical Mini Lab

### 10.1 Competition version

Build a flat printed or foam-board representation of the Main Laboratory with three physical zones matching the seeded plan:

- Chemical Workbench;
- Equipment Area;
- Safety / Exit Area.

Each zone receives one addressable RGB LED or one individually controlled LED channel. The model includes labels for NODE-001 and the three demonstration assets. It does not require moving parts, a screen, or a miniature smoke generator.

### 10.2 Lighting protocol

| Server-known state | Zone light |
| --- | --- |
| Normal and online | dim green |
| Approaching threshold | amber breathing effect |
| New critical incident | red pulse on affected zone |
| Acknowledged | steady red on affected zone plus amber status indicator |
| Resolved | one green sweep, then current live state |
| Offline / no server link | white slow blink or lights off with a visible offline indicator |

The effect frequency must be calm enough for a booth environment. No rapid strobe is permitted.

### 10.3 Integration approach

The preferred implementation reuses the sensor ESP32 for input and adds an addressable LED output only if sufficient pins and power remain. The safer fallback uses a second ESP32 display node that receives a read-only area-state response from Laravel. The fallback isolates presentation lighting from sensor ingestion and is recommended for the competition setup.

The recommended fallback requires a separate 30-pin ESP32, a short WS2812B/NeoPixel strip or three addressable pixels, a 5 V supply sized for the pixels, a 330 ohm data-line resistor, and a 1000 uF supply capacitor. These are presentation-model parts and are not included in the previously approved sensor-node BOM.

The display node must never submit sensor readings or create alerts. It polls a read-only endpoint with its own device credential and maps authoritative state to LEDs.

Until hardware is available, a browser `Physical Link` indicator simulates the three LED states from the same response so the entire presentation flow remains demonstrable.

## 11. Flutter Companion

Flutter remains operational rather than theatrical. It must show the same incident ID, source, severity, area, zone, trigger evidence, affected asset names, and lifecycle status returned by Laravel.

The mobile Digital Twin should add:

- a compact emergency header above the map;
- the incident zone highlighted with the same semantic state colors;
- one-tap access to the existing alert detail or incident workspace;
- acknowledgement status and response elapsed time;
- a visible Simulation badge for simulated incidents.

It must not reproduce desktop scan lines, perspective motion, or sequential evidence animation. Push notification and fire alarm sound remain the primary mobile attention mechanism.

## 12. Demo Simulator Integration

The existing Normal, High Temperature, High Smoke, and Flame Detected scenarios remain unchanged as ingestion evidence. Presentation Mode observes the records they create.

For a stable competition demonstration:

- the simulator links directly to `Open Presentation Mode` after a scenario runs;
- the target node must already belong to an Area and Zone;
- the Flame scenario is the main visual demonstration because it produces Critical severity;
- the interface visibly labels generated readings and alerts as simulation;
- clearing demo data returns the viewer to Normal without touching physical readings;
- Telegram is optional and must not block the visual flow when disabled or unavailable.

## 13. Accessibility and Motion Safety

- `prefers-reduced-motion` removes scan, route-draw, sequential reveal, and zone pulse.
- Status always includes text and icon, never color alone.
- Fullscreen mode retains keyboard focus, Escape exit, and visible action labels/tooltips.
- Zone and marker hit targets remain keyboard accessible.
- Timers use stable-width digits so they do not resize the command rail.
- Animation does not modify the canvas dimensions or marker coordinates.

## 14. Failure and Recovery States

- **No plan:** use the existing setup state; Presentation Mode is unavailable.
- **No zone for sensor:** show the incident and sensor evidence without a zone focus.
- **No exit zone:** omit route and report that configuration is missing.
- **No asset snapshot:** explicitly use the existing current-placement fallback label.
- **Stale sensor:** retain incident evidence while marking current sensor status stale/offline.
- **Mini Lab disconnected:** Web and Mobile continue normally; show Physical Link Offline.
- **Telegram failed:** show delivery failure in notification logs; do not interrupt Presentation Mode.
- **Network interruption:** physical sensor local alarm remains independent; the web view shows its last update age rather than fabricating live status.

## 15. Technical Shape

The competition version remains HTML, SVG, CSS, Livewire, and small focused JavaScript. Three.js is intentionally excluded because the current system has a 2D plan with normalized polygons and does not require volumetric geometry or a free camera.

Suggested implementation boundaries:

- `DigitalTwinService`: authoritative presentation response and derived display state;
- `AreaDigitalTwin`: Presentation Mode selection and permission-safe lifecycle actions;
- Blade/SVG: command-stage structure and semantic overlays;
- CSS: state tokens and bounded animations;
- JavaScript: fullscreen, one-time focus, route drawing, and bounded refresh;
- Flutter models/screen: shared incident fields and compact companion state;
- optional `PhysicalTwinController`: read-only state endpoint for the display ESP32.

No presentation-specific database is introduced. A future explicit exit-zone field may be added to `floor_plan_zones`; until then, the seeded Safety / Exit zone may be resolved by a documented name convention.

## 16. Verification

### Automated

- Digital Twin API exposes the incident lifecycle, source, evidence, and route availability without changing existing fields.
- Simulator and physical-ingestion alerts produce the same presentation contract apart from source.
- New, Acknowledged, Resolved, Offline, missing-zone, and missing-exit states render the required text.
- Permission tests prevent presentation controls from bypassing alert lifecycle authorization.
- Flutter model and screen tests cover the shared incident fields and Simulation label.
- Existing Laravel, Livewire, API, audit, Telegram, asset, alert, and Flutter tests remain green.

### Independent visual

- Capture Normal, Critical, Response in Progress, and Resolved at 1920x1080, 1440x900, 1024x768, and a mobile viewport.
- Confirm the first viewport contains the full plan, incident state, and primary response command without scrolling.
- Confirm no blank stage, clipping, overlap, marker drift, text overflow, continual movement, or canvas shake.
- Confirm reduced-motion mode is static and understandable.
- Run the complete simulator story and record a stable demonstration video.
- When hardware arrives, compare the three physical zone-light states with the matching Web incident state.

## 17. Delivery Order

1. Presentation Mode shell and stable full-screen composition.
2. Shared incident-state contract and bounded refresh.
3. Critical focus, command rail, response timer, and evidence sequence.
4. Configured exit guidance and affected-asset interaction.
5. Acknowledged and Resolved transitions.
6. Flutter companion synchronization.
7. Browser Physical Link simulation.
8. Optional second-ESP32 Mini Lab adapter after hardware arrives.

This order produces a complete software demonstration before the physical model is available and keeps hardware integration from blocking the competition presentation.

## 18. Acceptance Mapping

- **AC-01:** Presentation Mode makes the 2.5D lab the dominant first-viewport experience.
- **AC-02:** Sections 2, 6, 8, 9, and 12 define the complete incident sequence.
- **AC-03:** Section 6 defines Normal, Warning, Critical, Response in Progress, and Resolved from authoritative conditions.
- **AC-04:** The approved A+B combination is defined in Sections 4 and 10.
- **AC-05:** Sections 5 and 13 prohibit unstable movement and define reduced motion.
- **AC-06:** Sections 3 and 7 bind every display fact to existing system data.
- **AC-07:** Sections 10 and 12 preserve simulator support and the current ingestion contract.
- **AC-08:** Section 11 defines a synchronized but restrained Flutter companion.

## 19. Review Artifacts

The interactive design concept is stored at:

- `design_references/competition_command_centre/concept.html`

It uses the seeded Main Laboratory floor-plan image and allows the reviewer to switch among Normal, Warning, Critical, Response, and Resolved states. Static desktop and mobile renders in the same directory are visual-review evidence only; they are not claimed as implemented application screens.

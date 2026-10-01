# SmartLab Incident Replay Theatre Design

**Date:** 2026-10-01

**Project:** Smart Lab Fire Safety & Asset Protection System

**Status:** Design approved in conversation; written specification awaiting user review

## 1. Purpose

Add an Incident Replay Theatre to the existing Main Laboratory Digital Twin so a presenter or administrator can reconstruct a recorded incident from system evidence. Replay is a time-controlled visualization of sensor readings, alert lifecycle events, notification delivery, sensor health, affected assets, and duty-personnel actions. It is not CCTV playback, fire-spread prediction, or a pre-rendered demonstration video.

The feature should make the existing system easier to explain during judging while remaining useful for post-incident review.

## 2. Intended Demonstration

The primary demonstration replays one incident as a short evidence sequence:

1. Begin up to 30 seconds before the alert trigger, showing the last available normal or pre-trigger reading.
2. Move to the retained trigger reading and threshold evidence.
3. Highlight the recorded incident zone in the existing 2.5D Digital Twin.
4. Show alert creation and each retained notification-delivery result.
5. Show acknowledgement, responsible duty personnel, and response time when available.
6. Show resolution time and remarks when available.
7. Allow the presenter to pause, resume, restart, change speed, or drag to an event marker.

The presenter can explain the flow as: **sensor evidence -> Laravel evaluation -> alert record -> notification delivery -> human response -> resolution**.

## 3. Scope Boundaries

### Included

- replay of one retained alert at a time;
- event-based timeline with optional intermediate sensor-reading samples;
- synchronized Digital Twin, evidence panel, affected-asset state, notification results, and lifecycle state;
- permission-safe access from the existing Digital Twin and alert detail;
- simulation and physical-source labels;
- a compact mobile evidence timeline and a link to the matching incident;
- an optional later screen recording of the working replay for offline competition use.

### Excluded

- CCTV or camera recording;
- predicted fire spread or predicted financial loss;
- reconstruction of data that was never retained;
- continuous background replay of every reading;
- a second alert or replay database containing duplicated incident truth;
- AR, voice control, or physical Mini Lab protocol changes in this increment.

## 4. Entry and Navigation

Replay is part of the existing Digital Twin rather than a separate visual application.

- Add `Replay incident` beside the existing incident action when a selected alert has replayable evidence.
- Add `Open in Replay Theatre` from alert detail/history.
- Keep the existing Presentation Mode top bar, area selector, fullscreen control, typography, icon library, and exit behavior.
- Preserve the existing sidebar outside Presentation Mode.
- Use the current area and published floor plan. Replay must not load a different plan silently.
- Display `REPLAY` and `SIMULATION` badges where applicable so replay cannot be mistaken for live monitoring.

Exiting replay returns to the same Digital Twin area in live mode.

## 5. UI Consistency Contract

The implemented screen must look like an extension of the existing Incident Command Centre, not the light concept illustration.

Required reuse:

- existing `cc-*` layout primitives and CSS variables from `incident-command-centre.css`;
- existing dark neutral command surface, cyan structural lines, amber warning, red critical, and green resolved semantics;
- existing SafeLab Sentinel brand block, operational clock pattern, area selector, Lucide icons, marker style, floor-plan perspective, and compact 5-7 px control radii;
- existing typography scale and stable-width operational timers;
- existing Digital Twin floor-plan image, polygons, sensor positions, asset positions, risk field, and configured exit guidance.

New UI is limited to:

- a compact replay-status block in the existing top bar;
- a bottom timeline that visually belongs to the current sensor strip;
- a replay evidence mode for the existing right command rail;
- play/pause, restart, speed, and event-step icon controls with tooltips.

The floor plan remains the dominant element. There are no nested decorative cards, full-screen gradients, canvas shake, orbiting camera, persistent zoom, particle effects, or unrelated charts.

## 6. Desktop Composition

```text
+------------------------------------------------------------------+
| SAFELAB / MAIN LAB    REPLAY / ALT-0241    00:42 / 02:15    EXIT |
+--------------------------------------------+---------------------+
|                                            | EVIDENCE AT 00:42   |
| EXISTING 2.5D DIGITAL TWIN                 | Reading / Threshold |
| recorded zone, sensors, assets and route   | Health / Alert ID   |
|                                            | Delivery / Response |
|                                            | Why was it triggered|
+--------------------------------------------+---------------------+
| PLAY | T-30s | TRIGGER | SENT | ACKNOWLEDGED | RESOLVED | 1x     |
+------------------------------------------------------------------+
```

At 1920x1080 and 1440x900, the plan, evidence rail, and full timeline must be visible without page scrolling. At 1024x768, the timeline may wrap to a second fixed row and secondary notification details may collapse, but the plan, selected evidence, and primary controls remain visible.

## 7. Replay Data Contract

The alert remains the incident authority. The replay response derives an ordered sequence from existing records and does not modify them.

Required envelope:

- alert ID, type, severity, source, status, area, zone, sensor, and lifecycle timestamps;
- threshold snapshot and retained trigger reading;
- sensor health events and heartbeats within the replay window;
- sensor readings from 30 seconds before trigger through resolution, or through a bounded post-trigger window when unresolved;
- affected-asset snapshot and inventory context label;
- notification-log channel, status, attempt time, and failure reason where permitted;
- acknowledgement actor and time;
- resolution time and remarks;
- published floor plan, zones, sensor positions, asset positions, and configured exit guidance.

All timestamps are returned in an unambiguous machine format and formatted using the application's operational timezone in Web and Mobile.

## 8. Event Construction

Build one ordered list of factual replay events:

| Event | Source | Required behavior |
| --- | --- | --- |
| Pre-trigger evidence | latest retained reading at or before trigger minus 30 seconds | Show available values; label absent values as unavailable |
| Trigger | alert and threshold snapshot | Focus incident zone and show exact trigger evidence |
| Notification attempt/result | notification logs | Show channel, status, and recorded timestamp |
| Sensor-health change | sensor health events | Change marker state without rewriting alert evidence |
| Acknowledgement | alert receipt/acknowledgement | Show actor and elapsed response time |
| Resolution | alert lifecycle | Show resolution time and retained remarks |

Events with identical timestamps use a deterministic secondary order: trigger, notification, health, acknowledgement, resolution. Reading samples update metrics between lifecycle markers but do not create labelled markers for every record.

If only trigger evidence exists, replay remains available as a short event sequence and explicitly states that continuous pre-incident samples were not retained.

## 9. Playback Behavior

- Default position is the beginning of the replay window.
- Default speed is `1x`; supported speeds are `0.5x`, `1x`, and `2x`.
- Play advances a client-side replay clock; it never changes backend records.
- Pause freezes the current view.
- Restart returns to the beginning.
- Previous/next event controls jump between labelled factual events.
- Dragging the scrubber selects the latest event and reading at or before that position.
- Reaching the end pauses on the final retained state.
- A `Return to live` command exits replay and fetches current Digital Twin state.

The client may interpolate only the position of the timeline scrubber. Sensor values, event states, and timestamps are never interpolated or invented.

## 10. Digital Twin Synchronization

At each replay position:

- render the floor plan and markers using existing coordinates;
- apply the recorded sensor-health state when available;
- highlight the incident zone from trigger onward;
- retain critical treatment after acknowledgement while showing `Response in Progress` in the rail;
- display configured exit guidance only when it existed in the selected plan configuration;
- highlight alert-time affected assets from the snapshot;
- show resolved treatment at the resolution marker.

The replay does not alter live sensor status, alert status, floor-plan records, or asset records.

## 11. Evidence Rail

The right rail follows the current command-rail density and order:

1. selected replay timestamp and lifecycle state;
2. temperature, smoke, and flame values where retained;
3. retained threshold values and exact comparison;
4. sensor health and last retained heartbeat;
5. alert ID, source, area, zone, and node;
6. notification delivery evidence;
7. acknowledgement and resolution evidence;
8. affected assets and inventory context.

`Why was this alert triggered?` is a deterministic explanation assembled from threshold snapshot and trigger evidence. It must not call Gemini or generate unsupported causal claims. Example:

> Alert ALT-0241 was triggered because Sensor NODE-001 recorded 48.0 C, exceeding the retained 45.0 C threshold, with smoke at 510 and flame detected.

If evidence is incomplete, the explanation names the available trigger condition and states which evidence was not retained.

## 12. Mobile Companion

Flutter does not reproduce the desktop theatre. Alert detail adds a compact `Incident timeline` containing trigger, notification, acknowledgement, and resolution entries, plus the same Alert ID and source label.

- Selecting an entry reveals its retained evidence.
- A `View Digital Twin replay` link is shown only when the configured backend URL is reachable.
- The mobile screen preserves current app navigation, typography, spacing, status colors, and alert-sound behavior.
- Playback controls and 2.5D animation remain desktop-only for this increment.

## 13. Permissions and Audit

- Users who can view the selected alert and published area may view replay.
- Replay controls are read-only and require no management permission.
- Existing acknowledgement and resolution commands remain separate lifecycle actions with their existing permissions and confirmations.
- Opening, pausing, or scrubbing replay does not create activity-log noise.
- Exporting evidence, if added later, is outside this increment and requires its own audited action.

## 14. Failure States

- **No published plan:** show evidence and timeline without the map; provide the existing plan-configuration guidance to administrators.
- **No incident zone:** show sensor evidence and state `Incident zone was not configured`.
- **No pre-trigger readings:** start at trigger and state `Pre-trigger samples unavailable`.
- **No notification logs:** omit delivery rows and state `No retained delivery evidence`.
- **No acknowledgement/resolution:** end at the latest factual state.
- **Deleted or unavailable actor:** show `Former or unavailable user` without exposing restricted profile data.
- **Network interruption during playback:** retain the already loaded replay and show `Offline replay copy`; returning to live requires reconnection.
- **Malformed event timestamp:** omit the malformed event, record a server diagnostic, and do not reorder it by guesswork.

## 15. Accessibility and Motion

- Play/pause, restart, event step, speed, and scrubber are keyboard accessible.
- Timeline markers expose event name and timestamp to assistive technology.
- Status uses text and icon in addition to color.
- `prefers-reduced-motion` removes zone pulse, route drawing, and evidence transitions while preserving state changes.
- Playback never shakes, translates, rotates, or continuously zooms the floor-plan canvas.
- Pausing is always available and animation stops when the browser tab is not visible.

## 16. Technical Boundaries

Suggested responsibilities:

- `IncidentReplayService`: authorization-safe replay envelope and deterministic event construction;
- `DigitalTwinController`: read-only endpoint for a selected alert replay;
- `AreaDigitalTwin`: route/query selection and existing area/plan context;
- Blade partial: replay controls, timeline, and evidence-rail mode;
- focused JavaScript module: replay clock, scrubber, event stepping, and view synchronization;
- existing CSS file: shared command-centre tokens plus narrowly scoped replay selectors;
- Flutter alert detail: compact event list using the shared response fields.

No new JavaScript framework, charting library, WebSocket transport, or replay-specific database table is required. Initial playback loads one bounded response and runs locally in the browser.

## 17. Verification

### Automated

- authorization tests permit qualified viewers and reject unrelated users;
- replay response uses the requested alert, area, floor plan, and authoritative lifecycle records;
- event ordering is deterministic for equal timestamps;
- physical and simulation incidents differ only by source label and their retained evidence;
- missing plan, zone, readings, notifications, acknowledgement, and resolution return explicit states;
- replay requests never modify alert, reading, notification, asset, or audit records;
- existing Laravel, Livewire, API, Digital Twin, simulator, audit, notification, and Flutter tests remain green;
- Flutter timeline model and screen tests cover source labels and missing evidence.

### Visual and interaction

- compare replay with the existing Command Centre at 1920x1080, 1440x900, and 1024x768;
- confirm typography, colors, radii, icons, top bar, floor-plan perspective, rail density, and state semantics remain consistent;
- confirm no blank stage, overlap, clipping, text overflow, marker drift, canvas shake, or continuous movement;
- verify play, pause, restart, event stepping, speed, scrubber, fullscreen, Escape, and return-to-live behavior;
- verify reduced-motion behavior;
- run a Demo Simulator incident and confirm replay shows the same Alert ID, source, trigger evidence, notification outcome, acknowledgement, and resolution as the database;
- confirm Mobile shows the same event identity and ordering.

## 18. Delivery Order

1. Read-only replay service and endpoint with event-order tests.
2. Replay entry points and route/query selection.
3. Timeline shell using existing Command Centre UI tokens.
4. Digital Twin and evidence-rail synchronization.
5. Playback controls, reduced motion, and failure states.
6. Compact Flutter incident timeline.
7. Full regression and multi-viewport visual verification.
8. Optional offline MP4 capture only after the working feature is verified.

## 19. Acceptance Criteria

- **AC-01:** A retained incident can be opened from alert history and the matching Digital Twin.
- **AC-02:** Replay begins with available pre-trigger evidence and ends at the latest retained lifecycle state.
- **AC-03:** Every displayed value, state, actor, and timestamp maps to retained system evidence.
- **AC-04:** The timeline controls are read-only and never change live incident records.
- **AC-05:** The map, evidence rail, and event timeline remain synchronized while playing and scrubbing.
- **AC-06:** Replay is clearly distinguished from live monitoring and simulation is clearly labelled.
- **AC-07:** The implementation visually matches the existing Incident Command Centre rather than the light concept illustration.
- **AC-08:** Missing evidence is stated explicitly and never fabricated.
- **AC-09:** Flutter shows the same Alert ID and compact lifecycle sequence without duplicating the desktop theatre.
- **AC-10:** Existing Laravel, Web, Digital Twin, simulator, notification, and Flutter behavior remains operational.

## 20. Reference Artifact

The generated concept image is a communication reference only:

- `C:/Users/User/.codex/generated_images/019f20a3-c118-7690-b10e-3cc039dc888d/exec-db713e4b-f776-4a1d-87d5-35ed28916c72.png`

Its information hierarchy is approved. Its light color palette and standalone visual styling are not implementation requirements; Section 5 is authoritative for UI consistency.

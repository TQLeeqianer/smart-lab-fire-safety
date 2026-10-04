# SmartLab Safety Drill Studio Design

> 中文审阅主版本：[`2026-10-04-safety-drill-studio-design-zh-CN.md`](./2026-10-04-safety-drill-studio-design-zh-CN.md)

**Date:** 2026-10-04

**Status:** Proposed for implementation planning

**Scope:** Web administration portal, Laravel API/domain, Flutter mobile app, and Incident Replay integration

## 1. Purpose

SmartLab Safety Drill Studio turns the existing 2.5D Digital Twin and simulation workflow into a complete, judge-visible training demonstration. It combines two approved ideas:

1. **Emergency Drill Director:** a supervised, simulation-only drill with assigned response tasks, a mobile responder workflow, evidence-backed scoring, and replay.
2. **Guided Digital Twin Builder (C3):** a five-step flow for uploading a floor plan, marking zones and exits, positioning sensors and assets, checking readiness, and publishing the twin.

The feature must look and behave like an extension of the existing SmartLab Command Centre. It must not imply that physical IoT commissioning, computer-vision scanning, or certified emergency training has been completed.

## 2. Approved Product Story

The competition demonstration follows one continuous story:

1. An administrator opens the guided builder for Main Laboratory.
2. The administrator confirms a floor plan, marks monitored zones and an exit, and places sensors and assets.
3. The readiness check identifies any missing or unsafe configuration and only allows a ready plan to be published.
4. From the Command Centre, the administrator starts one of four simulation drills.
5. The existing simulation pipeline creates a traceable simulated alert rather than a separate fake incident record.
6. The Digital Twin highlights the affected zone, while a mission board shows assigned response tasks and live progress.
7. A duty responder uses the Flutter application to update assigned tasks.
8. When required tasks are resolved, the system produces an evidence scorecard and clearly labelled 100-point **Demo Rating**.
9. The completed drill can be opened in Incident Replay Theatre with the same alert and task evidence.

This story demonstrates planning, detection, coordination, evidence, and review without claiming that the physical sensor hardware is already commissioned.

## 3. Scope Boundaries

### 3.1 In scope

- A guided five-step Twin Builder using the current area, floor plan, zone, sensor, and asset models.
- Readiness validation before a plan is published.
- Four simulation drill templates: High Temperature, High Smoke, Flame Detected, and Sensor Offline.
- A drill lifecycle, task assignment, task status history, notes, and outcome evidence.
- A Command Centre drill presentation using the existing `cc-*` visual language.
- A Flutter responder view for assigned tasks.
- A versioned evidence scorecard and 100-point Demo Rating.
- Incident Replay integration using the existing alert as the incident authority.
- Role-based access and mutation audit logs.
- Useful local demonstration behavior when Telegram or the public internet is unavailable.

### 3.2 Explicit non-goals

- Real camera scanning, computer vision, automatic floor-plan recognition, or automatic 3D reconstruction.
- Physical Mini Lab hardware commissioning or physical sensor calibration.
- Predictive fire modeling, evacuation simulation, or AI-generated safety decisions.
- A certified safety-training result, employee appraisal, compliance grade, or real-world performance ranking.
- Augmented reality, WebXR, voice control, or a separate 3D engine.
- Replacing the existing Digital Twin, alert lifecycle, notification system, or Incident Replay Theatre.

The builder may display a disabled **Camera Scan - Future Enhancement** control, but it must not open the device camera, upload video, or suggest that scanning is available.

## 4. Design Principles

1. **One source of incident truth.** A drill uses an existing `AlertEvent`; it does not create a second incident model.
2. **Simulation is unmistakable.** Every drill surface shows `DRILL`, `SIMULATION`, the drill reference, and the linked alert reference.
3. **Evidence before animation.** Visual effects support the workflow but never replace task, alert, notification, or timing evidence.
4. **Safe wording only.** Tasks never instruct a responder to enter a fire area or fight a fire.
5. **Deterministic scoring.** A judge can see where every point came from and why points were not awarded.
6. **Progressive disclosure.** The 2.5D Twin remains dominant; detail opens only when selected.
7. **Reuse existing systems.** The implementation extends current area, simulator, alert, audit, permission, notification, and replay services.

## 5. System Architecture

The feature is split into five focused units:

| Unit | Responsibility | Main dependencies |
|---|---|---|
| Twin Readiness | Evaluate whether a floor plan can be published and used for a drill | Area, FloorPlan, FloorPlanZone, SensorNode, Asset |
| Drill Orchestration | Create, start, progress, complete, or cancel a drill | DemoSimulationService, AlertEvent, task service, audit service |
| Drill Tasking | Assign tasks, enforce state transitions, and retain task history | Users, roles, duty roster, task event records |
| Drill Scoring | Produce a versioned score snapshot from stored evidence | Alert lifecycle, notification logs, task events, drill outcome |
| Drill Presentation | Render the web command view, Flutter responder view, scorecard, and replay events | Existing Command Centre, mobile API, IncidentReplayService |

The web and Flutter clients call Laravel. Laravel remains the only authority for readiness, task transitions, score calculation, and completion. Clients may display cached data but do not calculate an authoritative score.

## 6. Guided Digital Twin Builder

### 6.1 Entry and layout

The administrator enters the builder from an area row or from the existing Digital Twin page through **Build Twin**. The recommended route is:

`/admin/areas/{area}/twin/builder`

The builder reuses the same plan canvas, zone geometry, markers, typography, and colors as the existing Twin. It adds a compact step rail and a contextual inspector. It does not introduce a visually unrelated design system.

### 6.2 Five steps

#### Step 1: Floor plan

- Upload a supported floor-plan image or confirm the existing plan.
- Store the image through the existing floor-plan storage path.
- Show file name, dimensions when available, and replacement warning.
- Replacing a plan that already has coordinates requires explicit confirmation because existing zone and marker positions may no longer align.

#### Step 2: Zones and exits

- Draw or edit polygon zones using the existing normalized coordinates.
- Require a zone name and zone type.
- Supported types are `Operational`, `Hazard`, and `Exit`.
- At least one `Exit` zone is required for drill readiness.
- Existing zones default to `Operational` during migration; no existing zone is deleted.

#### Step 3: Sensors

- Show all sensors assigned to the area.
- Drag each sensor to a zone and a normalized plan position.
- Clearly distinguish positioned, unpositioned, active, and inactive sensors.
- A monitored `Operational` or `Hazard` zone must contain at least one positioned sensor.

#### Step 4: Assets

- Show assets assigned to the area and their asset type.
- Drag each asset to a zone and a normalized plan position.
- Allow assets to remain unpositioned while drafting, but block publishing while any active area asset is unpositioned.

#### Step 5: Readiness and publish

- Present a checklist grouped into Plan, Zones, Sensors, Assets, and Safety.
- Each failed item links back to the relevant step and highlights the record that needs attention.
- Publish is enabled only when all mandatory checks pass.
- Successful publishing records actor, timestamp, plan version, and readiness result in the audit log.

### 6.3 Readiness rules

A plan is drill-ready only when all of the following are true:

1. A floor-plan image exists.
2. At least one zone exists.
3. At least one zone is typed `Exit`.
4. Every active area sensor is assigned to a zone and has a valid normalized position.
5. Every monitored `Operational` or `Hazard` zone has at least one positioned sensor.
6. Every active area asset is assigned to a zone and has a valid normalized position.
7. All zone polygons and marker coordinates remain within the normalized plan bounds.

The same readiness service is used by the builder, publish action, drill start action, and API. This prevents a green user interface from disagreeing with server-side behavior.

### 6.4 Scan presentation

After a saved plan opens, the canvas may use a short staged reveal: plan, zone boundaries, sensor markers, then asset markers. The effect lasts no more than 900 milliseconds, runs only once per entry, and becomes an instant reveal when reduced-motion is enabled. It is a presentation effect, not a scan claim.

The disabled **Camera Scan - Future Enhancement** control explains that a future phase may use a camera-assisted workflow to derive a draft layout, which would still require administrator verification before publication.

## 7. Drill Templates

Every template creates an ordered set of safe training tasks. Administrators can assign eligible responders but cannot edit the template into unsafe instructions during this phase.

### 7.1 High Temperature

1. Acknowledge the simulated alert.
2. Confirm the duty responder assignment.
3. Confirm that access to the affected area is restricted and personnel status is checked from a safe location.
4. Review the triggering reading, configured threshold, affected zone, and nearby assets remotely.
5. Record observations, actions taken, and the training outcome.

### 7.2 High Smoke

1. Acknowledge the simulated alert.
2. Notify or confirm the responsible duty personnel.
3. Confirm evacuation and personnel accountability status from a safe location.
4. Review the affected zone, smoke evidence, and exposed assets remotely.
5. Record observations, actions taken, and the training outcome.

### 7.3 Flame Detected

1. Acknowledge the simulated alert.
2. Trigger the training emergency communication and confirm evacuation status.
3. Confirm that personnel remain outside the detected risk area.
4. Review the affected zone, exposed assets, and available exit guidance remotely.
5. Record handover details and the training outcome.

### 7.4 Sensor Offline

1. Acknowledge the simulated offline alert.
2. Confirm redundant monitoring or a manual watch only when it can be performed safely.
3. Review the last heartbeat, last valid reading, and maintenance history.
4. Create or associate a maintenance ticket.
5. Record whether monitoring was restored or escalated and document the outcome.

The Sensor Offline scenario never changes a physical node's real health state. It produces simulation-labelled evidence linked to the drill.

## 8. Drill Domain Model

### 8.1 `safety_drills`

Stores the drill identity and immutable context needed for audit and scoring:

- `id`
- `reference` such as `DRL-0001`
- `area_id`
- `floor_plan_id`
- `alert_event_id` nullable while Draft, required from Running onward
- `scenario` (`high_temperature`, `high_smoke`, `flame_detected`, `sensor_offline`)
- `status` (`Draft`, `Ready`, `Running`, `Completed`, `Cancelled`)
- `source` fixed to `simulation`
- scenario inputs and threshold snapshot as JSON
- scoring profile version and target snapshot
- completion outcome and resolution remarks
- scorecard snapshot and total Demo Rating after completion
- creator, starter, completer, cancellation actor, and timestamps

### 8.2 `safety_drill_tasks`

Stores the current state of each instantiated template task:

- `safety_drill_id`
- sequence and stable task code
- title and safety note snapshot
- required flag
- assigned responder
- status: `Pending`, `Assigned`, `In Progress`, `Completed`, `Skipped`, or `Unable to Complete`
- assignment, start, and completion timestamps
- outcome note

`Skipped` and `Unable to Complete` require a non-empty note. They are terminal states but do not earn required-task completion points.

### 8.3 `safety_drill_task_events`

An append-only history records every task transition:

- task and drill identifiers
- previous and new status
- actor
- event timestamp
- note snapshot

This history is required for audit, score evidence, and Incident Replay. It does not duplicate alerts or notification logs.

### 8.4 Existing model extensions

- `floor_plan_zones` receives a backward-compatible `zone_type` with default `Operational`.
- `AlertEvent` gains a one-to-one optional relationship to a drill.
- Existing notification, acknowledgement, alert lifecycle, asset snapshot, and activity-log records remain authoritative evidence.

## 9. Lifecycle and State Rules

### 9.1 Drill lifecycle

`Draft -> Ready -> Running -> Completed`

`Draft`, `Ready`, or `Running` may move to `Cancelled` with a required reason. Completed and Cancelled drills are immutable except for administrative annotations that are separately audited.

- `Draft`: scenario and responders may be prepared.
- `Ready`: server readiness passed and every required task has an eligible assignee.
- `Running`: the simulation alert exists and task updates are accepted.
- `Completed`: all required tasks are terminal and resolution evidence is present.
- `Cancelled`: no further task mutation is accepted.

Only one drill may be `Running` for an area at a time. This keeps the shared Twin, alert banner, and duty response evidence unambiguous.

### 9.2 Task transitions

Allowed transitions are deliberately small:

- `Pending -> Assigned`
- `Assigned -> In Progress`
- `Assigned -> Skipped`
- `Assigned -> Unable to Complete`
- `In Progress -> Completed`
- `In Progress -> Skipped`
- `In Progress -> Unable to Complete`

Reassignment is allowed while a task is `Assigned`; it creates an audit and task-event record. A task cannot return to an earlier state after work starts. Correction after an accidental terminal update requires an administrator annotation rather than rewriting history.

### 9.3 Starting a drill

Starting is one server transaction where practical:

1. Re-run Twin readiness.
2. Confirm no other drill is Running for the area.
3. Snapshot the plan, scenario, targets, rubric version, and assignments.
4. Create the simulated reading or offline event through the simulation service.
5. Create the simulation-labelled `AlertEvent` and normal delivery attempts.
6. Link the alert to the drill.
7. Set the drill to Running and write audit evidence.

If alert creation fails, the drill remains Ready and no partial Running drill is shown.

## 10. Command Centre Experience

### 10.1 Start flow

Users with drill-management permission select **Start Drill**, then choose:

- scenario template
- target area and published floor plan
- target sensor when the scenario requires one
- eligible responders for required tasks
- target acknowledgement and response-start times

The confirmation screen states that this creates simulation data and may attempt configured push or Telegram delivery.

### 10.2 Running layout

The running view retains the existing Command Centre shell:

- **Top status bar:** `DRILL`, `SIMULATION`, `DRL-xxxx`, `ALT-xxxx`, scenario, elapsed time, and notification delivery state.
- **Main stage:** the existing 2.5D Digital Twin with the affected zone and selected sensor highlighted.
- **Right mission rail:** ordered task list with assignee, status, timestamp, and note indicator.
- **Bottom progress strip:** acknowledge time, response-start time, required-task progress, delivery state, and resolution state.

Selecting a task opens its detail in the rail; it does not cover the Twin. A visible **End Drill** action opens the resolution form only when all required tasks are terminal.

### 10.3 Completion and scorecard

After completion, the live mission rail becomes an evidence scorecard. The scorecard is also available as a stable drill-detail page and from Incident Replay.

## 11. Flutter Responder Experience

The mobile Operations area gains a **Safety Drills** destination rather than another home-page card. It contains:

- an active assigned-drill banner when the user has work
- a compact list of assigned tasks
- drill and alert references, area, scenario, elapsed time, and simulation label
- task detail with safety note and status controls
- required notes for `Skipped` and `Unable to Complete`
- a read-only completion summary

Responders can update only tasks assigned to them. Drill managers may update any task through the web portal. The Flutter app does not expose the Twin Builder or calculate scores locally.

Opening a relevant push notification deep-links to the active drill task list after authentication and permission checks. The normal alert view remains available and links back to the drill when one exists.

## 12. Evidence Scorecard and Demo Rating

### 12.1 Label and intent

The total is always named **Demo Rating** and accompanied by:

> Training demonstration score only. Not a safety certification or employee performance grade.

The result is stored as a completion snapshot so later configuration changes cannot alter historical results.

### 12.2 Fixed 100-point rubric

| Dimension | Points | Award rule | Evidence |
|---|---:|---|---|
| Alert acknowledgement | 25 | 25 when acknowledged within the snapshotted target; otherwise 0 | Alert acknowledgement timestamp |
| Response started | 20 | 20 when at least one required task reaches `In Progress` within the snapshotted target; otherwise 0 | First qualifying task event |
| Required tasks | 35 | `35 x completed required tasks / total required tasks`, rounded to nearest whole point | Task records and events |
| Notification delivery | 10 | 10 when at least one configured drill notification is recorded as sent; otherwise 0 | Existing notification log |
| Resolution evidence | 10 | 10 when a final outcome and non-empty resolution remarks are saved; otherwise 0 | Drill completion record |

Missing evidence earns zero for that dimension. The scorecard shows target, actual result, points earned, evidence reference, and any gap. There is no hidden partial credit.

### 12.3 Configurable training profile

Weights and formula are fixed for this approved phase. Administrators with settings permission may configure only training targets, initially:

- acknowledgement target: 60 seconds
- response-start target: 120 seconds

The active profile is stored through the existing system-setting mechanism with a version number. Every started drill snapshots the version and target values.

## 13. Incident Replay Integration

Incident Replay remains the read-only historical viewer. When an alert is linked to a drill, `IncidentReplayService` adds drill evidence to the existing timeline:

- drill started
- task assigned or reassigned
- task started
- task completed, skipped, or unable to complete
- drill completed or cancelled
- Demo Rating generated

The replay continues to obtain sensor readings, alert lifecycle events, notifications, acknowledgements, and asset exposure from their current sources. Drill events are appended chronologically and visually labelled as training events. The replay page links to the scorecard snapshot but never recalculates it.

## 14. Permissions and Audit

Three focused permissions are added:

- `drill.view`: view drill lists, details, scorecards, and replay links.
- `drill.respond`: view assigned mobile tasks and update their status.
- `drill.manage`: create, assign, start, complete, or cancel drills.

Twin editing and publishing continue to use the existing area/floor-plan management permission. Training-target edits use the existing settings-management permission. Super Admin automatically receives all current and future permissions according to the existing role model.

Audited mutations include:

- builder zone type and marker changes
- plan publication and readiness result
- drill creation, assignment, start, completion, and cancellation
- every task transition and note
- training-target changes

Ordinary page views and refreshes are not logged as audit actions.

## 15. Failure and Offline Behavior

- **Telegram or push fails:** the drill continues, the delivery dimension earns zero unless another configured delivery succeeds, and the exact failure remains visible in notification evidence.
- **No internet but local Laravel is reachable:** the full local web and mobile-network demonstration remains usable; only external delivery is degraded.
- **Client loses the Laravel connection after loading:** the last loaded Twin and task state remain visible with an Offline banner. Mutating controls are disabled until reconnection; this phase does not add an offline write queue.
- **Responder becomes inactive:** assigned unfinished tasks are flagged for reassignment; starting is blocked if an assignee is inactive.
- **Plan becomes unready before start:** server validation blocks start and returns the readiness failures.
- **Concurrent task update:** optimistic concurrency rejects a stale transition and refreshes the task rather than silently overwriting evidence.
- **Score generation fails:** completion is rolled back or remains pending; the system never presents an unverified total.

## 16. Visual and Interaction Requirements

- Reuse existing `cc-*` colors, typography, line weights, status chips, and motion language.
- Keep the Twin full-width and visually dominant; no decorative nested card layout.
- Use icons for actions and text only where the action would otherwise be ambiguous.
- Respect reduced-motion preferences and provide an instant state for all reveals.
- Never use flashing animation for the simulated emergency state. Affected zones may pulse slowly with a static fallback.
- All statuses must be distinguishable by text and icon, not color alone.
- Desktop must remain usable at 1280 x 720; Flutter must remain usable on common narrow Android widths without horizontal overflow.
- Every screen must visibly distinguish training data from live data.

## 17. API and Service Boundaries

The implementation plan should preserve these interfaces even if exact class names follow repository conventions:

- `TwinReadinessService::evaluate(area, plan)` returns grouped checks and `is_ready`.
- `SafetyDrillService::create(...)`, `start(...)`, `complete(...)`, and `cancel(...)` own lifecycle transitions.
- `SafetyDrillTaskService::assign(...)` and `transition(...)` own task rules and event history.
- `SafetyDrillScoreService::calculate(drill)` returns dimension evidence and the total snapshot.
- `DemoSimulationService` is extended or wrapped to generate each simulation scenario without altering physical-node truth.
- `IncidentReplayService` reads linked drill task events when present.

API resources return simulation labels, references, permissions, and server timestamps explicitly. The Flutter app must not infer permissions from role names or infer task authority from locally cached data.

## 18. Verification Strategy

### 18.1 Backend feature tests

- Readiness passes and fails for each mandatory rule.
- Publishing and drill start use the same readiness result.
- Each scenario creates the correct simulation-labelled alert and safe task set.
- Only one Running drill is allowed per area.
- All valid and invalid lifecycle transitions are covered.
- Assignment and responder authorization are enforced.
- Skipped and unable states require notes.
- Every rubric dimension is tested at its boundary and missing evidence earns zero.
- Score snapshots remain unchanged after training-target settings change.
- Notification failure does not abort a drill.
- Drill task events appear in replay in timestamp order.
- Relevant mutations create activity-log evidence.

### 18.2 Web tests

- Builder step navigation and server-side publish blocking.
- Camera Scan remains disabled and clearly labelled Future Enhancement.
- Command Centre drill start, running state, completion, and scorecard rendering.
- Simulation labels and evidence references remain visible.
- Permission gates hide or reject unauthorized actions.

### 18.3 Flutter tests

- Assigned-drill banner and task list rendering.
- Allowed task transition controls by permission and assignee.
- Required note validation.
- Deep link from drill notification after authentication.
- Offline banner and disabled mutation controls.
- Narrow-viewport and text-overflow checks.

### 18.4 Visual verification

- Desktop screenshots at 1440 x 900 and 1280 x 720.
- Mobile screenshots at representative narrow and standard Android sizes.
- Reduced-motion behavior.
- No overlap among Twin controls, mission rail, bottom evidence strip, dialogs, or mobile task controls.

## 19. Delivery Order

Implementation should proceed in dependency order:

1. Schema, models, permissions, and readiness service.
2. Builder flow and publication gating.
3. Drill templates, orchestration, task history, and API resources.
4. Command Centre drill presentation.
5. Flutter responder workflow.
6. Scorecard snapshot and completion flow.
7. Incident Replay integration.
8. Full verification and visual QA.

This order keeps each stage testable and avoids building presentation surfaces before their evidence model exists.

## 20. Acceptance Criteria Mapping

| ID | Acceptance criterion |
|---|---|
| AC-01 | Area Digital Twin provides a five-step guided builder: Plan, Zones/Exit, Sensors, Assets, Readiness/Publish. |
| AC-02 | Readiness blocks publishing and drill start when mandatory plan, zone, exit, sensor, asset, or coordinate checks fail. |
| AC-03 | Camera Scan is displayed only as a clearly disabled Future Enhancement; no camera/CV behavior is implemented. |
| AC-04 | Four drill templates exist: High Temperature, High Smoke, Flame Detected, and Sensor Offline. |
| AC-05 | Every drill and related alert is visibly and structurally labelled simulation/training data. |
| AC-06 | Starting a drill uses the existing simulation and alert lifecycle rather than a duplicate incident store. |
| AC-07 | Drill tasks use the approved six statuses and retain append-only transition history. |
| AC-08 | Task templates use safe remote-verification and accountability wording without directing entry into a hazard area. |
| AC-09 | Only one Running drill can exist per area. |
| AC-10 | Command Centre shows the Twin, affected zone, mission tasks, timing, delivery state, and resolution progress together. |
| AC-11 | Flutter responders can view and update only their assigned tasks, including required notes for skipped/unable outcomes. |
| AC-12 | The fixed rubric awards 25/20/35/10/10 points from stored evidence and totals exactly 100. |
| AC-13 | Scorecards show target, actual, points, evidence, and gap, and are labelled Demo Rating rather than certification. |
| AC-14 | Training timing targets are configurable, versioned, and snapshotted at drill start; rubric weights remain fixed. |
| AC-15 | Completed drills and task events appear in Incident Replay without changing existing alert evidence sources. |
| AC-16 | Drill actions are permission-controlled and mutations are audited without logging ordinary views. |
| AC-17 | External notification failure does not block the local drill; its score and evidence accurately show the failure. |
| AC-18 | The verified end-to-end path is Builder -> Publish -> Start Drill -> Mobile Task Response -> Scorecard -> Replay. |

## 21. Completion Definition

The feature is complete only when a fresh local database can run the following path successfully with automated coverage and visual evidence:

1. Build and publish a ready Main Laboratory Twin.
2. Start each of the four drill templates and verify its simulation-labelled alert.
3. Complete at least one representative drill through the Flutter responder flow.
4. Produce a deterministic evidence scorecard using the fixed 100-point rubric.
5. Open the linked Incident Replay and see the alert, notification, task, resolution, and score evidence in chronological order.

Passing isolated screens or creating an attractive Twin without this full evidence path does not satisfy the approved contract.

# Fire Command Station Design

## Goal

Replace the administrator incident workspace with a vertically scrollable Fire Command Station sub-agent workspace. Each agent has a complete, tappable 2.5D isometric pixel-art scene that makes the current incident response visible and actionable without replacing the existing Laravel incident data model.

## Experience

The screen uses the existing SafeLab red, white, charcoal, and muted neutral palette. It is original pixel-inspired artwork rather than a copied image asset. A wide station scene is shown inside a pannable viewport on phones and desktop browsers. A compact status strip above the scene identifies the active alert and provides refresh.

The page starts with a compact critical-alert panel and contains six labelled, tappable sub-agent cards:

| Zone | Live source | Opened action |
| --- | --- | --- |
| Incident Command | Alert type, severity, status | Alert details and acknowledgement route |
| Sensor Wall | Node code and location | Sensor management route |
| Asset Assessment | Affected assets | Asset inventory route |
| Duty Dispatch | Roster assignment | Duty roster route |
| Telegram Relay | Notification statuses | Alert details and delivery records |
| Report Desk | Remarks and acknowledgement state | Alert details for incident remarks |

Each card contains an original 2.5D isometric room with a back wall, diamond floor, desk or station equipment, layered shadows, and a simplified pixel-style figure. The complete scene is shown inside a fixed aspect ratio panel, so no scene is cut off. With an active incident, the figure pose and status marker reflect attention, processing, completed, or waiting. Movement is intentionally subtle: a two-frame idle or working bob rather than free pathfinding.

## Data Flow

`IncidentResponseWorkspaceScreen` continues to load the newest open `AlertEvent` and the duty rosters through the existing services. A pure mapper derives six `CommandStationZoneState` values from that response. The map renderer receives only the derived state. Tapping a zone invokes its route callback, and does not change any incident data. Refresh reloads the existing services and recomputes every zone.

## Architecture

- `command_station_state.dart`: immutable state type, zone identifiers, and mapper from `AlertEvent` plus `List<DutyRoster>`.
- `fire_command_station.dart`: vertical collection of agent cards, card hit targets, and detail callbacks.
- `fire_command_station_painter.dart`: original 2.5D isometric room painter with per-agent equipment and status visuals; no external game engine or copied source artwork.
- `incident_response_workspace_screen.dart`: loading/error/empty states, API orchestration, compact alert header, and navigation callback handling.

## Interaction and Responsive Rules

- Each agent scene has a fixed 16:9 aspect ratio and uses the full card width.
- The page uses one normal vertical scroll view on phone and desktop; no map pan or zoom interaction exists.
- Each card and its `View details` command is at least 44 logical pixels high.
- Selecting a card opens a bottom sheet with its current state, live details, and one clearly labelled action.
- A long press is not required. Every zone must be usable with a single tap/click.

## Error and Empty States

- Existing loading and error UI remain unchanged.
- When no alert is open, the map is shown in standby mode with an explicit `No active incident` message; the map itself has no alert action targets.
- Missing affected assets, roster, notifications, or remarks are mapped to `Waiting` or `Attention required` and remain selectable.

## Testing

- Unit tests verify the mapper covers New, Acknowledged, and missing workflow data.
- Widget tests verify six zones render for an active alert, each zone opens its expected sheet action, and standby mode is shown without an open alert.
- Existing workspace tests are updated to preserve loading, failure, and mobile layout coverage.

## Constraints

- Use Flutter SDK widgets, `CustomPainter`, and `AnimationController`; add no new runtime package.
- Keep all existing Laravel API routes and response models unchanged.
- Keep UI copy in English; development guides and plans remain Chinese where applicable.
- Reuse the existing SafeLab visual language; avoid game scoring, free-roaming controls, or simulated actions that would imply data changed when it did not.

# Incident Response Workspace Design

## Purpose

Add an administrator-only visual workspace that explains how an active fire-safety incident moves through the existing system. It is a deterministic visualization of current Laravel data, not an LLM system and not a replacement for human acknowledgement.

## Scope

The workspace is available from the administrator `Admin` menu. It loads the newest open alert and its existing detail relations, then displays six status cards:

1. Alert Coordinator: alert type, severity, and current alert status.
2. Sensor Analyst: node code, location, and triggered safety condition.
3. Asset Impact: affected asset count and names from the alert's sensor node.
4. Duty Roster: the assigned roster entry for the alert date, or a clear no-match state.
5. Notification: Telegram delivery statuses from `notification_logs`.
6. Incident Report: acknowledgement/remarks state and whether the existing report export can be used.

The cards are a responsive workflow grid: one column on a phone and up to three columns on a wide display. Each card has one of `Waiting`, `Processing`, `Completed`, or `Attention required` and concise data from the current incident. A refresh action reloads the workspace from the API.

## Data and Behaviour

The Flutter workspace reuses `AlertService.fetchAlerts`, `AlertService.fetchAlert`, and `DutyRosterService.fetchRosters`. No database migration, API route, background job, LLM prompt, or external AI provider is added.

If there is no open alert, the workspace shows a neutral empty state. If a request fails, it shows an error and a retry control. Acknowledgement and incident remarks remain in the existing Alert Detail screen; the workspace only links the user there conceptually through its state display.

## Access and Navigation

Only a System Administrator sees the `Incident workspace` entry in the existing admin bottom-sheet menu. Direct management route protection remains unchanged; the workspace is a read-only operations view.

## Verification

Widget tests will verify the active-incident workflow, no-active-alert state, API failure state, mobile one-column layout, and administrator navigation entry. Existing Flutter analysis and complete test suite must pass.

## Non-goals

- No autonomous incident acknowledgement, dispatch, threshold updates, or notification sending.
- No LLM or external AI calls.
- No attempt to claim that six independent AI agents are running.
- No hardware changes.

# Enterprise Safety Upgrade Specification

## Approved product decisions

- Roles: Super Admin, Admin role profiles, Duty Personnel.
- Flutter home: Safety Overview, not a four-card metric grid.
- Flutter Operations: dedicated Apple Settings-style grouped list.
- Access requests: approve/reject with normalized email, phone, and staff ID; do not store a full IC number.
- Sensor cadence: 30-second normal readings, 10-second heartbeat, 2-second incident readings, offline after 60 seconds without heartbeat.
- Telegram AI: Gemini model ID `gemini-3.1-pro-preview`.
- Attendance: a 15-minute grace period, then admin escalation and substitute workflow.

## Safety constraints

- Gemini may explain and retrieve operational facts. Mutations require an allowlisted action, server-side authorization, explicit confirmation, and an audit record.
- AI cannot resolve an incident, change thresholds, delete a user, or declare an area safe.
- Push notification behavior must distinguish foreground, background, and terminated states. iOS Time Sensitive notifications are the fallback when the Critical Alerts entitlement is unavailable.
- External credentials and physical devices are required before claiming live Gemini, FCM, or APNs verification.

## Acceptance criteria

The active frozen Goal Contract AC-01 through AC-17 is authoritative.

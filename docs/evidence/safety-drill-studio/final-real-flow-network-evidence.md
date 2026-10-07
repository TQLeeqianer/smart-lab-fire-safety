# Safety Drill Real-Flow Network Evidence

Captured on 2026-10-07 from the Flutter profile application connected to the isolated Laravel acceptance database. This retained extract intentionally contains no request headers, cookies, credentials, CSRF values, access tokens, or request bodies.

The same five task records each received a successful `Start task` transition followed by a successful `Complete task` transition. Times below use the application operational timezone (`Asia/Singapore`, UTC+08:00).

| Task | Start request | Complete request | Result |
|---|---|---|---|
| 6 | 18:55:13 `PATCH /api/safety-drill-tasks/6` | 18:55:14 `PATCH /api/safety-drill-tasks/6` | `200`, `200` |
| 7 | 18:55:14 `PATCH /api/safety-drill-tasks/7` | 18:55:15 `PATCH /api/safety-drill-tasks/7` | `200`, `200` |
| 8 | 18:55:16 `PATCH /api/safety-drill-tasks/8` | 18:55:17 `PATCH /api/safety-drill-tasks/8` | `200`, `200` |
| 9 | 18:55:18 `PATCH /api/safety-drill-tasks/9` | 18:55:19 `PATCH /api/safety-drill-tasks/9` | `200`, `200` |
| 10 | 18:55:19 `PATCH /api/safety-drill-tasks/10` | 18:55:20 `PATCH /api/safety-drill-tasks/10` | `200`, `200` |

## Linked Result

- Drill: `DRL-0002`
- Alert: `ALT-0003`
- Source: `SIMULATION`
- Required tasks: `5 / 5 completed`
- Demo Rating: `100 / 100`
- Visual evidence: `final-flutter-drill-390x844.png`, `final-scorecard-1920x1080.png`, `final-replay-1920x1080.png`
- Video evidence: `artifacts/safety-drill-studio/Safety_Drill_Studio_Real_System_Demo.mp4`

The raw Playwright trace was used only for local verification and is deliberately excluded from version control because traces retain authentication material.

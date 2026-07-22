# Smart Lab API Endpoints

Base URL: `http://<server>:8000/api`. Except for login and device ingestion, send `Authorization: Bearer <Sanctum token>`.

## Authentication

| Method | Path | Purpose |
| --- | --- | --- |
| POST | `/login` | Return a Sanctum token and current user. |
| GET | `/user` | Return the authenticated user and role. |
| PUT | `/user` | Update the authenticated user's `full_name` and `phone_number`. |
| POST | `/logout` | Revoke the current token. |

## Monitoring and Alerts

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/dashboard` | Open alert and active node metrics with latest readings. |
| GET | `/sensor-readings?node_id={id}` | Historical readings, optionally for one node. |
| GET | `/alerts` | Alert history with node and acknowledgement relations. |
| POST | `/alerts/{id}/acknowledgements` | Acknowledge an alert with optional `remarks`. |
| POST | `/device/readings` | Store an ESP32 reading and create a threshold alert when required. |

## Administrator Management

The following routes require the `System Administrator` role.

| Resource | Routes |
| --- | --- |
| Assets | `GET, POST /assets`; `PUT, DELETE /assets/{id}` |
| Sensor nodes | `GET, POST /sensor-nodes`; `PUT, DELETE /sensor-nodes/{id}` |
| Duty rosters | `GET, POST /duty-rosters`; `PUT, DELETE /duty-rosters/{id}` |
| Personnel | `GET /personnel` |

## Reports

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/reports/summary` | Total alerts, open alerts, most frequent alert type and risk asset count. |
| GET | `/reports/export/pdf` | Download the analytics summary as a PDF. |
| GET | `/reports/export/excel` | Download sensor readings as an Excel-compatible CSV. |

## Device Reading Payload

```json
{
  "node_code": "NODE-001",
  "temperature": 36.5,
  "humidity": 71.2,
  "smoke_level": 420,
  "flame_detected": false,
  "recorded_at": "2026-07-20T22:00:00+08:00"
}
```

When an alert is created, a `notification_logs` row is written. It remains `pending` until Telegram configuration is available; configured delivery is recorded as `sent` or `failed`.

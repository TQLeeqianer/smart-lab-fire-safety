# Incident Replay Theatre Competition Demo

## Purpose

Incident Replay Theatre reconstructs one retained SmartLab incident from factual system evidence. It shows the sensor readings, threshold decision, notification result, human acknowledgement, affected assets, and resolution in the existing Main Laboratory Digital Twin.

It is not CCTV footage, predicted fire spread, or an AI-generated incident. If evidence was not retained, the interface says so explicitly.

## Prerequisites

1. Start MySQL in XAMPP.
2. From `backend`, run `C:\xampp\php\php.exe artisan serve --host=0.0.0.0 --port=8000`.
3. Open `http://127.0.0.1:8000/admin/login`.
4. Sign in with the prepared competition administrator account. The seeded local account is `admin@smartlab.test`; keep its password private during the presentation.
5. Confirm Main Laboratory has a published floor plan, zone, sensor, and positioned assets.

## Recommended Live Story

1. Open **Demo Simulator** and select the Main Laboratory sensor.
2. Run **Flame Detected**. Enable Telegram only when the competition network and bot credentials are known to work.
3. Record the generated Alert ID.
4. Open **Alerts**, select the same alert, and choose **Replay incident**. Alternatively, open the Main Laboratory Digital Twin and select **Replay incident** from its active-incident panel.
5. Point out `REPLAY`, the same Alert ID, and `SIMULATION`. Explain that these labels prevent a demonstration from being mistaken for a physical fire.
6. Start at the available pre-trigger evidence. Use **Next event** to move through trigger, notification, sensor health, acknowledgement, and resolution.
7. At the trigger marker, explain **Why was this alert triggered?** using the retained reading and retained threshold snapshot.
8. Show the highlighted incident zone, affected asset markers, current evidence rail, and event timeline changing together.
9. Demonstrate Play/Pause, Restart, Previous/Next, the scrubber, and `0.5x`, `1x`, and `2x` speed.
10. Open the same alert in Flutter and show the compact timeline with the same Alert ID and source. Mobile intentionally does not duplicate the desktop playback controls.

## Presenter Explanation

Use this short explanation:

> The system does not replay a video. It reconstructs the incident from evidence already stored by Laravel: sensor readings, the threshold snapshot, notification delivery, sensor health, personnel acknowledgement, affected assets, and resolution. The map, evidence panel, and timeline follow the selected replay time. Missing evidence is stated instead of invented.

## Controls

| Control | Result |
| --- | --- |
| Play / Pause | Starts or freezes the local replay clock |
| Restart / `Home` | Returns to the beginning of the replay window |
| Previous / `Left Arrow` | Moves to the previous retained event |
| Next / `Right Arrow` | Moves to the next retained event |
| `Space` | Toggles play and pause |
| Scrubber | Selects the latest retained event and reading at or before that point |
| Speed | Changes playback to `0.5x`, `1x`, or `2x` |
| Fullscreen | Expands the existing Command Centre presentation |
| Live | Returns to the current Digital Twin state |
| Exit | Returns to the normal Digital Twin page |

## Failure and Offline States

- No floor plan: the factual timeline and evidence remain available without a map.
- No zone, pre-trigger reading, notification, acknowledgement, resolution, or actor: a stable limitation message is shown.
- Network lost after loading: playback continues from the loaded evidence and the top bar shows `OFFLINE REPLAY COPY`. Returning to live requires reconnection.
- Hidden browser tab: playback pauses.
- Reduced-motion preference: decorative replay animation is removed while factual state changes remain.

## Optional Offline Video

After a successful live rehearsal, record one clean 1920x1080 run with Windows Snipping Tool or OBS:

1. Enter fullscreen before recording.
2. Start at `00:00`, play at `1x`, and pause briefly at Triggered, Notification, Acknowledged, and Resolved.
3. Keep the Alert ID and `SIMULATION` label visible.
4. Export as H.264 MP4 at 1080p and test it locally with Wi-Fi disabled.

The recording is only a competition fallback. The working replay remains the authoritative demonstration.

## Verified Result

On 4 October 2026, the complete browser story passed with demo Alert `#32`, including lifecycle order, API identity, event/sample synchronization, affected assets, every playback control, keyboard controls, offline label, reduced motion, read-only database comparison, stable canvas, and screenshots at 1920x1080, 1440x900, and 1024x768.

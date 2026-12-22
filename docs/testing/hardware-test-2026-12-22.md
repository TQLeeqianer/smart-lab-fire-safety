# Hardware End-to-End Test, 22 December 2026

Node: NODE-001 (ESP32, DHT22, MQ-2, IR flame module, SFM-20B buzzer) in Chemical Preparation Room, Science Block.
Network: phone hotspot, server on the development PC at port 8000. Firmware 1.1 at the start, 1.2 from 15:51.
Times are Malaysia time (GMT+8), taken from the SafeLab database.

## Results

| # | Test | Steps | Expected | Actual | Result |
|---|---|---|---|---|---|
| H1 | Readings reach the server | Power the node on Wi-Fi | A reading every 30 s, stored with the node's key | Readings every 30 s from 15:20; every 2 s while an alarm condition lasts | Pass |
| H2 | Firmware update | Flash firmware 1.2 over USB | Node reports version 1.2 | Reported `safelab-node-1.2` from 15:47; readings resumed after reset | Pass |
| H3 | Smoke sensor baseline | Clean air, after warm-up | Well below the 400 alarm level | 80 to 150 | Pass |
| H4 | Flame input to alert (data path) | Turn the flame module threshold until its DO output is active | Critical alert, Telegram, roll call | 16:02:09 flame = 1; alert #62 at 16:02:09; roll call 16:02:10; Telegram 16:02:12 (3 s) | Pass |
| H5 | Flame from a real flame | Lighter in front of the probe | Flame alert | Alert #63 at 16:04:38 (reported as a lighter test, Telegram 16:04:41). A second attempt with the threshold turned down gave no detection | Partly confirmed: sensitivity must be set on site |
| H6 | Smoke to alert | Smoke from a blown-out match near the MQ-2 | Alert above 400, Telegram, roll call | 16:11:53 smoke 416 (peak 739); alert #65 at 16:11:53; Telegram 16:11:56 (3 s); roll call started | Pass |
| H7 | Escalation when nobody responds | Leave an alert unanswered | Escalated about 2 minutes later, Telegram again | #60 escalated 15:23:02, #63 16:07:02, #65 16:14:02, each with a second Telegram | Pass |
| H8 | Node offline and back | Node loses power while rewiring | Sensor Offline alert, closed when readings return | #61 16:02:01 to 16:02:10, #64 16:07:01 to 16:07:05, Telegram each time, closed automatically | Pass |
| H9 | Respond and close | I'm responding, then close with remarks | Acknowledgement time, closing type and remarks stored | #62 acknowledged 16:04:31, closed 16:04:38; #65 acknowledged 16:15:19, closed 16:15:29 as False Alarm | Pass |

## Problems found and fixed

1. **Flame module false alarm (alert #60, 15:20).** The module reported a flame for four minutes while temperature (23.5 °C) and smoke (140 to 200) stayed normal. Cause: sensitivity potentiometer set too high for daylight. Fixed by turning the potentiometer down; closed as False Alarm.
2. **Phone kept ringing after the alert was closed.** When the app was closed and reopened while the alarm rang, the new copy never cancelled the looping notification. Fixed in the app (`alarm_watcher.dart`): the first answer from the server clears a leftover ring. Test added.
3. **Roll call start time overwritten when the roll call ended.** On the MariaDB 10.4 server, 13 NOT NULL timestamp columns had `ON UPDATE CURRENT_TIMESTAMP`, so any change moved the time to "now" (roll call start, check-in time, acknowledgement time, invitation expiry). Fixed by migration `2026_12_22_000000_stop_timestamps_changing_on_update`, which also restored the start time of the seven affected roll calls from their creation time. Database backed up first.
4. **Firmware 1.2 too large for the default partition.** Built with `PartitionScheme=huge_app`.

## Not covered

- Flame detection range and angle with a real flame were not measured; the threshold must be set on site before a demonstration.
- "I am safe" location check: the Car Park A assembly point has no coordinates yet, so the system cannot confirm a person is there and asks again after 60 seconds.
- The buzzer was not observed in this session's records (the server cannot see it).

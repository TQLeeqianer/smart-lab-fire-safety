# SafeLab Sentinel: main-line demo

One problem, one user, one line. Every step of the demo answers "which part of the problem does this solve?".

Labels: **[measured]** our own runs on the real board · **[public]** published source · **[simulated]** Demo mode or the device simulator · **[pending]** not collected yet.

## The line

> A lab fills with smoke or heat when nobody is in it, and nobody knows until it is too late. [pending: to be confirmed by the interviews]

**User:** the person on duty for the building after hours (lab assistant, duty officer or security).

**Loop:**
1. The sensor detects the problem.
2. Within seconds, the person on duty is told where.
3. Someone presses I'm responding.
4. The alert is closed with a note.
5. Every step is timed.

| Step | Part of the problem it solves | Where in the system |
|---|---|---|
| ESP32 node + readings | Nobody is in the room, but it is still watched | All sensors |
| Rate-of-rise early warning | Know before the alarm level | Alerts |
| Building, room, sensor location | Know where | Buildings & rooms |
| Duty roster | Tell the right person | Duty roster |
| Web, app and Telegram notice | They are not at the screen | Notifications |
| I'm responding, escalate, closing note | Someone is really on it | Alerts |
| How fast the system responds | Prove it is fast | Reports |

## Before the demo (checklist)

- [ ] Lee starts the system with `start-safelab.bat`. Keep the "SafeLab queue" window open: Telegram is sent from the queue.
- [ ] **All sensors:** NODE-001 shows a reading from the last few seconds (the list refreshes every 5 s).
- [ ] **Duty roster:** the presenter is on duty for the demo time, for this building (or all buildings).
- [ ] **Notifications:**
  - The presenter's Telegram is a recipient linked to their staff account.
  - In Settings, Telegram Test Connection arrives on the phone.
- [ ] **Phone app:** signed in as the person on duty, with notifications allowed.
- [ ] **Thresholds:** know NODE-001's temperature and smoke thresholds (All sensors, or Try thresholds), so you know when the hair dryer will set them off.
  - Early warning: heat rising 8 °C a minute, measured over 60 s with at least 20 s of readings.
  - Or smoke rising by a quarter of its threshold.
- [ ] **System check:** nothing that alerts depend on is red.
- [ ] **No open real alerts:** close or clear them first, so the new one is the only one on screen.
- [ ] **Hardware:** flame sensor and buzzer are not wired yet (11 Nov). The live run uses **heat** on the DHT22 (hair dryer). If the flame sensor is wired by demo day, add a lighter step.

## The run (about 3 minutes)

| # | Time | Do | Screen shows | Say |
|---|---|---|---|---|
| 0 | 15 s | Title slide | The line above | "When a lab catches fire at night, nobody is there to see it. a computer lab at USM's engineering campus burned while nobody was inside [public]. We want the person on duty to know within seconds, and to prove how fast." |
| 1 | 20 s | Open **All sensors**, then NODE-001's history | Live readings every few seconds | "This is the real board in the room. It reports temperature, smoke and flame every few seconds, even when nobody is there." |
| 2 | 30 s | Hair dryer on the DHT22 | **Rapid Temperature Rise** warning pops up, still under the alarm level | "The heat is climbing fast but has not reached the alarm. Instead of waiting, the system warns now: 8 °C a minute, the usual rate-of-rise rule for heat detectors." |
| 3 | 30 s | Keep the heat on; hold up the phone | **High Temperature** alert. Telegram message and app notice on the duty phone, with where and the readings | "Only the person on duty right now is told, picked from the duty roster for this building." |
| 4 | 20 s | On the phone: **I'm responding** | Web shows who is responding | "Now everyone knows someone is on the way. If nobody responds in 5 minutes, the alert is escalated." |
| 5 | 20 s | Hair dryer off. On the phone, close the alert with a note | Readings back to normal; alert closed | "Closing needs a note, so there is a record of what was found." |
| 6 | 30 s | **Reports → How fast the system responds** | Seconds for each step: Reached the server, Shown on the web, Shown in the mobile app, Telegram sent, Someone responding, Closed by a person. CSV export | "These are measured on our real board, not estimated [measured]. What we still need is how long it takes today without the system. That comes from our interviews [pending]." |
| 7 | 10 s | Back to the title | | "Detect in an empty room, tell the right person in seconds, and prove it." |

## Backup: Demo mode [simulated]

If the board, Wi-Fi or Telegram fails, use **More → Demo mode**:
1. Pick NODE-001's room.
2. Click Start demo.
3. Follow "What to say" beside each step.

- It plays the same line on screen: normal, early warning, fire, I'm responding, closed with a note. It adds a roll call step only when the building has an assembly point.
- It sends **no** Telegram or phone messages and never counts in Reports, so **say "simulated"**.
- Afterwards, "Remove this run and start over" deletes the practice records.

## Questions to expect

| Question | Honest answer today |
|---|---|
| What if the Wi-Fi drops? | The firmware checks its local alarm every 0.5 s and keeps working without Wi-Fi. **But the buzzer is not wired yet**, so today there is no sound in the room [pending hardware]. |
| How do you know it is faster? | Each step is timed [measured]. The "before" number comes from the interviews (how long from smoke to someone arriving today) [pending]. |
| False alarms? | Thresholds are set per sensor, and Try thresholds replays past readings to test a new level. The interviews will tell whether false alarms are a real problem [pending]. |
| Why not a normal smoke alarm? | A standalone smoke alarm sounds where it is. It does not tell a person who is not there which room it is, and it does not record who responded or when. Commercial alarm panels and IoT detectors are not compared yet [pending]. |
| What about the 3D room, drills and the other pages? | Built and kept under More. They are future work, not part of this line. |

## Known gaps to fix or mention

- **Closing note on web:**
  - The app requires a note to close an alert (at least 3 characters).
  - The web Resolve button does not. Reports calls the last step "Closed by a person … with a note", so the two should match.
- **Hardware:** flame sensor and buzzer not wired. NODE-001 smoke threshold to be tuned to about 800.
- **Telegram:** bot token and chat ID must be set by Lee before the live run.
- **Evidence:**
  - 20–30 real triggers (hair dryer, smoke) at different times, exported as CSV. Simulated runs are never mixed in.
  - The old demo video still describes the old rule (duty staff could not close alerts).

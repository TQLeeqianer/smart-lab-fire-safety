# Safety Drill Studio Offline and Failure Evidence

Verified on 2026-10-06 against the isolated SQLite demo database at
`http://127.0.0.1:8019/admin/areas/1/twin?presentation=1&drill=1`.

## Automated checks

- Backend failure modes: 6 tests passed with 27 assertions.
- Flutter loaded-copy behavior: 1 test passed.
- Flutter static analysis: no issues found.
- Frontend production build: completed successfully.

## Delivery and transaction checks

- Telegram exceptions are stored as failed notification evidence while the drill remains Running.
- No configured delivery is presented as Unavailable with a zero score.
- All failed deliveries are presented as Failed with a zero score.
- Partial delivery success is presented as Sent and awards the delivery score once.
- A score-generation exception rolls completion back to Running.
- Retrying Start after rollback leaves one alert, zero duplicated task events, and one start activity.

## Browser offline check

The page was loaded online and then Playwright disabled the browser network.

- Before disconnect: drill identity `DRILL SIMULATION DRL-DEMO-001 ALT-0002` was visible.
- Before disconnect: the status strip showed Running, 4 / 4 required tasks, 0 unresolved, Delivery sent, and Duty Personnel.
- After disconnect: the same drill identity, mission tasks, incident evidence, and status strip remained readable.
- The banner displayed `Offline · loaded copy` and stated that online actions were disabled.
- The acknowledgement control was disabled; no offline mutation queue was created.
- The document had no horizontal overflow.
- Screenshot: `offline-command-centre.png`.

## Mobile offline check

After one successful drill-detail load, a failed refresh keeps the in-memory drill copy visible, displays the Offline state, disables transition controls, and sends no deferred transition after connectivity returns.

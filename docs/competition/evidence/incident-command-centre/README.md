# Incident Command Centre Evidence Manifest

Generated on 30 September 2026 from branch `codex/competition-command-centre`.

## Automated verification

| Layer | Command | Verified result |
|---|---|---|
| Laravel | `php artisan test` | 208 tests, 998 assertions passed |
| Web assets | `npm run build` | Vite production build passed; 1,813 modules transformed |
| Flutter | `flutter test` | 69 tests passed |
| Flutter analyzer | `flutter analyze` | No issues found |
| Android | `flutter build apk --debug` | Debug APK built successfully |
| Browser matrix | `node tests/browser/incident-command-centre.mjs` | Five states passed at four viewports; one alert ID passed API, web, and lifecycle workspace checks |
| Browser video | same script with `SAFELAB_RECORD_VIDEO=1` | 1440x900, 25 fps, 24.56 seconds |

## Artifacts

- Screenshot root: `backend/test-results/incident-command-centre/`
- States: `normal`, `warning`, `critical`, `response`, and `resolved`
- Viewports per state: `1920x1080`, `1440x900`, `1024x768`, and `390x844`
- Reduced-motion evidence: `critical-reduced-motion.png`
- Video: `backend/test-results/incident-command-centre/incident-command-centre-demo.mp4`
- Video contact sheet: `backend/test-results/incident-command-centre/video-contact-sheet.png`
- APK: `mobile/build/app/outputs/flutter-apk/app-debug.apk`

Video SHA-256:

`36E27DDD5DAA0CDA9632E9988C5C3E602146FB625A4A8ECB9BCB6E85478AA7C0`

APK SHA-256:

`088D807313140FA1F3DA1A7C00ADCAAFBC5F889CC0EABE11D73E6A811D92E36D`

## Identity and claim boundary

The isolated lifecycle run used alert `#2`. The browser script asserted that the authenticated API and Presentation Mode returned the same ID, then the Alerts workspace acknowledged and resolved that same record. Flutter parser and 390x844 widget tests consume the same API contract fields: state, source, status, timestamps, evidence, zone, and affected-asset source. A physical phone was not connected during this automated run, so this is model/UI contract evidence rather than a claim of live-device transport verification.

Telegram delivery status is independent of presentation success. Tests prove a failed optional Telegram delivery still produces the presentation handoff.

Physical Link Preview; hardware bench verification is pending.

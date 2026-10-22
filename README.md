# Smart Lab Fire Safety & Asset Protection System

This project consists of a Flutter Android application, a Laravel REST API with MySQL, and an ESP32 sensor-node firmware template. It supports fire-risk monitoring, sensor and asset management, duty rosters, alert acknowledgement, analytics reports, and optional Telegram notifications.

## Components

| Folder | Purpose |
| --- | --- |
| `mobile` | Flutter application for system administrators and duty personnel. |
| `backend` | Laravel 12 API, Sanctum authentication, MySQL schema, reports, and device ingestion. |
| `firmware/esp32_sensor_node` | ESP32 firmware for DHT22, MQ-2, flame sensor, buzzer, and LED. |
| `docs` | API contract, test cases, and verification evidence. |

## Local Demonstration Setup

### 1. Start the Laravel API

Install PHP 8.2+, Composer, MySQL/MariaDB, and create a database named `smart_lab_fire_safety`.

```powershell
cd backend
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve --host=0.0.0.0 --port=8000
```

Each sensor node receives a unique device key when it is created or rotated in Admin Portal. Copy that key to the matching ESP32; there is no shared `DEVICE_API_KEY`. Telegram delivery is optional; configure `TELEGRAM_BOT_TOKEN` and `TELEGRAM_DEFAULT_CHAT_ID` only when a bot is available.

The seeded demonstration accounts are:

| Role | Email | Password |
| --- | --- | --- |
| System Administrator | `admin@smartlab.test` | `password` |
| Duty Personnel | `duty@smartlab.test` | `password` |

### 2. Run the Flutter application

Install Flutter, then run one of the following commands from `mobile`:

```powershell
flutter pub get
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api
```

`10.0.2.2` is only for an Android emulator. For a physical Android device on the same Wi-Fi network, replace it with the computer's LAN IP, for example `http://192.168.1.20:8000/api`. A production build should use an HTTPS API URL.

```powershell
flutter build apk --debug --dart-define=API_BASE_URL=https://your-server.example/api
```

The Android package ID is `com.smartlab.firesafety`. Debug APKs are suitable for FYP demonstration only. A distributable release needs a private Android signing keystore and HTTPS deployment.

### 3. Configure the ESP32

Install the Arduino `DHT sensor library` and `Adafruit Unified Sensor` libraries. In `firmware/esp32_sensor_node/esp32_sensor_node.ino`, set the Wi-Fi credentials, API URL, the unique key shown once in Admin Portal, and node code before uploading. The `node_code` must match that sensor node.

The firmware triggers its local buzzer and LED even without Wi-Fi, then sends readings to `POST /api/device/readings` when the network is available.

### 4. Run background safety checks

Keep these two processes running while testing with real hardware:

```powershell
php artisan queue:work
php artisan schedule:work
```

The queue sends Telegram notifications outside the ESP32 request. The scheduler checks every minute for an active node that has not reported for five minutes and creates a `Sensor Offline` alert. It also removes raw sensor readings older than 90 days at 02:00; alert records remain available.

For a release build, the Flutter app requires an HTTPS endpoint:

```powershell
flutter build apk --dart-define=API_BASE_URL=https://your-domain.example/api
```

### 5. Run the floor-plan to 3D room demo

The 3D builder is part of the Web Admin Portal. Three.js `0.180.0` is installed
locally through npm, so the room renderer does not load Three.js from a CDN.

```powershell
cd backend
npm install
npm run build
php artisan migrate --force
php artisan db:seed --class=SmartFloorPlanThreeDDemoSeeder
php artisan serve
```

Sign in as the seeded administrator, open the Science Block building twin, and
use `Import Floor Plan` or `Enter 3D Room`. The competition data includes R01
Chemical Preparation Room and R02 Instrument Room and can be seeded repeatedly
without creating duplicate rooms, boundaries, assets, sensors, or alerts.

The interactive renderer requires a browser with WebGL. If WebGL is unavailable
or renderer startup fails, the page shows `3D unavailable` and keeps the
`Open 2D Twin` action. Flutter remains a read-only monitoring client and does
not include the 3D builder.

Demo evidence:

- Design simulation: `artifacts/smart-floor-plan-3d-room/video/SafeLab_Diorama_3D_Twin_Design_Simulation.mp4`
- Real system: `artifacts/smart-floor-plan-3d-room/video/real-system-demonstration.mp4`

## Verification

```powershell
cd backend
php artisan test
vendor\bin\pint --test

cd ..\mobile
flutter test
flutter analyze
```

Current test evidence is recorded in [docs/testing/verification-log.md](docs/testing/verification-log.md). Telegram delivery has been configured and verified. Hardware wiring, sensor calibration, and the physical local alarm still require the actual equipment.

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

Set `DEVICE_API_KEY` in `backend/.env` before connecting a real ESP32. Telegram delivery is optional; configure `TELEGRAM_BOT_TOKEN` and `TELEGRAM_DEFAULT_CHAT_ID` only when a bot is available.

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

Install the Arduino `DHT sensor library` and `Adafruit Unified Sensor` libraries. In `firmware/esp32_sensor_node/esp32_sensor_node.ino`, set the Wi-Fi credentials, API URL, device key, and node code before uploading. The `node_code` must match a sensor node stored in the Laravel database.

The firmware triggers its local buzzer and LED even without Wi-Fi, then sends readings to `POST /api/device/readings` when the network is available.

## Verification

```powershell
cd backend
php artisan test
vendor\bin\pint --test

cd ..\mobile
flutter test
flutter analyze
```

Current test evidence is recorded in [docs/testing/verification-log.md](docs/testing/verification-log.md). Hardware wiring, sensor calibration, physical alarm, and real Telegram delivery still require the actual equipment and deployment credentials.

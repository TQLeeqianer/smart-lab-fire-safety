# ESP32 Sensor Node

Install the Arduino `DHT sensor library`, `Adafruit Unified Sensor`, and `ArduinoJson 7` libraries. `Preferences` is included with the ESP32 core. Then set the Wi-Fi, Laravel server (the PC's LAN IPv4, not 127.0.0.1), device key, and node code values in `esp32_sensor_node.ino`.

Each ESP32 must use the one-time key generated for its matching node in the Admin Portal.

## Pins

| Device | ESP32 pin |
| --- | --- |
| DHT22 data | GPIO 4 |
| MQ-2 analogue output | GPIO 34 |
| Flame sensor digital output | GPIO 27 |
| Buzzer | GPIO 26 |
| LED | GPIO 2 (the board's built-in blue LED) |

The local alarm is checked every 0.5 seconds, so the buzzer and LED react without waiting for the network, and keep working when Wi-Fi is down. Thresholds and the reporting cadence come from `GET /api/device/configuration` (retried every 10 seconds until it succeeds, then every five minutes).

| What | When |
| --- | --- |
| `POST /api/device/heartbeat` with Wi-Fi RSSI and firmware version | every 10 seconds |
| `POST /api/device/readings` | every 30 seconds, every 2 seconds while a threshold is crossed, and immediately when one is first crossed |

The MQ-2 heater needs about a minute to settle after power-up, so for the first 60 seconds smoke does not trigger the local alarm and no readings are uploaded unless flame or heat is detected. The node is powered over USB, so no battery level is sent.

Sequence numbers never repeat: each boot takes its own block of a million (boot 2 starts at 2000000), and only the boot count is written to flash. Laravel treats a repeated sequence as the same reading, so retries cannot create duplicate alerts. Failed uploads back off without blocking the loop.

The device synchronizes UTC+08:00 time with `pool.ntp.org` before sending ISO timestamps. Open the Serial Monitor at 115200 baud to see live values, Wi-Fi state and HTTP results.

See the [ESP32 commissioning guide](../../docs/hardware/esp32-commissioning-guide.md) for wiring, flashing and test steps.

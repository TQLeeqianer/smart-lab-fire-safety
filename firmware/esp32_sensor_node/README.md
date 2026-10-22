# ESP32 Sensor Node

Install the Arduino `DHT sensor library`, `Adafruit Unified Sensor`, and `ArduinoJson 7` libraries. `Preferences` is included with the ESP32 core. Then set the Wi-Fi, Laravel server, device key, and node code values in `esp32_sensor_node.ino`.

Each ESP32 must use the one-time key generated for its matching node in the Admin Portal.

## Pins

| Device | ESP32 pin |
| --- | --- |
| DHT22 data | GPIO 4 |
| MQ-2 analogue output | GPIO 34 |
| Flame sensor digital output | GPIO 27 |
| Buzzer | GPIO 26 |
| LED | GPIO 2 |

The firmware reads every 15 seconds and retrieves current thresholds from `GET /api/device/configuration` every five minutes. Cached thresholds continue to control the local buzzer and LED when the network is unavailable.

Readings are sent to `POST /api/device/readings` with a monotonically increasing `device_sequence_number`. The sequence is stored in ESP32 non-volatile preferences, so it remains monotonic after a restart. Laravel treats a repeated sequence as the same reading, so retries cannot create duplicate alerts. Failed uploads use bounded exponential backoff.

The device synchronizes UTC+08:00 time with `pool.ntp.org` before sending ISO timestamps. Confirm network access and final pin assignments when the hardware is commissioned.

See the [ESP32 commissioning guide](../../docs/hardware/esp32-commissioning-guide.md) for the bill of materials, safe MQ-2 voltage division, wiring, and commissioning steps.

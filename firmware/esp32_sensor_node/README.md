# ESP32 Sensor Node

Install the Arduino `DHT sensor library` and `Adafruit Unified Sensor` libraries, then set the WiFi and Laravel server values in `esp32_sensor_node.ino` before uploading.

Set the same `DEVICE_API_KEY` value in Laravel `.env` and `deviceApiKey` in the firmware before a real deployment.

## Pins

| Device | ESP32 pin |
| --- | --- |
| DHT22 data | GPIO 4 |
| MQ-2 analogue output | GPIO 34 |
| Flame sensor digital output | GPIO 27 |
| Buzzer | GPIO 26 |
| LED | GPIO 2 |

The firmware reads every 15 seconds. Flame detection, smoke level, or temperature above the local threshold activates the buzzer and LED even when the network is unavailable. Readings are sent by HTTP to `POST /api/device/readings` whenever WiFi is available.

For a real deployment, set the backend server time through NTP or have the backend assign `recorded_at`; the template currently sends a fixed ISO timestamp so the API contract can be tested before NTP setup.

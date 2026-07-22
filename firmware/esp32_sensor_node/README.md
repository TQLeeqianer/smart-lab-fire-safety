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

The firmware reads every 15 seconds. Flame detection, smoke level, or temperature above the local threshold activates the buzzer and LED even when the network is unavailable. WiFi retry has a 10-second timeout so a network failure does not stop local monitoring. Readings are sent by HTTP to `POST /api/device/readings` whenever WiFi is available.

After WiFi connects, the firmware synchronizes local UTC+08:00 time using `pool.ntp.org` and sends `recorded_at` as an ISO timestamp. Confirm the final timezone and NTP reachability when the device is deployed.

# ESP32 硬件启用指南

本指南用于为现有的 `firmware/esp32_sensor_node` 准备一套 Smart Lab 感测节点硬件。

## 采购清单

| 项目 | 数量 | 说明 |
| --- | ---: | --- |
| ESP32 DevKit V1 | 1 | Wi-Fi 控制器。 |
| DHT22 / AM2302 | 1 | 温度和湿度感测器。 |
| MQ-2 气体/烟雾感测器模组 | 1 | 使用类比输出脚位（AO）。 |
| 火焰感测器模组 | 1 | 使用数码输出脚位（DO）。 |
| 主动式蜂鸣器模组 | 1 | 选择 3.3 V 相容型号，或配合电晶体驱动。 |
| LED 与 220 ohm 电阻 | 各 1 | 本地视觉警报。 |
| 10 k ohm 与 20 k ohm 电阻 | 各 1 | 当 MQ-2 以 5 V 供电时，供 AO 使用的分压器。 |
| 面包板、杜邦线、USB 数据线、5 V USB 电源 | 1 组 | 用于组装和烧录。 |

## 接线方式

| 元件讯号 | ESP32 脚位 | 说明 |
| --- | --- | --- |
| DHT22 DATA | GPIO 4 | 若感测器模组没有内建上拉电阻，请接一颗 10 k ohm 电阻到 3.3 V。 |
| MQ-2 AO | GPIO 34 | GPIO 34 只能输入，必须经过下列分压器。 |
| 火焰感测器 DO | GPIO 27 | Firmware 将 LOW 视为检测到火焰。 |
| 蜂鸣器讯号 | GPIO 26 | 高电流蜂鸣器不可直接由 ESP32 脚位供电。 |
| LED 正极 | GPIO 2，经 220 ohm 电阻 | LED 负极接 GND。 |
| 所有地线 | GND | 所有模组必须与 ESP32 共地。 |

## MQ-2 电压安全

MQ-2 模组通常以 5 V 供电，它的 AO 脚位可能接近 5 V；ESP32 GPIO 的最大容许输入电压是 3.3 V。

请在 MQ-2 AO 与 GPIO 34 之间接上分压器：

```text
MQ-2 AO ---- 10 k ohm ----+---- GPIO 34
                           |
                         20 k ohm
                           |
                          GND
```

该电路会将 5 V 降至约 3.3 V。不可把 MQ-2 AO 直接接到 GPIO 34。

## 第一次启用

1. 在管理员 App 新增一个 sensor node，并复制其 `node_code`，例如 `NODE-001`。
2. 在相同 Wi-Fi 网络启动 Laravel：`php artisan serve --host=0.0.0.0 --port=8000`。
3. 找出电脑的 LAN IPv4 位址，并在 `esp32_sensor_node.ino` 将 `apiUrl` 设为 `http://<LAN-IP>:8000/api/device/readings`。
4. 在 Admin Portal 新增对应 node，复制系统显示一次的专属 device key；在 firmware 填入 Wi-Fi 资料、该专属 key 与相同的 `nodeCode`。
5. 安装 Arduino Library：`DHT sensor library` 和 `Adafruit Unified Sensor`。选择正确 ESP32 board 后上传。
6. 确认 mobile dashboard 显示一笔正常读数。
7. 一次测试一个情境：温度、烟雾、火焰、本地 LED/蜂鸣器、dashboard alert，最后 Telegram alert。
8. MQ-2 加热器预热并记录稳定的正常读数后，才校准烟雾阈值。

## 验收清单

- Wi-Fi 可用时，ESP32 每 15 秒发送一笔读数。
- Wi-Fi 中断时，本地 LED 和蜂鸣器警报仍可运作。
- 阈值超标会在 Laravel 建立 alert，并发送 Telegram notification。
- Duty personnel 可在 Flutter App 确认 alert 并填写 remarks。
- 阈值与实际感测数值会被记录，作为 FYP demonstration evidence。

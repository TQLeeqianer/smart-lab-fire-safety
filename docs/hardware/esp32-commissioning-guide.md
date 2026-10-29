# ESP32 硬件接线与烧录指南

本指南对应 `firmware/esp32_sensor_node`，以及这套 1 个节点的硬件：ESP32 DevKit 30 脚（CP2102）、DHT22、MQ-2、4 脚火焰感测器、SFM-20B 主动式蜂鸣器、电阻包、2 块 830 孔面包板、公对母和公对公杜邦线。

接线图：[esp32-wiring.png](esp32-wiring.png)

## 1. 先把板子放好

30 脚的 ESP32 很宽，放在一块面包板上只剩一边有孔可以插线。把两块面包板并排，中间拆掉一条电源轨后拼在一起，让 ESP32 跨在两块板中间，两边就都有孔。

USB 口朝下、天线朝上时，左右两排脚位从上到下是：

| 左排 | 右排 |
| --- | --- |
| EN | D23 |
| VP | D22 |
| VN | TX0 |
| **D34**（MQ-2） | RX0 |
| D35 | D21 |
| D32 | D19 |
| D33 | D18 |
| D25 | D5 |
| **D26**（蜂鸣器） | TX2 |
| **D27**（火焰） | RX2 |
| D14 | **D4**（DHT22） |
| D12 | D2（板上蓝色 LED） |
| D13 | D15 |
| **GND** | **GND** |
| **VIN**（5V，给 MQ-2） | **3V3**（3.3V，给其他感测器） |

## 2. 电源轨

| 从 ESP32 | 接到 |
| --- | --- |
| 3V3 | 面包板红色轨 A（3.3V） |
| GND | 面包板蓝色轨（GND），左右两个 GND 都可以 |
| VIN | 另一条红色轨 B（5V），**只给 MQ-2 用** |

USB 插着电脑时，VIN 就是 5V。不要把 5V 接到任何 GPIO 脚。

## 3. 每个感测器怎么接

| 元件脚位 | 接到 | 说明 |
| --- | --- | --- |
| DHT22 `+` / VCC | 3.3V 轨 | |
| DHT22 `out` / DATA | **D4** | 如果是 4 脚裸件（不是小板），DATA 和 3.3V 之间加一颗 10kΩ 上拉电阻；第 3 脚不用接。 |
| DHT22 `-` / GND | GND 轨 | |
| MQ-2 VCC | **5V 轨（VIN）** | 加热器要 5V。 |
| MQ-2 GND | GND 轨 | |
| MQ-2 AO | 经过分压器到 **D34** | 见下面第 4 节，**绝对不要直接接**。 |
| MQ-2 DO | 不接 | |
| 火焰 VCC / `+` | 3.3V 轨 | |
| 火焰 GND | GND 轨 | |
| 火焰 DO | **D27** | 侦测到火焰时输出 LOW。 |
| 火焰 AO | 不接 | |
| 蜂鸣器红线 `+` | **D26** | SFM-20B 在 3.3V 会响（比 5V 小声），电流约 15mA，可以直接接。 |
| 蜂鸣器黑线 `-` | GND 轨 | |
| LED | 不用接 | 固件用板上的蓝色 LED（D2）。 |

## 4. MQ-2 分压器（一定要做）

MQ-2 用 5V 供电，AO 最高接近 5V；ESP32 的脚位最多只能承受 3.3V，直接接会烧坏 D34。

```text
MQ-2 AO ──── 10kΩ ────┬──── D34
                      │
                    20kΩ
                      │
                     GND
```

5V × 20k ÷ (10k + 20k) ≈ 3.3V。电阻包里没有 20kΩ 的话，用两颗 10kΩ 串起来当 20kΩ。不要用 22kΩ 代替（会超过 3.3V）。

电阻色环：10kΩ = 棕 黑 橙（金）；20kΩ = 红 黑 橙（金）。不确定就用万用表量。

## 5. 接好后通电前检查

- [ ] MQ-2 VCC 接的是 5V 轨，其他三个感测器接的是 3.3V 轨。
- [ ] MQ-2 AO 没有直接碰到 D34，中间有 10kΩ，D34 那一点有 20kΩ 到 GND。
- [ ] 所有 GND 都接在同一条 GND 轨，而且这条轨接到 ESP32 的 GND。
- [ ] 3.3V 轨和 5V 轨没有接在一起。

## 6. 安装 Arduino IDE（只做一次）

1. 安装 Arduino IDE 2（arduino.cc）。
2. 用 USB 线接上 ESP32。如果「工具 → 端口」看不到 COM 口，安装 Silicon Labs 的 **CP210x USB to UART** 驱动。有些 USB 线只能充电不能传资料，换一条试试。
3. 「文件 → 首选项 → 其他开发板管理器地址」填：
   `https://espressif.github.io/arduino-esp32/package_esp32_index.json`
4. 「开发板管理器」搜 **esp32**，安装 **esp32 by Espressif Systems**。
5. 「库管理器」安装：**DHT sensor library**（Adafruit）、**Adafruit Unified Sensor**、**ArduinoJson**（Benoit Blanchon，7.x 版）。

## 7. 在系统里准备节点

1. 双击 `start-safelab.bat`。现在它会让同一个 Wi-Fi 里的设备也能连到电脑。第一次出现 Windows 防火墙提示时，勾「专用网络」并允许。如果之前已经开着，先双击 `stop-safelab.bat` 再开。
2. 登录后台 → **Sensor nodes**。用现有的节点（例如 `NODE-001`）或新增一个，记下它的 node code。
3. 在那个节点卡片按 **Rotate key**，复制显示的 device key（只显示一次）。
4. 找电脑的 IP：按 Win+R 输入 `cmd`，执行 `ipconfig`，看「无线局域网适配器 WLAN」下面的 **IPv4 地址**，例如 `192.168.1.23`。

## 8. 填设定并烧录

1. 打开 `firmware/esp32_sensor_node/esp32_sensor_node.ino`，改最上面 5 行：

   ```cpp
   const char* wifiSsid = "你的 Wi-Fi 名称";
   const char* wifiPassword = "你的 Wi-Fi 密码";
   const char* serverBaseUrl = "http://192.168.1.23:8000";   // 第 7 步的 IPv4，不能写 127.0.0.1
   const char* deviceApiKey = "第 7 步复制的 device key";
   const char* nodeCode = "NODE-001";                        // 和后台一样
   ```

   ESP32 只能连 **2.4GHz** Wi-Fi，电脑和 ESP32 要连同一个 Wi-Fi（手机热点也可以，两个都连同一个热点）。
   这些是你的密码，填好后**不要 commit 到 git**。
2. 「工具 → 开发板」选 **ESP32 Dev Module**，「端口」选 ESP32 的 COM 口。
3. 按「上传」。如果一直显示 `Connecting.....`，按住板子上的 **BOOT** 键直到开始写入再放开。
4. 打开「工具 → 串口监视器」，右下角选 **115200**。

## 9. 看串口监视器确认

开机会「哔」一声，然后每 2 秒印一行：

```text
Temp 28.4 C | Humidity 71% | Smoke 812 (warming up) | Flame no | Wi-Fi ok | normal
Config: temp >= 45.0 C, smoke >= 450, flame on; readings every 30s (2s in a fire)
Reading #0 sent: HTTP 201
```

- MQ-2 开机后第 1 分钟显示 `(warming up)`，这段时间烟雾不触发警报、也不上传读数（有火焰或高温还是会）。
- 预热后在正常空气下记下 Smoke 的数值。如果正常值已经超过后台的烟雾阈值（例如正常就 800，阈值 450），到后台把阈值调到正常值上面一些（Try thresholds 页面可以先试）。
- 后台 Sensor nodes 里这个节点会变成 Online，Wi-Fi 信号和固件版本也会显示。

## 10. 测试（有人在旁边看着）

| 测试 | 做法 | 预期 |
| --- | --- | --- |
| 火焰 | 打火机火焰放在火焰感测器前 20–30cm | 蜂鸣器响、蓝灯亮，系统出现警报，之后每 2 秒回报一次 |
| 烟雾 | 打火机**不点火**，按住放气对着 MQ-2 两三秒 | Smoke 数值上升超过阈值后响 |
| 高温 | 先到后台把温度阈值暂时调到比室温高 2°C，用手握住 DHT22 | 温度超过就响，测完把阈值改回来 |
| 断网 | 关掉 Wi-Fi 再测火焰 | 蜂鸣器照样响；Wi-Fi 回来后自动重连 |

火焰感测器太敏感或不敏感，用小螺丝刀转板上的蓝色电位器：正常灯光下 DO 指示灯要熄灭，有火焰时才亮。
不要在感测器旁边真的烧东西，火焰远离 MQ-2 和塑料线材。

## 11. 常见问题

| 串口显示 | 原因 | 怎么办 |
| --- | --- | --- |
| `Wi-Fi: reconnecting...` 一直出现 | Wi-Fi 名称/密码错，或是 5GHz | 改成 2.4GHz 的 Wi-Fi 或手机热点 |
| `HTTP -1` | 连不到电脑 | 检查 IP 是否最新（换 Wi-Fi 会变）、`start-safelab.bat` 是否用新版重开、防火墙是否允许 |
| `HTTP 401` | device key 或 node code 不对 | 后台重新 Rotate key，再烧一次 |
| `HTTP 409` | 节点被停用了 | 后台把节点改回 Active |
| `HTTP 422` | 时间不对 | 等串口出现 `Clock: synced with NTP.`，Wi-Fi 要能上网 |
| `Temp nan` | DHT22 没接好 | 检查 DATA 是否在 D4、4 脚裸件有没有加 10kΩ 上拉 |
| `Smoke 4095` 一直不变 | AO 电压太高 | 检查分压器 |
| `Smoke 0` 一直不变 | AO 没接到 D34 | 检查 AO 那条线和 10kΩ |
| `Flame YES` 一直不变 | 太敏感或 DO 没接 | 转电位器，检查 D27 |
| 上传时 `Failed to connect to ESP32` | 没进入烧录模式 | 上传时按住 BOOT 键 |

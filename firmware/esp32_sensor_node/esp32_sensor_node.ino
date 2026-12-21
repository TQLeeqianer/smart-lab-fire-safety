#include <WiFi.h>
#include <HTTPClient.h>
#include <DHT.h>
#include <ArduinoJson.h>
#include <Preferences.h>
#include <time.h>
#include <WiFiClientSecure.h>
#include <BLEDevice.h>
#include <BLEAdvertising.h>

const char* wifiSsid = "YOUR_WIFI_SSID";
const char* wifiPassword = "YOUR_WIFI_PASSWORD";
const char* serverBaseUrl = "http://YOUR_SERVER_IP:8000";
const char* deviceApiKey = "YOUR_DEVICE_API_KEY";
const char* nodeCode = "NODE-001";
const char* firmwareVersion = "safelab-node-1.2";

constexpr int dhtPin = 4;
constexpr int dhtType = DHT22;
constexpr int smokePin = 34;
constexpr int flamePin = 27;
constexpr int buzzerPin = 26;
// SFM-20B active buzzer: red + on GPIO 26, black - on GND, so it sounds when the pin is HIGH.
// Set to true only for a 3-pin buzzer module that sounds when its I/O pin is LOW.
constexpr bool buzzerActiveLow = false;
constexpr int ledPin = 2;

// The local alarm is checked every half second, so the buzzer never waits for the network.
constexpr unsigned long sensorCheckMs = 500;
// A DHT22 gives a fresh value at most every 2 seconds.
constexpr unsigned long dhtReadMs = 2000;
// The MQ-2 heater reads high for the first minute, so smoke is ignored and nothing is uploaded until it settles.
constexpr unsigned long smokeWarmUpMs = 60000;
constexpr unsigned long configIntervalMs = 300000;
constexpr unsigned long wifiRetryMs = 10000;
constexpr unsigned long serialPrintMs = 2000;
constexpr int httpTimeoutMs = 3000;
constexpr long utcOffsetSeconds = 8 * 60 * 60;
const char* ntpServer = "pool.ntp.org";

// Defaults until the server sends its cadence from GET /api/device/configuration.
unsigned long heartbeatMs = 10000;
unsigned long normalReadingMs = 30000;
unsigned long incidentReadingMs = 2000;

DHT dht(dhtPin, dhtType);
Preferences preferences;

float temperatureThreshold = 45.0;
int smokeThreshold = 450;
bool flameThreshold = true;

float temperature = NAN;
float humidity = NAN;
int smokeLevel = 0;
bool flameDetected = false;
bool incidentMode = false;

unsigned long lastSensorCheckAt = 0;
unsigned long lastDhtReadAt = 0;
unsigned long lastGoodDhtAt = 0;
unsigned long lastReadingAt = 0;
unsigned long lastHeartbeatAt = 0;
unsigned long lastConfigAt = 0;
unsigned long lastWifiAttemptAt = 0;
unsigned long lastSerialPrintAt = 0;
unsigned long nextUploadAllowedAt = 0;
unsigned long retryDelayMs = 1000;
bool clockConfigured = false;
bool configLoaded = false;

// If the server cannot be reached during a fire, the node tells the Telegram safety group itself.
// The bot token and group come from the server's configuration and are kept in flash for when it is down.
constexpr unsigned long serverDownMs = 20000;
constexpr unsigned long directAlarmRepeatMs = 300000;
String telegramToken;
String telegramChat;
String roomName;
unsigned long lastServerOkAt = 0;
unsigned long lastDirectAlarmAt = 0;

// Sequence numbers must never repeat, even after a restart. Each boot gets its own block of a million
// numbers, so the flash is written once per boot instead of after every reading.
uint64_t sequenceBase = 0;
uint32_t readingCounter = 0;
uint32_t heartbeatCounter = 0;

bool wifiReady() {
  if (WiFi.status() == WL_CONNECTED) return true;
  if (millis() - lastWifiAttemptAt >= wifiRetryMs) {
    lastWifiAttemptAt = millis();
    Serial.println("Wi-Fi: reconnecting...");
    WiFi.disconnect();
    WiFi.begin(wifiSsid, wifiPassword);
  }
  return false;
}

bool clockReady() {
  if (clockConfigured) return true;
  struct tm timeInfo;
  clockConfigured = getLocalTime(&timeInfo, 100);
  if (clockConfigured) Serial.println("Clock: synced with NTP.");
  return clockConfigured;
}

String nowIso() {
  struct tm timeInfo;
  if (!getLocalTime(&timeInfo, 100)) return "";
  char timestamp[30];
  strftime(timestamp, sizeof(timestamp), "%Y-%m-%dT%H:%M:%S+08:00", &timeInfo);
  return String(timestamp);
}

bool smokeWarmedUp() {
  return millis() >= smokeWarmUpMs;
}

void setLocalAlarm(bool active) {
  digitalWrite(ledPin, active ? HIGH : LOW);
  digitalWrite(buzzerPin, active != buzzerActiveLow ? HIGH : LOW);
}

void beep(int times) {
  for (int i = 0; i < times; i++) {
    setLocalAlarm(true);
    delay(120);
    setLocalAlarm(false);
    delay(120);
  }
}

void readSensors() {
  if (millis() - lastDhtReadAt >= dhtReadMs || lastDhtReadAt == 0) {
    lastDhtReadAt = millis();
    float t = dht.readTemperature();
    float h = dht.readHumidity();
    // Keep the last good value when the DHT22 misses a read, but only for a short time (see dhtWorking).
    if (!isnan(t) && !isnan(h)) {
      temperature = t;
      humidity = h;
      lastGoodDhtAt = millis();
    }
  }
  smokeLevel = analogRead(smokePin);
  flameDetected = digitalRead(flamePin) == LOW;
}

// The DHT22 counts as working only if it gave a good value in the last 30 seconds. Otherwise the
// temperature is too old to report: readings stop and heartbeats pause, so the server marks this node
// offline and tells the staff on duty, instead of showing it as online while it is not protecting the room.
// Smoke and flame still drive the local alarm.
constexpr unsigned long dhtStaleMs = 30000;
bool dhtWorking() {
  return lastGoodDhtAt != 0 && millis() - lastGoodDhtAt < dhtStaleMs;
}

bool emergencyNow() {
  bool flame = flameThreshold && flameDetected;
  bool smoke = smokeWarmedUp() && smokeLevel >= smokeThreshold;
  bool heat = dhtWorking() && temperature >= temperatureThreshold;
  return flame || smoke || heat;
}

// Per-node thresholds arrive as text such as "45.00", global ones as numbers.
float jsonFloat(JsonVariantConst value, float fallback) {
  if (value.is<const char*>()) return atof(value.as<const char*>());
  if (value.isNull()) return fallback;
  return value.as<float>();
}

unsigned long cadenceMs(JsonVariantConst seconds, unsigned long fallback) {
  int value = seconds | 0;
  return value > 0 ? (unsigned long) value * 1000UL : fallback;
}

void fetchConfiguration() {
  lastConfigAt = millis();
  if (!wifiReady()) return;
  HTTPClient http;
  http.setConnectTimeout(httpTimeoutMs);
  http.setTimeout(httpTimeoutMs);
  http.begin(String(serverBaseUrl) + "/api/device/configuration?node_code=" + nodeCode);
  http.addHeader("X-Device-Key", deviceApiKey);
  http.addHeader("Accept", "application/json");
  int status = http.GET();
  if (status == HTTP_CODE_OK) {
    JsonDocument response;
    if (deserializeJson(response, http.getString()) == DeserializationError::Ok) {
      temperatureThreshold = jsonFloat(response["temperature_threshold"], temperatureThreshold);
      smokeThreshold = response["smoke_threshold"] | smokeThreshold;
      flameThreshold = response["flame_threshold"] | flameThreshold;
      heartbeatMs = cadenceMs(response["cadence"]["heartbeat_seconds"], heartbeatMs);
      normalReadingMs = cadenceMs(response["cadence"]["normal_reading_seconds"], normalReadingMs);
      incidentReadingMs = cadenceMs(response["cadence"]["incident_reading_seconds"], incidentReadingMs);
      const char* room = response["room"] | "";
      roomName = room;
      const char* token = response["telegram_fallback"]["bot_token"] | "";
      const char* chat = response["telegram_fallback"]["chat_id"] | "";
      if (telegramToken != token || telegramChat != chat) {
        telegramToken = token;
        telegramChat = chat;
        preferences.putString("tg_token", telegramToken);
        preferences.putString("tg_chat", telegramChat);
        preferences.putString("room", roomName);
      }
      configLoaded = true;
      Serial.printf("Config: temp >= %.1f C, smoke >= %d, flame %s; readings every %lus (%lus in a fire)\n",
        temperatureThreshold, smokeThreshold, flameThreshold ? "on" : "off",
        normalReadingMs / 1000, incidentReadingMs / 1000);
    }
  } else {
    Serial.printf("Config: server answered %d (401 = wrong device key or node code)\n", status);
  }
  http.end();
}

int postJson(const char* path, JsonDocument& body) {
  String payload;
  serializeJson(body, payload);
  HTTPClient http;
  http.setConnectTimeout(httpTimeoutMs);
  http.setTimeout(httpTimeoutMs);
  http.begin(String(serverBaseUrl) + path);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Accept", "application/json");
  http.addHeader("X-Device-Key", deviceApiKey);
  int status = http.POST(payload);
  http.end();
  if (status >= 200 && status < 300) lastServerOkAt = millis();
  return status;
}

// Straight to Telegram, for when the SafeLab server is down. The certificate is not checked, to keep the
// node simple; the message holds no secret.
bool sendTelegramDirect(const String& text) {
  if (telegramToken.length() == 0 || telegramChat.length() == 0 || !wifiReady()) return false;
  WiFiClientSecure client;
  client.setInsecure();
  HTTPClient http;
  http.setConnectTimeout(5000);
  http.setTimeout(5000);
  http.begin(client, "https://api.telegram.org/bot" + telegramToken + "/sendMessage");
  http.addHeader("Content-Type", "application/json");
  JsonDocument body;
  body["chat_id"] = telegramChat;
  body["text"] = text;
  String payload;
  serializeJson(body, payload);
  int status = http.POST(payload);
  http.end();
  Serial.printf("Direct Telegram alarm: HTTP %d\n", status);
  return status == HTTP_CODE_OK;
}

String directAlarmText() {
  String what;
  if (flameThreshold && flameDetected) what += "Flame detected. ";
  if (smokeWarmedUp() && smokeLevel >= smokeThreshold) what += "Smoke " + String(smokeLevel) + ". ";
  if (dhtWorking() && temperature >= temperatureThreshold) what += "Temperature " + String(temperature, 1) + " C. ";
  return String("FIRE ALARM from sensor ") + nodeCode + (roomName.length() ? " (" + roomName + ")" : "") + "\n" + what +
    "\nThe SafeLab server cannot be reached, so this came straight from the sensor. Check the room and call 999 if there is a fire.";
}

// The phone app listens for this name to tell which lab it is in.
void startBeacon() {
  BLEDevice::init(nodeCode);
  BLEAdvertising* advertising = BLEDevice::getAdvertising();
  BLEAdvertisementData data;
  data.setFlags(0x06);
  data.setName(nodeCode);
  advertising->setAdvertisementData(data);
  advertising->start();
  Serial.printf("Bluetooth beacon on: %s\n", nodeCode);
}

bool sendReading() {
  if (!dhtWorking() || !wifiReady() || !clockReady()) return false;
  String timestamp = nowIso();
  if (timestamp.length() == 0) return false;

  JsonDocument body;
  body["node_code"] = nodeCode;
  body["device_sequence_number"] = sequenceBase + readingCounter;
  body["temperature"] = serialized(String(temperature, 2));
  body["humidity"] = serialized(String(humidity, 2));
  body["smoke_level"] = smokeLevel;
  body["flame_detected"] = flameDetected;
  body["wifi_rssi"] = WiFi.RSSI();
  body["firmware_version"] = firmwareVersion;
  body["recorded_at"] = timestamp;
  int status = postJson("/api/device/readings", body);
  Serial.printf("Reading #%lu sent: HTTP %d\n", (unsigned long) readingCounter, status);
  if (status == HTTP_CODE_CREATED || status == HTTP_CODE_OK) {
    readingCounter++;
    return true;
  }
  return false;
}

void sendHeartbeat() {
  if (!wifiReady() || !clockReady()) return;
  // Give the DHT22 its first read after power-up before treating it as faulty.
  if (!dhtWorking() && millis() > dhtStaleMs) {
    Serial.println("DHT22 not responding: heartbeat paused so the server reports this node offline.");
    return;
  }
  String timestamp = nowIso();
  if (timestamp.length() == 0) return;

  JsonDocument body;
  body["node_code"] = nodeCode;
  body["device_sequence"] = sequenceBase + heartbeatCounter;
  body["incident_mode"] = incidentMode;
  // Powered over USB, so there is no battery level to report.
  body["wifi_rssi"] = WiFi.RSSI();
  body["firmware_version"] = firmwareVersion;
  body["reported_at"] = timestamp;
  int status = postJson("/api/device/heartbeat", body);
  if (status == HTTP_CODE_CREATED || status == HTTP_CODE_OK) {
    heartbeatCounter++;
  } else {
    Serial.printf("Heartbeat failed: HTTP %d\n", status);
  }
}

void printStatus() {
  Serial.printf("Temp %.1f C | Humidity %.0f%% | Smoke %d%s | Flame %s | Wi-Fi %s | %s\n",
    temperature, humidity, smokeLevel, smokeWarmedUp() ? "" : " (warming up)",
    flameDetected ? "YES" : "no",
    WiFi.status() == WL_CONNECTED ? "ok" : "offline",
    incidentMode ? "ALARM" : "normal");
}

void setup() {
  Serial.begin(115200);
  pinMode(flamePin, INPUT_PULLUP);
  // Quiet before the pin becomes an output, so the buzzer does not chirp at start-up.
  digitalWrite(buzzerPin, buzzerActiveLow ? HIGH : LOW);
  pinMode(buzzerPin, OUTPUT);
  pinMode(ledPin, OUTPUT);
  setLocalAlarm(false);
  dht.begin();

  preferences.begin("safelab", false);
  uint32_t bootCount = preferences.getUInt("boot", 0) + 1;
  preferences.putUInt("boot", bootCount);
  sequenceBase = (uint64_t) bootCount * 1000000ULL;
  telegramToken = preferences.getString("tg_token", "");
  telegramChat = preferences.getString("tg_chat", "");
  roomName = preferences.getString("room", "");
  Serial.printf("\nSafeLab node %s, firmware %s, boot %lu\n", nodeCode, firmwareVersion, (unsigned long) bootCount);

  beep(1);
  WiFi.mode(WIFI_STA);
  WiFi.setAutoReconnect(true);
  WiFi.begin(wifiSsid, wifiPassword);
  lastWifiAttemptAt = millis();
  configTime(utcOffsetSeconds, 0, ntpServer);
  startBeacon();
  lastServerOkAt = millis();
}

void loop() {
  unsigned long now = millis();

  if (now - lastSensorCheckAt >= sensorCheckMs) {
    lastSensorCheckAt = now;
    readSensors();
    bool emergency = emergencyNow();
    setLocalAlarm(emergency);
    if (emergency && !incidentMode) {
      Serial.println("ALARM: threshold crossed, reporting now.");
      lastReadingAt = 0;
      nextUploadAllowedAt = 0;
    }
    incidentMode = emergency;
    if (!emergency) lastDirectAlarmAt = 0;
  }

  if (now - lastSerialPrintAt >= serialPrintMs) {
    lastSerialPrintAt = now;
    printStatus();
  }

  if (WiFi.status() != WL_CONNECTED) {
    wifiReady();
    return;
  }

  // A fire, and the server has not answered for a while: tell the safety group directly, then every 5 minutes.
  if (incidentMode && millis() - lastServerOkAt >= serverDownMs &&
      (lastDirectAlarmAt == 0 || millis() - lastDirectAlarmAt >= directAlarmRepeatMs)) {
    lastDirectAlarmAt = millis();
    if (!sendTelegramDirect(directAlarmText())) lastDirectAlarmAt = millis() - directAlarmRepeatMs + 30000;
  }

  // Retry quickly until the first configuration arrives, then refresh every five minutes.
  unsigned long configEveryMs = configLoaded ? configIntervalMs : wifiRetryMs;
  if (lastConfigAt == 0 || now - lastConfigAt >= configEveryMs) fetchConfiguration();

  if (now - lastHeartbeatAt >= heartbeatMs || lastHeartbeatAt == 0) {
    lastHeartbeatAt = now;
    sendHeartbeat();
  }

  unsigned long readingMs = incidentMode ? incidentReadingMs : normalReadingMs;
  bool due = lastReadingAt == 0 || now - lastReadingAt >= readingMs;
  // A fire during the MQ-2 warm-up is still reported.
  if ((smokeWarmedUp() || incidentMode) && due && (long) (now - nextUploadAllowedAt) >= 0) {
    lastReadingAt = now;
    if (sendReading()) {
      retryDelayMs = 1000;
    } else {
      // Back off without blocking, so the local alarm keeps running.
      nextUploadAllowedAt = now + retryDelayMs;
      retryDelayMs = min(retryDelayMs * 2, 30000UL);
    }
  }
}

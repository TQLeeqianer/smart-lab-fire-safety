#include <WiFi.h>
#include <HTTPClient.h>
#include <DHT.h>
#include <ArduinoJson.h>
#include <Preferences.h>
#include <time.h>

const char* wifiSsid = "YOUR_WIFI_SSID";
const char* wifiPassword = "YOUR_WIFI_PASSWORD";
const char* serverBaseUrl = "http://YOUR_SERVER_IP:8000";
const char* deviceApiKey = "YOUR_DEVICE_API_KEY";
const char* nodeCode = "NODE-001";

constexpr int dhtPin = 4;
constexpr int dhtType = DHT22;
constexpr int smokePin = 34;
constexpr int flamePin = 27;
constexpr int buzzerPin = 26;
constexpr int ledPin = 2;
constexpr unsigned long readingIntervalMs = 15000;
constexpr unsigned long configIntervalMs = 300000;
constexpr unsigned long wifiTimeoutMs = 10000;
constexpr long utcOffsetSeconds = 8 * 60 * 60;
const char* ntpServer = "pool.ntp.org";

DHT dht(dhtPin, dhtType);
Preferences preferences;
unsigned long lastReadingAt = 0;
unsigned long lastConfigAt = 0;
unsigned long deviceSequenceNumber = 0;
unsigned long retryDelayMs = 1000;
float temperatureThreshold = 45.0;
int smokeThreshold = 450;
bool flameThreshold = true;
bool clockConfigured = false;

bool connectWifi() {
  if (WiFi.status() == WL_CONNECTED) return true;
  WiFi.begin(wifiSsid, wifiPassword);
  unsigned long startedAt = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - startedAt < wifiTimeoutMs) delay(500);
  return WiFi.status() == WL_CONNECTED;
}

bool syncClock() {
  if (clockConfigured) return true;
  configTime(utcOffsetSeconds, 0, ntpServer);
  struct tm timeInfo;
  clockConfigured = getLocalTime(&timeInfo, wifiTimeoutMs);
  return clockConfigured;
}

String recordedAt() {
  struct tm timeInfo;
  if (!getLocalTime(&timeInfo)) return "";
  char timestamp[30];
  strftime(timestamp, sizeof(timestamp), "%Y-%m-%dT%H:%M:%S+08:00", &timeInfo);
  return String(timestamp);
}

void setLocalAlarm(bool active) {
  digitalWrite(ledPin, active ? HIGH : LOW);
  digitalWrite(buzzerPin, active ? HIGH : LOW);
}

void fetchThresholds() {
  if (!connectWifi()) return;
  HTTPClient http;
  http.begin(String(serverBaseUrl) + "/api/device/configuration?node_code=" + nodeCode);
  http.addHeader("X-Device-Key", deviceApiKey);
  if (http.GET() == HTTP_CODE_OK) {
    JsonDocument response;
    if (deserializeJson(response, http.getString()) == DeserializationError::Ok) {
      temperatureThreshold = response["temperature_threshold"] | temperatureThreshold;
      smokeThreshold = response["smoke_threshold"] | smokeThreshold;
      flameThreshold = response["flame_threshold"] | flameThreshold;
    }
  }
  http.end();
  lastConfigAt = millis();
}

bool sendReading(float temperature, float humidity, int smokeLevel, bool flameDetected) {
  if (!connectWifi() || !syncClock()) return false;
  String timestamp = recordedAt();
  if (timestamp.length() == 0) return false;

  HTTPClient http;
  http.begin(String(serverBaseUrl) + "/api/device/readings");
  http.addHeader("Content-Type", "application/json");
  http.addHeader("X-Device-Key", deviceApiKey);
  String payload = "{\"node_code\":\"" + String(nodeCode) +
    "\",\"device_sequence_number\":" + String(deviceSequenceNumber) +
    ",\"temperature\":" + String(temperature, 2) +
    ",\"humidity\":" + String(humidity, 2) +
    ",\"smoke_level\":" + String(smokeLevel) +
    ",\"flame_detected\":" + String(flameDetected ? "true" : "false") +
    ",\"recorded_at\":\"" + timestamp + "\"}";
  int status = http.POST(payload);
  http.end();
  return status == HTTP_CODE_CREATED || status == HTTP_CODE_OK;
}

void setup() {
  pinMode(flamePin, INPUT);
  pinMode(buzzerPin, OUTPUT);
  pinMode(ledPin, OUTPUT);
  setLocalAlarm(false);
  dht.begin();
  preferences.begin("safelab", false);
  deviceSequenceNumber = preferences.getULong("sequence", 0);
  if (connectWifi()) {
    syncClock();
    fetchThresholds();
  }
}

void loop() {
  if (millis() - lastReadingAt < readingIntervalMs) return;
  lastReadingAt = millis();
  if (millis() - lastConfigAt >= configIntervalMs) fetchThresholds();

  float temperature = dht.readTemperature();
  float humidity = dht.readHumidity();
  if (isnan(temperature) || isnan(humidity)) return;

  int smokeLevel = analogRead(smokePin);
  bool flameDetected = digitalRead(flamePin) == LOW;
  bool emergency = (flameThreshold && flameDetected)
    || smokeLevel >= smokeThreshold
    || temperature >= temperatureThreshold;
  setLocalAlarm(emergency);

  if (sendReading(temperature, humidity, smokeLevel, flameDetected)) {
    deviceSequenceNumber++;
    preferences.putULong("sequence", deviceSequenceNumber);
    retryDelayMs = 1000;
  } else {
    delay(retryDelayMs);
    retryDelayMs = min(retryDelayMs * 2, 30000UL);
  }
}

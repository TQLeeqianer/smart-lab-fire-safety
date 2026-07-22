#include <WiFi.h>
#include <HTTPClient.h>
#include <DHT.h>
#include <time.h>

const char* wifiSsid = "YOUR_WIFI_SSID";
const char* wifiPassword = "YOUR_WIFI_PASSWORD";
const char* apiUrl = "http://YOUR_SERVER_IP:8000/api/device/readings";
const char* deviceApiKey = "YOUR_DEVICE_API_KEY";
const char* nodeCode = "NODE-001";

constexpr int dhtPin = 4;
constexpr int dhtType = DHT22;
constexpr int smokePin = 34;
constexpr int flamePin = 27;
constexpr int buzzerPin = 26;
constexpr int ledPin = 2;
constexpr int localSmokeThreshold = 450;
constexpr float localTemperatureThreshold = 45.0;
constexpr unsigned long readingIntervalMs = 15000;
constexpr unsigned long wifiTimeoutMs = 10000;
constexpr long utcOffsetSeconds = 8 * 60 * 60;
const char* ntpServer = "pool.ntp.org";

DHT dht(dhtPin, dhtType);
unsigned long lastReadingAt = 0;
bool clockConfigured = false;

bool connectWifi() {
  if (WiFi.status() == WL_CONNECTED) return true;
  WiFi.begin(wifiSsid, wifiPassword);
  unsigned long startedAt = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - startedAt < wifiTimeoutMs) {
    delay(500);
  }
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

void sendReading(float temperature, float humidity, int smokeLevel, bool flameDetected) {
  if (!connectWifi() || !syncClock()) return;
  String timestamp = recordedAt();
  if (timestamp.length() == 0) return;

  HTTPClient http;
  http.begin(apiUrl);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("X-Device-Key", deviceApiKey);
  String payload = "{\"node_code\":\"" + String(nodeCode) +
    "\",\"temperature\":" + String(temperature, 2) +
    ",\"humidity\":" + String(humidity, 2) +
    ",\"smoke_level\":" + String(smokeLevel) +
    ",\"flame_detected\":" + String(flameDetected ? "true" : "false") +
    ",\"recorded_at\":\"" + timestamp + "\"}";
  http.POST(payload);
  http.end();
}

void setup() {
  pinMode(flamePin, INPUT);
  pinMode(buzzerPin, OUTPUT);
  pinMode(ledPin, OUTPUT);
  setLocalAlarm(false);
  dht.begin();
  if (connectWifi()) syncClock();
}

void loop() {
  if (millis() - lastReadingAt < readingIntervalMs) return;
  lastReadingAt = millis();

  float temperature = dht.readTemperature();
  float humidity = dht.readHumidity();
  if (isnan(temperature) || isnan(humidity)) return;

  int smokeLevel = analogRead(smokePin);
  bool flameDetected = digitalRead(flamePin) == LOW;
  bool emergency = flameDetected || smokeLevel >= localSmokeThreshold || temperature >= localTemperatureThreshold;
  setLocalAlarm(emergency);
  sendReading(temperature, humidity, smokeLevel, flameDetected);
}

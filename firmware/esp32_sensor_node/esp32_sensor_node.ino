#include <WiFi.h>
#include <HTTPClient.h>
#include <DHT.h>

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

DHT dht(dhtPin, dhtType);
unsigned long lastReadingAt = 0;

void connectWifi() {
  WiFi.begin(wifiSsid, wifiPassword);
  while (WiFi.status() != WL_CONNECTED) {
    delay(500);
  }
}

void setLocalAlarm(bool active) {
  digitalWrite(ledPin, active ? HIGH : LOW);
  digitalWrite(buzzerPin, active ? HIGH : LOW);
}

void sendReading(float temperature, float humidity, int smokeLevel, bool flameDetected) {
  if (WiFi.status() != WL_CONNECTED) {
    connectWifi();
  }

  HTTPClient http;
  http.begin(apiUrl);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("X-Device-Key", deviceApiKey);
  String payload = "{\"node_code\":\"" + String(nodeCode) +
    "\",\"temperature\":" + String(temperature, 2) +
    ",\"humidity\":" + String(humidity, 2) +
    ",\"smoke_level\":" + String(smokeLevel) +
    ",\"flame_detected\":" + String(flameDetected ? "true" : "false") +
    ",\"recorded_at\":\"2026-01-01T00:00:00+00:00\"}";
  http.POST(payload);
  http.end();
}

void setup() {
  pinMode(flamePin, INPUT);
  pinMode(buzzerPin, OUTPUT);
  pinMode(ledPin, OUTPUT);
  setLocalAlarm(false);
  dht.begin();
  connectWifi();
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

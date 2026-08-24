/*
  IWQM ESP32 - BYETHOST HTTPS VERSION
  Station: ST-002

  REQUIRED LIBRARIES:
  - ArduinoJson by Benoit Blanchon
  - OneWire by Paul Stoffregen
  - DallasTemperature by Miles Burton

  IMPORTANT FOR BYETHOST:
  1. ESP32 needs normal Internet access through Wi-Fi.
  2. RECEIVE_URL points to the external Cloudflare Worker /api/receive endpoint.
  3. HTTPS uses WiFiClientSecure with setInsecure() for easier capstone testing.
  4. If Serial Monitor shows /aes.js, toNumbers(), or an HTML <script> page,
     ByetHost JavaScript protection intercepted the request BEFORE receive.php.
     that response came from ByetHost before the PHP API response was delivered.
  5. Test /api/iot_probe.php first. It does not use the database.
*/

#include <WiFi.h>
#include <HTTPClient.h>
#include <WiFiClientSecure.h>
#include <ArduinoJson.h>
#include <OneWire.h>
#include <DallasTemperature.h>

// ====== EDIT THESE 2 WI-FI SETTINGS ======
const char* WIFI_SSID = "PUT_WIFI_NAME_HERE";
const char* WIFI_PASSWORD = "PUT_WIFI_PASSWORD_HERE";

// HYBRID HOSTING: website stays on ByetHost, sensor API uses Cloudflare Workers.
// After deploying cloudflare_worker, replace YOUR_SUBDOMAIN below with your workers.dev subdomain.
#define SENSOR_API_BASE "https://iwqm-receiver.YOUR_SUBDOMAIN.workers.dev"
const char* BASE_URL = SENSOR_API_BASE;
const char* RECEIVE_URL = SENSOR_API_BASE "/api/receive";
const char* PROBE_URL = SENSOR_API_BASE "/api/ping";

const char* API_KEY = "IWQM_STN-002";
const char* STATION_CODE = "ST-002";

// ====== ESP32 PINS ======
#define PH_PIN          34
#define TDS_PIN         32
#define TURBIDITY_PIN   35
#define ONE_WIRE_BUS     4

// Hardware wiring ratios.
// Turbidity uses the 10k + 10k divider used in your setup.
const float TURBIDITY_DIVIDER_RATIO = 2.0;
// TDS is set for direct 3.3V-safe AOUT -> ESP32 ADC wiring.
// Change to 2.0 only if you ALSO installed a 10k + 10k divider on TDS AOUT.
const float TDS_DIVIDER_RATIO = 1.0;

// pH calibration constants. Recalibrate when your final probe/module is installed.
float phSlope = -5.70;
float phIntercept = 21.34;

// Default deployment interval: 2 hours. The server Device_Config can override this.
unsigned long monitoringIntervalMs = 7200UL * 1000UL;
unsigned long lastSendMs = 0;
unsigned long readingNo = 0;
bool deviceEnabled = true;

OneWire oneWire(ONE_WIRE_BUS);
DallasTemperature tempSensor(&oneWire);

float readAdcVoltage(int pin, float dividerRatio = 1.0) {
  const int samples = 30;
  uint32_t sum = 0;

  for (int i = 0; i < samples; i++) {
    sum += analogRead(pin);
    delay(8);
  }

  float raw = sum / (float)samples;
  float voltageAtEsp32 = (raw / 4095.0) * 3.3;
  return voltageAtEsp32 * dividerRatio;
}

float calculatePH(float voltage) {
  float ph = (phSlope * voltage) + phIntercept;
  if (ph < 0) ph = 0;
  if (ph > 14) ph = 14;
  return ph;
}

float readTemperatureC() {
  tempSensor.requestTemperatures();
  float tempC = tempSensor.getTempCByIndex(0);

  if (tempC == DEVICE_DISCONNECTED_C || tempC < -20 || tempC > 85) {
    Serial.println("WARNING: DS18B20 not detected. Sending 0.00 C.");
    return 0.00;
  }
  return tempC;
}

float calculateTurbidityNTU(float voltage) {
  // Starting conversion only. Replace with your final turbidity calibration curve.
  float ntu = -1120.4 * voltage * voltage + 5742.3 * voltage - 4352.9;
  if (ntu < 0) ntu = 0;
  if (ntu > 3000) ntu = 3000;
  return ntu;
}

float calculateTDSPPM(float voltage, float temperatureC) {
  float compensationCoefficient = 1.0 + 0.02 * (temperatureC - 25.0);
  if (compensationCoefficient <= 0.0) compensationCoefficient = 1.0;
  float compensationVoltage = voltage / compensationCoefficient;

  float tds = (133.42 * compensationVoltage * compensationVoltage * compensationVoltage
              - 255.86 * compensationVoltage * compensationVoltage
              + 857.39 * compensationVoltage) * 0.5;

  if (tds < 0) tds = 0;
  if (tds > 3000) tds = 3000;
  return tds;
}

bool connectWiFi() {
  if (WiFi.status() == WL_CONNECTED) return true;

  Serial.print("Connecting to WiFi");
  WiFi.mode(WIFI_STA);
  WiFi.setSleep(false);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  unsigned long startAttempt = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - startAttempt < 20000) {
    Serial.print(".");
    delay(500);
  }

  Serial.println();
  if (WiFi.status() == WL_CONNECTED) {
    Serial.print("Connected. ESP32 IP: ");
    Serial.println(WiFi.localIP());
    Serial.print("Gateway: ");
    Serial.println(WiFi.gatewayIP());
    Serial.print("Server base URL: ");
    Serial.println(BASE_URL);
    Serial.print("Exact receive endpoint: ");
    Serial.println(RECEIVE_URL);
    return true;
  }

  Serial.println("WiFi connection failed.");
  return false;
}

void printHttpHint(int httpCode, const String& response) {
  if (httpCode < 0) {
    Serial.println("HINT: HTTPS failed. Check Wi-Fi Internet access, DNS, and SENSOR_API_BASE.");
  } else if (httpCode == 403 || httpCode == 401) {
    Serial.println("HINT: Check API_KEY and STATION_CODE in the Worker configuration.");
  } else if (httpCode == 404) {
    Serial.println("HINT: Check SENSOR_API_BASE and confirm the Cloudflare Worker is deployed.");
  } else if (httpCode >= 500) {
    Serial.println("HINT: Open the Worker /api/ping endpoint and check the D1 binding/schema.");
  }

  bool byetChallenge = response.indexOf("/aes.js") >= 0 ||
                       response.indexOf("toNumbers(") >= 0 ||
                       response.indexOf("document.cookie") >= 0;

  if (byetChallenge) {
    Serial.println("IMPORTANT: HTML/JavaScript challenge detected unexpectedly.");
    Serial.println("The configured sensor API did not return Worker JSON.");
    Serial.println("Check that SENSOR_API_BASE points to the deployed Cloudflare Worker.");
    Serial.println("The ESP32 should never POST readings to the ByetHost domain in hybrid mode.");
  } else if (response.indexOf("<html") >= 0 || response.indexOf("<!doctype") >= 0 || response.indexOf("<script") >= 0) {
    Serial.println("HINT: Server returned HTML instead of IWQM JSON.");
  }
}

bool probeServer() {
  if (WiFi.status() != WL_CONNECTED && !connectWiFi()) return false;

  WiFiClientSecure client;
  client.setInsecure();
  HTTPClient http;
  String url = String(PROBE_URL);

  Serial.println("GET probe: " + url);
  if (!http.begin(client, url)) {
    Serial.println("Could not start probe HTTPS request.");
    return false;
  }

  http.setTimeout(15000);
  http.addHeader("Accept", "application/json");
  http.addHeader("User-Agent", "IWQM-ESP32/1.0");

  int httpCode = http.GET();
  String response = http.getString();

  Serial.print("Probe HTTP code: ");
  Serial.println(httpCode);
  Serial.println(response);

  bool ok = false;
  if (httpCode == 200) {
    StaticJsonDocument<512> doc;
    DeserializationError error = deserializeJson(doc, response);
    ok = !error && doc["ok"] == true;
  }

  if (!ok) printHttpHint(httpCode, response);
  http.end();
  return ok;
}

void getConfigFromServer() {
  if (WiFi.status() != WL_CONNECTED) return;

  WiFiClientSecure client;
  client.setInsecure(); // Capstone testing: skips certificate-chain validation.
  HTTPClient http;
  String url = String(BASE_URL) + "/api/device-config?station_code=" + STATION_CODE + "&api_key=" + API_KEY;

  Serial.println("GET config: " + url);
  if (!http.begin(client, url)) {
    Serial.println("Could not start config HTTP request.");
    return;
  }
  http.setTimeout(15000);
  http.addHeader("Accept", "application/json");
  http.addHeader("User-Agent", "IWQM-ESP32/1.0");

  int httpCode = http.GET();
  String response = http.getString();

  Serial.print("Config HTTP code: ");
  Serial.println(httpCode);
  Serial.println(response);

  if (httpCode == 200) {
    StaticJsonDocument<768> doc;
    DeserializationError error = deserializeJson(doc, response);
    if (!error && doc["ok"] == true) {
      deviceEnabled = doc["device_enabled"] | true;
      unsigned long seconds = doc["monitoring_interval_seconds"] | 7200;
      if (seconds < 60) seconds = 60;
      monitoringIntervalMs = seconds * 1000UL;

      Serial.print("Device enabled: ");
      Serial.println(deviceEnabled ? "YES" : "NO");
      Serial.print("Interval seconds: ");
      Serial.println(seconds);
    } else {
      Serial.print("Config JSON parse error: ");
      Serial.println(error.c_str());
    }
  } else {
    printHttpHint(httpCode, response);
  }

  http.end();
}

bool postReadingToServer() {
  if (WiFi.status() != WL_CONNECTED && !connectWiFi()) return false;

  float phVoltage = readAdcVoltage(PH_PIN, 1.0);
  float tempC = readTemperatureC();
  float turbidityVoltage = readAdcVoltage(TURBIDITY_PIN, TURBIDITY_DIVIDER_RATIO);
  float tdsVoltage = readAdcVoltage(TDS_PIN, TDS_DIVIDER_RATIO);

  float ph = calculatePH(phVoltage);
  float turbidity = calculateTurbidityNTU(turbidityVoltage);
  float tds = calculateTDSPPM(tdsVoltage, tempC);

  readingNo++;

  // Send RAW MEASURED VALUES. Threshold classification is done by receive.php
  // so both stations always use exactly the same rules.
  StaticJsonDocument<1024> doc;
  doc["api_key"] = API_KEY;
  doc["station_id"] = 2;
  doc["station_code"] = STATION_CODE;
  doc["reading_no"] = readingNo;
  doc["uptime_ms"] = millis();
  doc["timezone"] = "Asia/Manila";
  doc["gmt_offset"] = "GMT+8";

  doc["ph"] = ph;
  doc["pH"] = ph; // compatibility with older receive.php versions
  doc["ph_voltage"] = phVoltage;
  doc["temperature"] = tempC;
  doc["turbidity"] = turbidity;
  doc["turbidity_voltage"] = turbidityVoltage;
  doc["tds"] = tds;
  doc["tds_voltage"] = tdsVoltage;

  doc["battery_voltage"] = 0.00;
  doc["wifi_rssi"] = WiFi.RSSI();
  doc["api_source"] = "ESP32 ST-002";
  doc["remarks"] = "Sent from ESP32 to Cloudflare Worker";

  String body;
  serializeJson(doc, body);

  WiFiClientSecure client;
  client.setInsecure(); // Capstone testing: skips certificate-chain validation.
  HTTPClient http;
  String url = String(RECEIVE_URL);

  Serial.println();
  Serial.println("========== SENDING READING ==========");
  Serial.println("POST URL: " + url);
  Serial.println(body);

  if (!http.begin(client, url)) {
    Serial.println("Could not start POST request.");
    return false;
  }

  http.setTimeout(20000);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Accept", "application/json");
  http.addHeader("User-Agent", "IWQM-ESP32/1.0");
  http.addHeader("X-API-Key", API_KEY);

  int httpCode = http.POST(body);
  String response = http.getString();

  Serial.print("POST HTTP code: ");
  Serial.println(httpCode);
  Serial.print("Server response: ");
  Serial.println(response);

  bool saved = false;
  if (httpCode == 200) {
    StaticJsonDocument<1024> responseDoc;
    DeserializationError error = deserializeJson(responseDoc, response);
    if (!error && responseDoc["ok"] == true) {
      saved = true;
      Serial.print("SUCCESS. Saved reading ID: ");
      Serial.println((unsigned long)(responseDoc["reading_id"] | 0));
    } else {
      Serial.print("Response JSON parse/error: ");
      Serial.println(error.c_str());
    }
  }

  if (!saved) printHttpHint(httpCode, response);
  http.end();
  Serial.println("=====================================");
  return saved;
}

void setup() {
  Serial.begin(115200);
  delay(1000);

  analogReadResolution(12);
  analogSetPinAttenuation(PH_PIN, ADC_11db);
  analogSetPinAttenuation(TDS_PIN, ADC_11db);
  analogSetPinAttenuation(TURBIDITY_PIN, ADC_11db);

  tempSensor.begin();

  if (connectWiFi()) {
    probeServer();
    getConfigFromServer();
    if (deviceEnabled) {
      postReadingToServer();
    }
  }
  lastSendMs = millis();
}

void loop() {
  connectWiFi();

  if (millis() - lastSendMs >= monitoringIntervalMs) {
    getConfigFromServer();

    if (deviceEnabled) {
      postReadingToServer();
    } else {
      Serial.println("Device disabled by server config. Reading not sent.");
    }

    lastSendMs = millis();
  }

  delay(1000);
}

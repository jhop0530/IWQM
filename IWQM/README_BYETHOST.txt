IWQM BYETHOST VERSION - NIA THEME
Domain prepared for: https://capstone.byethost7.com

WHAT THIS PACKAGE CONTAINS
- htdocs/                         Upload the CONTENTS of this folder to ByetHost htdocs.
- htdocs/database/iwqm_byethost.sql
- htdocs/esp32_node1_station_1/   Node 1 / ST-001 Arduino sketch
- htdocs/esp32_node2_station_2/   Node 2 / ST-002 Arduino sketch
- NIA green-and-white theme and NIA logo
- Updated API, dashboard JavaScript, diagnostics, and ESP32 HTTPS handling

IMPORTANT
The MySQL details from your existing ByetHost project are already placed in:
  htdocs/includes/config.php

If you recreate/change your ByetHost database, update config.php again using the
new MySQL Host, Database Name, Username, and Password from VistaPanel.

============================================================
A. UPLOAD THE WEBSITE
============================================================
1. Open ByetHost File Manager or FTP.
2. Open your hosting htdocs directory.
3. Upload the CONTENTS inside this package's htdocs folder.

Correct layout for your current domain-root setup:
  htdocs/login.php
  htdocs/dashboard.php
  htdocs/api/receive.php
  htdocs/api/iot_probe.php
  htdocs/includes/config.php
  htdocs/assets/js/app.js

Do NOT create another IWQM_BYETHOST folder inside htdocs unless you intentionally
want the website in a subfolder.

============================================================
B. DATABASE
============================================================
Because you already have an existing ByetHost IWQM database, test the new files
FIRST without importing SQL. Your previous ByetHost package already used the same
main Sensor_Reading / Monitoring_Station structure.

Only if tables are missing, or if you intentionally want a fresh/reset database:
1. Export/back up your current database/readings first.
2. Open ByetHost phpMyAdmin.
3. Select your existing assigned database.
4. Import:
   database/iwqm_byethost.sql

WARNING: iwqm_byethost.sql is a FRESH INSTALL/RESET script. It drops and rebuilds
the IWQM tables and inserts initial sample data. Do not import it over readings you
need to keep unless you already backed them up.

Default login after a fresh import:
  Username: admin
  Password: admin123

============================================================
C. TEST PHP AND MYSQL FIRST
============================================================
Open in a browser:
  https://capstone.byethost7.com/api/iot_probe.php

Expected result:
  JSON containing "ok": true

This endpoint does NOT use MySQL. It confirms that the request reached IWQM PHP.

Next open:
  https://capstone.byethost7.com/api/ping.php

Expected result:
  "database_connected": true

If ping fails but iot_probe works, the problem is MySQL/config.php, not JavaScript.

Then login to the system and open:
  https://capstone.byethost7.com/api/test_insert.php?station_id=1

This endpoint is admin-only. If it inserts a record successfully, PHP + MySQL +
Sensor_Reading are working.

You can also use the admin-only browser POST test:
  https://capstone.byethost7.com/BROWSER_RECEIVE_TEST.php

============================================================
D. ESP32 NODE 1 / ST-001
============================================================
Open:
  htdocs/esp32_node1_station_1/esp32_node1_station_1.ino

Edit only your Wi-Fi credentials first:
  WIFI_SSID
  WIFI_PASSWORD

Already set in the sketch:
  BASE_URL    = https://capstone.byethost7.com
  STATION_CODE = ST-001
  API_KEY      = IWQM_STN-001

Required Arduino libraries:
- ArduinoJson
- OneWire
- DallasTemperature

The sketch uses WiFiClientSecure for HTTPS and calls:
  /api/iot_probe.php
  /api/device_config.php
  /api/receive.php

============================================================
E. ESP32 NODE 2 / ST-002
============================================================
Open:
  htdocs/esp32_node2_station_2/esp32_node2_station_2.ino

Already set:
  BASE_URL     = https://capstone.byethost7.com
  STATION_CODE = ST-002
  API_KEY      = IWQM_STN-002

============================================================
F. VERY IMPORTANT - BYETHOST JAVASCRIPT PROTECTION
============================================================
Your earlier ESP32 response contained an HTML page with JavaScript such as:
  /aes.js
  toNumbers(...)
  document.cookie

If the new ESP32 Serial Monitor STILL shows that kind of HTML instead of JSON,
then ByetHost is intercepting the request BEFORE api/receive.php executes.

That is not a bug in app.js, receive.php, or MySQL. A normal browser can execute
the JavaScript challenge and receive a cookie, but an ESP32 HTTP client cannot
execute browser JavaScript.

This package detects that response and prints:
  IMPORTANT: BYETHOST JAVASCRIPT PROTECTION DETECTED.

The new /api/iot_probe.php is useful because it does not touch MySQL. If the
ESP32 cannot receive its simple JSON and receives the AES/JavaScript page instead,
we have confirmed that the hosting protection is the blocking point.

There is no PHP or website-JavaScript fix inside your htdocs that can force
receive.php to run when the hosting security layer blocks the ESP32 first.

============================================================
G. APP.JS / DASHBOARD CHANGES
============================================================
- API URLs are generated from the detected application base path.
- API calls use no-cache behavior.
- Overlapping auto-refresh calls are prevented.
- HTML returned instead of JSON is detected.
- ByetHost AES/JavaScript challenge responses are identified separately.
- Dashboard server connection status is shown.
- NIA green-and-white theme and NIA logo are retained.

============================================================
H. DATABASE / API DATA FLOW
============================================================
ESP32 -> api/receive.php -> Sensor_Reading -> dashboard/history

Station keys:
  ST-001 -> IWQM_STN-001
  ST-002 -> IWQM_STN-002

Threshold classification is performed in receive.php/helpers.php so both nodes
use the same classification rules.

Deployment interval defaults to 7200 seconds (2 hours), and Device_Config can
change the interval with a minimum of 60 seconds in the current ESP32 sketch.

============================================================
I. IF READINGS DO NOT ARRIVE
============================================================
Check in this order:
1. ESP32 is connected to Wi-Fi and has Internet.
2. ESP32 /api/iot_probe.php response is real JSON, not an AES/HTML page.
3. /api/ping.php shows database_connected=true in a browser.
4. STATION_CODE and API_KEY match each other.
5. Monitoring_Station contains ST-001 / ST-002.
6. Sensor_Reading exists.
7. Browser admin test can insert a reading.
8. Serial Monitor response from /api/receive.php is JSON with "ok": true.

If step 2 fails because of the ByetHost JavaScript challenge, changing receive.php
or app.js will not solve the direct ESP32 connection because the request never
reaches those files.

IWQM BYETHOST FIX - 2026-08-16

This build fixes two browser-side problems seen on ByetHost:

1. "Cannot set properties of null (setting 'textContent')"
   - Dashboard JavaScript is now defensive when HTML and cached JS versions differ.
   - CSS/JS cache version was changed so browsers request the updated files.

2. "ByetHost JavaScript protection intercepted the API request (HTTP 200)"
   - The browser dashboard no longer depends on fetch() to api/latest.php on ByetHost.
   - Dashboard data is rendered from PHP/MySQL on page load.
   - A hidden same-origin browser iframe bridge is used for dashboard refreshes. Browser
     navigation can execute ByetHost's JavaScript challenge, unlike fetch()/ESP32.
   - Historical Records, Manage Users, and Manage Stations now load directly from
     PHP/MySQL and use normal page/form requests instead of JavaScript fetch calls.

USER ACCOUNTS
- users.php now renders AdminDepartment and MonitoringPersonnel_Department directly
  from MySQL. If the tables exist, accounts will be visible even if ByetHost blocks
  AJAX/JSON calls.

IMPORTANT ESP32 LIMITATION
- This browser compatibility update does NOT make ByetHost's anti-bot JavaScript page
  executable by an ESP32. If the ESP32 still receives /aes.js, slowAES, document.cookie,
  or HTML instead of JSON, the request is being intercepted by the hosting layer before
  receive.php can return the IWQM JSON response.

UPLOAD
- Upload/replace ALL files inside IWQM_BYETHOST/htdocs to your ByetHost htdocs.
- Do not replace only app.js. dashboard.php, users.php, stations.php, history.php,
  includes/layout.php, CSS, and api/browser_bridge.php are part of the fix.
- After upload, hard refresh the browser (Ctrl+F5).

IWQM R11 - LOGIN ANIMATION + DASHBOARD LOAD FIX

Changes:
1. Dashboard app.js is now embedded by PHP from assets/js/app.js, eliminating the shared-hosting 404 that prevented the dashboard from initializing.
2. Static CSS/logo URLs use the configured public production domain instead of the auto-detected filesystem base path.
3. Root app.js fallback copy is included for troubleshooting.
4. Dashboard now falls back to server-rendered station/dashboard data when the Cloudflare sensor API is temporarily unavailable.
5. Leaflet failure no longer stops the rest of the dashboard; the map area shows a friendly fallback message.
6. Login page uses the NIA background photo with subtle animated zoom/parallax, glass-card entrance, floating logo, input focus motion, button sheen, and signing-in spinner.
7. Dark mode remains a simple neutral charcoal/slate theme; green is retained only where semantically appropriate (NIA identity/status indicators).

UPLOAD:
Upload the CONTENTS of this htdocs folder to the ByetHost htdocs directory. Do not upload the outer htdocs folder as a nested folder.
After upload, hard refresh with Ctrl+F5.

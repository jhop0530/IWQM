<?php
require_once __DIR__ . '/auth.php';

function render_header(string $title, string $active = 'dashboard'): void
{
    $user = current_user();
    $role = $user['role'] ?? '';
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#008f3b">
  <title><?= e($title) ?> - IWQM</title>
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
  <link rel="icon" type="image/png" href="<?= e(public_asset_url('assets/img/IoT Logo.png')) ?>?v=20260820-r11">
  <link rel="apple-touch-icon" href="<?= e(public_asset_url('assets/img/IoT Logo.png')) ?>?v=20260820-r11">
  <link rel="stylesheet" href="<?= e(public_asset_url('assets/css/style.css')) ?>?v=20260820-ui-r11">
</head>
<body>
<header class="topbar nia-topbar">
  <div class="nia-brand">
    <div class="nia-brand-logo-wrap">
      <img src="<?= e(public_asset_url('assets/img/IoT Logo.png')) ?>" alt="IoT system logo" class="nia-brand-logo">
    </div>
    <div class="nia-brand-copy">
      <span class="nia-agency-label">National Irrigation Administration</span>
      <h1>Irrigation Water Quality Monitoring System</h1>
      <p>IoT-Based Monitoring • WebGIS Mapping • Threshold Classification</p>
    </div>
  </div>
  <div class="userbar">
    <span class="nia-user-name"><?= e($user['full_name'] ?? 'User') ?></span>
    <span class="pill"><?= e($role === 'admin' ? 'Administrator' : 'Monitoring Personnel') ?></span>
    <button class="btn btn-muted system-theme-toggle" id="systemThemeToggle" type="button" aria-pressed="false" data-theme-toggle>🌙 Dark Mode</button>
    <a class="btn btn-muted" href="<?= e(app_url('logout.php')) ?>">Log out</a>
  </div>
</header>
<nav class="tabs nia-tabs">
  <a class="<?= $active === 'dashboard' ? 'active' : '' ?>" href="<?= e(app_url('dashboard.php')) ?>">Overview</a>
  <a class="<?= $active === 'history' ? 'active' : '' ?>" href="<?= e(app_url('history.php')) ?>">Historical Records</a>
  <?php if ($role === 'admin'): ?>
    <a class="<?= $active === 'stations' ? 'active' : '' ?>" href="<?= e(app_url('stations.php')) ?>">Manage Stations</a>
    <a class="<?= $active === 'users' ? 'active' : '' ?>" href="<?= e(app_url('users.php')) ?>">Manage Users</a>
  <?php endif; ?>
</nav>
<main class="container">
    <?php
}

function render_footer(): void
{
    ?>
</main>
<script>
window.IWQM_BASE_PATH = <?= json_encode(APP_BASE_PATH, JSON_UNESCAPED_SLASHES) ?>;
window.IWQM_BYETHOST_MODE = true;
window.IWQM_SENSOR_API_BASE = <?= json_encode(SENSOR_API_BASE_URL, JSON_UNESCAPED_SLASHES) ?>;
</script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<?php
// Inline the dashboard JavaScript from the server filesystem.
// This avoids the shared-hosting path/404 issue that previously prevented
// app.js from loading and left the dashboard stuck on "Loading stations...".
$appJsPath = dirname(__DIR__) . '/assets/js/app.js';
if (is_file($appJsPath)):
?>
<script id="iwqmAppInline">
<?php readfile($appJsPath); ?>
</script>
<?php else: ?>
<script>
console.error('IWQM application JavaScript is missing on the server.');
document.addEventListener('DOMContentLoaded', function(){
  var box = document.getElementById('stationList');
  if (box) box.innerHTML = '<p>Dashboard script is missing. Re-upload the complete assets folder.</p>';
});
</script>
<?php endif; ?>
<script>
(function(){
  function getSavedTheme(){
    try{ return localStorage.getItem("iwqmSystemTheme") || "light"; }catch(e){ return "light"; }
  }

  function applyTheme(theme){
    var t = theme === "dark" ? "dark" : "light";
    document.documentElement.setAttribute("data-theme", t);
    if(document.body){ document.body.setAttribute("data-theme", t); }
    try{ localStorage.setItem("iwqmSystemTheme", t); }catch(e){}

    document.querySelectorAll("#systemThemeToggle, [data-theme-toggle]").forEach(function(btn){
      btn.textContent = t === "dark" ? "☀ Light Mode" : "🌙 Dark Mode";
      btn.setAttribute("aria-pressed", t === "dark" ? "true" : "false");
      btn.classList.toggle("is-dark", t === "dark");
    });
  }

  window.IWQMSetTheme = applyTheme;
  window.IWQMToggleTheme = function(){
    var current = document.documentElement.getAttribute("data-theme") === "dark" ? "dark" : "light";
    applyTheme(current === "dark" ? "light" : "dark");
  };

  applyTheme(getSavedTheme());

  document.addEventListener("DOMContentLoaded", function(){
    applyTheme(getSavedTheme());
  });

  document.addEventListener("click", function(event){
    var btn = event.target.closest && event.target.closest("#systemThemeToggle, [data-theme-toggle]");
    if(!btn) return;
    event.preventDefault();
    event.stopPropagation();
    if(event.stopImmediatePropagation){ event.stopImmediatePropagation(); }
    window.IWQMToggleTheme();
    return false;
  }, true);
})();
</script>
</body>
</html>
    <?php
}

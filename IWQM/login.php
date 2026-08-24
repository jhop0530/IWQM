<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    header('Location: ' . app_url('dashboard.php'));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (attempt_login($username, $password)) {
        header('Location: ' . app_url('dashboard.php'));
        exit;
    }

    $error = 'Invalid username or password.';
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#008f3b">
  <title>Login - IWQM</title>
  <link rel="icon" type="image/png" href="<?= e(public_asset_url('assets/img/IoT Logo.png')) ?>?v=20260820-r11">
  <link rel="apple-touch-icon" href="<?= e(public_asset_url('assets/img/IoT Logo.png')) ?>?v=20260820-r11">
  <link rel="stylesheet" href="<?= e(public_asset_url('assets/css/style.css')) ?>?v=20260820-ui-r11">
</head>
<body class="login-body login-simple-page login-simple-clean nia-login-page" data-theme="light">
  <div class="login-motion-bg" aria-hidden="true"></div>
  <div class="login-motion-overlay" aria-hidden="true"></div>
  <div class="login-ambient login-ambient-one" aria-hidden="true"></div>
  <div class="login-ambient login-ambient-two" aria-hidden="true"></div>
  <main class="login-simple-shell">
    <section class="login-simple-left" aria-label="Login form area">
      <div class="login-stage-card nia-login-stage">
        <header class="login-stage-header nia-login-header">
          <div class="login-stage-logo-wrap nia-login-logo-wrap">
            <img src="<?= e(public_asset_url('assets/img/IoT Logo.png')) ?>" alt="IoT system logo">
          </div>
          <div>
            <span class="nia-login-agency">National Irrigation Administration</span>
            <h1>IoT-Based Irrigation Water Quality Monitoring and WebGIS Mapping System</h1>
            <p class="nia-login-subtitle">TASMORIS • Near-real-time water quality monitoring</p>
          </div>
        </header>

        <span class="login-stage-badge nia-login-badge">Authorized Access</span>

        <form class="login-card login-form-panel nia-login-card" id="iwqmLoginForm" method="post" autocomplete="on">
          <div class="login-card-head login-card-head-clean">
            <div>
              <span>IWQM SYSTEM</span>
              <h2>Welcome back</h2>
            </div>
          </div>
          <p class="login-form-copy">Sign in using your authorized account to continue to the monitoring dashboard.</p>

          <?php if ($error): ?>
            <div class="alert error"><?= e($error) ?></div>
          <?php endif; ?>

          <label class="login-field">Username
            <input type="text" name="username" placeholder="Enter username" required autofocus>
          </label>
          <label class="login-field">Password
            <input type="password" name="password" placeholder="Enter password" required>
          </label>
          <button class="btn btn-primary login-submit nia-login-submit" id="iwqmLoginSubmit" type="submit"><span class="login-submit-label">Sign in to Dashboard</span><span class="login-submit-spinner" aria-hidden="true"></span></button>
          <p class="login-note">For authorized monitoring personnel and administrators only.</p>
        </form>
      </div>
    </section>
  </main>
<script>
(function(){
  var form = document.getElementById('iwqmLoginForm');
  var button = document.getElementById('iwqmLoginSubmit');
  if(!form || !button) return;

  form.addEventListener('submit', function(){
    button.classList.add('is-loading');
    button.disabled = true;
    var label = button.querySelector('.login-submit-label');
    if(label) label.textContent = 'Signing in...';
  });

  // Small pointer-parallax effect for desktop only. It is intentionally subtle.
  if(window.matchMedia && window.matchMedia('(pointer:fine)').matches){
    document.addEventListener('pointermove', function(event){
      var x = (event.clientX / window.innerWidth - 0.5) * 8;
      var y = (event.clientY / window.innerHeight - 0.5) * 8;
      document.documentElement.style.setProperty('--login-parallax-x', x.toFixed(2) + 'px');
      document.documentElement.style.setProperty('--login-parallax-y', y.toFixed(2) + 'px');
    }, {passive:true});
  }
})();
</script>
</body>
</html>

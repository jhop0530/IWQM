<?php
require_once __DIR__ . '/includes/layout.php';
require_login();

$dashboardBootstrap = [
    'ok' => true,
    'stations' => [],
    'latest' => [],
    'summary' => [
        'station_count' => 0,
        'ph_attention' => 0,
        'temperature_attention' => 0,
        'turbidity_attention' => 0,
        'tds_attention' => 0,
        'latest_update' => null,
    ],
    'latest_transmission' => null,
    'recent_transmissions' => [],
];

try {
    $dashboardBootstrap['stations'] = db()->query('SELECT * FROM Monitoring_Station ORDER BY station_id ASC')->fetchAll();
    $dashboardBootstrap['latest'] = db()->query(latest_readings_query())->fetchAll();
    $dashboardBootstrap['summary']['station_count'] = count($dashboardBootstrap['stations']);

    $txStmt = db()->query("SELECT tl.log_id, tl.station_id, tl.status, tl.message, tl.ip_address, tl.created_at, ms.station_code, ms.station_name FROM Transmission_Log tl LEFT JOIN Monitoring_Station ms ON ms.station_id = tl.station_id ORDER BY tl.log_id DESC LIMIT 1");
    $dashboardBootstrap['latest_transmission'] = $txStmt->fetch() ?: null;

    $recentTxStmt = db()->query("SELECT tl.log_id, tl.station_id, tl.status, tl.message, tl.ip_address, tl.created_at, ms.station_code, ms.station_name FROM Transmission_Log tl LEFT JOIN Monitoring_Station ms ON ms.station_id = tl.station_id ORDER BY tl.log_id DESC LIMIT 5");
    $dashboardBootstrap['recent_transmissions'] = array_reverse($recentTxStmt->fetchAll() ?: []);

    foreach ($dashboardBootstrap['latest'] as $row) {
        if (($row['ph_status'] ?? 'Good') !== 'Good') $dashboardBootstrap['summary']['ph_attention']++;
        if (($row['temperature_status'] ?? 'Good') !== 'Good') $dashboardBootstrap['summary']['temperature_attention']++;
        if (($row['turbidity_status'] ?? 'Good') !== 'Good') $dashboardBootstrap['summary']['turbidity_attention']++;
        if (($row['tds_status'] ?? 'Good') !== 'Good') $dashboardBootstrap['summary']['tds_attention']++;

        $receivedAt = $row['received_at'] ?? null;
        if ($receivedAt && (!$dashboardBootstrap['summary']['latest_update'] || strtotime($receivedAt) > strtotime($dashboardBootstrap['summary']['latest_update']))) {
            $dashboardBootstrap['summary']['latest_update'] = $receivedAt;
        }
    }
} catch (Throwable $e) {
    $dashboardBootstrap = [
        'ok' => false,
        'message' => $e->getMessage(),
        'stations' => [],
        'latest' => [],
        'summary' => [
            'station_count' => 0,
            'ph_attention' => 0,
            'temperature_attention' => 0,
            'turbidity_attention' => 0,
            'tds_attention' => 0,
            'latest_update' => null,
        ],
        'latest_transmission' => null,
    'recent_transmissions' => [],
    ];
}

render_header('Dashboard', 'dashboard');
?>
<section class="kpi-grid reading-kpi-grid" id="kpiGrid">
  <div class="kpi card reading-card"><small>pH Reading</small><strong id="kpiPhReading">--</strong><div class="kpi-meta"><span class="kpi-status-badge Good" id="kpiPhStatus">Good</span><span class="kpi-updated" id="kpiPhUpdated">Updated: --</span></div></div>
  <div class="kpi card reading-card"><small>Temperature Reading</small><strong id="kpiTemperatureReading">--</strong><div class="kpi-meta"><span class="kpi-status-badge Good" id="kpiTemperatureStatus">Good</span><span class="kpi-updated" id="kpiTemperatureUpdated">Updated: --</span></div></div>
  <div class="kpi card reading-card"><small>Turbidity Reading</small><strong id="kpiTurbidityReading">--</strong><div class="kpi-meta"><span class="kpi-status-badge Good" id="kpiTurbidityStatus">Good</span><span class="kpi-updated" id="kpiTurbidityUpdated">Updated: --</span></div></div>
  <div class="kpi card reading-card"><small>TDS Reading</small><strong id="kpiTdsReading">--</strong><div class="kpi-meta"><span class="kpi-status-badge Good" id="kpiTdsStatus">Good</span><span class="kpi-updated" id="kpiTdsUpdated">Updated: --</span></div></div>
</section>

<section class="dashboard-grid">
  <aside class="card panel">
    <h3>Station List</h3>
    <div id="stationList" class="station-list">Loading stations...</div>
  </aside>

  <section class="card map-card">
    <div class="panel-head">
      <div>
        <h3>WebGIS Monitoring Map</h3>
        <p>Good, Warning, and Critical markers show the current classification per station.</p>
      </div>
      <button class="btn btn-muted" id="refreshDashboard" type="button">Refresh</button>
    </div>
    <div id="map"></div>
    <div class="map-footer">
      <div class="legend">
        <span><i class="dot good-dot"></i> Good</span>
        <span><i class="dot warning-dot"></i> Warning</span>
        <span><i class="dot critical-dot"></i> Critical</span>
      </div>
      <div class="map-style-picker" aria-label="Map appearance options">
        <span class="map-style-label">Map Appearance</span>
        <div class="map-style-toggle" id="mapStyleToggle">
          <button class="map-style-chip" type="button" data-map-style="street">
            <span class="map-style-chip-title">Street</span>
            <span class="map-style-chip-copy">Default roads</span>
          </button>
          <button class="map-style-chip" type="button" data-map-style="light">
            <span class="map-style-chip-title">Light</span>
            <span class="map-style-chip-copy">Clean survey</span>
          </button>
          <button class="map-style-chip" type="button" data-map-style="dark">
            <span class="map-style-chip-title">Dark</span>
            <span class="map-style-chip-copy">Night focus</span>
          </button>
          <button class="map-style-chip" type="button" data-map-style="satellite">
            <span class="map-style-chip-title">Satellite</span>
            <span class="map-style-chip-copy">Aerial view</span>
          </button>
        </div>
      </div>
    </div>
  </section>

  <aside class="card panel" id="selectedPanel">
    <h3>Selected Station</h3>
    <p>Select a station from the map or list.</p>
  </aside>
</section>

<section class="card panel">
  <div class="panel-head">
    <div>
      <h3>Latest Readings</h3>
    </div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Station</th>
          <th>pH</th>
          <th>Temp</th>
          <th>Turbidity</th>
          <th>TDS</th>
          <th>Received</th>
        </tr>
      </thead>
      <tbody id="latestTable"></tbody>
    </table>
  </div>
</section>
<iframe id="iwqmDashboardBridge" class="iwqm-data-bridge" title="IWQM data refresh bridge" aria-hidden="true"></iframe>
<script>
window.IWQM_BOOTSTRAP_DASHBOARD = <?= json_encode($dashboardBootstrap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
<?php render_footer(); ?>

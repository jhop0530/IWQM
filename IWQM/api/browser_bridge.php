<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$payload = [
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
    $payload['stations'] = db()->query('SELECT * FROM Monitoring_Station ORDER BY station_id ASC')->fetchAll();
    $payload['latest'] = db()->query(latest_readings_query())->fetchAll();
    $payload['summary']['station_count'] = count($payload['stations']);

    $txStmt = db()->query("SELECT tl.log_id, tl.station_id, tl.status, tl.message, tl.ip_address, tl.created_at, ms.station_code, ms.station_name FROM Transmission_Log tl LEFT JOIN Monitoring_Station ms ON ms.station_id = tl.station_id ORDER BY tl.log_id DESC LIMIT 1");
    $payload['latest_transmission'] = $txStmt->fetch() ?: null;

    $recentTxStmt = db()->query("SELECT tl.log_id, tl.station_id, tl.status, tl.message, tl.ip_address, tl.created_at, ms.station_code, ms.station_name FROM Transmission_Log tl LEFT JOIN Monitoring_Station ms ON ms.station_id = tl.station_id ORDER BY tl.log_id DESC LIMIT 5");
    $payload['recent_transmissions'] = array_reverse($recentTxStmt->fetchAll() ?: []);

    foreach ($payload['latest'] as $row) {
        if (($row['ph_status'] ?? 'Good') !== 'Good') $payload['summary']['ph_attention']++;
        if (($row['temperature_status'] ?? 'Good') !== 'Good') $payload['summary']['temperature_attention']++;
        if (($row['turbidity_status'] ?? 'Good') !== 'Good') $payload['summary']['turbidity_attention']++;
        if (($row['tds_status'] ?? 'Good') !== 'Good') $payload['summary']['tds_attention']++;

        $receivedAt = $row['received_at'] ?? null;
        if ($receivedAt && (!$payload['summary']['latest_update'] || strtotime($receivedAt) > strtotime($payload['summary']['latest_update']))) {
            $payload['summary']['latest_update'] = $receivedAt;
        }
    }
} catch (Throwable $e) {
    $payload = ['ok' => false, 'message' => $e->getMessage()];
}

$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?><!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>IWQM Bridge</title></head>
<body>
<script>
(function(){
  var payload = <?= $json ?>;
  try {
    parent.postMessage({type:'IWQM_DASHBOARD_BRIDGE', payload:payload}, location.origin);
  } catch (e) {}
})();
</script>
</body>
</html>

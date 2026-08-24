<?php
require_once __DIR__ . '/../includes/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function api_response($ok, $data = [], $code = 200) {
    http_response_code($code);
    echo json_encode(array_merge(['ok' => $ok], $data));
    exit;
}

function station_expected_api_key(string $stationCode): ?string
{
    $stationCode = strtoupper(trim($stationCode));

    if (defined('IOT_STATION_API_KEYS') && is_array(IOT_STATION_API_KEYS) && isset(IOT_STATION_API_KEYS[$stationCode])) {
        return IOT_STATION_API_KEYS[$stationCode];
    }

    if ($stationCode === 'ST-001' && defined('IOT_API_KEY')) {
        return IOT_API_KEY;
    }

    return null;
}

$providedKey = $_GET['api_key'] ?? ($_SERVER['HTTP_X_API_KEY'] ?? '');
$stationCode = strtoupper(trim($_GET['station_code'] ?? ''));
$stationId = (int)($_GET['station_id'] ?? 0);

try {
    if ($stationCode !== '') {
        $stmt = db()->prepare(
            "SELECT station_id, station_code, station_name
             FROM Monitoring_Station
             WHERE station_code = ?
             LIMIT 1"
        );
        $stmt->execute([$stationCode]);
    } else {
        $stmt = db()->prepare(
            "SELECT station_id, station_code, station_name
             FROM Monitoring_Station
             WHERE station_id = ?
             LIMIT 1"
        );
        $stmt->execute([$stationId]);
    }

    $station = $stmt->fetch();
    if (!$station) {
        api_response(false, ['message' => 'Station not found.'], 404);
    }

    $stationCode = strtoupper((string)$station['station_code']);
    $expectedKey = station_expected_api_key($stationCode);

    if (!$expectedKey) {
        api_response(false, [
            'message' => 'No API key configured for this station.',
            'station_code' => $stationCode
        ], 403);
    }

    if (!hash_equals($expectedKey, (string)$providedKey)) {
        api_response(false, [
            'message' => 'Invalid API key for ' . $stationCode . '.',
            'station_code' => $stationCode
        ], 401);
    }

    $configStmt = db()->prepare(
        "SELECT device_enabled, monitoring_interval_seconds, command_message, updated_at
         FROM Device_Config
         WHERE station_id = ?
         LIMIT 1"
    );
    $configStmt->execute([(int)$station['station_id']]);
    $config = $configStmt->fetch();

    if (!$config) {
        $insert = db()->prepare(
            "INSERT INTO Device_Config (station_id, device_enabled, monitoring_interval_seconds, command_message)
             VALUES (?, 1, 7200, 'Normal operation')"
        );
        $insert->execute([(int)$station['station_id']]);

        $config = [
            'device_enabled' => 1,
            'monitoring_interval_seconds' => 7200,
            'command_message' => 'Normal operation',
            'updated_at' => date('Y-m-d H:i:s')
        ];
    }

    api_response(true, [
        'station' => [
            'station_id' => (int)$station['station_id'],
            'station_code' => $station['station_code'],
            'station_name' => $station['station_name']
        ],
        'device_enabled' => (bool)$config['device_enabled'],
        'monitoring_interval_seconds' => max(60, (int)$config['monitoring_interval_seconds']),
        'command_message' => $config['command_message'] ?: 'Normal operation',
        'server_time' => date('Y-m-d H:i:s'),
        'updated_at' => $config['updated_at']
    ]);
} catch (Throwable $e) {
    api_response(false, ['message' => 'Server error while loading device configuration.'], 500);
}

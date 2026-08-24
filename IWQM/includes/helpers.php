<?php
require_once __DIR__ . '/db.php';

function app_url(string $path = ''): string
{
    $base = rtrim(APP_BASE_PATH, '/');
    $path = '/' . ltrim($path, '/');
    return $base . $path;
}

// Static assets are served from the public domain root on ByetHost.
// This deliberately does not depend on APP_BASE_PATH because some shared
// hosting environments report DOCUMENT_ROOT in a way that can make the
// detected base path unreliable and cause 404 errors for CSS/JS files.
function public_asset_url(string $path = ''): string
{
    $base = rtrim(APP_PUBLIC_URL, '/');
    $path = '/' . ltrim($path, '/');
    return $base . $path;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function json_response(array $data, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) {
        return [];
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        json_response(['ok' => false, 'message' => 'Invalid JSON body.'], 400);
    }

    return $data;
}

function input_value(array $source, string $key, $default = null)
{
    return array_key_exists($key, $source) ? $source[$key] : $default;
}

function validate_required_numeric(array $payload, string $key, float $min, float $max): float
{
    if (!array_key_exists($key, $payload) || $payload[$key] === '' || $payload[$key] === null) {
        json_response(['ok' => false, 'message' => "Missing required field: {$key}"], 422);
    }

    if (!is_numeric($payload[$key])) {
        json_response(['ok' => false, 'message' => "Field {$key} must be numeric."], 422);
    }

    $value = (float) $payload[$key];
    if ($value < $min || $value > $max) {
        json_response(['ok' => false, 'message' => "Field {$key} is outside allowed range {$min} to {$max}."], 422);
    }

    return $value;
}

function classify_parameter(string $parameter, float $value): string
{
    switch ($parameter) {
        case 'ph':
            if ($value >= 6.5 && $value <= 9.0) return 'Good';
            if (($value >= 6.0 && $value < 6.5) || ($value > 9.0 && $value <= 9.5)) return 'Warning';
            return 'Critical';

        case 'temperature':
            if ($value >= 25.0 && $value <= 31.0) return 'Good';
            if (($value >= 23.0 && $value < 25.0) || ($value > 31.0 && $value <= 33.0)) return 'Warning';
            return 'Critical';

        case 'turbidity':
            if ($value <= 35.0) return 'Good';
            if ($value > 35.0 && $value <= 70.0) return 'Warning';
            return 'Critical';

        case 'tds':
            if ($value <= 350.0) return 'Good';
            if ($value > 350.0 && $value < 1000.0) return 'Warning';
            return 'Critical';
    }

    return 'Critical';
}

function overall_status(array $statuses): string
{
    if (in_array('Critical', $statuses, true)) {
        return 'Critical';
    }

    if (in_array('Warning', $statuses, true)) {
        return 'Warning';
    }

    return 'Good';
}

function status_class(string $status): string
{
    return strtolower($status);
}

function unit_for_parameter(string $parameter): string
{
    switch ($parameter) {
        case 'ph': return 'pH';
        case 'temperature': return '°C';
        case 'turbidity': return 'NTU';
        case 'tds': return 'ppm';
        default: return '';
    }
}

function log_transmission(?int $stationId, array $payload, string $status, string $message): void
{
    try {
        $stmt = db()->prepare('INSERT INTO Transmission_Log (station_id, payload, status, message, ip_address) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([
            $stationId,
            json_encode($payload, JSON_UNESCAPED_UNICODE),
            $status,
            $message,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        // Do not block the API response if logging fails.
    }
}

function latest_readings_query(): string
{
    return "
        SELECT sr.*, ms.station_code, ms.station_name, ms.area_name, ms.zone_name, ms.latitude, ms.longitude, ms.node_status, ms.signal_status
        FROM Sensor_Reading sr
        INNER JOIN Monitoring_Station ms ON ms.station_id = sr.station_id
        INNER JOIN (
            SELECT station_id, MAX(reading_id) AS latest_reading_id
            FROM Sensor_Reading
            GROUP BY station_id
        ) latest ON latest.station_id = sr.station_id AND latest.latest_reading_id = sr.reading_id
        ORDER BY ms.station_id ASC
    ";
}

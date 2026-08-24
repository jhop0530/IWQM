<?php
require_once __DIR__ . '/includes/layout.php';
require_login();

$where = [];
$params = [];
$statusFilter = trim($_GET['status'] ?? '');
$stationFilter = trim($_GET['station_id'] ?? '');
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');

try {
    if ($stationFilter !== '') {
        $where[] = 'sr.station_id = ?';
        $params[] = (int) $stationFilter;
    }
    if ($statusFilter !== '') {
        $where[] = '(sr.ph_status = ? OR sr.temperature_status = ? OR sr.turbidity_status = ? OR sr.tds_status = ?)';
        array_push($params, $statusFilter, $statusFilter, $statusFilter, $statusFilter);
    }
    if ($dateFrom !== '') {
        $where[] = 'DATE(sr.received_at) >= ?';
        $params[] = $dateFrom;
    }
    if ($dateTo !== '') {
        $where[] = 'DATE(sr.received_at) <= ?';
        $params[] = $dateTo;
    }

    $sql = 'SELECT sr.*, ms.station_code, ms.station_name, ms.area_name, ms.zone_name
            FROM Sensor_Reading sr
            INNER JOIN Monitoring_Station ms ON ms.station_id = sr.station_id';
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY sr.received_at DESC, sr.reading_id DESC LIMIT 500';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $records = $stmt->fetchAll();
    $stations = db()->query('SELECT station_id, station_code, station_name FROM Monitoring_Station ORDER BY station_name ASC')->fetchAll();
    $historyError = '';
} catch (Throwable $e) {
    $records = [];
    $stations = [];
    $historyError = $e->getMessage();
}

function history_status_badge(string $label, string $status): string {
    $safeLabel = e($label);
    $safeStatus = e($status ?: 'Good');
    return '<span class="parameter-badge ' . $safeStatus . '"><strong>' . $safeLabel . '</strong><em>' . $safeStatus . '</em></span>';
}

function history_metric($value, string $status, string $unit = ''): string {
    $safeStatus = e($status ?: 'Good');
    $safeValue = e((string)$value);
    $safeUnit = $unit !== '' ? ' ' . e($unit) : '';
    return '<div class="metric-status"><span class="metric-value">' . $safeValue . $safeUnit . '</span><span class="metric-state-badge ' . $safeStatus . '">' . $safeStatus . '</span></div>';
}

render_header('Historical Records', 'history');
?>
<section class="card panel">
  <div class="panel-head">
    <div>
      <h2>Historical Monitoring Records</h2>
      <p>Filter archived pH, temperature, turbidity, and TDS records by station, parameter status, and date range.</p>
    </div>
  </div>
  <form class="filter-grid" id="historyFilter" method="get" action="<?= e(app_url('history.php')) ?>">
    <label>Station
      <select name="station_id" id="historyStation">
        <option value="">All stations</option>
        <?php foreach ($stations as $st): ?>
          <option value="<?= (int)$st['station_id'] ?>" <?= (string)$stationFilter === (string)$st['station_id'] ? 'selected' : '' ?>><?= e($st['station_code'] . ' - ' . $st['station_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Parameter Status
      <select name="status">
        <option value="">All parameter status</option>
        <option value="Good" <?= $statusFilter === 'Good' ? 'selected' : '' ?>>Good</option>
        <option value="Warning" <?= $statusFilter === 'Warning' ? 'selected' : '' ?>>Warning</option>
        <option value="Critical" <?= $statusFilter === 'Critical' ? 'selected' : '' ?>>Critical</option>
      </select>
    </label>
    <label>Date From
      <input type="date" name="date_from" value="<?= e($dateFrom) ?>">
    </label>
    <label>Date To
      <input type="date" name="date_to" value="<?= e($dateTo) ?>">
    </label>
  </form>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Date/Time</th>
          <th>Station</th>
          <th>pH</th>
          <th>Temperature</th>
          <th>Turbidity</th>
          <th>TDS</th>
        </tr>
      </thead>
      <tbody id="historyTable">
        <?php if ($historyError !== ''): ?>
          <tr><td colspan="6">Unable to load records: <?= e($historyError) ?></td></tr>
        <?php elseif (!$records): ?>
          <tr><td colspan="6">No records found.</td></tr>
        <?php else: ?>
          <?php foreach ($records as $row): ?>
            <tr>
              <td><?= e(date('M j, Y g:i:s A', strtotime($row['received_at']))) ?></td>
              <td><?= e($row['station_name']) ?></td>
              <td><?= history_metric($row['ph_value'], $row['ph_status']) ?></td>
              <td><?= history_metric($row['temperature_value'], $row['temperature_status'], '°C') ?></td>
              <td><?= history_metric($row['turbidity_value'], $row['turbidity_status'], 'NTU') ?></td>
              <td><?= history_metric($row['tds_value'], $row['tds_status'], 'ppm') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php render_footer(); ?>

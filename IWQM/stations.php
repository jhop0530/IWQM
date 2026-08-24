<?php
require_once __DIR__ . '/includes/layout.php';
require_admin();

$stationMessage = trim($_GET['message'] ?? '');
$stationError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = $_POST['action'] ?? 'save';
        if ($action === 'delete') {
            $id = (int)($_POST['station_id'] ?? 0);
            if ($id <= 0) throw new RuntimeException('Invalid station ID.');
            db()->prepare('DELETE FROM Monitoring_Station WHERE station_id = ?')->execute([$id]);
            header('Location: ' . app_url('stations.php') . '?message=' . rawurlencode('Station deleted.'));
            exit;
        }

        $id = (int)($_POST['station_id'] ?? 0);
        $code = trim($_POST['station_code'] ?? '');
        $name = trim($_POST['station_name'] ?? '');
        $area = trim($_POST['area_name'] ?? '');
        $zone = trim($_POST['zone_name'] ?? '');
        $lat = $_POST['latitude'] ?? '';
        $lng = $_POST['longitude'] ?? '';
        $nodeStatus = trim($_POST['node_status'] ?? 'Active');
        $signalStatus = trim($_POST['signal_status'] ?? '');
        $description = trim($_POST['description'] ?? '');
        if ($code === '' || $name === '' || $area === '' || !is_numeric($lat) || !is_numeric($lng)) throw new RuntimeException('Station code, name, area, latitude, and longitude are required.');

        if ($id > 0) {
            $stmt = db()->prepare('UPDATE Monitoring_Station SET station_code=?, station_name=?, area_name=?, zone_name=?, latitude=?, longitude=?, node_status=?, signal_status=?, description=? WHERE station_id=?');
            $stmt->execute([$code,$name,$area,$zone,$lat,$lng,$nodeStatus,$signalStatus,$description,$id]);
            $msg = 'Station updated.';
        } else {
            $stmt = db()->prepare('INSERT INTO Monitoring_Station (station_code,station_name,area_name,zone_name,latitude,longitude,node_status,signal_status,description) VALUES (?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$code,$name,$area,$zone,$lat,$lng,$nodeStatus,$signalStatus,$description]);
            $msg = 'Station created.';
        }
        header('Location: ' . app_url('stations.php') . '?message=' . rawurlencode($msg));
        exit;
    } catch (Throwable $e) {
        $stationError = $e->getMessage();
    }
}

try {
    $stations = db()->query('SELECT * FROM Monitoring_Station ORDER BY station_id ASC')->fetchAll();
} catch (Throwable $e) {
    $stations = [];
    if ($stationError === '') $stationError = $e->getMessage();
}

render_header('Manage Stations', 'stations');
?>
<?php if ($stationMessage !== ''): ?><div class="server-flash success"><?= e($stationMessage) ?></div><?php endif; ?>
<?php if ($stationError !== ''): ?><div class="server-flash error"><?= e($stationError) ?></div><?php endif; ?>
<section class="card panel">
  <div class="panel-head"><div><h2>Manage Monitoring Stations</h2><p>Add, update, or disable monitoring station information and map coordinates.</p></div></div>
  <form class="form-grid" id="stationForm" method="post" action="<?= e(app_url('stations.php')) ?>">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="station_id" id="station_id">
    <label>Station Code<input type="text" name="station_code" id="station_code" placeholder="ST-003" required></label>
    <label>Station Name<input type="text" name="station_name" id="station_name" placeholder="Station name" required></label>
    <label>Area Name<input type="text" name="area_name" id="area_name" value="TASMORIS" required></label>
    <label>Zone Name<input type="text" name="zone_name" id="zone_name" placeholder="Zone A"></label>
    <label>Latitude<input type="number" step="0.0000001" name="latitude" id="latitude" required></label>
    <label>Longitude<input type="number" step="0.0000001" name="longitude" id="longitude" required></label>
    <label>Node Status<select name="node_status" id="node_status"><option>Active</option><option>Inactive</option><option>Maintenance</option></select></label>
    <label>Signal Status<input type="text" name="signal_status" id="signal_status" placeholder="Online"></label>
    <label class="full">Description<textarea name="description" id="description" rows="3"></textarea></label>
    <div class="actions full"><button class="btn btn-primary" type="submit">Save Station</button><button class="btn btn-muted" type="button" id="clearStationForm">Clear</button></div>
  </form>
</section>
<section class="card panel">
  <div class="panel-head"><div><h3>Station Records</h3><p>Station records are loaded directly from MySQL for ByetHost compatibility.</p></div></div>
  <div class="table-wrap"><table><thead><tr><th>Code</th><th>Name</th><th>Area</th><th>Zone</th><th>Coordinates</th><th>Status</th><th>Signal</th><th>Actions</th></tr></thead>
  <tbody id="stationsTable">
  <?php if (!$stations): ?><tr><td colspan="8">No station records found.</td></tr><?php else: foreach ($stations as $st): ?>
    <tr>
      <td><?= e($st['station_code']) ?></td><td><?= e($st['station_name']) ?></td><td><?= e($st['area_name']) ?></td><td><?= e($st['zone_name'] ?? '') ?></td>
      <td><?= e($st['latitude'] . ', ' . $st['longitude']) ?></td><td><?= e($st['node_status']) ?></td><td><?= e($st['signal_status'] ?? '') ?></td>
      <td class="actions-cell">
        <button class="btn btn-muted edit-station" type="button" data-row='<?= e(json_encode($st, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>'>Edit</button>
        <form method="post" action="<?= e(app_url('stations.php')) ?>" class="inline-form" onsubmit="return confirm('Delete this station and its related readings?');"><input type="hidden" name="action" value="delete"><input type="hidden" name="station_id" value="<?= (int)$st['station_id'] ?>"><button class="btn btn-danger" type="submit">Delete</button></form>
      </td>
    </tr>
  <?php endforeach; endif; ?>
  </tbody></table></div>
</section>
<?php render_footer(); ?>

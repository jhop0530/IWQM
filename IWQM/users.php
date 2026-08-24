<?php
require_once __DIR__ . '/includes/layout.php';
require_admin();

$userMessage = trim($_GET['message'] ?? '');
$userError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = $_POST['action'] ?? 'save';
        if ($action === 'delete') {
            $id = (int)($_POST['user_id'] ?? 0);
            $role = $_POST['role'] ?? '';
            if ($id <= 0) throw new RuntimeException('Invalid user ID.');
            if ($role === 'admin' && $id === (int)(current_user()['id'] ?? 0)) {
                throw new RuntimeException('You cannot delete your own admin account while logged in.');
            }
            if ($role === 'admin') {
                db()->prepare('DELETE FROM AdminDepartment WHERE admin_id = ?')->execute([$id]);
            } else {
                db()->prepare('DELETE FROM MonitoringPersonnel_Department WHERE personnel_id = ?')->execute([$id]);
            }
            header('Location: ' . app_url('users.php') . '?message=' . rawurlencode('User deleted.'));
            exit;
        }

        $id = (int)($_POST['user_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'monitoring_personnel';
        $isActive = (int)($_POST['is_active'] ?? 1);
        $password = $_POST['password'] ?? '';

        if ($fullName === '' || $username === '') throw new RuntimeException('Full name and username are required.');
        $table = $role === 'admin' ? 'AdminDepartment' : 'MonitoringPersonnel_Department';
        $idColumn = $role === 'admin' ? 'admin_id' : 'personnel_id';

        if ($id > 0) {
            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = db()->prepare("UPDATE {$table} SET full_name=?, username=?, password_hash=?, email=?, department=?, is_active=? WHERE {$idColumn}=?");
                $stmt->execute([$fullName, $username, $hash, $email, $department, $isActive, $id]);
            } else {
                $stmt = db()->prepare("UPDATE {$table} SET full_name=?, username=?, email=?, department=?, is_active=? WHERE {$idColumn}=?");
                $stmt->execute([$fullName, $username, $email, $department, $isActive, $id]);
            }
            header('Location: ' . app_url('users.php') . '?message=' . rawurlencode('User updated.'));
            exit;
        }

        if ($password === '') throw new RuntimeException('Password is required for new users.');
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($role === 'admin') {
            $stmt = db()->prepare('INSERT INTO AdminDepartment (full_name, username, password_hash, email, department, role, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$fullName, $username, $hash, $email, $department, 'admin', $isActive]);
        } else {
            $stmt = db()->prepare('INSERT INTO MonitoringPersonnel_Department (full_name, username, password_hash, email, department, access_area, role, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$fullName, $username, $hash, $email, $department, 'TASMORIS', 'monitoring_personnel', $isActive]);
        }
        header('Location: ' . app_url('users.php') . '?message=' . rawurlencode('User created.'));
        exit;
    } catch (Throwable $e) {
        $userError = $e->getMessage();
    }
}

try {
    $admins = db()->query("SELECT admin_id AS id, full_name, username, email, department, role, is_active, last_login, 'admin' AS account_type FROM AdminDepartment ORDER BY full_name ASC")->fetchAll();
    $personnel = db()->query("SELECT personnel_id AS id, full_name, username, email, department, role, is_active, last_login, 'monitoring_personnel' AS account_type FROM MonitoringPersonnel_Department ORDER BY full_name ASC")->fetchAll();
    $users = array_merge($admins, $personnel);
    usort($users, fn($a, $b) => strcasecmp($a['full_name'], $b['full_name']));
} catch (Throwable $e) {
    $users = [];
    if ($userError === '') $userError = $e->getMessage();
}

render_header('Manage Users', 'users');
?>
<?php if ($userMessage !== ''): ?><div class="server-flash success"><?= e($userMessage) ?></div><?php endif; ?>
<?php if ($userError !== ''): ?><div class="server-flash error"><?= e($userError) ?></div><?php endif; ?>
<section class="card panel">
  <div class="panel-head">
    <div>
      <h2>Manage Users</h2>
      <p>Create accounts for system administrators and monitoring personnel.</p>
    </div>
  </div>

  <form class="form-grid" id="userForm" method="post" action="<?= e(app_url('users.php')) ?>">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="user_id" id="user_id">
    <label>Full Name
      <input type="text" name="full_name" id="full_name" required>
    </label>
    <label>Username
      <input type="text" name="username" id="username" required>
    </label>
    <label>Email
      <input type="email" name="email" id="email">
    </label>
    <label>Department
      <input type="text" name="department" id="department" value="NIA Monitoring Personnel">
    </label>
    <label>Role
      <select name="role" id="role">
        <option value="monitoring_personnel">Monitoring Personnel</option>
        <option value="admin">Administrator</option>
      </select>
    </label>
    <label>New Password
      <input type="password" name="password" id="password" placeholder="Required for new accounts; leave blank when editing">
    </label>
    <label>Active
      <select name="is_active" id="is_active">
        <option value="1">Active</option>
        <option value="0">Inactive</option>
      </select>
    </label>
    <div class="actions full">
      <button class="btn btn-primary" type="submit">Save User</button>
      <button class="btn btn-muted" type="button" id="clearUserForm">Clear</button>
    </div>
  </form>
</section>

<section class="card panel">
  <div class="panel-head">
    <div><h3>User Accounts</h3><p>Accounts are loaded directly from MySQL so ByetHost's JavaScript challenge cannot hide this list.</p></div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Name</th><th>Username</th><th>Email</th><th>Department</th><th>Role</th><th>Status</th><th>Last Login</th><th>Actions</th></tr>
      </thead>
      <tbody id="usersTable">
        <?php if (!$users): ?>
          <tr><td colspan="8">No user accounts found.</td></tr>
        <?php else: ?>
          <?php foreach ($users as $u): ?>
            <tr>
              <td><?= e($u['full_name']) ?></td>
              <td><?= e($u['username']) ?></td>
              <td><?= e($u['email'] ?? '') ?></td>
              <td><?= e($u['department'] ?? '') ?></td>
              <td><?= e($u['role']) ?></td>
              <td><?= (int)$u['is_active'] ? 'Active' : 'Inactive' ?></td>
              <td><?= $u['last_login'] ? e(date('M j, Y g:i A', strtotime($u['last_login']))) : '--' ?></td>
              <td class="actions-cell">
                <button class="btn btn-muted edit-user" type="button" data-row='<?= e(json_encode($u, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>'>Edit</button>
                <form method="post" action="<?= e(app_url('users.php')) ?>" class="inline-form" onsubmit="return confirm('Delete this user account?');">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                  <input type="hidden" name="role" value="<?= e($u['role']) ?>">
                  <button class="btn btn-danger" type="submit">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php render_footer(); ?>

<?php
// Super-admin panel: manages library registry (erp_config.subdomain_map).
// Keep this file on your server only and do not share it.
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/config/db.php';
$adminCfg = is_file(__DIR__ . '/config/admin.php') ? require __DIR__ . '/config/admin.php' : [];
$baseDomain = $adminCfg['base_domain'] ?? 'optms.co.in';

session_set_cookie_params([
    'lifetime' => 0, 'path' => '/',
    'secure'   => !empty($_SERVER['HTTPS']),
    'httponly' => true, 'samesite' => 'Strict',
]);
session_start();

const PLANS = ['basic', 'premium', 'enterprise'];

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function csrf(): string {
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }
    return $_SESSION['csrf'];
}

function check_csrf(): void {
    if (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf'] ?? '', (string)$_POST['csrf'])) {
        http_response_code(400);
        exit('Form expired. Go back, reload the page, and try again.');
    }
}

function flash(string $type, string $msg): void { $_SESSION['flash'] = ['type' => $type, 'msg' => $msg]; }

// Make sure the registry table has every column this app needs (older installs may lack db_host).
function ensureRegistryColumns(PDO $cfg): void {
    $has = $cfg->query("SHOW COLUMNS FROM subdomain_map LIKE 'db_host'")->fetch();
    if (!$has) {
        $cfg->exec("ALTER TABLE subdomain_map ADD COLUMN db_host VARCHAR(150) NOT NULL DEFAULT 'localhost' AFTER subdomain");
    }
}

function back(string $query = ''): void { header('Location: clients.php' . $query); exit; }

function cfgDb(): PDO {
    return new PDO(
        "mysql:host=" . CONFIG_DB_HOST . ";dbname=" . CONFIG_DB_NAME . ";charset=utf8mb4",
        CONFIG_DB_USER, CONFIG_DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
}

// ── Login / logout ─────────────────────────────────────────────
$loginError = '';
if (isset($_POST['action']) && $_POST['action'] === 'login') {
    check_csrf();
    $hash = $adminCfg['password_hash'] ?? '';
    if ($hash === '') {
        $adminFile = __DIR__ . '/config/admin.php';
        $loginError = 'Admin password is not set. Create config/admin.php first.'
            . ' [Diagnostic: file found=' . (is_file($adminFile) ? 'yes' : 'NO')
            . ', key loaded=' . (array_key_exists('password_hash', $adminCfg) ? 'yes' : 'NO')
            . ', hash length=' . strlen((string)($adminCfg['password_hash'] ?? ''))
            . ', config folder=' . h(__DIR__ . '/config') . ']';
    } elseif (password_verify((string)($_POST['login_pass'] ?? ''), $hash)) {
        session_regenerate_id(true);
        $_SESSION['erp_admin'] = true;
        back();
    } else {
        usleep(800000); // slow down password guessing
        $loginError = 'Incorrect password.';
    }
}

if (isset($_POST['action']) && $_POST['action'] === 'logout') {
    check_csrf();
    $_SESSION = [];
    session_destroy();
    back();
}

$loggedIn = !empty($_SESSION['erp_admin']);

// ── Actions (logged in only) ───────────────────────────────────
if ($loggedIn && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    check_csrf();
    try {
        $db = cfgDb();
        ensureRegistryColumns($db);
        $action = $_POST['action'];

        if ($action === 'add') {
            $subdomain   = strtolower(trim((string)($_POST['subdomain'] ?? '')));
            $clientName  = trim((string)($_POST['client_name'] ?? ''));
            $dbHost      = trim((string)($_POST['db_host'] ?? '')) ?: 'localhost';
            $dbName      = trim((string)($_POST['db_name'] ?? ''));
            $dbUser      = trim((string)($_POST['db_user'] ?? ''));
            $dbPass      = (string)($_POST['db_pass'] ?? '');
            $plan        = (string)($_POST['plan'] ?? 'basic');
            $active      = isset($_POST['active']) ? 1 : 0;

            if (!preg_match('/^[a-z0-9][a-z0-9-]{1,60}$/', $subdomain)) {
                flash('error', 'Subdomain must be 2-61 characters: letters, numbers and hyphens.');
            } elseif ($clientName === '' || $dbName === '' || $dbUser === '' || $dbPass === '') {
                flash('error', 'Client name, database name, user and password are required.');
            } elseif (!in_array($plan, PLANS, true)) {
                flash('error', 'Invalid plan.');
            } elseif (!preg_match('/^[A-Za-z0-9.\-:]+$/', $dbHost)) {
                flash('error', 'Invalid database host.');
            } else {
                $dup = $db->prepare("SELECT COUNT(*) FROM subdomain_map WHERE subdomain = ?");
                $dup->execute([$subdomain]);
                if ((int)$dup->fetchColumn() > 0) {
                    flash('error', "Subdomain '{$subdomain}' already exists.");
                } else {
                    // The library database must already be set up by setup.php
                    $ready = false;
                    try {
                        $ldb = new PDO("mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass,
                                       [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                        $ready = (bool)$ldb->query("SHOW TABLES LIKE 'staff'")->fetch();
                    } catch (PDOException $e) {
                        error_log('Library DB check failed: ' . $e->getMessage());
                    }
                    if (!$ready) {
                        flash('error', 'Could not connect to that library database, or it has no tables yet. Run setup.php for this library first.');
                    } else {
                        $db->prepare("INSERT INTO subdomain_map (subdomain, db_host, db_name, db_user, db_pass, client_name, plan, active)
                                      VALUES (?,?,?,?,?,?,?,?)")
                           ->execute([$subdomain, $dbHost, $dbName, $dbUser, $dbPass, $clientName, $plan, $active]);
                        flash('ok', "Client '{$clientName}' added at {$subdomain}.{$baseDomain}.");
                    }
                }
            }
            back();
        }

        if ($action === 'edit') {
            $id         = (int)($_POST['id'] ?? 0);
            $clientName = trim((string)($_POST['client_name'] ?? ''));
            $dbHost     = trim((string)($_POST['db_host'] ?? '')) ?: 'localhost';
            $dbName     = trim((string)($_POST['db_name'] ?? ''));
            $dbUser     = trim((string)($_POST['db_user'] ?? ''));
            $dbPass     = (string)($_POST['db_pass'] ?? '');
            $plan       = (string)($_POST['plan'] ?? 'basic');

            if ($id <= 0 || $clientName === '' || $dbName === '' || $dbUser === '') {
                flash('error', 'Client name, database name and user are required.');
            } elseif (!in_array($plan, PLANS, true)) {
                flash('error', 'Invalid plan.');
            } elseif (!preg_match('/^[A-Za-z0-9.\-:]+$/', $dbHost)) {
                flash('error', 'Invalid database host.');
            } else {
                if ($dbPass !== '') {
                    $db->prepare("UPDATE subdomain_map SET client_name=?, db_host=?, db_name=?, db_user=?, db_pass=?, plan=? WHERE id=?")
                       ->execute([$clientName, $dbHost, $dbName, $dbUser, $dbPass, $plan, $id]);
                } else {
                    $db->prepare("UPDATE subdomain_map SET client_name=?, db_host=?, db_name=?, db_user=?, plan=? WHERE id=?")
                       ->execute([$clientName, $dbHost, $dbName, $dbUser, $plan, $id]);
                }
                flash('ok', 'Client updated.');
            }
            back();
        }

        if ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            $db->prepare("UPDATE subdomain_map SET active = 1 - active WHERE id = ?")->execute([$id]);
            flash('ok', 'Access status changed.');
            back();
        }

        if ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $db->prepare("DELETE FROM subdomain_map WHERE id = ?")->execute([$id]);
            flash('ok', 'Client removed from the registry. Its database was not deleted.');
            back();
        }
    } catch (PDOException $e) {
        error_log('clients.php: ' . $e->getMessage());
        flash('error', 'Database error. Check the server error log for details.');
        back();
    }
}

// ── Load data for the page ─────────────────────────────────────
$clients = $editClient = null;
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if ($loggedIn) {
    try {
        $db = cfgDb();
        ensureRegistryColumns($db);
        $clients = $db->query("SELECT id, subdomain, db_host, db_name, db_user, client_name, plan, active, created_at
                               FROM subdomain_map ORDER BY id DESC")->fetchAll();
        if (isset($_GET['edit'])) {
            $st = $db->prepare("SELECT id, subdomain, db_host, db_name, db_user, client_name, plan FROM subdomain_map WHERE id = ?");
            $st->execute([(int)$_GET['edit']]);
            $editClient = $st->fetch() ?: null;
        }
    } catch (PDOException $e) {
        error_log('clients.php load: ' . $e->getMessage());
        $flash = ['type' => 'error', 'msg' => 'Could not load clients. Check the server error log.'];
        $clients = [];
    }
}
$total  = count($clients ?? []);
$active = count(array_filter($clients ?? [], fn($c) => (int)$c['active'] === 1));
$token  = csrf();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Client Registry — Admin</title>
<style>
  body{font-family:system-ui,Segoe UI,Roboto,sans-serif;background:#f0f4fb;color:#0f172a;margin:0;padding:24px}
  .wrap{max-width:1100px;margin:0 auto}
  h1{font-size:22px;margin:0 0 4px} .sub{color:#64748b;font-size:13px;margin-bottom:18px}
  .card{background:#fff;border:1px solid #e2e7f0;border-radius:12px;padding:18px;margin-bottom:18px;box-shadow:0 1px 4px rgba(15,23,42,.06)}
  .stats{display:flex;gap:12px;margin-bottom:18px}
  .stat{flex:1;background:#fff;border:1px solid #e2e7f0;border-radius:12px;padding:14px}
  .stat b{font-size:24px;display:block}
  .grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
  label{font-size:12px;color:#334155;font-weight:600;display:flex;flex-direction:column;gap:5px}
  input,select{padding:9px 11px;border:1px solid #ccd3e0;border-radius:8px;font-size:14px;font-family:inherit}
  .btn{border:0;border-radius:8px;padding:9px 14px;font-weight:600;font-size:13px;cursor:pointer;background:#3d6ff0;color:#fff}
  .btn.ghost{background:#fff;color:#0f172a;border:1px solid #ccd3e0}
  .btn.red{background:#dc2626}
  table{width:100%;border-collapse:collapse;font-size:13px}
  th{text-align:left;color:#64748b;font-size:11px;text-transform:uppercase;letter-spacing:.05em;padding:9px;border-bottom:1px solid #e2e7f0}
  td{padding:10px 9px;border-bottom:1px solid #f1f5f9;vertical-align:middle}
  .pill{padding:3px 9px;border-radius:999px;font-size:11px;font-weight:600}
  .on{background:#ecfdf5;color:#059669}.off{background:#fef2f2;color:#dc2626}
  .msg{padding:10px 12px;border-radius:8px;margin-bottom:14px;font-size:13px}
  .msg.ok{background:#ecfdf5;color:#065f46}.msg.error{background:#fef2f2;color:#991b1b}
  .acts{display:flex;gap:6px;flex-wrap:wrap}
  .acts form{margin:0}
  code{background:#eef2f7;padding:2px 6px;border-radius:5px}
  .top{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:18px}
  .login{max-width:360px;margin:80px auto}
</style>
</head>
<body>
<div class="wrap">
<?php if (!$loggedIn): ?>
  <div class="login card">
    <h1>Admin sign in</h1>
    <div class="sub">Client registry</div>
    <?php if ($loginError): ?><div class="msg error"><?= h($loginError) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h($token) ?>">
      <input type="hidden" name="action" value="login">
      <label>Password <input type="password" name="login_pass" required autofocus></label>
      <p></p>
      <button class="btn" type="submit">Sign in</button>
    </form>
  </div>
<?php else: ?>
  <div class="top">
    <div><h1>Client registry</h1><div class="sub">Libraries connected to <?= h($baseDomain) ?></div></div>
    <form method="post"><input type="hidden" name="csrf" value="<?= h($token) ?>"><input type="hidden" name="action" value="logout"><button class="btn ghost" type="submit">Sign out</button></form>
  </div>

  <?php if ($flash): ?><div class="msg <?= h($flash['type']) ?>"><?= h($flash['msg']) ?></div><?php endif; ?>

  <div class="stats">
    <div class="stat"><span class="sub">Total libraries</span><b><?= $total ?></b></div>
    <div class="stat"><span class="sub">Active</span><b><?= $active ?></b></div>
    <div class="stat"><span class="sub">Inactive</span><b><?= $total - $active ?></b></div>
  </div>

  <div class="card">
    <h3 style="margin:0 0 12px"><?= $editClient ? 'Edit library' : 'Add library' ?></h3>
    <?php if ($editClient): ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h($token) ?>">
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="id" value="<?= (int)$editClient['id'] ?>">
      <div class="grid">
        <label>Subdomain<input value="<?= h($editClient['subdomain']) ?>" disabled></label>
        <label>Client name<input name="client_name" value="<?= h($editClient['client_name']) ?>" required></label>
        <label>Plan<select name="plan"><?php foreach (PLANS as $p): ?><option <?= $editClient['plan']===$p?'selected':'' ?>><?= h($p) ?></option><?php endforeach; ?></select></label>
        <label>DB host<input name="db_host" value="<?= h($editClient['db_host']) ?>"></label>
        <label>DB name<input name="db_name" value="<?= h($editClient['db_name']) ?>" required></label>
        <label>DB user<input name="db_user" value="<?= h($editClient['db_user']) ?>" required></label>
        <label>New DB password <small style="font-weight:400;color:#64748b">(leave blank to keep)</small><input type="password" name="db_pass" autocomplete="new-password"></label>
      </div>
      <p></p>
      <button class="btn" type="submit">Save changes</button>
      <a class="btn ghost" href="clients.php" style="text-decoration:none">Cancel</a>
    </form>
    <?php else: ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h($token) ?>">
      <input type="hidden" name="action" value="add">
      <div class="grid">
        <label>Subdomain (e.g. chhaya)<input name="subdomain" pattern="[a-z0-9][a-z0-9-]{1,60}" required></label>
        <label>Client name<input name="client_name" required></label>
        <label>Plan<select name="plan"><?php foreach (PLANS as $p): ?><option><?= h($p) ?></option><?php endforeach; ?></select></label>
        <label>DB host<input name="db_host" value="localhost"></label>
        <label>DB name<input name="db_name" required></label>
        <label>DB user<input name="db_user" required></label>
        <label>DB password<input type="password" name="db_pass" required autocomplete="new-password"></label>
      </div>
      <p style="font-size:12px;color:#64748b">The library database must already be set up with <code>setup.php</code>.</p>
      <label style="flex-direction:row;align-items:center;font-weight:500"><input type="checkbox" name="active" checked style="width:auto"> Active</label>
      <p></p>
      <button class="btn" type="submit">Add library</button>
    </form>
    <?php endif; ?>
  </div>

  <div class="card">
    <table>
      <thead><tr><th>Library</th><th>Address</th><th>Database</th><th>Plan</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($clients as $c): ?>
        <tr>
          <td><b><?= h($c['client_name']) ?></b></td>
          <td><code><?= h($c['subdomain']) ?>.<?= h($baseDomain) ?></code></td>
          <td><?= h($c['db_name']) ?><br><small style="color:#64748b"><?= h($c['db_host']) ?> · <?= h($c['db_user']) ?></small></td>
          <td><?= h($c['plan']) ?></td>
          <td><span class="pill <?= (int)$c['active'] ? 'on' : 'off' ?>"><?= (int)$c['active'] ? 'Active' : 'Inactive' ?></span></td>
          <td class="acts">
            <a class="btn ghost" style="text-decoration:none" href="clients.php?edit=<?= (int)$c['id'] ?>">Edit</a>
            <form method="post">
              <input type="hidden" name="csrf" value="<?= h($token) ?>">
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
              <button class="btn ghost" type="submit"><?= (int)$c['active'] ? 'Disable' : 'Enable' ?></button>
            </form>
            <form method="post" onsubmit="return confirm('Remove this library from the registry? Its database will NOT be deleted.');">
              <input type="hidden" name="csrf" value="<?= h($token) ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
              <button class="btn red" type="submit">Remove</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$clients): ?><tr><td colspan="6" style="text-align:center;color:#64748b;padding:24px">No libraries yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
</div>
</body>
</html>

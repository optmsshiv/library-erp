<?php
// ─────────────────────────────────────────────────────────────────────────────
//  Hikvision / biometric diagnostic page.
//  Staff login required. Shows why a device does or does not appear on the
//  Biometric page. It never prints the HIK_PUSH_KEY value.
//  DELETE THIS FILE after the device is working.
// ─────────────────────────────────────────────────────────────────────────────
session_start();
header('X-Robots-Tag: noindex, nofollow');
header('Content-Type: text/html; charset=utf-8');
@ini_set('display_errors', '0');
date_default_timezone_set('Asia/Kolkata');

if (empty($_SESSION['staff_id'])) {
    http_response_code(401);
    echo '<!doctype html><meta charset="utf-8"><p style="font-family:sans-serif">Log in to the ERP first, then open this page again.</p>';
    exit;
}

require_once __DIR__ . '/core/tenant.php';
require_once __DIR__ . '/core/biometric.php';

function row(string $label, string $value, string $state = ''): void {
    $color = $state === 'ok' ? '#15803d' : ($state === 'bad' ? '#b91c1c' : ($state === 'warn' ? '#b45309' : '#0f172a'));
    echo '<tr><td style="padding:6px 10px;border-bottom:1px solid #e2e8f0;width:260px">' . htmlspecialchars($label) .
         '</td><td style="padding:6px 10px;border-bottom:1px solid #e2e8f0;color:' . $color . ';font-family:monospace">' .
         htmlspecialchars($value) . '</td></tr>';
}
function tailFile(string $path, int $lines = 12): array {
    if (!is_file($path)) return ['(file not found: ' . basename($path) . ')'];
    $all = @file($path, FILE_IGNORE_NEW_LINES);
    if (!$all) return ['(empty)'];
    return array_slice($all, -$lines);
}

$sub = Tenant::getSubdomain();
$keyDefined = defined('HIK_PUSH_KEY');
$keyVal     = $keyDefined ? (string)HIK_PUSH_KEY : '';
$logPath    = __DIR__ . '/core/hikvision.log';
$errPath    = __DIR__ . '/core/php-errors.log';
?>
<!doctype html>
<html><head><meta charset="utf-8"><title>Biometric device check</title></head>
<body style="font-family:sans-serif;margin:24px;color:#0f172a;background:#f8fafc">
<h2 style="margin:0 0 4px">Biometric device check</h2>
<div style="color:#64748b;margin-bottom:16px">Server time: <?= htmlspecialchars(date('Y-m-d H:i:s T')) ?> · Subdomain: <?= htmlspecialchars($sub ?: '(none)') ?></div>

<h3>1. Server and key</h3>
<table style="border-collapse:collapse;background:#fff;min-width:640px">
<?php
row('PHP version', PHP_VERSION);
row('core/ folder writable', is_writable(__DIR__ . '/core') ? 'yes' : 'NO — hikvision.log cannot be written', is_writable(__DIR__ . '/core') ? 'ok' : 'bad');
row('HIK_PUSH_KEY defined', $keyDefined ? 'yes' : 'NO', $keyDefined ? 'ok' : 'bad');
row('HIK_PUSH_KEY length', (string)strlen($keyVal) . ($keyVal === '' ? ' — EMPTY, every push is refused' : ''), $keyVal === '' ? 'bad' : 'ok');
?>
</table>

<h3>2. Database</h3>
<table style="border-collapse:collapse;background:#fff;min-width:640px">
<?php
try {
    $db = Tenant::db();
    row('Tenant database', 'connected', 'ok');
    bioEnsureTables($db);
    row('MySQL time', (string)$db->query('SELECT NOW()')->fetchColumn());
    $devCount = (int)$db->query('SELECT COUNT(*) FROM biometric_devices')->fetchColumn();
    row('Devices in biometric_devices', (string)$devCount, $devCount > 0 ? 'ok' : 'warn');
    $punchCount = (int)$db->query('SELECT COUNT(*) FROM biometric_punches')->fetchColumn();
    row('Punches in biometric_punches', (string)$punchCount);
    $hasCol = false;
    foreach ($db->query('SHOW COLUMNS FROM students')->fetchAll(PDO::FETCH_ASSOC) as $c) {
        if ($c['Field'] === 'device_no') $hasCol = true;
    }
    if (!$hasCol) {
        row('students.device_no column', 'MISSING — the updated api/index.php has not run on this server yet (it adds the column when an Employee No. is first saved)', 'warn');
    } else {
        row('students.device_no column', 'present', 'ok');
        $withNo = (int)$db->query("SELECT COUNT(*) FROM students WHERE device_no IS NOT NULL AND device_no<>''")->fetchColumn();
        row('Students with Device Employee No.', (string)$withNo, $withNo > 0 ? 'ok' : 'warn');
    }
} catch (Throwable $e) {
    row('Tenant database', 'FAILED: ' . $e->getMessage(), 'bad');
}
?>
</table>

<?php if (isset($db)): ?>
<h3>3. Devices seen by the server</h3>
<table style="border-collapse:collapse;background:#fff;width:100%">
<tr style="background:#f1f5f9"><th style="padding:6px 10px;text-align:left">Serial</th><th style="padding:6px 10px;text-align:left">Name</th><th style="padding:6px 10px;text-align:left">IP</th><th style="padding:6px 10px;text-align:left">Last seen</th><th style="padding:6px 10px;text-align:left">Status</th></tr>
<?php
$devs = $db->query('SELECT serial_number, device_name, ip_address, last_seen, status FROM biometric_devices ORDER BY last_seen DESC LIMIT 10')->fetchAll(PDO::FETCH_ASSOC);
if (!$devs) echo '<tr><td colspan="5" style="padding:8px 10px;color:#b45309">No device has ever sent a request to this server.</td></tr>';
foreach ($devs as $d) {
    echo '<tr>' . implode('', array_map(fn($v) => '<td style="padding:6px 10px;border-bottom:1px solid #e2e8f0;font-family:monospace">' . htmlspecialchars((string)$v) . '</td>', [$d['serial_number'], $d['device_name'], $d['ip_address'], $d['last_seen'], $d['status']])) . '</tr>';
}
?>
</table>
<?php endif; ?>

<h3>4. Last requests that were REJECTED (core/hikvision.log)</h3>
<pre style="background:#0f172a;color:#e2e8f0;padding:12px;border-radius:6px;overflow:auto"><?= htmlspecialchars(implode("\n", tailFile($logPath))) ?></pre>
<p style="color:#64748b;margin-top:-8px">Only rejected pushes are written here. An empty log with no device row means the device is not sending anything to this server.</p>

<h3>5. PHP errors mentioning hikvision or biometric (core/php-errors.log)</h3>
<pre style="background:#0f172a;color:#e2e8f0;padding:12px;border-radius:6px;overflow:auto"><?php
$errs = array_values(array_filter(tailFile($errPath, 200), fn($l) => stripos($l, 'hik') !== false || stripos($l, 'biometric') !== false));
echo htmlspecialchars($errs ? implode("\n", array_slice($errs, -12)) : '(none)');
?></pre>

<h3>What to do with the result</h3>
<ul style="line-height:1.7">
<li><b>HIK_PUSH_KEY length 0:</b> set the key in core/biometric.php.</li>
<li><b>Devices = 0 and hikvision.log empty:</b> the device is not sending. Check its clock, Save/restart, and event upload settings.</li>
<li><b>hikvision.log has lines:</b> the device is sending with a wrong key. Compare it with the key in core/biometric.php.</li>
<li><b>Device row exists but no punch:</b> the Employee No. on the device must match a student's Device Employee No.</li>
</ul>
<p style="color:#b91c1c"><b>Delete hik-check.php from the server when you are done.</b></p>
</body></html>

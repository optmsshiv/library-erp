<?php
// ─────────────────────────────────────────────────────────────
//  Switch the active branch (admin / super admin only).
//  Each branch is its own database; the admin account exists in all of them.
// ─────────────────────────────────────────────────────────────
session_start();
require_once __DIR__ . '/core/tenant.php';

function switchFail(string $msg): never {
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="en"><meta charset="UTF-8"><title>Branch</title>'
       . '<body style="font-family:sans-serif;padding:40px;text-align:center"><p>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8')
       . '</p><p><a href="index">Back to dashboard</a></p></body></html>';
    exit;
}

if (empty($_SESSION['staff_id'])) { header('Location: login'); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index'); exit; }

if (empty($_SESSION['branch_csrf']) || !isset($_POST['csrf']) || !hash_equals($_SESSION['branch_csrf'], (string)$_POST['csrf'])) {
    // Stale or missing token (old tab, or the session was reset). Log the cause and send the admin
    // back to the dashboard, which issues a fresh token, instead of showing a dead-end page.
    error_log('switch_branch: token mismatch (session_token=' . (empty($_SESSION['branch_csrf']) ? 'none' : 'set')
        . ', post_token=' . (isset($_POST['csrf']) ? 'set' : 'none') . ', sid=' . substr(session_id(), 0, 8) . ')');
    header('Cache-Control: no-store');
    header('Location: index?switch=retry');
    exit;
}
if (!in_array($_SESSION['staff_role'] ?? '', ['admin', 'super_admin'], true)) {
    switchFail('Only the library admin can switch branches.');
}

$target = (int)($_POST['branch'] ?? -1);
if ($target < 0) switchFail('Invalid branch.');

$previous = (int)($_SESSION['branch_id'] ?? 0);
if ($target === $previous) { header('Location: index'); exit; }

// Connection to the branch we are leaving; used to copy the admin account across first.
$fromDb = Tenant::db();
if (!Tenant::useBranch($target)) switchFail('That branch is not available.');

// Make sure the admin account exists in every branch (fixes branches created before the copy existed).
$syncErrors = Tenant::syncAdminAcrossBranches($fromDb, (string)$_SESSION['staff_id']);

// The admin must exist in the target branch, otherwise the next page would fail.
$st = Tenant::db()->prepare("SELECT id, status FROM staff WHERE id = ? LIMIT 1");
$st->execute([$_SESSION['staff_id']]);
$row = $st->fetch();
if (!$row || $row['status'] !== 'active') {
    $why = !$row ? 'admin row missing in this branch' : 'admin row is ' . $row['status'];
    $detail = $syncErrors ? ' Details: ' . implode(' | ', $syncErrors) : '';
    Tenant::useBranch($previous);
    switchFail('Switch failed (' . $why . ').' . $detail);
}

header('Cache-Control: no-store');
header('Location: index?branch=' . Tenant::currentBranch()['id'] . '&t=' . time());
exit;

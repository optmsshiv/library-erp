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
    switchFail('This page expired. Reload the dashboard and try again.');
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
Tenant::syncAdminAcrossBranches($fromDb, (string)$_SESSION['staff_id']);

// The admin must exist in the target branch, otherwise the next page would fail.
$st = Tenant::db()->prepare("SELECT id FROM staff WHERE id = ? AND status = 'active' LIMIT 1");
$st->execute([$_SESSION['staff_id']]);
if (!$st->fetch()) {
    Tenant::useBranch($previous);
    switchFail('Your admin account is not set up in that branch yet. Ask the platform admin to sync it.');
}

header('Cache-Control: no-store');
header('Location: index?branch=' . Tenant::currentBranch()['id'] . '&t=' . time());
exit;

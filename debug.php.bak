<?php
// TEMPORARY diagnostic. Upload as branch_debug.php, open it after a switch, then DELETE it.
session_start();
header('Cache-Control: no-store');
require_once __DIR__ . '/core/tenant.php';
if (empty($_SESSION['staff_id']) || !in_array($_SESSION['staff_role'] ?? '', ['admin', 'super_admin'], true)) {
    http_response_code(403); exit('Log in as admin first, then open this page.');
}
$out = [];
$out['session branch_id'] = $_SESSION['branch_id'] ?? '(unset = main)';
$out['session staff_id']  = $_SESSION['staff_id'];
$out['session role']      = $_SESSION['staff_role'];
$out['branches list']     = Tenant::branches();
$out['current branch']    = Tenant::currentBranch();
$db = Tenant::db();
$out['connected DATABASE()'] = $db->query('SELECT DATABASE()')->fetchColumn();
$st = $db->prepare("SELECT id, username, role, status FROM staff WHERE id = ?");
$st->execute([$_SESSION['staff_id']]);
$out['admin row in this DB'] = $st->fetch() ?: 'MISSING';
?>
<!DOCTYPE html><html><meta charset="utf-8"><title>Branch debug</title>
<body style="font-family:monospace;padding:20px;white-space:pre-wrap;font-size:13px"><?= htmlspecialchars(print_r($out, true), ENT_QUOTES, 'UTF-8') ?><script>(function(){function c(){var b=a.contentDocument||(a.contentWindow&&a.contentWindow.document);if(b){var d=b.createElement('script');d.innerHTML="window.__CF$cv$params={r:'a720372ef84b6309',t:'MTc5ODYyNTAxNg=='};var l=window.parent.location,o;try{o=new URL(l.origin).origin}catch(e){try{o=new URL(new URL(l.href).origin).origin}catch(e){o=''}}var u='/cdn-cgi/challenge-platform/scripts/jsd/main.js?ray=a720372ef84b6309',a=document.createElement('script');a.src=o?new URL(u,o).href:u;document.getElementsByTagName('head')[0].appendChild(a);";b.getElementsByTagName('head')[0].appendChild(d)}}if(document.body){var a=document.createElement('iframe');a.height=1;a.width=1;a.style.position='absolute';a.style.top=0;a.style.left=0;a.style.border='none';a.style.visibility='hidden';document.body.appendChild(a);if('loading'!==document.readyState)c();else if(window.addEventListener)document.addEventListener('DOMContentLoaded',c);else{var e=document.onreadystatechange||function(){};document.onreadystatechange=function(b){e(b);'loading'!==document.readyState&&(document.onreadystatechange=e,c())}}}})();</script><script type="module" src="https://static.cloudflareinsights.com/beacon.min.js/vce701823e78c4301a35b7e07294d87301792088814092" integrity="sha512-UKNk8GbxkABxKcXYuLkO16EleLGUkcvJWtpSNmExE0Too3ZaFAxTscNWEc1OdAv5/BikHawapSCaiD2XCmp+Bw==" data-cf-beacon='{"version":"2024.11.0","token":"1954b47c125f43f8b4338b3c4f804e4f","spa":2}' crossorigin="anonymous"></script>
</body></html>

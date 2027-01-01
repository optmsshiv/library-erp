<?php
// ─────────────────────────────────────────────────────────────
//  Hikvision face + fingerprint terminal (DS-K1T320EFWX-B and similar ISAPI devices).
//  The device pushes each access event here (HTTP Listening / Event Notification).
//
//  Device setup (web UI → Configuration → Network → Advanced → Integration / HTTP Listening):
//    Protocol / addressing   → ipaddress
//    Host IP / domain        → your server address
//    Port                    → 80 (or 443 with HTTPS)
//    URL                     → /library-erp/hikvision.php?key=YOUR_KEY
//
//  Set employee No. on the device to the student's number (1, 2, 3 …). The
//  existing matching rules map 1 → STU-001, and exact student IDs also work.
// ─────────────────────────────────────────────────────────────
error_reporting(0);
@ini_set('display_errors', '0');
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/core/tenant.php';
require_once __DIR__ . '/core/biometric.php';

// Reply in the ISAPI response format the device expects.
function hikReply(int $code, string $text, int $http = 200): void {
    http_response_code($http);
    header('Content-Type: application/xml; charset=UTF-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>'
        . '<ResponseStatus version="2.0"><requestURL>hikvision.php</requestURL>'
        . '<statusCode>' . $code . '</statusCode><statusString>' . htmlspecialchars($text, ENT_QUOTES) . '</statusString></ResponseStatus>';
    exit;
}

// Parse one text part (JSON or XML) into an array, or null.
function hikParseText(string $t): ?array {
    $t = trim($t);
    if ($t === '') return null;
    if ($t[0] === '{') {
        $j = json_decode($t, true);
        return is_array($j) ? $j : null;
    }
    if ($t[0] === '<') {
        $x = @simplexml_load_string($t);
        if ($x === false) return null;
        $j = json_decode(json_encode($x), true);
        return is_array($j) ? $j : null;
    }
    return null;
}

// Body can be XML, JSON, or multipart (JSON/XML part plus a JPEG part).
function hikParseBody(string $raw, string $contentType): ?array {
    if (preg_match('/boundary=("?)([^";\s]+)\1/i', $contentType, $m)) {
        $boundary = '--' . $m[2];
        foreach (explode($boundary, $raw) as $part) {
            $pos = strpos($part, "\r\n\r\n");
            if ($pos === false) continue;
            $head = substr($part, 0, $pos);
            if (stripos($head, 'image/') !== false) continue;   // skip pictures
            $parsed = hikParseText(rtrim(substr($part, $pos + 4), "\r\n"));
            if ($parsed) return $parsed;
        }
        return null;
    }
    return hikParseText($raw);
}

// ── Access check: the shared key must match, otherwise refuse ──
if (HIK_PUSH_KEY === '' || !hash_equals(HIK_PUSH_KEY, (string)($_GET['key'] ?? ''))) {
    // Write to core/ (blocked from the browser), not the PHP error log, which can leak into responses.
    @file_put_contents(__DIR__ . '/core/hikvision.log', '[' . date('Y-m-d H:i:s') . '] rejected push (key missing or wrong) from ' . ($_SERVER['REMOTE_ADDR'] ?? '?') . "\n", FILE_APPEND);
    hikReply(3, 'Forbidden', 403);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    hikReply(1, 'OK');   // device probes with GET; answer OK
}

$db = Tenant::db();
bioEnsureTables($db);

$raw = file_get_contents('php://input');
$ctype = $_SERVER['CONTENT_TYPE'] ?? '';
$j = hikParseBody((string)$raw, (string)$ctype);
if ($j === null) hikReply(4, 'Invalid Content', 400);

// Unwrap the common root element.
if (isset($j['EventNotificationAlert']) && is_array($j['EventNotificationAlert'])) $j = $j['EventNotificationAlert'];

$sn   = (string)($j['macAddress'] ?? $j['serialNumber'] ?? $j['ipAddress'] ?? 'HIKVISION');
$ip   = (string)($j['ipAddress'] ?? ($_SERVER['REMOTE_ADDR'] ?? ''));
$name = (string)($j['deviceName'] ?? '');

// Heartbeat: no access-control block in the body.
$acs = $j['AccessControllerEvent'] ?? null;
if (!is_array($acs)) {
    bioHeartbeat($db, $sn, $ip, $name);
    hikReply(1, 'OK');
}
bioHeartbeat($db, $sn, $ip, $name);

// Only an access pass (major type 5) with an employee number counts as a punch.
$major = (int)($acs['majorEventType'] ?? 0);
$empNo = trim((string)($acs['employeeNoString'] ?? ''));
if ($major !== 5 || $empNo === '') hikReply(1, 'OK');

$time   = (string)($j['dateTime'] ?? $acs['time'] ?? date('Y-m-d H:i:s'));
$status = strtolower((string)($acs['attendanceStatus'] ?? ''));
$code   = in_array($status, ['checkout', 'breakout', 'overtimeout'], true) ? 1 : 0;
$verify = (string)($acs['currentVerifyMode'] ?? 'face');

$feeGate = bioFeeGateOn($db);
$result  = bioRecordPunch($db, $sn, $empNo, $time, $code, $verify, $feeGate);

hikReply(1, $result === 'denied' ? 'Denied: fee overdue' : 'OK');

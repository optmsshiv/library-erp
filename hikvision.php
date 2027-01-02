<?php
// ─────────────────────────────────────────────────────────────
//  Hikvision face + fingerprint terminal (DS-K1T320EFWX-B and similar ISAPI devices).
//  The device pushes each access event here (HTTP Listening / Event Notification).
//
//  Device setup (web UI → Configuration → Network → Advanced → Integration / HTTP Listening):
//    Event Alarm IP/Domain → ccl.optms.co.in  (domain/hostname, not raw IP)
//    Port                  → 443  (Protocol: HTTPS)
//    URL                   → /hikvision?key=YOUR_KEY  (extensionless on Bluehost)
//
//  Set employee No. on the device to the student's number (1, 2, 3 …). The
//  existing matching rules map 1 → STU-001, and exact student IDs also work.
// ─────────────────────────────────────────────────────────────
error_reporting(0);
@ini_set('display_errors', '0');
date_default_timezone_set('Asia/Kolkata');

// Flip to false and delete core/hikvision.log once real device punches are confirmed.
define('HIK_DEBUG_LOG', true);

require_once __DIR__ . '/core/tenant.php';
require_once __DIR__ . '/core/biometric.php';

function hikLog(string $msg): void
{
    @file_put_contents(
        __DIR__ . '/core/hikvision.log',
        '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n",
        FILE_APPEND
    );
}

// Convert scalar values to trimmed string; guard against empty XML tags becoming arrays.
function hikScalar($v): string
{
    return is_scalar($v) ? trim((string)$v) : '';
}

function hikFirstNonEmpty(array $vals, string $fallback): string
{
    foreach ($vals as $v) {
        $s = hikScalar($v);
        if ($s !== '') return $s;
    }
    return $fallback;
}

// Normalize ISO-8601 device timestamps (e.g. 2027-01-02T11:05:00+05:30) to MySQL IST format.
function hikNormalizeTime($raw): string
{
    $tz = new DateTimeZone('Asia/Kolkata');
    $s  = hikScalar($raw);
    if ($s !== '') {
        try {
            return (new DateTimeImmutable($s, $tz))->setTimezone($tz)->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            // Fall through to current server IST time.
        }
    }
    return (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');
}

// Reply in the ISAPI response format the device expects.
function hikReply(int $code, string $text, int $http = 200): void
{
    http_response_code($http);
    header('Content-Type: application/xml; charset=UTF-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>'
        . '<ResponseStatus version="2.0"><requestURL>hikvision.php</requestURL>'
        . '<statusCode>' . $code . '</statusCode><statusString>' . htmlspecialchars($text, ENT_QUOTES) . '</statusString></ResponseStatus>';
    exit;
}

// Parse one text part (JSON or XML) into an array, or null.
function hikParseText(string $t): ?array
{
    $t = trim(ltrim($t, "\xEF\xBB\xBF"));
    if ($t === '') return null;
    if ($t[0] === '{') {
        $j = json_decode($t, true);
        return is_array($j) ? $j : null;
    }
    if ($t[0] === '<') {
        $x = @simplexml_load_string($t, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NOBLANKS);
        if ($x === false) return null;
        $j = json_decode(json_encode($x), true);
        return is_array($j) ? $j : null;
    }
    return null;
}

// When PHP handles multipart/form-data, php://input is empty and fields live in $_POST / $_FILES.
function hikParseFromGlobals(): ?array
{
    foreach ($_POST as $val) {
        if (is_string($val)) {
            $parsed = hikParseText($val);
            if ($parsed !== null) return $parsed;
        }
    }
    foreach ($_FILES as $f) {
        if (!is_array($f) || !is_string($f['tmp_name'] ?? null)) continue;
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
        $type = strtolower((string)($f['type'] ?? ''));
        $ext  = strtolower(pathinfo((string)($f['name'] ?? ''), PATHINFO_EXTENSION));
        if (strpos($type, 'image/') !== false || in_array($ext, ['jpg', 'jpeg', 'png', 'bmp', 'gif'], true)) {
            continue;
        }
        if ((int)($f['size'] ?? 0) > 512 * 1024) continue;
        $content = @file_get_contents($f['tmp_name']);
        if (is_string($content)) {
            $parsed = hikParseText($content);
            if ($parsed !== null) return $parsed;
        }
    }
    return null;
}

// Fallback parser for raw XML, JSON, or multipart bodies not consumed by PHP.
function hikParseBody(string $raw, string $contentType): ?array
{
    if (preg_match('/boundary=("?)([^";\s]+)\1/i', $contentType, $m)) {
        $boundary = '--' . $m[2];
        foreach (explode($boundary, $raw) as $part) {
            $chunks = preg_split("/\r?\n\r?\n/", $part, 2);
            if (!is_array($chunks) || count($chunks) < 2) continue;
            [$head, $body] = $chunks;
            if (stripos($head, 'image/') !== false) continue;   // skip pictures
            $parsed = hikParseText(rtrim($body, "\r\n"));
            if ($parsed !== null) return $parsed;
        }
        return null;
    }
    return hikParseText($raw);
}

// ── Access check: the shared key must match, otherwise refuse ──
if (HIK_PUSH_KEY === '' || !hash_equals(HIK_PUSH_KEY, (string)($_GET['key'] ?? ''))) {
    hikLog('REJECTED 403 (key missing or wrong) from ' . ($_SERVER['REMOTE_ADDR'] ?? '?'));
    hikReply(3, 'Forbidden', 403);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    hikReply(1, 'OK');   // device probes with GET; answer OK
}

$raw   = (string)@file_get_contents('php://input');
$ctype = (string)($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
$j     = hikParseFromGlobals();
if ($j === null) {
    $j = hikParseBody($raw, $ctype);
}

if ($j === null) {
    if (HIK_DEBUG_LOG) {
        $preview = preg_replace('/\s+/', ' ', substr($raw, 0, 250));
        hikLog(
            'PARSE FAIL ip=' . ($_SERVER['REMOTE_ADDR'] ?? '?')
                . ' ct="' . $ctype . '"'
                . ' raw_len=' . strlen($raw)
                . ' post_keys=[' . implode(',', array_keys($_POST)) . ']'
                . ' files=[' . implode(',', array_keys($_FILES)) . ']'
                . ' preview="' . $preview . '"'
        );
    }
    hikReply(4, 'Invalid Content', 400);
}

// Unwrap the common root element.
if (isset($j['EventNotificationAlert']) && is_array($j['EventNotificationAlert'])) {
    $j = $j['EventNotificationAlert'];
}

$sn   = hikFirstNonEmpty([$j['macAddress'] ?? '', $j['serialNumber'] ?? '', $j['ipAddress'] ?? ''], 'HIKVISION');
$ip   = hikFirstNonEmpty([$j['ipAddress'] ?? '', $_SERVER['REMOTE_ADDR'] ?? ''], '');
$name = hikScalar($j['deviceName'] ?? '');

try {
    $db = Tenant::db();
    bioEnsureTables($db);
    bioHeartbeat($db, $sn, $ip, $name);

    $acs = $j['AccessControllerEvent'] ?? null;
    if (!is_array($acs)) {
        if (HIK_DEBUG_LOG) {
            hikLog("HEARTBEAT sn={$sn} ip={$ip} name=\"{$name}\" ct=\"{$ctype}\"");
        }
        hikReply(1, 'OK');
    }

    // Only an access pass (major type 5) with an employee number counts as a punch.
    $major = (int)hikScalar($acs['majorEventType'] ?? 0);
    $sub   = (int)hikScalar($acs['subEventType'] ?? 0);
    $empNo = hikScalar($acs['employeeNoString'] ?? '');
    if ($major !== 5 || $empNo === '') {
        if (HIK_DEBUG_LOG) {
            hikLog("IGNORED sn={$sn} major={$major} sub={$sub} emp=\"{$empNo}\"");
        }
        hikReply(1, 'OK');
    }

    $time   = hikNormalizeTime($j['dateTime'] ?? $acs['time'] ?? '');
    $status = strtolower(hikScalar($acs['attendanceStatus'] ?? ''));
    $code   = in_array($status, ['checkout', 'breakout', 'overtimeout'], true) ? 1 : 0;
    $verify = hikFirstNonEmpty([$acs['currentVerifyMode'] ?? ''], 'face');

    $feeGate = bioFeeGateOn($db);
    $result  = bioRecordPunch($db, $sn, $empNo, $time, $code, $verify, $feeGate);

    if (HIK_DEBUG_LOG) {
        hikLog("PUNCH sn={$sn} major={$major} sub={$sub} emp=\"{$empNo}\" verify={$verify} time=\"{$time}\" result={$result}");
    }

    hikReply(1, $result === 'denied' ? 'Denied: fee overdue' : 'OK');
} catch (Throwable $e) {
    hikLog('ERROR ' . get_class($e) . ': ' . $e->getMessage());
    hikReply(5, 'Server Error', 500);
}

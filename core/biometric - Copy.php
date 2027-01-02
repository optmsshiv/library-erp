<?php
// ─────────────────────────────────────────────────────────────
//  Shared biometric attendance rules.
//  Used by every device receiver (Hikvision ISAPI push, eSSL/ZKTeco ADMS).
//  A receiver parses its own payload, then calls bioRecordPunch() once per punch.
// ─────────────────────────────────────────────────────────────

// Shared secret for the Hikvision push URL (?key=...). Change it before going live.
// Empty means the receiver refuses every request (fail closed).
const HIK_PUSH_KEY = '6308d7fe9dfae60b397e9dce';

function bioEnsureTables(PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS biometric_devices (
        id            INT AUTO_INCREMENT PRIMARY KEY,
        serial_number VARCHAR(64)  NOT NULL UNIQUE,
        device_name   VARCHAR(128) DEFAULT '',
        ip_address    VARCHAR(64)  DEFAULT '',
        last_seen     TIMESTAMP    NULL,
        status        VARCHAR(16)  DEFAULT 'offline',
        total_punches INT          DEFAULT 0,
        created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->exec("CREATE TABLE IF NOT EXISTS biometric_punches (
        id            INT AUTO_INCREMENT PRIMARY KEY,
        serial_number VARCHAR(64)  NOT NULL,
        user_id       VARCHAR(32)  NOT NULL,
        punch_time    DATETIME     NOT NULL,
        punch_type    VARCHAR(16)  DEFAULT 'check_in',
        verify_type   VARCHAR(16)  DEFAULT 'fingerprint',
        student_id    VARCHAR(32)  NULL,
        processed     TINYINT(1)   DEFAULT 0,
        created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_uid   (user_id),
        INDEX idx_time  (punch_time),
        INDEX idx_stu   (student_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->exec("CREATE TABLE IF NOT EXISTS student_attendance (
        id           INT AUTO_INCREMENT PRIMARY KEY,
        student_id   VARCHAR(32) NOT NULL,
        date         DATE        NOT NULL,
        status       VARCHAR(16) NOT NULL DEFAULT 'present',
        check_in     TIME        NULL,
        check_out    TIME        NULL,
        is_late      TINYINT(1)  DEFAULT 0,
        late_minutes INT         DEFAULT 0,
        marked_by    VARCHAR(64) DEFAULT 'biometric',
        device_sn    VARCHAR(64) DEFAULT '',
        created_at   TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_stu_date (student_id, date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function bioAddAct(PDO $db, string $icon, string $bg, string $msg): void {
    try {
        $db->prepare("INSERT INTO activity_log (icon,bg,text) VALUES (?,?,?)")->execute([$icon, $bg, $msg]);
        $db->exec("DELETE FROM activity_log WHERE id NOT IN
            (SELECT id FROM (SELECT id FROM activity_log ORDER BY created_at DESC LIMIT 500) t)");
    } catch (Exception $e) {}
}

// Register or refresh a device heartbeat.
function bioHeartbeat(PDO $db, string $sn, string $ip, string $name = ''): void {
    $db->prepare("INSERT INTO biometric_devices (serial_number, device_name, ip_address, last_seen, status)
        VALUES (?,?,?,NOW(),'online')
        ON DUPLICATE KEY UPDATE last_seen=NOW(), ip_address=?, status='online', device_name=IF(?='',device_name,?)")
        ->execute([$sn, $name, $ip, $ip, $name, $name]);
}

// Find the student for a device user id. Exact id, then numeric (1 -> STU-001), then fuzzy.
function bioFindStudent(PDO $db, string $userId): ?array {
    // 1) The Employee No. saved on the student (set from the profile).
    try {
        $dn = $db->prepare("SELECT s.*, b.name as bname, b.start_time as bstart
            FROM students s LEFT JOIN batches b ON b.id=s.batch_id
            WHERE s.device_no=? AND (s.is_deleted=0 OR s.is_deleted IS NULL) LIMIT 1");
        $dn->execute([$userId]);
        if ($hit = $dn->fetch(PDO::FETCH_ASSOC)) return $hit;
    } catch (Exception $e) {}   // column not created yet: fall through to the ID rules

    // 2) Student ID rules below.
    $q = "SELECT s.*, b.name as bname, b.start_time as bstart
          FROM students s LEFT JOIN batches b ON b.id=s.batch_id
          WHERE s.id=? LIMIT 1";
    $st = $db->prepare($q);
    $st->execute([$userId]);
    $stu = $st->fetch(PDO::FETCH_ASSOC);
    if (!$stu && is_numeric($userId)) {
        $st->execute(['STU-' . str_pad($userId, 3, '0', STR_PAD_LEFT)]);
        $stu = $st->fetch(PDO::FETCH_ASSOC);
    }
    if (!$stu) {
        $like = $db->prepare("SELECT s.*, b.name as bname, b.start_time as bstart
            FROM students s LEFT JOIN batches b ON b.id=s.batch_id
            WHERE s.id LIKE ? LIMIT 1");
        $like->execute(['%' . $userId . '%']);
        $stu = $like->fetch(PDO::FETCH_ASSOC);
    }
    return $stu ?: null;
}

function bioFeeGateOn(PDO $db): bool {
    try {
        $sg = $db->query("SELECT fee_gate FROM settings WHERE id=1")->fetch();
        return (int)($sg['fee_gate'] ?? 0) === 1;
    } catch (Exception $e) { return false; }
}

// Record one punch and update attendance.
// $statusCode: 0 = in, 1 or 3 = out (same convention as the ADMS receiver).
// Returns 'ok', 'unknown' (no matching student), 'denied' (fee gate), or 'duplicate'.
function bioRecordPunch(PDO $db, string $sn, string $userId, string $rawTime, int $statusCode, string $verifyType, bool $feeGate): string {
    $userId = trim($userId);
    if ($userId === '') return 'unknown';

    $punchTs   = strtotime(trim(str_replace('T', ' ', $rawTime)));
    if (!$punchTs || $punchTs < 1000000) $punchTs = time();
    $punchDt   = date('Y-m-d H:i:s', $punchTs);
    $punchDate = date('Y-m-d', $punchTs);
    $punchTime = date('H:i:s', $punchTs);
    $punchType = ($statusCode === 1 || $statusCode === 3) ? 'check_out' : 'check_in';

    // Duplicate guard: the device can resend the same event.
    $dup = $db->prepare("SELECT id FROM biometric_punches WHERE serial_number=? AND user_id=? AND punch_time=? LIMIT 1");
    $dup->execute([$sn, $userId, $punchDt]);
    if ($dup->fetch()) return 'duplicate';

    $db->prepare("INSERT INTO biometric_punches (serial_number, user_id, punch_time, punch_type, verify_type)
        VALUES (?,?,?,?,?)")->execute([$sn, $userId, $punchDt, $punchType, $verifyType]);

    $stu = bioFindStudent($db, $userId);
    if (!$stu) return 'unknown';

    $db->prepare("UPDATE biometric_punches SET student_id=?, processed=1
        WHERE serial_number=? AND user_id=? AND punch_time=? LIMIT 1")
        ->execute([$stu['id'], $sn, $userId, $punchDt]);

    if ($feeGate && ($stu['fee_status'] ?? '') === 'overdue') {
        bioAddAct($db, '🚫', 'rgba(239,68,68,.14)',
            "<strong>{$stu['fname']} {$stu['lname']}</strong> entry DENIED — fee overdue (biometric)");
        return 'denied';
    }

    $existStmt = $db->prepare("SELECT * FROM student_attendance WHERE student_id=? AND date=? LIMIT 1");
    $existStmt->execute([$stu['id'], $punchDate]);
    $att = $existStmt->fetch(PDO::FETCH_ASSOC);

    if (!$att) {
        // First punch of the day is always a check-in; it is never overwritten.
        $isLate = 0; $lateMin = 0;
        if (!empty($stu['bstart'])) {
            $bTs = strtotime($punchDate . ' ' . $stu['bstart']);
            if ($punchTs > $bTs + 15 * 60) {
                $isLate  = 1;
                $lateMin = (int)round(($punchTs - $bTs) / 60);
            }
        }
        $db->prepare("INSERT INTO student_attendance
            (student_id, date, status, check_in, is_late, late_minutes, marked_by, device_sn)
            VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$stu['id'], $punchDate, 'present', $punchTime, $isLate, $lateMin, 'biometric_device', $sn]);

        $db->prepare("INSERT INTO attendance (student_id, attendance_date, status)
            VALUES (?,?,?) ON DUPLICATE KEY UPDATE status='present'")
            ->execute([$stu['id'], $punchDate, 'present']);

        $lateMsg = $isLate ? " ⚠ Late {$lateMin}min" : '';
        bioAddAct($db, '🖐️', 'rgba(22,163,74,.14)',
            "<strong>{$stu['fname']} {$stu['lname']}</strong> checked in via biometric at $punchTime$lateMsg");
    } else {
        // Inside (check-in set, no check-out) and a check-in punch means they are leaving.
        $effective = $punchType;
        if ($punchType === 'check_in' && $att['check_out'] === null) $effective = 'check_out';

        if ($effective === 'check_out') {
            $db->prepare("UPDATE student_attendance SET check_out=?, marked_by='biometric_device'
                WHERE student_id=? AND date=?")->execute([$punchTime, $stu['id'], $punchDate]);
            bioAddAct($db, '🚪', 'rgba(100,116,139,.14)',
                "<strong>{$stu['fname']} {$stu['lname']}</strong> checked out at $punchTime");
        } else {
            $db->prepare("UPDATE student_attendance SET check_out=NULL, marked_by='biometric_device'
                WHERE student_id=? AND date=? AND check_out IS NOT NULL")->execute([$stu['id'], $punchDate]);
            bioAddAct($db, '🔄', 'rgba(59,130,246,.14)',
                "<strong>{$stu['fname']} {$stu['lname']}</strong> re-entered at $punchTime");
        }
    }

    $db->prepare("UPDATE biometric_devices SET total_punches=total_punches+1 WHERE serial_number=?")
        ->execute([$sn]);
    return 'ok';
}

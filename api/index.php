<?php
@ini_set('display_errors', '0');
@ini_set('error_log', __DIR__ . '/../core/php-errors.log');
// ── Bootstrap ────────────────────────────────────────────────────────────────
session_start();

// ── FIX: Set timezone to IST so PHP date() and MySQL NOW() stay in sync ──
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../core/tenant.php';

// CORS — allow same-site subdomain requests (e.g. chhaya.optms.co.in)
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (preg_match('/^https?:\/\/[a-z0-9\-]+\.optms\.co\.in$/', $origin)) {
    header("Access-Control-Allow-Origin: $origin");
    header("Access-Control-Allow-Credentials: true");
    header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
    header("Access-Control-Allow-Headers: Content-Type");
}
// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

// ── Helper functions ─────────────────────────────────────────────────────────
function jsonResponse(mixed $data, int $code = 200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function jsonError(string $msg, int $code = 400): never {
    http_response_code($code);
    echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function getInput(): array {
    $raw = file_get_contents('php://input');
    if ($raw) {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) return $decoded;
    }
    return $_POST;
}

// ── Tenant DB (resolves subdomain automatically) ─────────────────────────────
$db     = Tenant::db();

// ── FIX: Sync MySQL timezone with PHP (IST = UTC+5:30) ──
$db->exec("SET time_zone = '+05:30'");

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// ── Access control: staff must be logged in for every action except these ──
// Student-facing endpoints identify the student by ID + phone, so they stay open.
$PUBLIC_ACTIONS = [
    'login', 'logout', 'get_login_info', 'forgot_password', 'reset_password', 'get_logo',
    'get_student_qr', 'scan_qr', 'get_todays_qr_attendance', 'get_student_attendance_history',
    'get_student_invoices', 'get_student_books', 'get_student_notices', 'get_student_holidays',
];
if (!in_array($action, $PUBLIC_ACTIONS, true) && empty($_SESSION['staff_id'])) {
    jsonError('Not authenticated', 401);
}

switch ($action) {

    // ══════════════════════════════════
    // AUTH
    // ══════════════════════════════════
    case 'login':
        $d = getInput();
        $username = trim($d['username'] ?? '');
        $password = $d['password'] ?? '';
        if (!$username || !$password) {
            jsonError('Username and password are required.');
        }
        $stmt = $db->prepare("SELECT id, name, role, password_hash, status FROM staff WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $staff = $stmt->fetch();
        if (!$staff || $staff['status'] !== 'active' || !password_verify($password, $staff['password_hash'])) {
            jsonError('Invalid username or password.', 401);
        }
        $_SESSION['staff_id']   = $staff['id'];
        $_SESSION['staff_name'] = $staff['name'];
        $_SESSION['staff_role'] = $staff['role'];
        jsonResponse(['ok' => true, 'name' => $staff['name'], 'role' => $staff['role']]);

    case 'logout':
        session_unset();
        session_destroy();
        jsonResponse(['ok' => true]);

    // ══════════════════════════════════
    // DASHBOARD
    // ══════════════════════════════════
    case 'get_dashboard':
        $students = $db->query("SELECT * FROM students WHERE is_deleted=0 OR is_deleted IS NULL")->fetchAll();
        // Auto-heal bad date values
        foreach ($students as &$row) {
            if (empty($row['due_date']) || $row['due_date'] === '0000-00-00') {
                $base = (!empty($row['join_date']) && $row['join_date'] !== '0000-00-00')
                    ? $row['join_date']
                    : date('Y-m-d', strtotime($row['created_at'] ?? 'now'));
                $row['due_date'] = date('Y-m-d', strtotime('+30 days', strtotime($base)));
                $db->prepare("UPDATE students SET due_date=? WHERE id=?")->execute([$row['due_date'], $row['id']]);
            }
            if (empty($row['join_date']) || $row['join_date'] === '0000-00-00') {
                $row['join_date'] = date('Y-m-d', strtotime($row['created_at'] ?? 'now'));
                $db->prepare("UPDATE students SET join_date=? WHERE id=?")->execute([$row['join_date'], $row['id']]);
            }
            if (isset($row['paid_on']) && ($row['paid_on'] === '0000-00-00' || $row['paid_on'] === '-' || $row['paid_on'] === '')) {
                $row['paid_on'] = null;
                $db->prepare("UPDATE students SET paid_on=NULL WHERE id=?")->execute([$row['id']]);
            }
        }
        unset($row);
        $batches  = $db->query("SELECT * FROM batches")->fetchAll();
        $books    = $db->query("SELECT * FROM books")->fetchAll();
        $transactions = $db->query("SELECT * FROM transactions")->fetchAll();
        $expenses = $db->query("SELECT * FROM expenses")->fetchAll();
        $activities = $db->query("SELECT * FROM activity_log ORDER BY created_at DESC LIMIT 15")->fetchAll();
        $notifications = $db->query("SELECT * FROM notifications ORDER BY created_at DESC")->fetchAll();
        // Ensure upi_id column exists BEFORE we SELECT settings so it's always in the result
        try { $db->exec("ALTER TABLE settings ADD COLUMN IF NOT EXISTS upi_id VARCHAR(128) DEFAULT '7282071620@okaxis'"); } catch(Exception $e) {}
        $settings = $db->query("SELECT * FROM settings WHERE id=1")->fetch();
        $invoices = $db->query("SELECT * FROM invoices ORDER BY created_at DESC")->fetchAll();
        // Ensure optional staff columns exist (MySQL 5.7-compatible — check INFORMATION_SCHEMA first)
        $staffCols = [];
        foreach ($db->query("SHOW COLUMNS FROM staff")->fetchAll() as $c) $staffCols[] = $c['Field'];
        if (!in_array('perm_whatsapp',    $staffCols)) try { $db->exec("ALTER TABLE staff ADD COLUMN perm_whatsapp TINYINT(1) NOT NULL DEFAULT 1"); } catch(Exception $e) {}
        if (!in_array('perm_notifications',$staffCols)) try { $db->exec("ALTER TABLE staff ADD COLUMN perm_notifications TINYINT(1) NOT NULL DEFAULT 1"); } catch(Exception $e) {}
        if (!in_array('act_perms',         $staffCols)) try { $db->exec("ALTER TABLE staff ADD COLUMN act_perms JSON NULL"); } catch(Exception $e) {}
        if (!in_array('perm_discount_max', $staffCols)) try { $db->exec("ALTER TABLE staff ADD COLUMN perm_discount_max INT NOT NULL DEFAULT 0"); } catch(Exception $e) {}
        // Re-read columns to know what's actually available now
        $staffCols2 = [];
        foreach ($db->query("SHOW COLUMNS FROM staff")->fetchAll() as $c) $staffCols2[] = $c['Field'];
        $selWA   = in_array('perm_whatsapp',     $staffCols2) ? 's.perm_whatsapp,'     : '1 AS perm_whatsapp,';
        $selNO   = in_array('perm_notifications', $staffCols2) ? 's.perm_notifications,' : '1 AS perm_notifications,';
        $selAP   = in_array('act_perms',          $staffCols2) ? 's.act_perms,'          : 'NULL AS act_perms,';
        $selDM   = in_array('perm_discount_max',  $staffCols2) ? 's.perm_discount_max,'  : '0 AS perm_discount_max,';
        $staff   = $db->query("SELECT s.id,s.name,s.role,s.email,s.phone,s.username,s.perm_students,s.perm_fees,s.perm_books,s.perm_expenses,s.perm_reports,s.perm_staff,s.perm_settings,{$selWA}{$selNO}{$selAP}{$selDM}s.status,COALESCE(ss.base_monthly,0) AS base_salary FROM staff s LEFT JOIN staff_salary ss ON ss.staff_id=s.id WHERE s.role<>'super_admin' ORDER BY s.created_at")->fetchAll();
        $meStmt   = $db->prepare("SELECT role,perm_students,perm_fees,perm_books,perm_expenses,perm_reports,perm_staff,perm_settings,act_perms,COALESCE(perm_discount_max,0) AS perm_discount_max FROM staff WHERE id=? LIMIT 1");
        $meStmt->execute([$_SESSION['staff_id']]);
        $me = $meStmt->fetch();
        if (!$me) {
            // Fallback: admin gets full access, unlimited discount
            $me = ['role'=>'admin','perm_students'=>1,'perm_fees'=>1,'perm_books'=>1,'perm_expenses'=>1,'perm_reports'=>1,'perm_staff'=>1,'perm_settings'=>1,'perm_discount_max'=>0];
        }
        jsonResponse([
            'students'      => $students,
            'batches'       => $batches,
            'books'         => $books,
            'transactions'  => $transactions,
            'expenses'      => $expenses,
            'activities'    => $activities,
            'notifications' => $notifications,
            'settings'      => $settings,
            'invoices'      => $invoices,
            'staff'         => $staff,
            'me'            => $me,
        ]);
        break;

    // ══════════════════════════════════
    // STUDENTS
    // ══════════════════════════════════
    case 'get_students':
        $rows = $db->query("SELECT s.*, b.name as batch_name FROM students s LEFT JOIN batches b ON s.batch_id=b.id WHERE s.is_deleted=0 OR s.is_deleted IS NULL ORDER BY s.created_at DESC")->fetchAll();
        // Auto-heal bad date values so frontend always gets valid data
        foreach ($rows as &$row) {
            // due_date: if NULL or 0000-00-00, calculate from join_date or created_at
            if (empty($row['due_date']) || $row['due_date'] === '0000-00-00') {
                $base = (!empty($row['join_date']) && $row['join_date'] !== '0000-00-00')
                    ? $row['join_date']
                    : date('Y-m-d', strtotime($row['created_at'] ?? 'now'));
                $row['due_date'] = date('Y-m-d', strtotime('+30 days', strtotime($base)));
                // Persist the fix so it doesn't repeat every request
                $db->prepare("UPDATE students SET due_date=? WHERE id=?")->execute([$row['due_date'], $row['id']]);
            }
            // join_date: heal 0000-00-00
            if (empty($row['join_date']) || $row['join_date'] === '0000-00-00') {
                $row['join_date'] = date('Y-m-d', strtotime($row['created_at'] ?? 'now'));
                $db->prepare("UPDATE students SET join_date=? WHERE id=?")->execute([$row['join_date'], $row['id']]);
            }
            // paid_on: normalize bad values to null
            if (isset($row['paid_on']) && ($row['paid_on'] === '0000-00-00' || $row['paid_on'] === '-' || $row['paid_on'] === '')) {
                $row['paid_on'] = null;
                $db->prepare("UPDATE students SET paid_on=NULL WHERE id=?")->execute([$row['id']]);
            }
        }
        unset($row);
        jsonResponse($rows);

    case 'add_student':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        if (empty($d['fname']) || empty($d['batch_id'])) jsonError('First name and batch are required');
        try {
            $lastId = $db->query("SELECT id FROM students ORDER BY created_at DESC LIMIT 1")->fetchColumn();
            $lastNum = $lastId ? (int)substr($lastId, 4) : 0;
            $newId = 'STU-' . str_pad($lastNum + 1, 3, '0', STR_PAD_LEFT);
            $baseFee = (int)($d['base_fee'] ?? 0);
            $discType  = $d['discount_type'] ?? 'none';
            $discVal   = (float)($d['discount_value'] ?? 0);
            $disc = 0;
            if ($discType === 'flat') $disc = min($discVal, $baseFee);
            elseif ($discType === 'percent') $disc = round($baseFee * $discVal / 100);
            $netFee = $baseFee - $disc;
            $colors = ['#4a7c6f','#c47d2b','#3a7ab0','#7c5cbf','#c0444f','#3a7d5e','#e67e22'];
            $color = $colors[array_rand($colors)];
            $sql = "INSERT INTO students (id,fname,lname,phone,email,addr,batch_id,seat_type,seat,base_fee,discount_type,discount_value,discount_reason,net_fee,paid_amt,fee_status,paid_on,due_date,course,color,join_date) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,'pending',NULL,?,?,?,?)";
            $stmt = $db->prepare($sql);
            // ── Join date ──
            $joinRaw  = $d['join_date'] ?? '';
            $joinTs   = $joinRaw ? strtotime($joinRaw) : time();
            if (!$joinTs) $joinTs = time();
            $joinDate = date('Y-m-d', $joinTs);

            // ── Due date: use client-sent value if valid, else calculate from months ──
            $months = max(1, (int)($d['months'] ?? 1));
            if (!empty($d['due_date']) && strtotime($d['due_date'])) {
                $dueDate = $d['due_date'];
            } else {
                $dueDate = date('Y-m-d', strtotime("+{$months} months", $joinTs));
            }

            // ── Duplicate seat check (archived students don't hold the seat anymore) ──
            $seatVal = trim($d['seat'] ?? '');
            if ($seatVal !== '') {
                $dupStmt = $db->prepare("SELECT COUNT(*) FROM students WHERE batch_id=? AND seat=? AND is_deleted=0");
                $dupStmt->execute([$d['batch_id'], $seatVal]);
                if ((int)$dupStmt->fetchColumn() > 0) {
                    jsonError("Seat {$seatVal} is already taken in this batch. Please choose another.");
                }
            }
            $stmt->execute([
                $newId, $d['fname'], $d['lname'] ?? '', $d['phone'] ?? '',
                $d['email'] ?? '', $d['addr'] ?? '',
                $d['batch_id'], $d['seat_type'] ?? 'non-ac', $seatVal,
                $baseFee, $discType, $discVal, $d['discount_reason'] ?? '',
                $netFee, $dueDate, $d['course'] ?? '', $color,
                $joinDate
            ]);

            // ── Update occupied_seats count (archived students must never count) ──
            if ($seatVal !== '') {
                $db->prepare("UPDATE batches SET occupied_seats = (SELECT COUNT(*) FROM students WHERE batch_id=? AND seat IS NOT NULL AND seat != '' AND is_deleted=0) WHERE id=?")
                   ->execute([$d['batch_id'], $d['batch_id']]);
            }

            $monthsLabel = $months > 1 ? " ({$months} months)" : '';
            addActivity($db, '👨‍🎓', 'rgba(74,124,111,.14)', "New student <strong>{$d['fname']} {$d['lname']}</strong> enrolled{$monthsLabel}");
            addNotif($db, 'info', 'New Enrollment', "{$d['fname']} {$d['lname']} enrolled{$monthsLabel}. Due: {$dueDate}");
            jsonResponse(['success' => true, 'id' => $newId, 'due_date' => $dueDate, 'months' => $months]);
        } catch (Exception $e) {
            jsonError('Failed to enroll student: ' . $e->getMessage(), 500);
        }

    case 'update_student':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $id = $d['id'] ?? '';
        if (!$id) jsonError('ID required');
        $db->prepare(
            "UPDATE students SET fname=?, lname=?, phone=?, email=?, course=?, addr=? WHERE id=?"
        )->execute([
            $d['fname']  ?? '',
            $d['lname']  ?? '',
            $d['phone']  ?? '',
            $d['email']  ?? '',
            $d['course'] ?? '',
            $d['addr']   ?? '',
            $id
        ]);
        jsonResponse(['success' => true]);

    case 'set_device_no':
        // Device Employee No. = the number the student has on the biometric terminal.
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d  = getInput();
        $id = trim((string)($d['id'] ?? ''));
        $no = trim((string)($d['device_no'] ?? ''));
        if ($id === '') jsonError('ID required');
        if (!preg_match('/^[0-9A-Za-z]{1,32}$/', $no)) jsonError('Device Employee No. must be 1–32 letters or digits');
        $cols = [];
        foreach ($db->query("SHOW COLUMNS FROM students")->fetchAll() as $c) $cols[] = $c['Field'];
        if (!in_array('device_no', $cols, true)) $db->exec("ALTER TABLE students ADD COLUMN device_no VARCHAR(32) NULL");
        $dup = $db->prepare("SELECT fname, lname FROM students WHERE device_no=? AND id<>? AND (is_deleted=0 OR is_deleted IS NULL) LIMIT 1");
        $dup->execute([$no, $id]);
        if ($hit = $dup->fetch()) jsonError("Employee No. {$no} is already used by {$hit['fname']} {$hit['lname']}");
        $db->prepare("UPDATE students SET device_no=? WHERE id=?")->execute([$no, $id]);
        jsonResponse(['success' => true, 'device_no' => $no]);

    case 'archive_student':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $id = $d['id'] ?? '';
        if (!$id) jsonError('ID required');

        // Fetch student before archiving
        $stuRow = $db->prepare("SELECT fname, lname, batch_id FROM students WHERE id=? AND is_deleted=0 LIMIT 1");
        $stuRow->execute([$id]);
        $stuData = $stuRow->fetch();
        if (!$stuData) jsonError('Student not found');

        $deletedName = trim($stuData['fname'].' '.$stuData['lname']);
        $batchId = $stuData['batch_id'] ?? null;
        $archivedBy = $_SESSION['staff_name'] ?? 'Admin';

        // Soft delete: mark as archived and clear seat so it's immediately available
        $db->prepare("UPDATE students SET is_deleted=1, archived_at=NOW(), archived_by=?, seat='' WHERE id=?")
           ->execute([$archivedBy, $id]);

        // Recalculate occupied seats
        if ($batchId) {
            $cntStmt = $db->prepare("SELECT COUNT(*) as cnt FROM students WHERE batch_id=? AND seat IS NOT NULL AND seat != '' AND is_deleted=0");
            $cntStmt->execute([$batchId]);
            $newOcc = (int)($cntStmt->fetch()['cnt'] ?? 0);
            $db->prepare("UPDATE batches SET occupied_seats=? WHERE id=?")->execute([$newOcc, $batchId]);
        }

        jsonResponse(['success' => true]);

    case 'get_archived_students':
        try { $db->exec("ALTER TABLE students ADD COLUMN IF NOT EXISTS leave_date DATE NULL"); } catch(Exception $e) {}
        try { $db->exec("ALTER TABLE students ADD COLUMN IF NOT EXISTS leave_reason VARCHAR(300) DEFAULT ''"); } catch(Exception $e) {}
        $rows = $db->query("SELECT * FROM students WHERE is_deleted=1 ORDER BY archived_at DESC")->fetchAll();
        jsonResponse(['students' => $rows]);
        break;

    case 'restore_student':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $id = $d['id'] ?? '';
        if (!$id) jsonError('ID required');

        try { $db->exec("ALTER TABLE students ADD COLUMN IF NOT EXISTS leave_date DATE NULL"); } catch(Exception $e) {}
        try { $db->exec("ALTER TABLE students ADD COLUMN IF NOT EXISTS leave_reason VARCHAR(300) DEFAULT ''"); } catch(Exception $e) {}

        $db->prepare("UPDATE students SET is_deleted=0, archived_at=NULL, archived_by=NULL, leave_date=NULL, leave_reason='' WHERE id=?")
           ->execute([$id]);

        // Recalculate occupied seats after restore
        $stuRow2 = $db->prepare("SELECT batch_id FROM students WHERE id=? LIMIT 1");
        $stuRow2->execute([$id]);
        $stuData2 = $stuRow2->fetch();
        if (!empty($stuData2['batch_id'])) {
            $bid = $stuData2['batch_id'];
            $cntStmt2 = $db->prepare("SELECT COUNT(*) as cnt FROM students WHERE batch_id=? AND seat IS NOT NULL AND seat != '' AND is_deleted=0");
            $cntStmt2->execute([$bid]);
            $newOcc2 = (int)($cntStmt2->fetch()['cnt'] ?? 0);
            $db->prepare("UPDATE batches SET occupied_seats=? WHERE id=?")->execute([$newOcc2, $bid]);
        }

        jsonResponse(['success' => true]);

    case 'perm_delete_student':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $id = $d['id'] ?? '';
        if (!$id) jsonError('ID required');

        // Only allow permanent delete of already-archived students
        $check = $db->prepare("SELECT id, batch_id FROM students WHERE id=? AND is_deleted=1 LIMIT 1");
        $check->execute([$id]);
        $chkData = $check->fetch();
        if (!$chkData) jsonError('Student must be archived first before permanent deletion');

        $db->prepare("DELETE FROM students WHERE id=?")->execute([$id]);

        if (!empty($chkData['batch_id'])) {
            $cntP = $db->prepare("SELECT COUNT(*) as cnt FROM students WHERE batch_id=? AND seat IS NOT NULL AND seat != '' AND is_deleted=0");
            $cntP->execute([$chkData['batch_id']]);
            $newOccP = (int)($cntP->fetch()['cnt'] ?? 0);
            $db->prepare("UPDATE batches SET occupied_seats=? WHERE id=?")->execute([$newOccP, $chkData['batch_id']]);
        }

        jsonResponse(['success' => true]);

    // Legacy alias — kept for safety but now does soft archive
    case 'delete_student':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $id = $d['id'] ?? '';
        if (!$id) jsonError('ID required');

        $stuRow = $db->prepare("SELECT fname, lname, batch_id FROM students WHERE id=? LIMIT 1");
        $stuRow->execute([$id]);
        $stuData = $stuRow->fetch();
        $deletedName = $stuData ? trim($stuData['fname'].' '.$stuData['lname']) : 'Unknown';
        $batchId = $stuData['batch_id'] ?? null;
        $archivedBy = $_SESSION['staff_name'] ?? 'Admin';

        $db->prepare("UPDATE students SET is_deleted=1, archived_at=NOW(), archived_by=? WHERE id=?")
           ->execute([$archivedBy, $id]);

        if ($batchId) {
            $cntStmt = $db->prepare("SELECT COUNT(*) as cnt FROM students WHERE batch_id=? AND seat IS NOT NULL AND seat != '' AND is_deleted=0");
            $cntStmt->execute([$batchId]);
            $newOcc = (int)($cntStmt->fetch()['cnt'] ?? 0);
            $db->prepare("UPDATE batches SET occupied_seats=? WHERE id=?")->execute([$newOcc, $batchId]);
        }

        jsonResponse(['success' => true]);

    // ══════════════════════════════════
    // BATCHES
    // ══════════════════════════════════
    case 'get_batches':
        $rows = $db->query("SELECT * FROM batches ORDER BY start_time")->fetchAll();
        jsonResponse($rows);

    // One-time / on-demand correction: recompute occupied_seats for EVERY batch
    // directly from live student data (archived students excluded). Safe to
    // call repeatedly — it's idempotent and just realigns the stored counter
    // with reality. Call once after deploying the is_deleted fixes above to
    // wipe out any stale counts that built up before the fix.
    case 'recalc_occupied_seats':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $db->exec(
            "UPDATE batches b SET b.occupied_seats = (
                SELECT COUNT(*) FROM students s
                WHERE s.batch_id = b.id AND s.seat IS NOT NULL AND s.seat != '' AND s.is_deleted = 0
            )"
        );
        $rows = $db->query("SELECT id, name, occupied_seats, total_seats FROM batches ORDER BY start_time")->fetchAll();
        jsonResponse(['success' => true, 'batches' => $rows]);

    case 'save_batch':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        if (empty($d['name']) || empty($d['start_time']) || empty($d['total_seats'])) jsonError('Required fields missing');
        $isEdit = !empty($d['id']);
        if ($isEdit) {
            // Check not reducing below occupied
            $stmt2 = $db->prepare("SELECT occupied_seats FROM batches WHERE id=?");
            $stmt2->execute([$d['id']]);
            $row2 = $stmt2->fetch();
            if ($row2 && (int)$d['total_seats'] < (int)$row2['occupied_seats'])
                jsonError('Cannot reduce seats below currently occupied');
            $db->prepare("UPDATE batches SET name=?,start_time=?,end_time=?,total_seats=?,base_fee=?,ac_extra=? WHERE id=?")
                ->execute([$d['name'],$d['start_time'],$d['end_time'],(int)$d['total_seats'],(int)$d['base_fee'],(int)$d['ac_extra'],$d['id']]);
        } else {
            $newId = 'BT-' . (time() % 100000);
            $db->prepare("INSERT INTO batches (id,name,start_time,end_time,total_seats,occupied_seats,base_fee,ac_extra) VALUES (?,?,?,?,?,0,?,?)")
                ->execute([$newId,$d['name'],$d['start_time'],$d['end_time'],(int)$d['total_seats'],(int)$d['base_fee'],(int)$d['ac_extra']]);
            addActivity($db, '🆕', 'rgba(74,124,111,.14)', "Batch \"<strong>{$d['name']}</strong>\" added");
        }
        jsonResponse(['success' => true]);

    case 'delete_batch':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $batchIdToDelete = $d['id'] ?? '';
        if (!$batchIdToDelete) jsonError('Batch ID required');

        $cntStmt = $db->prepare("SELECT COUNT(*) FROM students WHERE batch_id=? AND is_deleted=0");
        $cntStmt->execute([$batchIdToDelete]);
        $activeCount = (int)$cntStmt->fetchColumn();
        if ($activeCount > 0) {
            jsonError("Cannot delete this batch — {$activeCount} active student(s) are still assigned to it. Move or archive them first.");
        }

        $db->prepare("DELETE FROM batches WHERE id=?")->execute([$batchIdToDelete]);
        jsonResponse(['success' => true]);

    // ══════════════════════════════════
    // SEATS
    // ══════════════════════════════════
    case 'alloc_seat':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        if (empty($d['student_id']) || empty($d['batch_id']) || empty($d['seat'])) jsonError('All fields required');

        // Fetch the student's CURRENT batch before updating, so we can fix its count too
        $prevStmt = $db->prepare("SELECT batch_id FROM students WHERE id=? LIMIT 1");
        $prevStmt->execute([$d['student_id']]);
        $prevBatchId = $prevStmt->fetchColumn();

        // Duplicate seat check — only against active (non-archived) students, excluding self
        $dupStmt = $db->prepare("SELECT COUNT(*) FROM students WHERE batch_id=? AND seat=? AND id!=? AND is_deleted=0");
        $dupStmt->execute([$d['batch_id'], $d['seat'], $d['student_id']]);
        if ((int)$dupStmt->fetchColumn() > 0) {
            jsonError("Seat {$d['seat']} is already taken in this batch. Please choose another.");
        }

        $db->prepare("UPDATE students SET seat=?, batch_id=? WHERE id=?")->execute([$d['seat'], $d['batch_id'], $d['student_id']]);

        // Update occupied count for the NEW batch (archived students must never count)
        $db->prepare("UPDATE batches SET occupied_seats = (SELECT COUNT(*) FROM students WHERE batch_id=? AND seat IS NOT NULL AND seat != '' AND is_deleted=0) WHERE id=?")->execute([$d['batch_id'], $d['batch_id']]);

        // If the student moved FROM a different batch, fix that old batch's count too
        if ($prevBatchId && $prevBatchId !== $d['batch_id']) {
            $db->prepare("UPDATE batches SET occupied_seats = (SELECT COUNT(*) FROM students WHERE batch_id=? AND seat IS NOT NULL AND seat != '' AND is_deleted=0) WHERE id=?")->execute([$prevBatchId, $prevBatchId]);
        }

        addActivity($db, '🪑', 'rgba(196,125,43,.14)', "Seat <strong>{$d['seat']}</strong> allocated");
        jsonResponse(['success' => true]);

    case 'release_seat':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        if (empty($d['student_id'])) jsonError('student_id required');
        $bStmt = $db->prepare("SELECT batch_id FROM students WHERE id=? LIMIT 1");
        $bStmt->execute([$d['student_id']]);
        $oldBatch = $bStmt->fetchColumn();
        $db->prepare("UPDATE students SET seat='' WHERE id=?")->execute([$d['student_id']]);
        if ($oldBatch) {
            $db->prepare("UPDATE batches SET occupied_seats = (SELECT COUNT(*) FROM students WHERE batch_id=? AND seat IS NOT NULL AND seat != '' AND is_deleted=0) WHERE id=?")->execute([$oldBatch, $oldBatch]);
        }
        jsonResponse(['success' => true]);

    // ══════════════════════════════════
    // BOOKS
    // ══════════════════════════════════
    case 'get_books':
        $rows = $db->query("SELECT * FROM books ORDER BY created_at DESC")->fetchAll();
        jsonResponse($rows);

    case 'add_book':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        if (empty($d['title'])) jsonError('Title required');
        $lastBkId = $db->query("SELECT id FROM books ORDER BY id DESC LIMIT 1")->fetchColumn();
        $lastBkNum = $lastBkId ? (int)substr($lastBkId, 3) : 0;
        $newId = 'BK-' . str_pad($lastBkNum + 1, 3, '0', STR_PAD_LEFT);
        $copies = (int)($d['copies'] ?? 1);
        $db->prepare("INSERT INTO books (id,title,author,isbn,category,copies,available,shelf,emoji) VALUES (?,?,?,?,?,?,?,?,?)")
            ->execute([$newId,$d['title'],$d['author'] ?? '',$d['isbn'] ?? '',$d['category'] ?? 'Other',$copies,$copies,$d['shelf'] ?? '','📘']);
        addActivity($db, '📚', 'rgba(196,125,43,.14)', "Book \"<strong>{$d['title']}</strong>\" added");
        jsonResponse(['success' => true, 'id' => $newId]);

    case 'delete_book':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $db->prepare("DELETE FROM books WHERE id=?")->execute([$d['id'] ?? '']);
        jsonResponse(['success' => true]);

    // ══════════════════════════════════
    // TRANSACTIONS
    // ══════════════════════════════════
    case 'issue_book':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        if (empty($d['student_id']) || empty($d['book_id'])) jsonError('Student and book required');
        $book = $db->prepare("SELECT * FROM books WHERE id=?")->execute([$d['book_id']]) ? null : null;
        $stmt = $db->prepare("SELECT * FROM books WHERE id=?");
        $stmt->execute([$d['book_id']]);
        $book = $stmt->fetch();
        if (!$book || $book['available'] <= 0) jsonError('No copies available');
        $newId = 'TX-' . (time() % 1000000);
        $settings = $db->query("SELECT * FROM settings WHERE id=1")->fetch();
        $loanDays = $settings['loan_days'] ?? 14;
        $issueDate = date('M j, Y');
        $dueDate = date('M j, Y', strtotime("+{$loanDays} days"));
        $db->prepare("INSERT INTO transactions (id,student_id,book_id,issue_date,due_date,return_date,fine,status) VALUES (?,?,?,?,?,NULL,0,'issued')")
            ->execute([$newId,$d['student_id'],$d['book_id'],$issueDate,$dueDate]);
        $db->prepare("UPDATE books SET available=available-1 WHERE id=?")->execute([$d['book_id']]);
        $stuStmt = $db->prepare("SELECT fname FROM students WHERE id=?");
        $stuStmt->execute([$d['student_id']]);
        $stu = $stuStmt->fetch();
        addActivity($db, '📤', 'rgba(124,92,191,.14)', "<strong>{$stu['fname']}</strong> issued \"{$book['title']}\"");
        addNotif($db, 'info', 'Book Issued', "{$stu['fname']} issued {$book['title']}");
        jsonResponse(['success' => true, 'id' => $newId]);

    case 'return_book':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        if (empty($d['tx_id'])) jsonError('Transaction ID required');
        $txStmt = $db->prepare("SELECT t.*, b.title, b.id as bid, s.fname FROM transactions t JOIN books b ON t.book_id=b.id JOIN students s ON t.student_id=s.id WHERE t.id=?");
        $txStmt->execute([$d['tx_id']]);
        $tx = $txStmt->fetch();
        if (!$tx) jsonError('Transaction not found');
        $fine = (int)($d['fine'] ?? 0);
        $returnDate = date('M j, Y');
        $cond = $d['condition'] ?? 'Good';
        $db->prepare("UPDATE transactions SET status='returned',return_date=?,fine=? WHERE id=?")->execute([$returnDate,$fine,$d['tx_id']]);
        if ($cond !== 'Lost') {
            $db->prepare("UPDATE books SET available=available+1 WHERE id=?")->execute([$tx['bid']]);
        }
        addActivity($db, '📩', 'rgba(58,125,94,.14)', "<strong>{$tx['fname']}</strong> returned \"{$tx['title']}\"" . ($fine > 0 ? " Fine ₹$fine" : ''));
        addNotif($db, 'success', 'Book Returned', "{$tx['fname']} returned {$tx['title']}" . ($fine ? " — Fine ₹$fine" : ''));
        jsonResponse(['success' => true]);

    // ══════════════════════════════════
    // FEES
    // ══════════════════════════════════
    case 'collect_fee':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        if (empty($d['student_id']) || empty($d['amount'])) jsonError('Student and amount required');

        // ── Auto-migrate: add new columns if they don't exist yet ──
        try { $db->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS paid_date DATE NULL"); } catch(Exception $e) {}
        try { $db->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS remarks VARCHAR(500) DEFAULT ''"); } catch(Exception $e) {}
        try { $db->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS payment_discount INT DEFAULT 0"); } catch(Exception $e) {}
        try { $db->exec("ALTER TABLE students ADD COLUMN IF NOT EXISTS leave_date DATE NULL"); } catch(Exception $e) {}
        try { $db->exec("ALTER TABLE students ADD COLUMN IF NOT EXISTS leave_reason VARCHAR(300) DEFAULT ''"); } catch(Exception $e) {}

        $stuStmt = $db->prepare("SELECT * FROM students WHERE id=?");
        $stuStmt->execute([$d['student_id']]);
        $s = $stuStmt->fetch();
        if (!$s) jsonError('Student not found');

        $amt             = (int)$d['amount'];
        $mode            = $d['mode'] ?? 'Cash';
        if (!empty($d['split_mode'])) $mode = $d['split_mode'];
        $remarks         = trim($d['remarks'] ?? '');
        $paymentDiscount = max(0, (int)($d['payment_discount'] ?? 0));

        // ── Discount permission check ────────────────────────────────────
        if ($paymentDiscount > 0) {
            $staffId = $_SESSION['staff_id'] ?? null;
            if ($staffId) {
                $sfRow = $db->prepare("SELECT role, act_perms, COALESCE(perm_discount_max,0) AS perm_discount_max FROM staff WHERE id=? LIMIT 1");
                $sfRow->execute([$staffId]);
                $sf = $sfRow->fetch();
                if ($sf && $sf['role'] !== 'admin') {
                    // Check act_perms JSON for apply_discount flag
                    $actP = json_decode($sf['act_perms'] ?? '{}', true) ?: [];
                    $canDiscount = isset($actP['apply_discount']) ? (bool)$actP['apply_discount'] : false;
                    if (!$canDiscount) {
                        jsonError('You do not have permission to apply discounts. Contact admin.');
                    }
                    // Check max cap (0 = no cap, only applies to admin)
                    $maxDisc = (int)$sf['perm_discount_max'];
                    if ($maxDisc > 0 && $paymentDiscount > $maxDisc) {
                        jsonError("Discount exceeds your allowed maximum of ₹{$maxDisc}.");
                    }
                }
            }
        }

        // Effective amount after one-time discount on this payment
        $effectiveAmt = max(0, $amt - $paymentDiscount);

        // ── Overpayment guard ─────────────────────────────────────────────
        // Never silently cap. If the staff is entering more than the remaining
        // balance, that excess belongs to a different student/shift record and
        // must be collected separately. Silently absorbing the excess would
        // cause confusion about which shifts are paid.
        $remaining = $s['net_fee'] - $s['paid_amt'];
        if ($effectiveAmt > $remaining && $remaining > 0) {
            jsonError("Amount ₹{$effectiveAmt} exceeds remaining balance ₹{$remaining}. If this student is in multiple shifts, collect each shift's fee separately by selecting the correct student record for each shift.");
        }

        $newPaid   = min($s['net_fee'], $s['paid_amt'] + $effectiveAmt);
        $feeStatus = $newPaid >= $s['net_fee'] ? 'paid' : 'partial';
        $paidOn    = date('Y-m-d');

        $db->prepare("UPDATE students SET paid_amt=?,fee_status=?,paid_on=? WHERE id=?")
           ->execute([$newPaid, $feeStatus, $paidOn, $d['student_id']]);

        $balance = $s['net_fee'] - $newPaid;

        // ── Create invoice ──
        $lastInvId  = $db->query("SELECT id FROM invoices ORDER BY created_at DESC LIMIT 1")->fetchColumn();
        $lastInvNum = $lastInvId ? (int)substr($lastInvId, 4) : 0;
        $invId      = 'INV-' . str_pad($lastInvNum + 1, 4, '0', STR_PAD_LEFT);

        // Structural discount = enrollment-time difference between base_fee and net_fee
        $structuralDiscount = $s['base_fee'] - $s['net_fee'];

        $db->prepare(
            "INSERT INTO invoices
             (id, student_id, type, amount, base_fee, discount, net_fee,
              paid_amt, balance, invoice_date, paid_date, month, mode,
              status, remarks, payment_discount)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
        )->execute([
            $invId,
            $d['student_id'],
            'Monthly Fee',
            $effectiveAmt,
            $s['base_fee'],
            $structuralDiscount,
            $s['net_fee'],
            $newPaid,
            $balance,
            date('Y-m-d'),
            $paidOn,
            $d['month'] ?? date('Y-m'),
            $mode,
            $feeStatus,
            $remarks,
            $paymentDiscount,
        ]);

        $discNote = $paymentDiscount > 0 ? " (₹{$paymentDiscount} discount applied)" : '';
        addActivity($db, '💳', 'rgba(58,125,94,.14)',
            "<strong>{$s['fname']}</strong> paid ₹{$effectiveAmt} via {$mode}{$discNote}" .
            ($feeStatus === 'partial' ? " (₹{$balance} pending)" : ' (full)')
        );
        addNotif($db, 'success', 'Fee Collected',
            "{$s['fname']} paid ₹{$effectiveAmt}" .
            ($paymentDiscount > 0 ? " (disc ₹{$paymentDiscount})" : '') .
            ($feeStatus === 'partial' ? " — partial" : '')
        );
        jsonResponse([
            'success'    => true,
            'invoice_id' => $invId,
            'fee_status' => $feeStatus,
            'balance'    => $balance,
            'paid_date'  => $paidOn,
        ]);

    // ══════════════════════════════════
    // INVOICES
    // ══════════════════════════════════
    case 'gen_invoice':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        if (empty($d['student_id']) || empty($d['amount'])) jsonError('Required fields missing');
        $stuStmt = $db->prepare("SELECT * FROM students WHERE id=?");
        $stuStmt->execute([$d['student_id']]);
        $s = $stuStmt->fetch();
        if (!$s) jsonError('Student not found');
        $lastInvId2 = $db->query("SELECT id FROM invoices ORDER BY created_at DESC LIMIT 1")->fetchColumn();
        $lastInvNum2 = $lastInvId2 ? (int)substr($lastInvId2, 4) : 0;
        $invId = 'INV-' . str_pad($lastInvNum2 + 1, 4, '0', STR_PAD_LEFT);
        $typeMap = ['fee'=>'Monthly Fee','fine'=>'Book Fine','other'=>'Other'];
        $type = $typeMap[$d['type'] ?? 'fee'] ?? 'Monthly Fee';
        $amt = (int)$d['amount'];
        $db->prepare("INSERT INTO invoices (id,student_id,type,amount,base_fee,discount,net_fee,paid_amt,balance,invoice_date,month,mode,status) VALUES (?,?,?,?,?,?,?,?,0,?,?,?,?)")
            ->execute([$invId,$d['student_id'],$type,$amt,$s['base_fee'] ?? $amt,$s['base_fee'] - $s['net_fee'] ?? 0,$s['net_fee'] ?? $amt,$amt,date('Y-m-d'),$d['month'] ?? date('Y-m'),'Manual','paid']);
        jsonResponse(['success' => true, 'id' => $invId]);

    case 'get_invoices':
        // Ensure new columns exist before SELECT (safe for existing tenants)
        try { $db->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS paid_date DATE NULL"); } catch(Exception $e) {}
        try { $db->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS remarks VARCHAR(500) DEFAULT ''"); } catch(Exception $e) {}
        try { $db->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS payment_discount INT DEFAULT 0"); } catch(Exception $e) {}

        $rows = $db->query(
            "SELECT i.*, s.fname, s.lname, s.color
             FROM invoices i
             LEFT JOIN students s ON i.student_id = s.id
             ORDER BY i.created_at DESC"
        )->fetchAll();

        foreach ($rows as &$row) {
            // Heal invoice_date
            if (empty($row['invoice_date']) || $row['invoice_date'] === '0000-00-00') {
                $fixed = date('Y-m-d', strtotime($row['created_at'] ?? 'now'));
                $row['invoice_date'] = $fixed;
                $db->prepare("UPDATE invoices SET invoice_date=? WHERE id=?")->execute([$fixed, $row['id']]);
            }
            // Back-fill paid_date from invoice_date for old rows that predate this column
            if (empty($row['paid_date']) || $row['paid_date'] === '0000-00-00') {
                $row['paid_date'] = $row['invoice_date'];
            }
        }
        unset($row);
        jsonResponse($rows);

    // ══════════════════════════════════
    // EXPENSES
    // ══════════════════════════════════
    case 'get_expenses':
        $rows = $db->query("SELECT * FROM expenses ORDER BY created_at DESC")->fetchAll();
        foreach ($rows as &$row) {
            if (empty($row['expense_date']) || $row['expense_date'] === '0000-00-00') {
                $fixed = date('Y-m-d', strtotime($row['created_at'] ?? 'now'));
                $row['expense_date'] = $fixed;
                $db->prepare("UPDATE expenses SET expense_date=? WHERE id=?")->execute([$fixed, $row['id']]);
            }
        }
        unset($row);
        jsonResponse($rows);

    case 'add_expense':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        if (empty($d['name']) || empty($d['amount'])) jsonError('Name and amount required');
        $lastExId = $db->query("SELECT id FROM expenses ORDER BY id DESC LIMIT 1")->fetchColumn();
        $lastExNum = $lastExId ? (int)substr($lastExId, 3) : 0;
        $newId = 'EX-' . str_pad($lastExNum + 1, 3, '0', STR_PAD_LEFT);
        $catEmojis = ['Utilities'=>'⚡','Staff'=>'👨‍💼','Maintenance'=>'🔧','Supplies'=>'📦','Books'=>'📚','Other'=>'💸'];
        $cat = $d['category'] ?? 'Other';
        $emoji = $catEmojis[$cat] ?? '💸';
        $db->prepare("INSERT INTO expenses (id,name,amount,category,expense_date,notes,emoji) VALUES (?,?,?,?,?,?,?)")
            ->execute([$newId,$d['name'],(int)$d['amount'],$cat, !empty($d['date']) ? date('Y-m-d', strtotime($d['date'])) : date('Y-m-d'), $d['notes'] ?? '',$emoji]);
        addActivity($db, '💸', 'rgba(212,144,47,.14)', "Expense: <strong>{$d['name']}</strong> ₹{$d['amount']}");
        jsonResponse(['success' => true, 'id' => $newId]);

    case 'delete_expense':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $db->prepare("DELETE FROM expenses WHERE id=?")->execute([$d['id'] ?? '']);
        jsonResponse(['success' => true]);

    // ══════════════════════════════════
    // ATTENDANCE
    // ══════════════════════════════════
    case 'get_attendance':
        $date = $_GET['date'] ?? date('Y-m-d');
        $rows = $db->prepare("SELECT student_id, status FROM attendance WHERE attendance_date=?");
        $rows->execute([$date]);
        $att = [];
        foreach ($rows->fetchAll() as $r) $att[$r['student_id']] = $r['status'];
        jsonResponse(['date' => $date, 'attendance' => $att]);

    case 'save_attendance':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $date = $d['date'] ?? date('Y-m-d');
        $attendance = $d['attendance'] ?? [];
        foreach ($attendance as $stuId => $status) {
            $db->prepare("INSERT INTO attendance (student_id,attendance_date,status) VALUES (?,?,?) ON DUPLICATE KEY UPDATE status=?")->execute([$stuId,$date,$status,$status]);
        }
        addActivity($db, '📋', 'rgba(58,122,176,.14)', "Attendance saved for <strong>$date</strong>");
        jsonResponse(['success' => true]);

    // ══════════════════════════════════
    // STAFF
    // ══════════════════════════════════
    case 'get_staff':
        $sfCols = [];
        foreach ($db->query("SHOW COLUMNS FROM staff")->fetchAll() as $c) $sfCols[] = $c['Field'];
        if (!in_array('perm_whatsapp',     $sfCols)) try { $db->exec("ALTER TABLE staff ADD COLUMN perm_whatsapp TINYINT(1) NOT NULL DEFAULT 1"); } catch(Exception $e) {}
        if (!in_array('perm_notifications',$sfCols)) try { $db->exec("ALTER TABLE staff ADD COLUMN perm_notifications TINYINT(1) NOT NULL DEFAULT 1"); } catch(Exception $e) {}
        if (!in_array('act_perms',         $sfCols)) try { $db->exec("ALTER TABLE staff ADD COLUMN act_perms JSON NULL"); } catch(Exception $e) {}
        if (!in_array('perm_discount_max', $sfCols)) try { $db->exec("ALTER TABLE staff ADD COLUMN perm_discount_max INT NOT NULL DEFAULT 0"); } catch(Exception $e) {}
        $rows = $db->query("SELECT id,name,role,email,phone,username,perm_students,perm_fees,perm_books,perm_expenses,perm_reports,perm_staff,perm_settings,perm_whatsapp,perm_notifications,act_perms,COALESCE(perm_discount_max,0) AS perm_discount_max,status FROM staff WHERE role<>'super_admin' ORDER BY created_at")->fetchAll();
        jsonResponse($rows);

    case 'save_staff':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        if (empty($d['name']) || empty($d['role']) || empty($d['email'])) jsonError('Name, role, email required');
        $perms    = $d['perms']    ?? [];
        $actPerms = $d['actPerms'] ?? [];
        $isEdit   = !empty($d['id']);

        // Super Admin is protected: it can't be created, edited or removed from the app
        if (($d['role'] ?? '') === 'super_admin') jsonError('This role cannot be assigned here.', 403);
        if ($isEdit) {
            $tgt = $db->prepare("SELECT role FROM staff WHERE id=? LIMIT 1");
            $tgt->execute([$d['id']]);
            if (($tgt->fetchColumn() ?: '') === 'super_admin') jsonError('The Super Admin account cannot be changed here.', 403);
        }

        // Ensure optional columns exist (MySQL 5.7-compatible)
        $sfCols = [];
        foreach ($db->query("SHOW COLUMNS FROM staff")->fetchAll() as $c) $sfCols[] = $c['Field'];
        if (!in_array('perm_whatsapp',     $sfCols)) try { $db->exec("ALTER TABLE staff ADD COLUMN perm_whatsapp TINYINT(1) NOT NULL DEFAULT 1"); } catch(Exception $e) {}
        if (!in_array('perm_notifications',$sfCols)) try { $db->exec("ALTER TABLE staff ADD COLUMN perm_notifications TINYINT(1) NOT NULL DEFAULT 1"); } catch(Exception $e) {}
        if (!in_array('act_perms',         $sfCols)) try { $db->exec("ALTER TABLE staff ADD COLUMN act_perms JSON NULL"); } catch(Exception $e) {}
        if (!in_array('perm_discount_max', $sfCols)) try { $db->exec("ALTER TABLE staff ADD COLUMN perm_discount_max INT NOT NULL DEFAULT 0"); } catch(Exception $e) {}

        $actJson      = !empty($actPerms) ? json_encode($actPerms) : null;
        $discountMax  = max(0, (int)($perms['discount_max'] ?? 0));

        if ($isEdit) {
            // If a new password is provided, update it too; otherwise keep existing hash
            if (!empty($d['password'])) {
                $newHash = password_hash($d['password'], PASSWORD_BCRYPT);
                $db->prepare("UPDATE staff SET name=?,role=?,email=?,phone=?,username=?,password_hash=?,
                    perm_students=?,perm_fees=?,perm_books=?,perm_expenses=?,perm_reports=?,perm_staff=?,perm_settings=?,
                    perm_whatsapp=?,perm_notifications=?,act_perms=?,perm_discount_max=? WHERE id=?")
                    ->execute([$d['name'],$d['role'],$d['email'],$d['phone'] ?? '',$d['username'] ?? '',
                        $newHash,
                        (int)($perms['students'] ?? 0),(int)($perms['fees'] ?? 0),(int)($perms['books'] ?? 0),
                        (int)($perms['expenses'] ?? 0),(int)($perms['reports'] ?? 0),(int)($perms['staff'] ?? 0),(int)($perms['settings'] ?? 0),
                        (int)($perms['whatsapp'] ?? 1),(int)($perms['notifications'] ?? 1),$actJson,
                        $discountMax,
                        $d['id']]);
            } else {
                $db->prepare("UPDATE staff SET name=?,role=?,email=?,phone=?,username=?,
                    perm_students=?,perm_fees=?,perm_books=?,perm_expenses=?,perm_reports=?,perm_staff=?,perm_settings=?,
                    perm_whatsapp=?,perm_notifications=?,act_perms=?,perm_discount_max=? WHERE id=?")
                    ->execute([$d['name'],$d['role'],$d['email'],$d['phone'] ?? '',$d['username'] ?? '',
                        (int)($perms['students'] ?? 0),(int)($perms['fees'] ?? 0),(int)($perms['books'] ?? 0),
                        (int)($perms['expenses'] ?? 0),(int)($perms['reports'] ?? 0),(int)($perms['staff'] ?? 0),(int)($perms['settings'] ?? 0),
                        (int)($perms['whatsapp'] ?? 1),(int)($perms['notifications'] ?? 1),$actJson,
                        $discountMax,
                        $d['id']]);
            }
        } else {
            // New staff: require username; default password is 'Pass@1234' if none given
            if (empty($d['username'])) jsonError('Username is required for new staff.');
            $rawPassword = !empty($d['password']) ? $d['password'] : 'Pass@1234';
            $hash = password_hash($rawPassword, PASSWORD_BCRYPT);
            // Role-based prefix: ADM, MGR, SF
            $role   = $d['role'] ?? 'staff';
            $prefix = ($role === 'admin') ? 'ADM' : (($role === 'manager') ? 'MGR' : 'SF');
            // Use clean ID sent from JS if valid and not taken
            $sentId = trim($d['id'] ?? '');
            $idTaken = $sentId ? (int)$db->query("SELECT COUNT(*) FROM staff WHERE id='".addslashes($sentId)."'")->fetchColumn() : 1;
            if ($sentId && preg_match('/^(ADM|MGR|SF)-\d{3}$/', $sentId) && !$idTaken) {
                $newId = $sentId;
            } else {
                // Count existing IDs for this prefix and get max number
                $maxNum = 0;
                foreach ($db->query("SELECT id FROM staff")->fetchAll(PDO::FETCH_COLUMN) as $rid) {
                    if (strpos($rid, $prefix.'-') === 0 && preg_match('/^[A-Z]+-(\d+)$/', $rid, $m)) {
                        if ((int)$m[1] > $maxNum) $maxNum = (int)$m[1];
                    }
                }
                $newId = $prefix . '-' . str_pad($maxNum + 1, 3, '0', STR_PAD_LEFT);
            }
            $db->prepare("INSERT INTO staff (id,name,role,email,phone,username,password_hash,
                perm_students,perm_fees,perm_books,perm_expenses,perm_reports,perm_staff,perm_settings,
                perm_whatsapp,perm_notifications,act_perms,perm_discount_max,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
                ->execute([$newId,$d['name'],$d['role'],$d['email'],$d['phone'] ?? '',$d['username'],$hash,
                    (int)($perms['students'] ?? 0),(int)($perms['fees'] ?? 0),(int)($perms['books'] ?? 0),
                    (int)($perms['expenses'] ?? 0),(int)($perms['reports'] ?? 0),(int)($perms['staff'] ?? 0),(int)($perms['settings'] ?? 0),
                    (int)($perms['whatsapp'] ?? 1),(int)($perms['notifications'] ?? 1),$actJson,
                    $discountMax,
                    'active']);
            addActivity($db, '👥', 'rgba(74,124,111,.14)', "Staff <strong>{$d['name']}</strong> added");
        }
        // Owner / Super Admin accounts are mirrored to every branch so they can switch branches
        Tenant::syncAdminAcrossBranches($db, (string)($isEdit ? $d['id'] : $newId));
        jsonResponse(['success' => true]);

    case 'cleanup_staff_ids':
        // Rename ALL non-clean IDs → SF-001, ADM-001, MGR-001
        // CLEAN means: prefix + dash + exactly 3 zero-padded digits (e.g. SF-001, ADM-042)
        // UGLY means: SF-1777225499861, ADM-20260331-687D etc
        $allStaff = $db->query("SELECT id, role, created_at FROM staff ORDER BY created_at ASC")->fetchAll(PDO::FETCH_ASSOC);
        $counters = ['ADM' => 0, 'MGR' => 0, 'SF' => 0];
        $updated  = 0;

        // First pass: lock in counters for IDs that are ALREADY clean (3-digit padded)
        foreach ($allStaff as $sf) {
            if (($sf['role'] ?? '') === 'super_admin') continue; // never rename the Super Admin
            $role = $sf['role'] ?? 'staff';
            $pfx  = ($role === 'admin') ? 'ADM' : (($role === 'manager') ? 'MGR' : 'SF');
            // Strict clean check: exactly PREFIX-NNN (3 digits, zero-padded)
            if (preg_match('/^(ADM|MGR|SF)-(\d{3})$/', $sf['id'], $m)) {
                if ((int)$m[2] > $counters[$pfx]) $counters[$pfx] = (int)$m[2];
            }
        }

        // Second pass: rename everything that is NOT exactly PREFIX-NNN
        foreach ($allStaff as $sf) {
            if (($sf['role'] ?? '') === 'super_admin') continue; // never rename the Super Admin
            $role = $sf['role'] ?? 'staff';
            $pfx  = ($role === 'admin') ? 'ADM' : (($role === 'manager') ? 'MGR' : 'SF');
            // Skip if already clean 3-digit padded format
            if (preg_match('/^(ADM|MGR|SF)-(\d{3})$/', $sf['id'])) continue;
            // This ID is ugly — rename it
            $counters[$pfx]++;
            $newId = $pfx . '-' . str_pad($counters[$pfx], 3, '0', STR_PAD_LEFT);
            try {
                // Update foreign key tables first
                foreach (['staff_attendance', 'staff_salary'] as $tbl) {
                    try {
                        $db->prepare("UPDATE {$tbl} SET staff_id=? WHERE staff_id=?")->execute([$newId, $sf['id']]);
                    } catch(Exception $e) {}
                }
                $db->prepare("UPDATE staff SET id=? WHERE id=?")->execute([$newId, $sf['id']]);
                // If this is the currently logged-in user, update session
                if (isset($_SESSION['staff_id']) && $_SESSION['staff_id'] === $sf['id']) {
                    $_SESSION['staff_id'] = $newId;
                }
                $updated++;
            } catch(Exception $e) {}
        }
        jsonResponse(['ok' => true, 'updated' => $updated,
            'message' => $updated > 0
                ? "Renamed {$updated} staff ID(s) to clean format. Please log out and log back in."
                : "All IDs already in clean format (PREFIX-NNN). No changes needed."
        ]);
        break;

    case 'delete_staff':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $tid = $d['id'] ?? '';
        $chk = $db->prepare("SELECT role FROM staff WHERE id=? LIMIT 1");
        $chk->execute([$tid]);
        if ($chk->fetchColumn() === 'super_admin') jsonError('The Super Admin account cannot be removed.', 403);
        $db->prepare("DELETE FROM staff WHERE id=?")->execute([$tid]);
        jsonResponse(['success' => true]);

    case 'change_password':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        if (empty($_SESSION['staff_id'])) jsonError('Not authenticated', 401);
        $d = getInput();
        $current  = $d['current_password'] ?? '';
        $newPass  = $d['new_password'] ?? '';
        if (strlen($newPass) < 6) jsonError('New password must be at least 6 characters.');
        $stmt = $db->prepare("SELECT password_hash FROM staff WHERE id=? LIMIT 1");
        $stmt->execute([$_SESSION['staff_id']]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($current, $row['password_hash'])) {
            jsonError('Current password is incorrect.', 403);
        }
        $newHash = password_hash($newPass, PASSWORD_BCRYPT);
        $db->prepare("UPDATE staff SET password_hash=? WHERE id=?")->execute([$newHash, $_SESSION['staff_id']]);
        Tenant::syncAdminAcrossBranches($db, (string)$_SESSION['staff_id']);
        jsonResponse(['success' => true]);

    // ══════════════════════════════════
    // NOTIFICATIONS
    // ══════════════════════════════════
    case 'get_notifications':
        $rows = $db->query("SELECT * FROM notifications ORDER BY created_at DESC")->fetchAll();
        jsonResponse($rows);

    case 'mark_read':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $db->prepare("UPDATE notifications SET is_read=1 WHERE id=?")->execute([$d['id'] ?? 0]);
        jsonResponse(['success' => true]);

    case 'delete_notif':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $db->prepare("DELETE FROM notifications WHERE id=?")->execute([$d['id'] ?? 0]);
        jsonResponse(['success' => true]);

    case 'clear_notifs':
        $db->exec("DELETE FROM notifications");
        jsonResponse(['success' => true]);

    // ══════════════════════════════════
    // SETTINGS
    // ══════════════════════════════════
    case 'get_settings':
        $row = $db->query("SELECT * FROM settings WHERE id=1")->fetch();
        if (!$row) {
            // No row yet — insert a default row so subsequent saves work
            $db->exec("INSERT INTO settings (id,name,phone,email,addr,fine_per_day,loan_days,wa_number) VALUES (1,'','','','','5','14','')");
            $row = $db->query("SELECT * FROM settings WHERE id=1")->fetch();
        }
        jsonResponse($row);

    case 'save_settings':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();

        // Detect which columns actually exist in the settings table
        $cols = [];
        foreach ($db->query("SHOW COLUMNS FROM settings")->fetchAll() as $c) {
            $cols[] = $c['Field'];
        }

        // Always-present fields
        $set  = ["name=?","phone=?","email=?","addr=?","fine_per_day=?","loan_days=?","wa_number=?"];
        $vals = [
            $d['name']      ?? '',
            $d['phone']     ?? '',
            $d['email']     ?? '',
            $d['addr']      ?? '',
            (int)($d['fine']  ?? 5),
            (int)($d['days']  ?? 14),
            $d['wa_number'] ?? '',
        ];

        // AC fee — save to whichever column(s) the table actually has
        $acVal = (int)($d['ac_fee'] ?? 200);
        if (in_array('ac_fee',   $cols)) { $set[] = "ac_fee=?";   $vals[] = $acVal; }
        if (in_array('ac_extra', $cols)) { $set[] = "ac_extra=?"; $vals[] = $acVal; }

        // UPI ID — add column if not exists, then re-check columns and only update if confirmed
        try { $db->exec("ALTER TABLE settings ADD COLUMN IF NOT EXISTS upi_id VARCHAR(128) DEFAULT '7282071620@okaxis'"); } catch(Exception $e) {}
        $cols2 = [];
        foreach ($db->query("SHOW COLUMNS FROM settings")->fetchAll() as $c) $cols2[] = $c['Field'];
        if (in_array('upi_id', $cols2)) {
            $set[]  = "upi_id=?";
            $vals[] = $d['upi_id'] ?? '7282071620@okaxis';
        }

        // Check if row id=1 exists; if not, INSERT it first
        $exists = $db->query("SELECT COUNT(*) FROM settings WHERE id=1")->fetchColumn();
        if (!$exists) {
            $db->exec("INSERT INTO settings (id) VALUES (1)");
        }

        $vals[] = 1; // WHERE id=1
        $db->prepare("UPDATE settings SET " . implode(',', $set) . " WHERE id=?")->execute($vals);
        addActivity($db, '⚙', 'rgba(100,116,139,.14)', "Settings updated by <strong>" . htmlspecialchars($_SESSION['staff_name'] ?? 'Staff') . "</strong>");
        jsonResponse(['success' => true]);

    // ══════════════════════════════════
    // WA LOG
    // ══════════════════════════════════
    case 'log_wa':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $db->prepare("INSERT INTO wa_send_log (sent_to,preview,type) VALUES (?,?,?)")->execute([$d['to'] ?? '',$d['preview'] ?? '',$d['type'] ?? 'single']);
        jsonResponse(['success' => true]);

    case 'get_wa_log':
        $rows = $db->query("SELECT * FROM wa_send_log ORDER BY created_at DESC LIMIT 20")->fetchAll();
        jsonResponse($rows);

    // ══════════════════════════════════
    // ACTIVITIES
    // ══════════════════════════════════
    case 'get_activities':
        $rows = $db->query("SELECT * FROM activity_log ORDER BY created_at DESC LIMIT 20")->fetchAll();
        jsonResponse($rows);

    // ══════════════════════════════════
    // STAFF PROFILE PHOTO (DP)
    // ══════════════════════════════════
    case 'get_my_dp':
        if (empty($_SESSION['staff_id'])) jsonError('Not authenticated', 401);
        try {
            $stmt = $db->prepare("SELECT dp_image FROM staff WHERE id=? LIMIT 1");
            $stmt->execute([$_SESSION['staff_id']]);
            $row = $stmt->fetch();
            jsonResponse(['dp' => $row['dp_image'] ?? null]);
        } catch (\PDOException $e) {
            jsonResponse(['dp' => null]); // column doesn't exist yet — safe fallback
        }

    case 'upload_dp':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        if (empty($_SESSION['staff_id'])) jsonError('Not authenticated', 401);
        if (empty($_FILES['dp'])) jsonError('No file uploaded');
        $file    = $_FILES['dp'];
        $allowed = ['image/jpeg','image/png','image/gif','image/webp'];
        if (!in_array($file['type'], $allowed)) jsonError('Only JPG/PNG/GIF/WebP images allowed');
        if ($file['size'] > 2 * 1024 * 1024)   jsonError('File too large — max 2MB');
        $base64 = base64_encode(file_get_contents($file['tmp_name']));
        $uri    = 'data:' . $file['type'] . ';base64,' . $base64;
        try {
            $db->prepare("UPDATE staff SET dp_image=? WHERE id=?")->execute([$uri, $_SESSION['staff_id']]);
        } catch (\PDOException $e) {
            jsonError('dp_image column missing. Run: ALTER TABLE staff ADD COLUMN dp_image MEDIUMTEXT NULL;');
        }
        jsonResponse(['success' => true, 'dp' => $uri]);

    case 'upload_logo':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        if (empty($_FILES['logo'])) jsonError('No file uploaded');
        $file    = $_FILES['logo'];
        $allowed = ['image/jpeg','image/png','image/gif','image/webp'];
        if (!in_array($file['type'], $allowed)) jsonError('Only JPG/PNG/GIF/WebP images allowed');
        if ($file['size'] > 2 * 1024 * 1024)   jsonError('File too large — max 2MB');
        $base64  = base64_encode(file_get_contents($file['tmp_name']));
        $uri     = 'data:' . $file['type'] . ';base64,' . $base64;
        try {
            // Ensure logo_url column exists
            $db->exec("ALTER TABLE settings ADD COLUMN IF NOT EXISTS logo_url MEDIUMTEXT NULL");
        } catch (\PDOException $e) { /* column may already exist */ }
        // Ensure row exists
        $exists = $db->query("SELECT COUNT(*) FROM settings WHERE id=1")->fetchColumn();
        if (!$exists) $db->exec("INSERT INTO settings (id) VALUES (1)");
        $db->prepare("UPDATE settings SET logo_url=? WHERE id=1")->execute([$uri]);
        jsonResponse(['success' => true, 'logo_url' => $uri]);

    case 'get_logo':
        try {
            $row = $db->query("SELECT logo_url FROM settings WHERE id=1")->fetch();
            jsonResponse(['logo_url' => $row['logo_url'] ?? '']);
        } catch (\PDOException $e) {
            jsonResponse(['logo_url' => '']);
        }

    case 'remove_logo':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        try {
            $db->prepare("UPDATE settings SET logo_url=NULL WHERE id=1")->execute();
        } catch (\PDOException $e) { /* safe to ignore */ }
        jsonResponse(['success' => true]);

    // ══════════════════════════════════
    // RENEWALS
    // ══════════════════════════════════
    case 'renew_student':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();

        // Required fields
        $studentId = trim($d['student_id'] ?? '');
        $amount    = (int)($d['amount']     ?? 0);
        $months    = (int)($d['months']     ?? 1);
        $mode      = trim($d['mode']        ?? 'Cash');
        $note      = trim($d['note']        ?? '');

        if (!$studentId)   jsonError('student_id is required');
        if ($amount <= 0)  jsonError('amount must be greater than 0');
        if ($months <= 0)  jsonError('months must be at least 1');

        // Fetch student
        $stuStmt = $db->prepare("SELECT * FROM students WHERE id=? LIMIT 1");
        $stuStmt->execute([$studentId]);
        $stu = $stuStmt->fetch();
        if (!$stu) jsonError('Student not found');

        // Calculate new due_date: use client-provided date if valid, else calculate from months
        $currentDue = $stu['due_date'] ?? null;
        if (!empty($d['new_due_date']) && strtotime($d['new_due_date'])) {
            $newDueDate = $d['new_due_date'];
        } else {
            if (empty($currentDue) || $currentDue === '0000-00-00') {
                $baseTs = time();
            } else {
                $baseTs = max(time(), strtotime($currentDue));
            }
            $newDueDate = date('Y-m-d', strtotime("+{$months} months", $baseTs));
        }

        // Renewal starts a FRESH billing cycle — paid_amt resets to just what
        // was paid now, not accumulated from the previous period. Carrying over
        // old paid_amt would make partial payers appear "fully paid" after renewal.
        $newPaidAmt = $amount;
        $netFee     = (int)($stu['net_fee'] ?? 0);
        $feeStatus  = ($newPaidAmt >= $netFee) ? 'paid' : (($newPaidAmt > 0) ? 'partial' : 'pending');

        // Update student: extend due_date, accumulate paid_amt, set correct fee_status
        $db->prepare(
            "UPDATE students SET due_date=?, paid_amt=?, fee_status=?, paid_on=? WHERE id=?"
        )->execute([$newDueDate, $newPaidAmt, $feeStatus, date('Y-m-d'), $studentId]);

        // A renewal ends any seat hold on this student
        try { $db->prepare("DELETE FROM seat_holds WHERE student_id = ?")->execute([$studentId]); }
        catch (PDOException $e) { /* no holds table yet */ }

        // Insert into renewals table
        $lastRnwId = $db->query("SELECT id FROM renewals ORDER BY created_at DESC LIMIT 1")->fetchColumn();
        $lastRnwNum = $lastRnwId ? (int)substr($lastRnwId, 4) : 0;
        $renewId = 'RNW-' . str_pad($lastRnwNum + 1, 4, '0', STR_PAD_LEFT);
        $renewedBy = $_SESSION['staff_name'] ?? 'Staff';

        $db->prepare(
            "INSERT INTO renewals
                (id, student_id, amount, months, mode, note, renewed_by, renewal_date, new_due_date)
             VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $renewId,
            $studentId,
            $amount,
            $months,
            $mode,
            $note,
            $renewedBy,
            date('Y-m-d'),
            $newDueDate,
        ]);

        // Create invoice record for this renewal
        $lastInvIdR  = $db->query("SELECT id FROM invoices ORDER BY created_at DESC LIMIT 1")->fetchColumn();
        $lastInvNumR = $lastInvIdR ? (int)substr($lastInvIdR, 4) : 0;
        $invId       = 'INV-' . str_pad($lastInvNumR + 1, 4, '0', STR_PAD_LEFT);
        $invBalance  = max(0, $netFee - $amount);
        $invStatus   = ($amount >= $netFee) ? 'paid' : (($amount > 0) ? 'partial' : 'pending');
        $db->prepare(
            "INSERT INTO invoices
                (id, student_id, type, amount, base_fee, discount, net_fee, paid_amt, balance,
                 invoice_date, month, mode, status)
             VALUES (?, ?, 'Renewal', ?, ?, 0, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $invId,
            $studentId,
            $amount,
            $stu['base_fee'] ?? $amount,
            $stu['net_fee']  ?? $amount,
            $amount,
            $invBalance,
            date('Y-m-d'),
            date('Y-m'),
            $mode,
            $invStatus,
        ]);

        // Log activity & notification
        $stuName    = trim(($stu['fname'] ?? '') . ' ' . ($stu['lname'] ?? ''));
        $payLabel   = ($feeStatus === 'partial') ? " (Partial — ₹{$invBalance} due)" : '';
        addActivity(
            $db, '🔄', 'rgba(61,111,240,.14)',
            "<strong>{$stuName}</strong> renewed for {$months} month(s) — ₹{$amount} via {$mode}{$payLabel}. Due: {$newDueDate}"
        );
        addNotif(
            $db, ($feeStatus === 'partial' ? 'warning' : 'success'), 'Renewal' . ($feeStatus === 'partial' ? ' (Partial)' : ' Successful'),
            "{$stuName} renewed for {$months} month(s). New due date: {$newDueDate}" . ($feeStatus === 'partial' ? " — ₹{$invBalance} still pending." : '')
        );

        jsonResponse([
            'success'      => true,
            'renewal_id'   => $renewId,
            'invoice_id'   => $invId,
            'new_due_date' => $newDueDate,
            'student_id'   => $studentId,
        ]);

    case 'get_renewals':
        $rows = $db->query(
            "SELECT r.*, s.fname, s.lname, s.color
             FROM renewals r
             LEFT JOIN students s ON r.student_id = s.id
             ORDER BY r.renewal_date DESC, r.created_at DESC"
        )->fetchAll();
        jsonResponse($rows);

    // ══════════════════════════════════
    // UPI PAYMENT LINKS
    // ══════════════════════════════════
    case 'generate_upi_link':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d         = getInput();
        $studentId = trim($d['student_id'] ?? '');
        $amount    = (int)($d['amount'] ?? 0);
        $note      = trim($d['note'] ?? 'Monthly Fee');
        if (!$studentId || $amount <= 0) jsonError('student_id and amount are required');

        // Get student
        $stuStmt = $db->prepare("SELECT id, fname, lname FROM students WHERE id=? LIMIT 1");
        $stuStmt->execute([$studentId]);
        $stu = $stuStmt->fetch();
        if (!$stu) jsonError('Student not found');

        // Get UPI ID from settings (safe — column may not exist yet)
        try { $db->exec("ALTER TABLE settings ADD COLUMN IF NOT EXISTS upi_id VARCHAR(128) DEFAULT '7282071620@okaxis'"); } catch(Exception $e) {}
        try {
            $sett  = $db->query("SELECT upi_id FROM settings WHERE id=1")->fetch();
            $upiId = ($sett && !empty($sett['upi_id'])) ? $sett['upi_id'] : '7282071620@okaxis';
        } catch (Exception $e) {
            $upiId = '7282071620@okaxis';
        }

        // Auto-create payment_links table (indexes separate to avoid syntax errors on some hosts)
        $db->exec("CREATE TABLE IF NOT EXISTS payment_links (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        token      VARCHAR(64)  NOT NULL UNIQUE,
        student_id VARCHAR(32)  NOT NULL,
        amount     INT          NOT NULL,
        upi_id     VARCHAR(128) NOT NULL,
        note       VARCHAR(255) DEFAULT '',
        status     VARCHAR(16)  NOT NULL DEFAULT 'pending',
        created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        paid_at    TIMESTAMP    NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        try { $db->exec("CREATE INDEX idx_pl_token   ON payment_links (token)"); }    catch(Exception $e) {}
        try { $db->exec("CREATE INDEX idx_pl_student ON payment_links (student_id)"); } catch(Exception $e) {}

        // Generate unique token
        $token = bin2hex(random_bytes(16));

        // Expire old pending links for this student
        $db->prepare("UPDATE payment_links SET status='expired' WHERE student_id=? AND status='pending'")
            ->execute([$studentId]);

        // Insert new link
        $db->prepare("INSERT INTO payment_links (token, student_id, amount, upi_id, note) VALUES (?,?,?,?,?)")
            ->execute([$token, $studentId, $amount, $upiId, $note]);

        // Build full URL to pay.php
        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'];
        $dir    = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/');
        $payUrl = $scheme . '://' . $host . $dir . '/pay.php?token=' . $token;

        try {
            addActivity($db, '💳', 'rgba(79,142,247,.14)',
                "UPI payment link for <strong>{$stu['fname']} {$stu['lname']}</strong> — ₹{$amount}");
        } catch (Exception $e) {}

        jsonResponse([
            'ok'      => true,
            'token'   => $token,
            'url'     => $payUrl,
            'amount'  => $amount,
            'upi_id'  => $upiId,
            'student' => $stu['fname'] . ' ' . $stu['lname'],
        ]);
        break;

    case 'get_payment_links':
        $studentId = $_GET['student_id'] ?? '';
        $db->exec("CREATE TABLE IF NOT EXISTS payment_links (
            id INT AUTO_INCREMENT PRIMARY KEY, token VARCHAR(64) NOT NULL UNIQUE,
            student_id VARCHAR(32) NOT NULL, amount INT NOT NULL,
            upi_id VARCHAR(128) NOT NULL, note VARCHAR(255) DEFAULT '',
            status VARCHAR(16) NOT NULL DEFAULT 'pending',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            paid_at TIMESTAMP NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if ($studentId) {
            $stmt = $db->prepare("SELECT * FROM payment_links WHERE student_id=? ORDER BY created_at DESC LIMIT 10");
            $stmt->execute([$studentId]);
        } else {
            $stmt = $db->query("SELECT pl.*, s.fname, s.lname
                FROM payment_links pl
                JOIN students s ON s.id = pl.student_id
                ORDER BY pl.created_at DESC LIMIT 50");
        }
        jsonResponse(['links' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        break;

    // ══════════════════════════════════
    // AUDIT LOG
    // ══════════════════════════════════
    case 'get_seat_holds':
        $db->exec("CREATE TABLE IF NOT EXISTS seat_holds (
            student_id  VARCHAR(64)  NOT NULL PRIMARY KEY,
            hold_until  DATE         NOT NULL,
            gate_access TINYINT(1)   NOT NULL DEFAULT 0,
            reason      VARCHAR(120) NOT NULL DEFAULT '',
            remarks     VARCHAR(500) NOT NULL DEFAULT '',
            created_by  VARCHAR(128) NOT NULL DEFAULT 'Admin',
            created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) DEFAULT CHARSET=utf8mb4");
        $rows = $db->query("SELECT student_id, DATE_FORMAT(hold_until, '%Y-%m-%d') AS hold_until, gate_access, reason, remarks
                              FROM seat_holds WHERE hold_until >= CURDATE()")->fetchAll();
        $db->exec("CREATE TABLE IF NOT EXISTS seat_hold_log (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            student_id  VARCHAR(64)  NOT NULL,
            hold_until  DATE         NOT NULL,
            gate_access TINYINT(1)   NOT NULL DEFAULT 0,
            reason      VARCHAR(120) NOT NULL DEFAULT '',
            remarks     VARCHAR(500) NOT NULL DEFAULT '',
            created_by  VARCHAR(128) NOT NULL DEFAULT 'Admin',
            created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_student (student_id)
        ) DEFAULT CHARSET=utf8mb4");
        $hist = $db->query("SELECT student_id, DATE_FORMAT(hold_until, '%Y-%m-%d') AS hold_until, gate_access, reason, remarks,
                                   created_by, DATE_FORMAT(created_at, '%Y-%m-%d %H:%i:%s') AS created_at
                              FROM seat_hold_log ORDER BY created_at DESC, id DESC LIMIT 500")->fetchAll();
        jsonResponse(['holds' => $rows, 'history' => $hist]);

    case 'extend_hold':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d        = getInput();
        $sid      = trim((string)($d['student_id'] ?? ''));
        $until    = trim((string)($d['hold_until'] ?? ''));
        $gate     = !empty($d['gate_access']) ? 1 : 0;
        $reason   = mb_substr(trim((string)($d['reason'] ?? '')), 0, 120);
        $remarks  = mb_substr(trim((string)($d['remarks'] ?? '')), 0, 500);
        if ($sid === '') jsonError('Student is required');
        $dt = DateTime::createFromFormat('Y-m-d', $until);
        if (!$dt || $dt->format('Y-m-d') !== $until) jsonError('Invalid hold date');
        $days = (int)(new DateTime('today'))->diff($dt)->format('%r%a');
        if ($days < 1)  jsonError('Hold date must be after today');
        if ($days > 60) jsonError('A hold can be extended up to 60 days');
        if ($reason === '') jsonError('Reason is required');
        $chk = $db->prepare("SELECT id FROM students WHERE id = ? LIMIT 1");
        $chk->execute([$sid]);
        if (!$chk->fetch()) jsonError('Student not found', 404);
        $db->exec("CREATE TABLE IF NOT EXISTS seat_holds (
            student_id  VARCHAR(64)  NOT NULL PRIMARY KEY,
            hold_until  DATE         NOT NULL,
            gate_access TINYINT(1)   NOT NULL DEFAULT 0,
            reason      VARCHAR(120) NOT NULL DEFAULT '',
            remarks     VARCHAR(500) NOT NULL DEFAULT '',
            created_by  VARCHAR(128) NOT NULL DEFAULT 'Admin',
            created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) DEFAULT CHARSET=utf8mb4");
        $db->prepare("INSERT INTO seat_holds (student_id, hold_until, gate_access, reason, remarks, created_by)
                      VALUES (?,?,?,?,?,?)
                      ON DUPLICATE KEY UPDATE hold_until=VALUES(hold_until), gate_access=VALUES(gate_access),
                      reason=VALUES(reason), remarks=VALUES(remarks), created_by=VALUES(created_by)")
           ->execute([$sid, $until, $gate, $reason, $remarks, $_SESSION['staff_name'] ?? 'Admin']);
        $db->exec("CREATE TABLE IF NOT EXISTS seat_hold_log (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            student_id  VARCHAR(64)  NOT NULL,
            hold_until  DATE         NOT NULL,
            gate_access TINYINT(1)   NOT NULL DEFAULT 0,
            reason      VARCHAR(120) NOT NULL DEFAULT '',
            remarks     VARCHAR(500) NOT NULL DEFAULT '',
            created_by  VARCHAR(128) NOT NULL DEFAULT 'Admin',
            created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_student (student_id)
        ) DEFAULT CHARSET=utf8mb4");
        $db->prepare("INSERT INTO seat_hold_log (student_id, hold_until, gate_access, reason, remarks, created_by)
                      VALUES (?,?,?,?,?,?)")
           ->execute([$sid, $until, $gate, $reason, $remarks, $_SESSION['staff_name'] ?? 'Admin']);
        jsonResponse(['ok' => true]);

    case 'clear_hold':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d   = getInput();
        $sid = trim((string)($d['student_id'] ?? ''));
        if ($sid !== '') {
            try { $db->prepare("DELETE FROM seat_holds WHERE student_id = ?")->execute([$sid]); }
            catch (PDOException $e) { /* table not created yet: nothing to clear */ }
        }
        jsonResponse(['ok' => true]);

    case 'get_audit_log':
        // Auto-create audit_log table if it doesn't exist
        $db->exec("CREATE TABLE IF NOT EXISTS audit_log (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            who         VARCHAR(128) NOT NULL DEFAULT 'Admin',
            type        VARCHAR(32)  NOT NULL DEFAULT 'other',
            text        TEXT         NOT NULL,
            ip          VARCHAR(64)  DEFAULT NULL,
            created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_created_at (created_at),
            INDEX idx_type (type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $limit = min((int)($_GET['limit'] ?? 500), 1000);
        $rows  = $db->query(
            "SELECT id, who, type, text, ip, created_at
             FROM audit_log
             ORDER BY created_at DESC
             LIMIT $limit"
        )->fetchAll(PDO::FETCH_ASSOC);
        jsonResponse(['logs' => $rows, 'records' => $rows]);
        break;

    case 'save_audit_log':
        $d    = getInput();
        $type = trim($d['type'] ?? 'other');
        $text = trim($d['text'] ?? '');
        $who  = trim($d['who']  ?? ($_SESSION['staff_name'] ?? 'Admin'));
        if (!$text) jsonResponse(['ok' => true]);

        // Auto-create audit_log table if it doesn't exist
        $db->exec("CREATE TABLE IF NOT EXISTS audit_log (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            who         VARCHAR(128) NOT NULL DEFAULT 'Admin',
            type        VARCHAR(32)  NOT NULL DEFAULT 'other',
            text        TEXT         NOT NULL,
            ip          VARCHAR(64)  DEFAULT NULL,
            created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_created_at (created_at),
            INDEX idx_type (type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? null;
        $db->prepare("INSERT INTO audit_log (who, type, text, ip) VALUES (?, ?, ?, ?)")
            ->execute([$who, $type, $text, $ip]);

        // Keep only last 2000 rows to avoid unbounded growth
        $db->exec("DELETE FROM audit_log WHERE id NOT IN (
            SELECT id FROM (SELECT id FROM audit_log ORDER BY id DESC LIMIT 2000) t
        )");

        jsonResponse(['ok' => true]);
        break;

    // ══════════════════════════════════
    // STAFF ATTENDANCE
    // ══════════════════════════════════
    case 'save_staff_attendance':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        // Auto-create table if not exists
        $db->exec("CREATE TABLE IF NOT EXISTS staff_attendance (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            staff_id    VARCHAR(20) NOT NULL,
            att_date    DATE        NOT NULL,
            status      ENUM('present','absent','half') NOT NULL DEFAULT 'present',
            created_at  TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_staff_date (staff_id, att_date)
        )");
        $d = getInput();
        $date       = $d['date']       ?? date('Y-m-d');
        $attendance = $d['attendance'] ?? [];
        if (empty($date) || empty($attendance)) jsonError('date and attendance required');
        $count = 0;
        foreach ($attendance as $sfId => $row) {
            $status = is_array($row) ? ($row['status'] ?? 'present') : $row;
            $allowed_statuses = ['present', 'absent', 'half'];
            if (!in_array($status, $allowed_statuses)) $status = 'present';
            $db->prepare(
                "INSERT INTO staff_attendance (staff_id, att_date, status)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE status=?, created_at=NOW()"
            )->execute([$sfId, $date, $status, $status]);
            $count++;
        }
        $who = $_SESSION['staff_name'] ?? 'Staff';
        addActivity($db, '👥', 'rgba(61,111,240,.14)', "Staff attendance saved for <strong>$date</strong> by $who ($count records)");
        jsonResponse(['success' => true, 'count' => $count]);

    case 'get_staff_attendance':
        // Auto-create table if not exists
        $db->exec("CREATE TABLE IF NOT EXISTS staff_attendance (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            staff_id    VARCHAR(20) NOT NULL,
            att_date    DATE        NOT NULL,
            status      ENUM('present','absent','half') NOT NULL DEFAULT 'present',
            created_at  TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_staff_date (staff_id, att_date)
        )");
        $date = $_GET['date'] ?? date('Y-m-d');
        $stmt = $db->prepare("SELECT staff_id, status FROM staff_attendance WHERE att_date=?");
        $stmt->execute([$date]);
        $att = [];
        foreach ($stmt->fetchAll() as $r) {
            $att[$r['staff_id']] = ['status' => $r['status']];
        }
        jsonResponse(['date' => $date, 'attendance' => $att]);

    case 'get_staff_attendance_summary':
        // Auto-create table if not exists
        $db->exec("CREATE TABLE IF NOT EXISTS staff_attendance (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            staff_id    VARCHAR(20) NOT NULL,
            att_date    DATE        NOT NULL,
            status      ENUM('present','absent','half') NOT NULL DEFAULT 'present',
            created_at  TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_staff_date (staff_id, att_date)
        )");
        $month = $_GET['month'] ?? date('Y-m'); // format: 2026-04
        $stmt  = $db->prepare(
            "SELECT
                staff_id AS id,
                SUM(status='present') AS present,
                SUM(status='absent')  AS absent,
                SUM(status='half')    AS half
             FROM staff_attendance
             WHERE DATE_FORMAT(att_date, '%Y-%m') = ?
             GROUP BY staff_id"
        );
        $stmt->execute([$month]);
        $saIds = $db->query("SELECT id FROM staff WHERE role='super_admin'")->fetchAll(PDO::FETCH_COLUMN);
        jsonResponse(array_values(array_filter($stmt->fetchAll(), fn($r) => !in_array($r['id'], $saIds, true))));

    // ══════════════════════════════════
    // STAFF SALARY (uses staff_salary table: staff_id, base_monthly, updated_at)
    // ══════════════════════════════════
    case 'save_salary':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d        = getInput();
        $salaries = $d['salaries'] ?? []; // { "SF-001": 30000, ... }
        if (empty($salaries) || !is_array($salaries)) jsonError('salaries object required');
        $stmt = $db->prepare(
            "INSERT INTO staff_salary (staff_id, base_monthly, updated_at)
             VALUES (?, ?, NOW())
             ON DUPLICATE KEY UPDATE base_monthly=?, updated_at=NOW()"
        );
        $count = 0;
        foreach ($salaries as $sfId => $amount) {
            $amount = max(0, (int)$amount);
            $stmt->execute([$sfId, $amount, $amount]);
            $count++;
        }
        $who = $_SESSION['staff_name'] ?? 'Staff';
        addActivity($db, '💰', 'rgba(22,163,74,.14)', "Salary updated for $count staff member(s) by $who");
        jsonResponse(['success' => true, 'count' => $count]);

    case 'get_salary':
        $rows     = $db->query("SELECT ss.staff_id, ss.base_monthly FROM staff_salary ss JOIN staff s ON s.id=ss.staff_id WHERE s.role<>'super_admin'")->fetchAll();
        $salaries = [];
        foreach ($rows as $r) $salaries[$r['staff_id']] = (int)$r['base_monthly'];
        jsonResponse(['salaries' => $salaries]);

    // ══════════════════════════════════
    // QR ATTENDANCE SYSTEM
    // ══════════════════════════════════

    case 'generate_qr_token':
        // Generate or refresh a QR token for a student
        // Token is valid for 24 hours; student scans it to mark attendance
        $d = getInput();
        $studentId = trim($d['student_id'] ?? '');
        if (!$studentId) jsonError('student_id required');
        // Verify student exists
        $s = $db->prepare("SELECT id, fname, lname FROM students WHERE id=?");
        $s->execute([$studentId]);
        $stu = $s->fetch();
        if (!$stu) jsonError('Student not found');
        // Create qr_tokens table if not exists
        $db->exec("CREATE TABLE IF NOT EXISTS qr_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token VARCHAR(64) NOT NULL UNIQUE,
            type VARCHAR(32) NOT NULL DEFAULT 'attendance',
            student_id VARCHAR(32) NOT NULL,
            date DATE NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        // ── FIX: Only delete tokens from previous days, NOT today's token
        // (prevents race condition where student's app still shows old QR)
        $db->prepare("DELETE FROM qr_tokens WHERE student_id=? AND type='attendance' AND date < ?")->execute([$studentId, date('Y-m-d')]);
        // Also delete any existing token for today so we generate a fresh one
        $db->prepare("DELETE FROM qr_tokens WHERE student_id=? AND type='attendance' AND date=?")->execute([$studentId, date('Y-m-d')]);
        // Generate new token
        $token = bin2hex(random_bytes(24));
        $date  = date('Y-m-d');
        $expires = date('Y-m-d H:i:s', strtotime('+24 hours'));
        $db->prepare("INSERT INTO qr_tokens (token, type, student_id, date, expires_at) VALUES (?,?,?,?,?)")
            ->execute([$token, 'attendance', $studentId, $date, $expires]);
        jsonResponse(['success' => true, 'token' => $token, 'expires_at' => $expires, 'student_id' => $studentId]);

    case 'get_student_qr':
        // Get existing token for student (for student_app.php) or generate one
        // No session required — identified by student_id + phone (simple auth)
        $studentId = $_GET['student_id'] ?? '';
        $phone     = $_GET['phone'] ?? '';
        if (!$studentId || !$phone) jsonError('student_id and phone required');
        // Verify student
        $s = $db->prepare("SELECT id, fname, lname, phone, batch_id, seat, seat_type, color, fee_status, due_date, net_fee, course, join_date FROM students WHERE id=? LIMIT 1");
        $s->execute([$studentId]);
        $stu = $s->fetch();
        if (!$stu) jsonError('Student not found');
        // Simple phone verification (last 10 digits)
        $dbPhone   = preg_replace('/\D/', '', $stu['phone']);
        $inPhone   = preg_replace('/\D/', '', $phone);
        if (substr($dbPhone, -10) !== substr($inPhone, -10)) jsonError('Phone number does not match');
        // Create qr_tokens table if not exists
        $db->exec("CREATE TABLE IF NOT EXISTS qr_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token VARCHAR(64) NOT NULL UNIQUE,
            type VARCHAR(32) NOT NULL DEFAULT 'attendance',
            student_id VARCHAR(32) NOT NULL,
            date DATE NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        // Get or create token for today
        $today = date('Y-m-d');
        // ── FIX: Clean up expired tokens from previous days ──
        $db->prepare("DELETE FROM qr_tokens WHERE student_id=? AND type='attendance' AND date < ?")->execute([$studentId, $today]);
        $tok = $db->prepare("SELECT token, expires_at FROM qr_tokens WHERE student_id=? AND type='attendance' AND date=? AND expires_at > NOW() LIMIT 1");
        $tok->execute([$studentId, $today]);
        $existing = $tok->fetch();
        if (!$existing) {
            $token   = bin2hex(random_bytes(24));
            $expires = date('Y-m-d H:i:s', strtotime('+24 hours'));
            $db->prepare("INSERT INTO qr_tokens (token, type, student_id, date, expires_at) VALUES (?,?,?,?,?)")
                ->execute([$token, 'attendance', $studentId, $today, $expires]);
        } else {
            $token   = $existing['token'];
            $expires = $existing['expires_at'];
        }
        // Get batch info
        $batch = null;
        if ($stu['batch_id']) {
            $bStmt = $db->prepare("SELECT name, start_time, end_time FROM batches WHERE id=? LIMIT 1");
            $bStmt->execute([$stu['batch_id']]);
            $batch = $bStmt->fetch();
        }
        // Get recent attendance (last 10 days)
        // Ensure student_attendance table exists before querying it
        $db->exec("CREATE TABLE IF NOT EXISTS student_attendance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id VARCHAR(32) NOT NULL,
            date DATE NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'present',
            check_in TIME NULL,
            check_out TIME NULL,
            is_late TINYINT(1) DEFAULT 0,
            late_minutes INT DEFAULT 0,
            marked_by VARCHAR(64) DEFAULT 'qr_scan',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_student_date (student_id, date)
        )");

        // Get recent attendance (last 10 days)
        $attStmt = $db->prepare("SELECT * FROM student_attendance WHERE student_id=? ORDER BY date DESC LIMIT 10");
        $settings = $db->query("SELECT name, phone, addr, wa_number, logo_url FROM settings WHERE id=1")->fetch();

        $attStmt->execute([$studentId]);
        $recentAtt = $attStmt->fetchAll();
        jsonResponse([
            'student'    => $stu,
            'batch'      => $batch,
            'token'      => $token,
            'expires_at' => $expires,
            'attendance' => $recentAtt,
            'settings'   => $settings ?: []
        ]);

    case 'scan_qr':
        // Called when student scans the QR code — marks attendance in student_attendance table
        // No session required — public endpoint
        $d = getInput();
        $token = trim($d['token'] ?? ($_GET['token'] ?? ''));
        if (!$token) jsonError('Token required');
        // Create student_attendance table if not exists
        $db->exec("CREATE TABLE IF NOT EXISTS student_attendance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id VARCHAR(32) NOT NULL,
            date DATE NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'present',
            check_in TIME NULL,
            check_out TIME NULL,
            is_late TINYINT(1) DEFAULT 0,
            late_minutes INT DEFAULT 0,
            marked_by VARCHAR(64) DEFAULT 'qr_scan',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_student_date (student_id, date)
        )");
        // Validate token
        $db->exec("CREATE TABLE IF NOT EXISTS qr_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token VARCHAR(64) NOT NULL UNIQUE,
            type VARCHAR(32) NOT NULL DEFAULT 'attendance',
            student_id VARCHAR(32) NOT NULL,
            date DATE NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        $tokStmt = $db->prepare("SELECT * FROM qr_tokens WHERE token=? AND type='attendance' AND expires_at > NOW() LIMIT 1");
        $tokStmt->execute([$token]);
        $tok = $tokStmt->fetch();
        if (!$tok) jsonError('Invalid or expired QR code. Please refresh your QR from the student app.');
        $studentId = $tok['student_id'];
        $today     = date('Y-m-d');
        $now       = date('H:i:s');
        // Get student info
        $stuStmt = $db->prepare("SELECT s.*, b.name as batch_name, b.start_time FROM students s LEFT JOIN batches b ON s.batch_id=b.id WHERE s.id=? LIMIT 1");
        $stuStmt->execute([$studentId]);
        $stu = $stuStmt->fetch();
        if (!$stu) jsonError('Student not found');
        // Check if already checked in today
        $existStmt = $db->prepare("SELECT * FROM student_attendance WHERE student_id=? AND date=? LIMIT 1");
        $existStmt->execute([$studentId, $today]);
        $existing = $existStmt->fetch();
        if ($existing) {
            // Already checked in — do check_out if not done
            if (!$existing['check_out']) {
                $db->prepare("UPDATE student_attendance SET check_out=? WHERE student_id=? AND date=?")
                    ->execute([$now, $studentId, $today]);
                jsonResponse(['success' => true, 'action' => 'check_out', 'time' => $now,
                    'student' => ['fname' => $stu['fname'], 'lname' => $stu['lname'], 'id' => $studentId, 'color' => $stu['color']]]);
            } else {
                jsonResponse(['success' => false, 'action' => 'already_complete',
                    'check_in' => $existing['check_in'], 'check_out' => $existing['check_out'],
                    'student' => ['fname' => $stu['fname'], 'lname' => $stu['lname'], 'id' => $studentId, 'color' => $stu['color']]]);
            }
        }
        // First scan = check_in
        $isLate = 0; $lateMinutes = 0;
        if ($stu['start_time']) {
            $batchStart  = strtotime(date('Y-m-d') . ' ' . $stu['start_time']);
            $nowTs       = strtotime(date('Y-m-d H:i:s'));
            $gracePeriod = 15 * 60; // 15 minute grace
            if ($nowTs > $batchStart + $gracePeriod) {
                $isLate      = 1;
                $lateMinutes = (int)round(($nowTs - $batchStart) / 60);
            }
        }
        $db->prepare("INSERT INTO student_attendance (student_id, date, status, check_in, is_late, late_minutes, marked_by)
            VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE check_in=VALUES(check_in), is_late=VALUES(is_late), late_minutes=VALUES(late_minutes)")
            ->execute([$studentId, $today, 'present', $now, $isLate, $lateMinutes, 'qr_scan']);
        // Also update the attendance table (used by admin dashboard)
        $db->prepare("INSERT INTO attendance (student_id, attendance_date, status) VALUES (?,?,?) ON DUPLICATE KEY UPDATE status='present'")
            ->execute([$studentId, $today, 'present']);
        addActivity($db, '📱', 'rgba(22,163,74,.14)', "<strong>{$stu['fname']} {$stu['lname']}</strong> checked in via QR at $now" . ($isLate ? " ⚠ Late by {$lateMinutes}min" : ''));
        jsonResponse(['success' => true, 'action' => 'check_in', 'time' => $now, 'is_late' => $isLate, 'late_minutes' => $lateMinutes,
            'student' => ['fname' => $stu['fname'], 'lname' => $stu['lname'], 'id' => $studentId, 'color' => $stu['color']]]);

    case 'get_student_attendance_history':
        // Get attendance history for a student (for student_app.php)
        $studentId = $_GET['student_id'] ?? '';
        $phone     = $_GET['phone'] ?? '';
        if (!$studentId || !$phone) jsonError('student_id and phone required');
        $s = $db->prepare("SELECT id, phone FROM students WHERE id=? LIMIT 1");
        $s->execute([$studentId]);
        $stu = $s->fetch();
        if (!$stu) jsonError('Student not found');
        $dbPhone = preg_replace('/\D/', '', $stu['phone']);
        $inPhone = preg_replace('/\D/', '', $phone);
        if (substr($dbPhone, -10) !== substr($inPhone, -10)) jsonError('Phone mismatch');
        $rows = $db->prepare("SELECT * FROM student_attendance WHERE student_id=? ORDER BY date DESC LIMIT 30");
        $rows->execute([$studentId]);
        jsonResponse(['attendance' => $rows->fetchAll()]);

    case 'get_todays_qr_attendance':
        // Admin view — get today's QR scan attendance
        $date  = $_GET['date'] ?? date('Y-m-d');
        $rows  = $db->prepare("SELECT sa.*, s.fname, s.lname, s.color, b.name as batch_name
            FROM student_attendance sa
            JOIN students s ON sa.student_id = s.id
            LEFT JOIN batches b ON s.batch_id = b.id
            WHERE sa.date=? ORDER BY sa.check_in ASC");
        $rows->execute([$date]);
        jsonResponse(['date' => $date, 'records' => $rows->fetchAll()]);

    case 'forgot_password':
        $d        = getInput();
        $username = trim($d['username'] ?? '');
        $email    = trim($d['email'] ?? '');
        if (!$username || !$email) jsonError('Username and email required');

        // NEW CODE — verify username exists, then check email
        $stmt = $db->prepare("SELECT id, name, email FROM staff WHERE username=? AND status='active' LIMIT 1");
        $stmt->execute([$username]);
        $staff = $stmt->fetch();

        if (!$staff) {
            jsonResponse(['success' => true]); // username not found, silent fail
            break;
        }

        // If staff has no email stored, update it now
        if (empty($staff['email'])) {
            $db->prepare("UPDATE staff SET email=? WHERE id=?")->execute([$email, $staff['id']]);
            Tenant::syncAdminAcrossBranches($db, (string)$staff['id']);
            $staff['email'] = $email;
        } elseif (strtolower($staff['email']) !== strtolower($email)) {
            jsonError('The email address does not match our records.'); // email mismatch
            break;
        }

        // Generate reset token
        $token   = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+30 minutes'));

        // Create table if not exists
        $db->exec("CREATE TABLE IF NOT EXISTS password_resets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        staff_id VARCHAR(32) NOT NULL,
        token VARCHAR(128) NOT NULL UNIQUE,
        expires_at DATETIME NOT NULL,
        used TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

        // Delete old tokens for this staff
        $db->prepare("DELETE FROM password_resets WHERE staff_id=?")->execute([$staff['id']]);

        // Save new token
        $db->prepare("INSERT INTO password_resets (staff_id, token, expires_at) VALUES (?,?,?)")
            ->execute([$staff['id'], $token, $expires]);

        // Send email
        $resetLink = "https://library.optms.co.in/reset_password?token=" . $token;
        $to      = $staff['email'];
        $subject = "Password Reset – OPTMS Tech Library";
        $message = "Hello {$staff['name']},\n\nClick the link below to reset your password:\n\n$resetLink\n\nThis link expires in 30 minutes.\n\nIf you did not request this, ignore this email.\n\n– OPTMS Tech Library";
        $headers = "From: noreply@optms.co.in\r\nX-Mailer: PHP/" . phpversion();

        mail($to, $subject, $message, $headers);
        jsonResponse(['success' => true]);
        break;

    case 'reset_password':
        $d        = getInput();
        $token    = trim($d['token'] ?? '');
        $password = $d['password'] ?? '';
        if (!$token || !$password) jsonError('Token and password required');
        if (strlen($password) < 6) jsonError('Password must be at least 6 characters');

        $db->exec("CREATE TABLE IF NOT EXISTS password_resets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        staff_id VARCHAR(32) NOT NULL,
        token VARCHAR(128) NOT NULL UNIQUE,
        expires_at DATETIME NOT NULL,
        used TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

        $stmt = $db->prepare("SELECT * FROM password_resets WHERE token=? AND used=0 AND expires_at > NOW() LIMIT 1");
        $stmt->execute([$token]);
        $reset = $stmt->fetch();

        if (!$reset) jsonError('Reset link has expired or already been used. Please request a new one.');

        // Update password
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $db->prepare("UPDATE staff SET password_hash=? WHERE id=?")->execute([$hash, $reset['staff_id']]);
        Tenant::syncAdminAcrossBranches($db, (string)$reset['staff_id']);

        // Mark token as used
        $db->prepare("UPDATE password_resets SET used=1 WHERE token=?")->execute([$token]);

        jsonResponse(['success' => true]);
        break;

    // ── Student Invoices (for student app) ──
    case 'get_student_invoices':
        $studentId = $_GET['student_id'] ?? '';
        $phone     = $_GET['phone'] ?? '';
        if (!$studentId || !$phone) jsonError('student_id and phone required');
        // Verify phone
        $s = $db->prepare("SELECT id, phone FROM students WHERE id=? LIMIT 1");
        $s->execute([$studentId]);
        $stu = $s->fetch();
        if (!$stu) jsonError('Student not found');
        $dbPhone = preg_replace('/\D/', '', $stu['phone']);
        $inPhone = preg_replace('/\D/', '', $phone);
        if (substr($dbPhone, -10) !== substr($inPhone, -10)) jsonError('Phone mismatch');
        // Get invoices
        $rows = $db->prepare("SELECT * FROM invoices WHERE student_id=? ORDER BY created_at DESC");
        $rows->execute([$studentId]);
        jsonResponse(['invoices' => $rows->fetchAll()]);
        break;

    // ── Student Issued Books (for student app) ──
    case 'get_student_books':
        $studentId = $_GET['student_id'] ?? '';
        $phone     = $_GET['phone'] ?? '';
        if (!$studentId || !$phone) jsonError('student_id and phone required');
        // Verify phone
        $s = $db->prepare("SELECT id, phone FROM students WHERE id=? LIMIT 1");
        $s->execute([$studentId]);
        $stu = $s->fetch();
        if (!$stu) jsonError('Student not found');
        $dbPhone = preg_replace('/\D/', '', $stu['phone']);
        $inPhone = preg_replace('/\D/', '', $phone);
        if (substr($dbPhone, -10) !== substr($inPhone, -10)) jsonError('Phone mismatch');
        // Get issued books
        $rows = $db->prepare("
            SELECT t.*, b.title, b.author, b.emoji
            FROM transactions t
            JOIN books b ON t.book_id = b.id
            WHERE t.student_id=? AND t.status='issued'
            ORDER BY t.issue_date DESC
        ");
        $rows->execute([$studentId]);
        jsonResponse(['books' => $rows->fetchAll()]);
        break;

    // ── Notices (public — all students see same notices) ──
    case 'get_student_notices':
        // Create notices table if not exists
        $db->exec("CREATE TABLE IF NOT EXISTS notices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(200) NOT NULL,
            message TEXT NOT NULL,
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        $rows = $db->query("SELECT * FROM notices WHERE is_active=1 ORDER BY created_at DESC LIMIT 10")->fetchAll();
        jsonResponse(['notices' => $rows]);
        break;

    // ── Add Notice (admin only) ──
    case 'add_notice':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $title   = trim($d['title'] ?? '');
        $message = trim($d['message'] ?? '');
        if (!$title || !$message) jsonError('Title and message required');
        $db->exec("CREATE TABLE IF NOT EXISTS notices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(200) NOT NULL,
            message TEXT NOT NULL,
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        $db->prepare("INSERT INTO notices (title, message) VALUES (?,?)")->execute([$title, $message]);
        addActivity($db, '📢', 'rgba(79,70,229,.14)', "Notice posted: <strong>$title</strong>");
        jsonResponse(['success' => true]);
        break;

    // ── Delete Notice (admin only) ──
    case 'delete_notice':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $id = (int)($d['id'] ?? 0);
        if (!$id) jsonError('id required');
        $db->prepare("UPDATE notices SET is_active=0 WHERE id=?")->execute([$id]);
        jsonResponse(['success' => true]);
        break;

    // ── Holidays (public) ──
    case 'get_student_holidays':
        // Create holidays table if not exists
        $db->exec("CREATE TABLE IF NOT EXISTS holidays (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(200) NOT NULL,
            date DATE NOT NULL,
            type VARCHAR(100) DEFAULT 'Holiday',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        $rows = $db->query("SELECT * FROM holidays WHERE date >= CURDATE() ORDER BY date ASC LIMIT 20")->fetchAll();
        jsonResponse(['holidays' => $rows]);
        break;

    // ── Add Holiday (admin only) ──
    case 'add_holiday':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $name = trim($d['name'] ?? '');
        $date = trim($d['date'] ?? '');
        $type = trim($d['type'] ?? 'Holiday');
        if (!$name || !$date) jsonError('Name and date required');
        $db->exec("CREATE TABLE IF NOT EXISTS holidays (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(200) NOT NULL,
            date DATE NOT NULL,
            type VARCHAR(100) DEFAULT 'Holiday',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        $db->prepare("INSERT INTO holidays (name, date, type) VALUES (?,?,?)")->execute([$name, $date, $type]);
        addActivity($db, '🗓️', 'rgba(79,70,229,.14)', "Holiday added: <strong>$name</strong> on $date");
        jsonResponse(['success' => true]);
        break;

    // ── Delete Holiday (admin only) ──
    case 'delete_holiday':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $id = (int)($d['id'] ?? 0);
        if (!$id) jsonError('id required');
        $db->prepare("DELETE FROM holidays WHERE id=?")->execute([$id]);
        jsonResponse(['success' => true]);
        break;

    case 'get_login_info':
        // Public endpoint — no auth needed
        $s = $db->query("SELECT name, logo_url FROM settings WHERE id=1")->fetch();
        jsonResponse([
            'name'     => $s['name'] ?? 'Library ERP',
            'logo_url' => $s['logo_url'] ?? ''
        ]);
        break;

    // ══════════════════════════════════
    // BIOMETRIC DEVICES & PUNCHES
    // ══════════════════════════════════

    case 'get_biometric_devices':
        // Auto-create tables if not exists
        $db->exec("CREATE TABLE IF NOT EXISTS biometric_devices (
            id            INT AUTO_INCREMENT PRIMARY KEY,
            serial_number VARCHAR(64)  NOT NULL UNIQUE,
            device_name   VARCHAR(128) DEFAULT '',
            ip_address    VARCHAR(64)  DEFAULT '',
            status        ENUM('online','offline') DEFAULT 'offline',
            last_seen     DATETIME     NULL,
            total_punches INT          DEFAULT 0,
            fee_gate      TINYINT(1)   DEFAULT 0,
            created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
        )");
        $devices = $db->query("SELECT * FROM biometric_devices ORDER BY status DESC, last_seen DESC")->fetchAll();
        // Read fee_gate setting from settings table
        $feeGate = 0;
        try {
            $stgCols = [];
            foreach ($db->query("SHOW COLUMNS FROM settings")->fetchAll() as $c) $stgCols[] = $c['Field'];
            if (!in_array('fee_gate', $stgCols)) $db->exec("ALTER TABLE settings ADD COLUMN fee_gate TINYINT(1) DEFAULT 0");
            $fg = $db->query("SELECT fee_gate FROM settings WHERE id=1")->fetch();
            $feeGate = (int)($fg['fee_gate'] ?? 0);
        } catch(Exception $e) {}
        jsonResponse(['devices' => $devices, 'fee_gate' => $feeGate]);

    case 'get_biometric_punches':
        // Auto-create table if not exists
        $db->exec("CREATE TABLE IF NOT EXISTS biometric_punches (
            id            INT AUTO_INCREMENT PRIMARY KEY,
            serial_number VARCHAR(64)  NOT NULL,
            user_id       VARCHAR(64)  NOT NULL,
            student_id    VARCHAR(32)  DEFAULT NULL,
            fname         VARCHAR(64)  DEFAULT NULL,
            lname         VARCHAR(64)  DEFAULT NULL,
            punch_time    DATETIME     NOT NULL,
            punch_type    ENUM('check_in','check_out') DEFAULT 'check_in',
            verify_type   VARCHAR(32)  DEFAULT 'fingerprint',
            created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_punch_date (punch_time),
            INDEX idx_student (student_id)
        )");
        $date = $_GET['date'] ?? date('Y-m-d');
        $stmt = $db->prepare("
            SELECT bp.*, s.fname, s.lname, s.color
            FROM biometric_punches bp
            LEFT JOIN students s ON bp.student_id = s.id
            WHERE DATE(bp.punch_time) = ?
            ORDER BY bp.punch_time ASC
        ");
        $stmt->execute([$date]);
        $punches = $stmt->fetchAll();
        jsonResponse(['punches' => $punches, 'date' => $date]);

    case 'set_fee_gate':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d = getInput();
        $enabled = (int)($d['enabled'] ?? 0);
        try {
            $stgCols = [];
            foreach ($db->query("SHOW COLUMNS FROM settings")->fetchAll() as $c) $stgCols[] = $c['Field'];
            if (!in_array('fee_gate', $stgCols)) $db->exec("ALTER TABLE settings ADD COLUMN fee_gate TINYINT(1) DEFAULT 0");
            $exists = $db->query("SELECT COUNT(*) FROM settings WHERE id=1")->fetchColumn();
            if (!$exists) $db->exec("INSERT INTO settings (id) VALUES (1)");
            $db->prepare("UPDATE settings SET fee_gate=? WHERE id=1")->execute([$enabled]);
        } catch(Exception $e) {
            jsonError('Failed to save fee gate: ' . $e->getMessage(), 500);
        }
        addActivity($db, '🔒', 'rgba(220,38,38,.12)', $enabled ? 'Fee Gate <strong>activated</strong> — overdue students blocked' : 'Fee Gate <strong>deactivated</strong>');
        jsonResponse(['success' => true, 'fee_gate' => $enabled]);

    // ══════════════════════════════════
    // MARK STUDENT LEFT (non-destructive)
    // ══════════════════════════════════
    case 'mark_student_left':
        if ($method !== 'POST') jsonError('Method not allowed', 405);
        $d  = getInput();
        $id = trim($d['id'] ?? '');
        if (!$id) jsonError('Student ID required');

        try { $db->exec("ALTER TABLE students ADD COLUMN IF NOT EXISTS leave_date DATE NULL"); } catch(Exception $e) {}
        try { $db->exec("ALTER TABLE students ADD COLUMN IF NOT EXISTS leave_reason VARCHAR(300) DEFAULT ''"); } catch(Exception $e) {}

        $leaveDate   = !empty($d['leave_date']) ? $d['leave_date'] : date('Y-m-d');
        $leaveReason = trim($d['leave_reason'] ?? '');

        $stuStmt = $db->prepare("SELECT fname, lname, batch_id FROM students WHERE id=? AND is_deleted=0 LIMIT 1");
        $stuStmt->execute([$id]);
        $stuRow = $stuStmt->fetch();
        if (!$stuRow) jsonError('Student not found');

        $batchId    = $stuRow['batch_id'] ?? null;
        $archivedBy = $_SESSION['staff_name'] ?? 'Staff';

        // Full offboarding: stamp leave info, vacate the seat, and archive —
        // removes them from Total Students / occupied seats everywhere, same as Archive.
        $db->prepare(
            "UPDATE students SET leave_date=?, leave_reason=?, seat='', is_deleted=1, archived_at=NOW(), archived_by=? WHERE id=?"
        )->execute([$leaveDate, $leaveReason, $archivedBy, $id]);

        // Recalculate occupied_seats for their batch now that the seat is vacated
        if ($batchId) {
            $cntStmt = $db->prepare("SELECT COUNT(*) as cnt FROM students WHERE batch_id=? AND seat IS NOT NULL AND seat != '' AND is_deleted=0");
            $cntStmt->execute([$batchId]);
            $newOcc = (int)($cntStmt->fetch()['cnt'] ?? 0);
            $db->prepare("UPDATE batches SET occupied_seats=? WHERE id=?")->execute([$newOcc, $batchId]);
        }

        $name = trim($stuRow['fname'] . ' ' . $stuRow['lname']);
        addActivity($db, '🚪', 'rgba(220,38,38,.12)',
            "<strong>{$name}</strong> left on {$leaveDate}" .
            ($leaveReason ? " — {$leaveReason}" : '')
        );
        jsonResponse(['success' => true, 'leave_date' => $leaveDate]);

    // ══════════════════════════════════
    // MONTHLY DRILL-DOWN DETAIL
    // ══════════════════════════════════
    case 'get_monthly_detail':
        $ym = $_GET['month'] ?? date('Y-m');
        if (!preg_match('/^\d{4}-\d{2}$/', $ym)) jsonError('Invalid month format. Use YYYY-MM');

        try {
            // ── Safe column migrations (SHOW COLUMNS — works on MySQL 5.7+) ──
            $existingInvCols = array_column(
                $db->query("SHOW COLUMNS FROM invoices")->fetchAll(PDO::FETCH_ASSOC),
                'Field'
            );
            if (!in_array('paid_date',        $existingInvCols)) $db->exec("ALTER TABLE invoices ADD COLUMN paid_date DATE NULL");
            if (!in_array('remarks',          $existingInvCols)) $db->exec("ALTER TABLE invoices ADD COLUMN remarks VARCHAR(500) DEFAULT ''");
            if (!in_array('payment_discount', $existingInvCols)) $db->exec("ALTER TABLE invoices ADD COLUMN payment_discount INT DEFAULT 0");

            $monthLabel = date('F Y', strtotime($ym . '-01'));

            // ── Invoices ──────────────────────────────────────────────────
            // Re-read cols after migration
            $invCols = array_column($db->query("SHOW COLUMNS FROM invoices")->fetchAll(PDO::FETCH_ASSOC), 'Field');
            $selPaidDate  = in_array('paid_date',        $invCols) ? "COALESCE(i.paid_date, i.invoice_date)" : "i.invoice_date";
            $selRemarks   = in_array('remarks',          $invCols) ? "COALESCE(i.remarks, '')"              : "'' ";
            $selPayDisc   = in_array('payment_discount', $invCols) ? "COALESCE(i.payment_discount, 0)"       : "0";

            $invSql = "SELECT i.id, i.student_id, i.type, i.amount, i.base_fee,
                              COALESCE(i.discount, 0) AS discount,
                              i.net_fee, i.paid_amt, i.balance, i.invoice_date,
                              {$selPaidDate}  AS paid_date,
                              i.month, i.mode, i.status,
                              {$selRemarks}   AS remarks,
                              {$selPayDisc}   AS payment_discount,
                              s.fname, s.lname, s.batch_id,
                              COALESCE(b.name, '') AS batch_name
                       FROM invoices i
                       LEFT JOIN students s ON i.student_id = s.id
                       LEFT JOIN batches  b ON s.batch_id   = b.id
                       WHERE DATE_FORMAT({$selPaidDate}, '%Y-%m') = ?
                          OR i.month = ?
                          OR i.month = ?
                       ORDER BY {$selPaidDate} ASC";

            $invStmt = $db->prepare($invSql);
            $invStmt->execute([$ym, $ym, $monthLabel]);
            $invoices = $invStmt->fetchAll();

            // Deduplicate by invoice ID
            $seen = [];
            $invoices = array_values(array_filter($invoices, function($r) use (&$seen) {
                if (isset($seen[$r['id']])) return false;
                return $seen[$r['id']] = true;
            }));

            // ── Expenses ─────────────────────────────────────────────────
            $expenses = [];
            $expCols = array_column($db->query("SHOW COLUMNS FROM expenses")->fetchAll(PDO::FETCH_ASSOC), 'Field');
            $selCat   = in_array('category',     $expCols) ? 'category'     : "'' AS category";
            $selNotes = in_array('notes',        $expCols) ? 'notes'        : "'' AS notes";
            $selEmoji = in_array('emoji',        $expCols) ? 'emoji'        : "'💸' AS emoji";

            $expStmt = $db->prepare(
                "SELECT id, name, amount, expense_date, {$selCat}, {$selNotes}, {$selEmoji}
                 FROM expenses
                 WHERE DATE_FORMAT(expense_date, '%Y-%m') = ?
                 ORDER BY expense_date ASC"
            );
            $expStmt->execute([$ym]);
            $expenses = $expStmt->fetchAll();

            $totalRevenue  = array_sum(array_column($invoices, 'paid_amt'));
            $totalExpenses = array_sum(array_column($expenses, 'amount'));

            jsonResponse([
                'month'          => $ym,
                'month_label'    => $monthLabel,
                'invoices'       => $invoices,
                'expenses'       => $expenses,
                'total_revenue'  => $totalRevenue,
                'total_expenses' => $totalExpenses,
                'net_profit'     => $totalRevenue - $totalExpenses,
            ]);

        } catch (PDOException $e) {
            error_log("get_monthly_detail error: " . $e->getMessage());
            jsonError('Database error: ' . $e->getMessage(), 500);
        }

    default:
        jsonError('Unknown action', 404);

}

// ─── Helper functions ────────────────────────────
function addActivity($db, $icon, $bg, $text) {
    $db->prepare("INSERT INTO activity_log (icon,bg,text) VALUES (?,?,?)")->execute([$icon,$bg,$text]);
    // Keep only last 50
    $db->exec("DELETE FROM activity_log WHERE id NOT IN (SELECT id FROM (SELECT id FROM activity_log ORDER BY created_at DESC LIMIT 500) t)");
}

function addNotif($db, $type, $title, $msg) {
    $db->prepare("INSERT INTO notifications (type,title,msg,is_read) VALUES (?,?,?,0)")->execute([$type,$title,$msg]);
}
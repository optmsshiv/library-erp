<?php
require_once __DIR__ . '/../config/db.php';

class Tenant {

    private static ?PDO   $configDb   = null;
    private static ?PDO   $tenantDb   = null;
    private static ?array $tenantInfo = null;

    // ─────────────────────────────────────────
    // STEP 1: Connect to master config database
    // ─────────────────────────────────────────
    private static function getConfigDb(): PDO {
        if (self::$configDb === null) {
            try {
                $dsn = "mysql:host=" . CONFIG_DB_HOST
                    . ";dbname=" . CONFIG_DB_NAME
                    . ";charset=utf8mb4";

                self::$configDb = new PDO($dsn, CONFIG_DB_USER, CONFIG_DB_PASS, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_PERSISTENT         => false,
                ]);

            } catch (PDOException $e) {
                error_log("Config DB connection failed: " . $e->getMessage());
                self::showError("System error", "Could not connect to config database. [ERR:CFG]");
            }
        }
        return self::$configDb;
    }

    // ─────────────────────────────────────────
    // STEP 2: Detect subdomain from the URL
    // ─────────────────────────────────────────
    public static function getSubdomain(): string {

        // For local testing: ?subdomain=chhaya
        if (isset($_GET['subdomain'])) {
            return preg_replace('/[^a-z0-9\-]/', '', strtolower($_GET['subdomain']));
        }

        $host = $_SERVER['HTTP_HOST'] ?? '';

        // Strip port number (e.g. localhost:8080)
        $host = explode(':', $host)[0];

        // Strip leading www.
        $host = preg_replace('/^www\./', '', $host);

        $parts = explode('.', $host);

        // optms.co.in        → ['optms','co','in']        3 parts → main site, no subdomain
        // chhaya.optms.co.in → ['chhaya','optms','co','in'] 4 parts → subdomain = chhaya
        if (count($parts) >= 4) {
            // Everything before the base domain (optms.co.in) is the subdomain
            return strtolower($parts[0]);
        }

        return '';
    }

    // ─────────────────────────────────────────
    // STEP 3: Load tenant info from config DB
    // ─────────────────────────────────────────
    public static function load(): void {

        $subdomain = self::getSubdomain();

        if ($subdomain === '') {
            self::showError(
                "No library found",
                "Please visit your library subdomain — e.g. chhaya.optms.co.in"
            );
        }

        // BUG FIX: declare $tenant outside try{} so it's always in scope
        $tenant = null;

        try {
            $db   = self::getConfigDb();
            $stmt = $db->prepare(
                "SELECT * FROM subdomain_map
                  WHERE subdomain = ? AND active = 1
                  LIMIT 1"
            );
            $stmt->execute([$subdomain]);
            $tenant = $stmt->fetch(); // returns array|false

        } catch (PDOException $e) {
            error_log("Tenant lookup failed: " . $e->getMessage());
            self::showError("System error", "Could not load library data. [ERR:TBL]");
        }

        // $stmt->fetch() returns false when no row found; treat false the same as null
        if (empty($tenant)) {
            self::showError(
                "Library not found",
                "No active library found for: " . htmlspecialchars($subdomain)
            );
        }

        self::$tenantInfo = $tenant;
    }

    // ─────────────────────────────────────────
    // STEP 4: Connect to the client's own DB
    // ─────────────────────────────────────────
    // ─────────────────────────────────────────
    // BRANCHES: every branch is its own database under the same library.
    // The active branch is kept in $_SESSION['branch_id'] (0 / unset = main database).
    // The main branch has db_name NULL in library_branches and uses subdomain_map.
    // ─────────────────────────────────────────
    private static ?array $branchRow    = null;
    private static bool   $branchLoaded = false;

    private static function branchRows(): array {
        if (self::$tenantInfo === null) self::load();
        try {
            $st = self::getConfigDb()->prepare(
                "SELECT * FROM library_branches WHERE library_id = ? AND active = 1
                  ORDER BY is_primary DESC, id ASC"
            );
            $st->execute([(int)self::$tenantInfo['id']]);
            return $st->fetchAll();
        } catch (PDOException $e) {
            // Table not created yet (library never used branches): behave as a single branch
            return [];
        }
    }

    // Returns the branch row whose database should be used, or null for the main database.
    private static function activeBranch(): ?array {
        if (self::$branchLoaded) return self::$branchRow;
        self::$branchLoaded = true;
        self::$branchRow    = null;
        if (session_status() !== PHP_SESSION_ACTIVE) return null;
        $bid = (int)($_SESSION['branch_id'] ?? 0);
        if ($bid <= 0) return null;
        foreach (self::branchRows() as $r) {
            if ((int)$r['id'] === $bid) {
                if (!empty($r['db_name'])) self::$branchRow = $r;
                return self::$branchRow;
            }
        }
        unset($_SESSION['branch_id']);   // branch disabled or removed: fall back to main
        return null;
    }

    public static function db(): PDO {

        if (self::$tenantDb !== null) {
            return self::$tenantDb;
        }

        if (self::$tenantInfo === null) {
            self::load();
        }

        $t = self::$tenantInfo;

        $b = self::activeBranch();
        if ($b !== null) {
            $t['db_host'] = $b['db_host'] ?: 'localhost';
            $t['db_name'] = $b['db_name'];
            $t['db_user'] = $b['db_user'];
            $t['db_pass'] = $b['db_pass'];
        }

        // BUG FIX: resolve db_host BEFORE building the DSN string
        // ?? inside {} in a double-quoted string is a PHP parse error
        $host = !empty($t['db_host']) ? $t['db_host'] : 'localhost';

        try {
            $dsn = "mysql:host={$host};dbname={$t['db_name']};charset=utf8mb4";

            self::$tenantDb = new PDO($dsn, $t['db_user'], $t['db_pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_PERSISTENT         => false,
            ]);
            self::$tenantDb->exec("SET time_zone = '+05:30'");

        } catch (PDOException $e) {
            error_log("Tenant DB connection failed [{$t['subdomain']}]: " . $e->getMessage());
            self::showError(
                "Database error",
                "Could not connect to library database. [ERR:TDB]"
            );
        }

        return self::$tenantDb;
    }

    // Active branches of this library, main branch first.
    public static function branches(): array {
        $rows = self::branchRows();
        if (!$rows) {
            return [[
                'id' => 0, 'code' => 'MAIN', 'is_primary' => 1,
                'name' => (string)(self::info()['client_name'] ?? 'Main branch'),
                'address' => '', 'phone' => '',
            ]];
        }
        return array_map(fn($r) => [
            'id'         => (int)$r['id'],
            'code'       => (string)$r['code'],
            'name'       => (string)$r['name'],
            'address'    => (string)($r['address'] ?? ''),
            'phone'      => (string)($r['phone'] ?? ''),
            'is_primary' => (int)$r['is_primary'],
        ], $rows);
    }

    public static function currentBranch(): array {
        $all = self::branches();
        $b   = self::activeBranch();
        foreach ($all as $x) {
            if ($b !== null ? $x['id'] === (int)$b['id'] : $x['is_primary'] === 1) return $x;
        }
        return $all[0];
    }

    // Switch the request (and the session) to another branch of the same library.
    public static function useBranch(int $id): bool {
        if (self::$tenantInfo === null) self::load();
        if ($id > 0) {
            $found = false;
            foreach (self::branchRows() as $r) {
                if ((int)$r['id'] === $id) { $found = true; break; }
            }
            if (!$found) return false;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            if ($id > 0) $_SESSION['branch_id'] = $id; else unset($_SESSION['branch_id']);
        }
        self::$branchLoaded = false;
        self::$branchRow    = null;
        self::$tenantDb     = null;
        return true;
    }

    // Admin accounts (owner + Super Admin) must exist in every branch database so they can
    // switch branches without signing in again. Copies the row from the current database
    // to the others. Staff rows are never copied: they belong to one branch.
    public static function syncAdminAcrossBranches(PDO $fromDb, string $staffId): array {
        $errs = [];
        try {
            $st = $fromDb->prepare("SELECT * FROM staff WHERE id = ? LIMIT 1");
            $st->execute([$staffId]);
            $row = $st->fetch();
            if (!$row) return ["admin row not found in current database (id {$staffId})"];
            if (!in_array($row['role'], ['admin', 'super_admin'], true)) return [];

            $cur  = (string)$fromDb->query("SELECT DATABASE()")->fetchColumn();
            $row  = array_filter($row, fn($k) => is_string($k), ARRAY_FILTER_USE_KEY);
            $cols = array_keys($row);
            $colList = '`' . implode('`,`', $cols) . '`';
            $ph  = implode(',', array_fill(0, count($cols), '?'));
            $upd = implode(',', array_map(fn($c) => "`{$c}`=VALUES(`{$c}`)", array_values(array_filter($cols, fn($c) => $c !== 'id'))));
            $sql = "INSERT INTO staff ({$colList}) VALUES ({$ph}) ON DUPLICATE KEY UPDATE {$upd}";

            $targets = [];
            $main = self::$tenantInfo;
            if (!empty($main['db_name']) && $main['db_name'] !== $cur) $targets[] = $main;
            foreach (self::branchRows() as $r) {
                if (!empty($r['db_name']) && $r['db_name'] !== $cur) $targets[] = $r;
            }
            foreach ($targets as $t) {
                try {
                    $pdo = new PDO("mysql:host=" . ($t['db_host'] ?: 'localhost') . ";dbname={$t['db_name']};charset=utf8mb4",
                                   $t['db_user'], $t['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
                    $pdo->prepare($sql)->execute(array_values($row));
                } catch (PDOException $e) {
                    error_log("Admin sync failed for {$staffId} -> {$t['db_name']}: " . $e->getMessage());
                    $errs[] = "{$t['db_name']}: " . $e->getMessage();
                }
            }
        } catch (PDOException $e) {
            error_log("Admin sync skipped: " . $e->getMessage());
            $errs[] = $e->getMessage();
        }
        return $errs;
    }

    // ─────────────────────────────────────────
    // STEP 5: Get current tenant details
    // ─────────────────────────────────────────

    // BUG FIX: return type was 'array' but value can be null before load();
    // after load() it is always set or showError() exits — safe to cast
    public static function info(): array {
        if (self::$tenantInfo === null) {
            self::load();
        }
        return (array) self::$tenantInfo;
    }

    public static function name(): string {
        return self::info()['client_name'] ?? 'Library';
    }

    public static function plan(): string {
        return self::info()['plan'] ?? 'basic';
    }

    // ─────────────────────────────────────────
    // STEP 6: Clean error page (no raw PHP errors exposed)
    // ─────────────────────────────────────────
    private static function showError(string $title, string $message): never {
        // Clear any buffered output before sending our page
        if (ob_get_level()) {
            ob_end_clean();
        }
        http_response_code(503);
        echo "<!DOCTYPE html>
<html lang='en'>
<head>
    <meta charset='UTF-8'>
    <title>" . htmlspecialchars($title) . "</title>
    <style>
        body { font-family: sans-serif; text-align: center; padding: 60px 20px; background: #f5f3ee; }
        h2   { color: #333; margin-bottom: 10px; }
        p    { color: #666; }
        code { background: #eee; padding: 2px 6px; border-radius: 4px; font-size: .85em; }
    </style>
</head>
<body>
    <h2>" . htmlspecialchars($title) . "</h2>
    <p>" . $message . "</p>
    <p><small>optms.co.in</small></p>
</body>
</html>";
        exit;
    }
}
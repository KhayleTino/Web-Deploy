<?php
// ---- Settings: read from Vercel environment variables; the values after ?: are the local XAMPP defaults ----
function env($key, $default = null) {
    $v = getenv($key);
    if ($v === false || $v === "") { $v = $_SERVER[$key] ?? $_ENV[$key] ?? false; }
    return ($v === false || $v === "") ? $default : $v;
}

$admin_username = "admin";
$admin_password = env("ADMIN_PASSWORD", "admin123");   // only used if the users table is empty
$esp32_ip  = env("ESP32_IP", "192.168.1.105");
$esp32_key = env("ESP32_KEY", "parking123");
$db_host = env("DB_HOST", "127.0.0.1");
$db_port = (int)env("DB_PORT", 3306);
$db_name = env("DB_NAME", "smart_parking");
$db_user = env("DB_USER", "root");
$db_pass = env("DB_PASS", "");
$db_remote = env("DB_HOST") !== null;                  // true on Vercel (hosted database)

if ($db_remote) { ini_set("display_errors", "0"); }
date_default_timezone_set("Asia/Manila");

// PHP 8.5 renamed PDO::MYSQL_ATTR_* to Pdo\Mysql::ATTR_*; this works on old and new versions
function mysql_attr($name) {
    return defined("Pdo\\Mysql::ATTR_$name") ? constant("Pdo\\Mysql::ATTR_$name") : constant("PDO::MYSQL_ATTR_$name");
}

// ---- Database connection (MySQL via PDO) ----
function pdo_connect() {
    static $pdo = null;
    global $db_host, $db_port, $db_name, $db_user, $db_pass, $db_remote;
    if ($pdo !== null) return $pdo;
    $opt = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        mysql_attr("INIT_COMMAND") => "SET time_zone = '+08:00'",
    ];
    if ($db_remote) {                                   // hosted databases such as TiDB Cloud require an encrypted connection
        $ca = env("DB_SSL_CA");
        if (!$ca) {
            foreach (["/etc/ssl/certs/ca-certificates.crt", "/etc/pki/tls/certs/ca-bundle.crt", "/etc/ssl/cert.pem"] as $f) {
                if (is_readable($f)) { $ca = $f; break; }
            }
        }
        $opt[mysql_attr("SSL_CA")] = $ca ?: "/etc/ssl/certs/ca-certificates.crt";
        $opt[mysql_attr("SSL_VERIFY_SERVER_CERT")] = false;
        $opt[PDO::ATTR_TIMEOUT] = 10;
    }
    try {
        $pdo = new PDO("mysql:host=$db_host;port=$db_port;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass, $opt);
    } catch (PDOException $e) {
        if ($db_remote) throw $e;                       // on Vercel the database must already exist
        $tmp = new PDO("mysql:host=$db_host;port=$db_port;charset=utf8mb4", $db_user, $db_pass, $opt);
        $tmp->exec("CREATE DATABASE IF NOT EXISTS `$db_name` CHARACTER SET utf8mb4");
        $pdo = new PDO("mysql:host=$db_host;port=$db_port;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass, $opt);
    }
    return $pdo;
}

// ---- Sessions: Vercel keeps no files between requests, so store them in the database ----
class DbSessionHandler implements SessionHandlerInterface {
    #[\ReturnTypeWillChange]
    public function open($path, $name) { return true; }
    #[\ReturnTypeWillChange]
    public function close() { return true; }
    #[\ReturnTypeWillChange]
    public function read($id) {
        try {
            $st = pdo_connect()->prepare("SELECT data FROM sessions WHERE id = ?");
            $st->execute([$id]);
            $d = $st->fetchColumn();
            return $d === false ? "" : $d;
        } catch (Throwable $e) { error_log($e->getMessage()); return ""; }
    }
    #[\ReturnTypeWillChange]
    public function write($id, $data) {
        try {
            pdo_connect()->prepare("REPLACE INTO sessions (id, data, updated_at) VALUES (?,?,?)")->execute([$id, $data, time()]);
            return true;
        } catch (Throwable $e) { error_log($e->getMessage()); return false; }
    }
    #[\ReturnTypeWillChange]
    public function destroy($id) {
        try { pdo_connect()->prepare("DELETE FROM sessions WHERE id = ?")->execute([$id]); } catch (Throwable $e) { error_log($e->getMessage()); }
        return true;
    }
    #[\ReturnTypeWillChange]
    public function gc($max) {
        try {
            $st = pdo_connect()->prepare("DELETE FROM sessions WHERE updated_at < ?");
            $st->execute([time() - $max]);
            return $st->rowCount();
        } catch (Throwable $e) { return 0; }
    }
}
if ($db_remote) { session_set_save_handler(new DbSessionHandler(), true); }
$https = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") || (($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https");
session_set_cookie_params(["lifetime" => 0, "path" => "/", "secure" => $https, "httponly" => true, "samesite" => "Lax"]);
session_start();

// ---- Tables are created automatically if missing ----
function db() {
    global $admin_username, $admin_password;
    $pdo = pdo_connect();
    if (empty($_SESSION["schema_ok"])) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS users (user_id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(50) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL, role ENUM('admin','attendant') NOT NULL DEFAULT 'attendant',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS parking_slots (slot_id TINYINT PRIMARY KEY, status ENUM('Available','Occupied') NOT NULL DEFAULT 'Available',
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS gate_state (gate_id TINYINT PRIMARY KEY, status ENUM('Open','Closed') NOT NULL DEFAULT 'Closed',
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS activity_logs (log_id INT AUTO_INCREMENT PRIMARY KEY, location VARCHAR(50) NOT NULL,
            action VARCHAR(100) NOT NULL, actor VARCHAR(50) NOT NULL, logged_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(logged_at))");
        if (!$pdo->query("SELECT 1 FROM users LIMIT 1")->fetch()) {
            $pdo->prepare("INSERT INTO users (username, password_hash, role) VALUES (?,?, 'admin')")
                ->execute([$admin_username, password_hash($admin_password, PASSWORD_DEFAULT)]);
        }
        if (!$pdo->query("SELECT 1 FROM parking_slots LIMIT 1")->fetch()) {
            $pdo->exec("INSERT INTO parking_slots (slot_id, status) VALUES (1,'Occupied'),(2,'Available')");
        }
        $pdo->exec("INSERT IGNORE INTO gate_state (gate_id, status) VALUES (1,'Closed')");
        $_SESSION["schema_ok"] = true;
    }
    return $pdo;
}

// Stop with a clear message if the database cannot be reached
try { db(); } catch (Throwable $e) {
    http_response_code(500);
    error_log($e->getMessage());
    global $db_host, $db_port, $db_name, $db_remote;
    exit("<h2>Database unavailable</h2><p>Check the database settings (DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS).</p>"
        . "<p><small>Trying: " . htmlspecialchars($db_host) . ":" . (int)$db_port . " / database " . htmlspecialchars($db_name)
        . " (" . ($db_remote ? "Vercel variables found" : "Vercel variables NOT found, using local defaults") . ")</small></p>"
        . "<p><small>Details: " . htmlspecialchars($e->getMessage()) . "</small></p>");
}

// ---- Parking slots and gate ----
function getSlots()  { return db()->query("SELECT slot_id, status FROM parking_slots ORDER BY slot_id")->fetchAll(PDO::FETCH_KEY_PAIR); }
function setSlot($id, $status) { db()->prepare("UPDATE parking_slots SET status=? WHERE slot_id=?")->execute([$status, (int)$id]); }
function addSlot() {
    $id = (int)db()->query("SELECT COALESCE(MAX(slot_id),0)+1 FROM parking_slots")->fetchColumn();
    db()->prepare("INSERT INTO parking_slots (slot_id, status) VALUES (?, 'Available')")->execute([$id]);
    return $id;
}
function removeSlot($id) { db()->prepare("DELETE FROM parking_slots WHERE slot_id=?")->execute([(int)$id]); }
function getGate()   { return db()->query("SELECT status FROM gate_state WHERE gate_id=1")->fetchColumn() ?: "Closed"; }
function setGate($s) { db()->prepare("UPDATE gate_state SET status=? WHERE gate_id=1")->execute([$s]); }

// ---- Activity log (latest 50 kept) ----
function recordActivity($action, $location, $actor) {
    try {
        db()->prepare("INSERT INTO activity_logs (location, action, actor) VALUES (?,?,?)")->execute([$location, $action, $actor]);
        db()->exec("DELETE FROM activity_logs WHERE log_id NOT IN (SELECT log_id FROM (SELECT log_id FROM activity_logs ORDER BY log_id DESC LIMIT 50) t)");
    } catch (PDOException $e) {
        throw new RuntimeException("Unable to save the activity log.");
    }
}

function readActivityLogs() {
    try {
        return db()->query("SELECT DATE_FORMAT(logged_at,'%b %d, %Y %h:%i %p') AS time, location AS slot, action, actor
            FROM (SELECT * FROM activity_logs ORDER BY log_id DESC LIMIT 50) t ORDER BY log_id ASC")->fetchAll();
    } catch (PDOException $e) {
        throw new RuntimeException("Unable to read the activity log.");
    }
}

// ---- Accounts and roles (RBAC) ----
// admin: everything. attendant: gate control and parking-slot status only (plus read-only logs).
const ROLE_PERMISSIONS = [
    "admin"     => ["gate", "slot_status", "view_logs", "manage_slots", "manage_users"],
    "attendant" => ["gate", "slot_status", "view_logs"]
];

function loadUsers() {
    $users = [];
    foreach (db()->query("SELECT username, role, DATE_FORMAT(created_at,'%b %d, %Y') AS created FROM users ORDER BY role, username") as $r) {
        $users[$r["username"]] = ["role" => $r["role"], "created" => $r["created"]];
    }
    return $users;
}
function userByName($name) {
    $st = db()->prepare("SELECT username, role FROM users WHERE username=?");
    $st->execute([$name]);
    return $st->fetch() ?: null;
}
function addUser($name, $password, $role) {
    db()->prepare("INSERT INTO users (username, password_hash, role) VALUES (?,?,?)")
        ->execute([$name, password_hash($password, PASSWORD_DEFAULT), $role]);
}
function removeUser($name) { db()->prepare("DELETE FROM users WHERE username=?")->execute([$name]); }

// Hashed passwords + lockout after 5 wrong tries (60 seconds). Returns the account or false.
function verifyLogin($username, $password) {
    if (($_SESSION["lock_until"] ?? 0) > time()) return false;
    $st = db()->prepare("SELECT username, password_hash, role FROM users WHERE username=?");
    $st->execute([$username]);
    $row = $st->fetch();
    if ($row && password_verify($password, $row["password_hash"])) {
        $_SESSION["failed_logins"] = 0;
        return ["username" => $row["username"], "role" => $row["role"]];
    }
    $_SESSION["failed_logins"] = ($_SESSION["failed_logins"] ?? 0) + 1;
    if ($_SESSION["failed_logins"] >= 5) { $_SESSION["lock_until"] = time() + 60; $_SESSION["failed_logins"] = 0; }
    return false;
}

function can($permission) {
    return in_array($permission, ROLE_PERMISSIONS[$_SESSION["role"] ?? ""] ?? [], true);
}

function requireLogin() {
    $row = isset($_SESSION["username"]) ? userByName($_SESSION["username"]) : null;
    if (!isset($_SESSION["logged_in"]) || $row === null) {
        $_SESSION = [];
        header("Location: dashboard.php");
        exit;
    }
    $_SESSION["role"] = $row["role"]; // role changes and removals take effect immediately
}

function requirePermission($permission) {
    requireLogin();
    if (!can($permission)) {
        http_response_code(403);
        $_SESSION["flash"] = "You do not have permission to do that.";
        header("Location: dashboard.php");
        exit;
    }
}

// CSRF token
if (!isset($_SESSION["token"])) {
    $_SESSION["token"] = bin2hex(random_bytes(32));
}
function checkToken() {
    if (!hash_equals($_SESSION["token"], $_POST["token"] ?? "")) {
        http_response_code(400);
        exit("Invalid request. Refresh the page and try again.");
    }
}

// ESP32 gate control function
function controlGate($command) {
    global $esp32_ip, $esp32_key;
    if (!in_array($command, ["open", "close"], true)) return false;
    $url = "http://" . $esp32_ip . "/gate/" . $command . "?key=" . urlencode($esp32_key);
    $context = stream_context_create(["http" => ["timeout" => 3, "ignore_errors" => true]]);
    $response = @file_get_contents($url, false, $context);
    if ($response === false) return false;
    return strpos($http_response_header[0] ?? "", "200") !== false;
}
?>

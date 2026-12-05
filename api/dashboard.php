<?php
require __DIR__ . '/../includes/connection.php';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/footer.php';

$error = "";

if (isset($_POST["login"])) {
    if (!hash_equals($_SESSION["token"], $_POST["token"] ?? "")) {
        $error = "This sign-in request has expired. Please try again.";
    } elseif ($account = verifyLogin(strtolower(trim($_POST["username"] ?? "")), $_POST["password"] ?? "")) {
        session_regenerate_id(true);
        $_SESSION["logged_in"] = true;
        $_SESSION["username"] = $account["username"];
        $_SESSION["role"] = $account["role"];

        header("Location: dashboard.php");
        exit;
    } else {
        $error = ($_SESSION["lock_until"] ?? 0) > time() ? "Too many failed attempts. Please wait a minute and try again." : "Incorrect username or password.";
    }
}

if (!isset($_SESSION["logged_in"])) {
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#f6f8fc">
    <title>Sign in · ParkFlow</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="login-page">
    <header class="login-topbar">
        <a class="brand" href="dashboard.php">ParkFlow</a>
        <span class="login-help">Help center</span>
    </header>
    <main class="login-main">
        <div>
        <section class="login-card">
            <span class="eyebrow">PARKING OPERATIONS</span>
            <h1>Sign in to ParkFlow</h1>
            <p class="login-subtitle">Access your parking operations workspace.</p>
            <?php if ($error !== ""): ?>
                <p class="gate-message error" role="alert"><?php echo htmlspecialchars($error); ?></p>
            <?php endif; ?>
            <form method="POST" class="login-form">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($_SESSION["token"]); ?>">
                <label for="username">Username</label>
                <input id="username" type="text" name="username" placeholder="Enter your username" autocomplete="username" required autofocus>
                <label for="password">Password</label>
                <div class="pw-row">
                    <input id="password" type="password" name="password" placeholder="Enter your password" autocomplete="current-password" required>
                    <button type="button" onclick="var p=document.getElementById('password');p.type=p.type==='password'?'text':'password';this.textContent=p.type==='password'?'Show':'Hide'">Show</button>
                </div>
                <button type="submit" name="login" class="primary-button">Sign in <span aria-hidden="true">→</span></button>
            </form>
            <div class="login-trouble">Having trouble accessing your account?<br><strong>Contact your administrator</strong></div>
        </section>
        <p class="login-note">🔒 Authorized personnel only</p>
        </div>
    </main>
    <footer class="login-footer">
        <span>© <?php echo date("Y"); ?> ParkFlow Technologies. All rights reserved.</span>
        <span class="system-indicator"><i></i>System online</span>
    </footer>
</body>
</html>
<?php
    exit;
}

requireLogin();

if (isset($_POST["gate_command"])) {
    requirePermission("gate");
    checkToken();

    $command = $_POST["gate_command"];

    if (controlGate($command)) {
        $_SESSION["gate_status"] = $command === "open" ? "Open" : "Closed";
        setGate($_SESSION["gate_status"]);
        $_SESSION["gate_message"] = "Gate " . strtolower($_SESSION["gate_status"]) . " command sent successfully.";
        $_SESSION["gate_message_type"] = "success";
        try {
            recordActivity(
                "Manual gate " . strtolower($_SESSION["gate_status"]),
                "North Entrance",
                $_SESSION["username"] ?? "admin"
            );
        } catch (RuntimeException $error) {
            error_log($error->getMessage());
            $_SESSION["gate_message"] = "Gate command succeeded, but its activity could not be saved.";
            $_SESSION["gate_message_type"] = "error";
        }
    } else {
        $_SESSION["gate_message"] = "Unable to reach the ESP32. Check its Wi-Fi connection and IP address.";
        $_SESSION["gate_message_type"] = "error";
    }

    header("Location: dashboard.php#gate-control");
    exit;
}

$slots = getSlots();
$totalSlots = count($slots);
$activityLogs = readActivityLogs();
$available = count(array_filter($slots, static function ($status) {
    return $status === "Available";
}));
$occupied = $totalSlots - $available;
$occupancy = $totalSlots > 0 ? (int)round(($occupied / $totalSlots) * 100) : 0;

$currentPage = "dashboard";
$pageTitle = "Overview";

include "header.php";
?>

<?php
$isFull = $totalSlots > 0 && $available === 0;
$gateOpen = getGate() === "Open";
?>
<?php if (isset($_SESSION["flash"])): ?><p class="gate-message error" role="alert"><?php echo htmlspecialchars($_SESSION["flash"]); unset($_SESSION["flash"]); ?></p><?php endif; ?>
<section class="hero">
    <span class="eyebrow"><?php echo can("manage_users") ? "ADMIN" : "ATTENDANT"; ?> OPERATIONAL VIEW</span>
    <h1 id="hero-title"><?php echo $isFull ? "Lot A is full. Entry is paused and the entrance gate is closed until a spot becomes available." : "Monitor occupancy, manage gates, and keep operations running smoothly."; ?></h1>
    <p>Real-time visibility across Lot A, manual override controls, and clear status indicators for gate operations.</p>
</section>

<section class="panel" aria-label="Facility overview">
    <div class="panel-heading"><h2>Facility Overview</h2><span class="summary-chip live">Live Status</span></div>
    <div class="metrics-grid">
        <article class="metric-card"><div class="metric-label">Total Slots</div><p class="metric-value" id="m-total"><?php echo $totalSlots; ?></p></article>
        <article class="metric-card metric-available"><div class="metric-label">Available</div><p class="metric-value" id="m-avail"><?php echo $available; ?></p></article>
        <article class="metric-card metric-occupied"><div class="metric-label">Occupied</div><p class="metric-value" id="m-occ"><?php echo $occupied; ?></p></article>
    </div>
</section>

<h2 class="section-title">Parking Lots</h2>
<section class="panel lot-panel">
    <div class="panel-heading">
        <div><h2>Lot A</h2><p class="muted">North Entrance <span class="dot-separator">•</span> <?php echo $totalSlots; ?> Slots</p></div>
        <span id="lot-chip" class="status-pill <?php echo $isFull ? "status-red" : "status-green"; ?>"><?php echo $occupancy; ?>% Occupied</span>
    </div>
    <div class="lot-map">
        <span class="map-label">Layout Diagram</span>
        <div class="lane-label">ACCESS LANE</div>
        <div class="gate-marker" id="gate-marker" aria-label="Main gate"><?php echo $gateOpen ? "🔓" : "🔒"; ?></div>
        <div class="parking-bays" id="bays" data-can-edit="<?php echo can("slot_status") ? 1 : 0; ?>">
            <?php foreach ($slots as $number => $status): ?>
                <div class="parking-bay <?php echo strtolower($status); ?>" data-slot="<?php echo (int)$number; ?>" data-status="<?php echo htmlspecialchars($status); ?>" title="<?php echo can("slot_status") ? "Click to toggle" : htmlspecialchars($status); ?>"><span class="bay-number"><?php echo (int)$number; ?></span></div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="lot-legend">
        <span><i class="legend-square available-square"></i>Available: <b id="l-avail"><?php echo $available; ?></b></span>
        <span><i class="legend-square occupied-square"></i>Occupied: <b id="l-occ"><?php echo $occupied; ?></b></span>
        <a href="slot_status.php">Manage spaces →</a>
    </div>
    <div id="gate-control">
        <div class="gate-action-label">Gate Control</div>
        <div class="gate-buttons">
            <form method="POST" class="gate-form"><input type="hidden" name="token" value="<?php echo htmlspecialchars($_SESSION["token"]); ?>"><input type="hidden" name="gate_command" value="open"><button type="submit" class="open-btn">Open</button></form>
            <form method="POST" class="gate-form"><input type="hidden" name="token" value="<?php echo htmlspecialchars($_SESSION["token"]); ?>"><input type="hidden" name="gate_command" value="close"><button type="submit" class="close-btn">Close</button></form>
        </div>
        <span id="gate-ind" class="gate-indicator <?php echo $gateOpen ? "gate-open" : "gate-closed"; ?>"><i></i>MANUAL (<?php echo $gateOpen ? "OPEN" : "CLOSED"; ?>)</span>
        <?php if (isset($_SESSION["gate_message"])): ?>
            <p class="gate-message <?php echo htmlspecialchars($_SESSION["gate_message_type"] ?? ""); ?>" role="status"><?php echo htmlspecialchars($_SESSION["gate_message"]); ?></p>
            <?php unset($_SESSION["gate_message"], $_SESSION["gate_message_type"]); ?>
        <?php endif; ?>
    </div>
</section>

<h2 class="section-title">Logs</h2>
<section class="panel activity-panel">
    <div class="panel-heading"><h2>Recent Events</h2><a class="text-link" href="entry_logs.php">View all logs →</a></div>
    <div class="table-wrap"><table>
        <thead><tr><th>Time</th><th>Location</th><th>Activity</th><th>By</th></tr></thead>
        <tbody id="recent-body">
        <?php foreach (array_slice(array_reverse($activityLogs), 0, 5) as $log): ?>
            <tr><td class="log-time"><?php echo htmlspecialchars($log["time"]); ?></td><td><?php echo htmlspecialchars($log["slot"]); ?></td><td><?php echo htmlspecialchars($log["action"]); ?></td><td><?php echo htmlspecialchars($log["actor"] ?? ""); ?></td></tr>
        <?php endforeach; ?>
        <?php if (empty($activityLogs)): ?><tr><td colspan="4" class="empty-row">No activity recorded yet. Slot changes will appear here.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>

<?php include "footer.php"; ?>

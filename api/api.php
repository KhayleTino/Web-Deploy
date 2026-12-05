<?php
// JSON endpoint used by app.js for live updates and no-reload actions
require __DIR__ . '/../includes/connection.php';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/footer.php';
header("Content-Type: application/json");

$row = isset($_SESSION["username"]) ? userByName($_SESSION["username"]) : null;
if (!isset($_SESSION["logged_in"]) || !$row) { http_response_code(401); echo json_encode(["error" => "signed_out"]); exit; }
$_SESSION["role"] = $row["role"];

function out($data, $code = 200) { http_response_code($code); echo json_encode($data); exit; }

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["token"], $_POST["token"] ?? "")) out(["ok" => false, "message" => "Session expired. Refresh the page."], 400);
    $action = $_POST["action"] ?? "";

    if ($action === "gate") {
        if (!can("gate")) out(["ok" => false, "message" => "You do not have permission to control the gate."], 403);
        $cmd = $_POST["command"] ?? "";
        if (!controlGate($cmd)) out(["ok" => false, "message" => "Unable to reach the ESP32. Check its Wi-Fi connection and IP address."]);
        $state = $cmd === "open" ? "Open" : "Closed";
        setGate($state);
        try { recordActivity("Manual gate " . strtolower($state), "North Entrance", $_SESSION["username"]); } catch (RuntimeException $e) { error_log($e->getMessage()); }
        out(["ok" => true, "message" => "Gate " . strtolower($state) . " command sent."]);
    }

    if ($action === "slot") {
        if (!can("slot_status")) out(["ok" => false, "message" => "You do not have permission to change slot status."], 403);
        $slot = (int)($_POST["slot"] ?? 0);
        $status = $_POST["status"] ?? "";
        $slots = getSlots();
        if (!isset($slots[$slot]) || !in_array($status, ["Available", "Occupied"], true)) out(["ok" => false, "message" => "Invalid slot."], 400);
        if ($slots[$slot] !== $status) {
            setSlot($slot, $status);
            try { recordActivity($status === "Occupied" ? "Vehicle Entered" : "Vehicle Exited", "Slot " . $slot, $_SESSION["username"]); } catch (RuntimeException $e) { error_log($e->getMessage()); }
        }
        out(["ok" => true, "message" => "Slot " . $slot . " marked " . strtolower($status) . "."]);
    }
    out(["ok" => false, "message" => "Unknown action."], 400);
}

$slots = getSlots();
$total = count($slots);
$available = count(array_filter($slots, static function ($s) { return $s === "Available"; }));
$list = [];
foreach ($slots as $id => $status) $list[] = ["id" => (int)$id, "status" => $status];
out([
    "slots" => $list, "total" => $total, "available" => $available, "occupied" => $total - $available,
    "occupancy" => $total ? (int)round((($total - $available) / $total) * 100) : 0,
    "full" => $total > 0 && $available === 0,
    "gate" => getGate(), "canEdit" => can("slot_status"),
    "recent" => array_slice(array_reverse(readActivityLogs()), 0, 5)
]);

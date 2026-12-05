<?php
// ESP32 sensor calls this: POST key=...&slot=1&status=Occupied|Available
require __DIR__ . '/../includes/connection.php';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/footer.php';
header("Content-Type: application/json");

if ($_SERVER["REQUEST_METHOD"] !== "POST") { http_response_code(405); header("Allow: POST"); echo json_encode(["error" => "POST required"]); exit; }

$key = $_POST["key"] ?? "";
if (!is_string($key) || !hash_equals($esp32_key, $key)) { http_response_code(401); echo json_encode(["error" => "Unauthorized"]); exit; }

$slot = (int)($_POST["slot"] ?? 0);
$status = $_POST["status"] ?? "";
$slots = getSlots();
if (!isset($slots[$slot]) || !in_array($status, ["Available", "Occupied"], true)) { http_response_code(400); echo json_encode(["error" => "Invalid slot or status"]); exit; }

if ($slots[$slot] !== $status) {
    setSlot($slot, $status);
    try { recordActivity($status === "Occupied" ? "Vehicle Entered" : "Vehicle Exited", "Slot " . $slot, "ESP32 sensor"); }
    catch (RuntimeException $e) { error_log($e->getMessage()); }
}
echo json_encode(["ok" => true, "slot" => $slot, "status" => $status]);

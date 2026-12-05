<?php
require __DIR__ . '/../includes/connection.php';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/footer.php';

header("Content-Type: application/json");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    echo json_encode(["error" => "POST required"]);
    exit;
}

$providedKey = $_POST["key"] ?? "";
if (!is_string($providedKey) || !hash_equals($esp32_key, $providedKey)) {
    http_response_code(401);
    echo json_encode(["error" => "Unauthorized"]);
    exit;
}

if (($_POST["event"] ?? "") !== "open") {
    http_response_code(400);
    echo json_encode(["error" => "Unsupported gate event"]);
    exit;
}

try {
    recordActivity("Automatic gate open (ultrasonic sensor)", "North Entrance", "ESP32");
} catch (RuntimeException $error) {
    error_log($error->getMessage());
    http_response_code(500);
    echo json_encode(["error" => "Unable to record gate event"]);
    exit;
}

http_response_code(201);
echo json_encode(["recorded" => true]);
?>

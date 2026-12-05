
<?php
require __DIR__ . '/../includes/connection.php';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/footer.php';

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["logout"])) {

    if (!hash_equals($_SESSION["token"], $_POST["token"] ?? "")) {
        die("Invalid request.");
    }

    $_SESSION = [];
    session_destroy();

    header("Location: dashboard.php");
    exit;
}

header("Location: dashboard.php");
exit;
?>

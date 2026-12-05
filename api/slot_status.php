<?php
require __DIR__ . '/../includes/connection.php';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/footer.php';
requirePermission("slot_status");

function slotNotice($message, $type = "success") {
    $_SESSION["slot_message"] = $message;
    $_SESSION["slot_message_type"] = $type;
}
function logSafely($action, $location) {
    try { recordActivity($action, $location, $_SESSION["username"]); }
    catch (RuntimeException $e) { error_log($e->getMessage()); }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    checkToken();

    if (isset($_POST["update_slot"])) {              // admin + attendant
        $slot = (int)($_POST["slot"] ?? 0);
        $newStatus = $_POST["status"] ?? "";
        $slots = getSlots();
        if (isset($slots[$slot]) && in_array($newStatus, ["Available", "Occupied"], true) && $slots[$slot] !== $newStatus) {
            setSlot($slot, $newStatus);
            logSafely($newStatus === "Occupied" ? "Vehicle Entered" : "Vehicle Exited", "Slot " . $slot);
            slotNotice("Slot " . $slot . " updated to " . strtolower($newStatus) . ".");
        }
    } elseif (isset($_POST["add_slot"])) {           // admin only
        requirePermission("manage_slots");
        $new = addSlot();
        logSafely("Parking space added", "Slot " . $new);
        slotNotice("Parking space " . $new . " added.");
    } elseif (isset($_POST["remove_slot"])) {        // admin only
        requirePermission("manage_slots");
        $slot = (int)($_POST["slot"] ?? 0);
        $slots = getSlots();
        if (count($slots) <= 1) {
            slotNotice("At least one parking space must remain.", "error");
        } elseif (isset($slots[$slot])) {
            removeSlot($slot);
            logSafely("Parking space removed", "Slot " . $slot);
            slotNotice("Parking space " . $slot . " removed.");
        }
    }
    header("Location: slot_status.php");
    exit;
}

$slots = getSlots();
$available = count(array_filter($slots, static function ($s) { return $s === "Available"; }));
$currentPage = "slots";
$pageTitle = "Parking lots";
include "header.php";
?>

<section class="page-heading">
    <div>
        <span class="eyebrow">FACILITY MANAGEMENT</span>
        <h1>Parking spaces</h1>
        <p><?php echo can("manage_slots") ? "Update occupancy, and add or remove spaces in Lot A." : "Review and update occupancy for each space in Lot A."; ?></p>
    </div>
    <div class="head-actions">
        <span class="summary-chip"><?php echo $available; ?> of <?php echo count($slots); ?> available</span>
        <?php if (can("manage_slots")): ?>
            <form method="POST"><input type="hidden" name="token" value="<?php echo htmlspecialchars($_SESSION["token"]); ?>"><button type="submit" name="add_slot" class="primary-button">+ Add space</button></form>
        <?php endif; ?>
    </div>
</section>

<?php if (isset($_SESSION["slot_message"])): ?>
    <p class="notice <?php echo htmlspecialchars($_SESSION["slot_message_type"] ?? "success"); ?>" role="status"><?php echo htmlspecialchars($_SESSION["slot_message"]); ?></p>
    <?php unset($_SESSION["slot_message"], $_SESSION["slot_message_type"]); ?>
<?php endif; ?>

<section class="panel slots-panel">
    <div class="panel-heading">
        <div><span class="eyebrow">LOT A · NORTH ENTRANCE</span><h2>Space status</h2></div>
        <span class="muted"><?php echo count($slots); ?> total spaces</span>
    </div>
    <div class="managed-slots">
        <?php foreach ($slots as $number => $status): ?>
            <article class="managed-slot">
                <div class="managed-slot-top">
                    <span class="slot-number"><?php echo sprintf("%02d", $number); ?></span>
                    <span class="status-pill <?php echo $status === "Available" ? "status-green" : "status-red"; ?>"><i></i><?php echo htmlspecialchars($status); ?></span>
                </div>
                <div class="managed-car <?php echo strtolower($status); ?>" aria-hidden="true">▰</div>
                <h3>Parking space <?php echo (int)$number; ?></h3>
                <p><?php echo $status === "Available" ? "Open for the next vehicle" : "A vehicle is currently parked here"; ?></p>
                <form method="POST" class="slot-update-form">
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($_SESSION["token"]); ?>">
                    <input type="hidden" name="slot" value="<?php echo (int)$number; ?>">
                    <label for="status-<?php echo (int)$number; ?>">Update status</label>
                    <div class="form-action-row">
                        <select id="status-<?php echo (int)$number; ?>" name="status">
                            <option value="Available" <?php echo $status === "Available" ? "selected" : ""; ?>>Available</option>
                            <option value="Occupied" <?php echo $status === "Occupied" ? "selected" : ""; ?>>Occupied</option>
                        </select>
                        <button type="submit" name="update_slot" class="primary-button">Save</button>
                        <?php if (can("manage_slots")): ?>
                            <button type="submit" name="remove_slot" class="danger-btn" onclick="return confirm('Remove parking space <?php echo (int)$number; ?>?')">Remove</button>
                        <?php endif; ?>
                    </div>
                </form>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<section class="helper-card">
    <span class="helper-icon" aria-hidden="true">i</span>
    <p><strong>Sensor note</strong> Changes made here are manual until the ESP32 sensor is connected. Keep the space status in sync with what you see on site.</p>
</section>

<?php include "footer.php"; ?>

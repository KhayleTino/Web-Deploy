<?php
require __DIR__ . '/../includes/connection.php';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/footer.php';

requirePermission("view_logs");

$logs = array_reverse(readActivityLogs());
$slots = getSlots();
$available = count(array_filter($slots, static function ($s) { return $s === "Available"; }));
$occupied = count($slots) - $available;

function eventType($action) {
    $a = strtolower($action);
    if (strpos($a, "manual") !== false) return ["manual", "Manual override"];
    if (strpos($a, "automatic") !== false) return ["auto", "Automatic gate"];
    return ["parking", "Parking"];
}
$counts = ["parking" => 0, "auto" => 0, "manual" => 0];
foreach ($logs as $l) { $counts[eventType($l["action"])[0]]++; }

$currentPage = "logs";
$pageTitle = "Logs";
include "header.php";
?>

<section class="page-heading">
    <div>
        <span class="eyebrow">OPERATIONAL VIEW</span>
        <h1>Logs</h1>
        <p>Review parking activity, automatic gate events, and manual overrides.</p>
    </div>
</section>

<div class="facility-strip">
    <strong>Lot A</strong><span>North Entrance</span><span><?php echo count($slots); ?> spots total</span>
    <span class="strip-spacer"></span>
    <span><i class="legend-square occupied-square"></i><?php echo $occupied; ?> occupied</span>
    <span><i class="legend-square available-square"></i><?php echo $available; ?> available</span>
</div>

<section class="panel logs-panel">
    <div class="panel-heading">
        <div><h2>Activity log</h2><p class="muted">Latest <?php echo count($logs); ?> of up to 50 recorded events</p></div>
    </div>
    <div class="log-tools"><input type="search" id="log-search" placeholder="Search action, actor, or spot" aria-label="Search logs"></div>
    <div class="log-tabs" role="tablist">
        <button type="button" class="on" data-filter="all">All events <?php echo count($logs); ?></button>
        <button type="button" data-filter="parking">Parking <?php echo $counts["parking"]; ?></button>
        <button type="button" data-filter="auto">Automatic gate <?php echo $counts["auto"]; ?></button>
        <button type="button" data-filter="manual">Manual overrides <?php echo $counts["manual"]; ?></button>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Time</th><th>Event type</th><th>Action</th><th>Actor</th><th>Location</th><th>Result</th></tr></thead>
            <tbody id="log-body">
                <?php foreach ($logs as $log): [$t, $label] = eventType($log["action"]); ?>
                    <tr data-type="<?php echo $t; ?>">
                        <td class="log-time"><?php echo htmlspecialchars($log["time"]); ?></td>
                        <td><span class="event-tag <?php echo $t; ?>"><?php echo $label; ?></span></td>
                        <td><strong><?php echo htmlspecialchars($log["action"]); ?></strong></td>
                        <td><?php echo htmlspecialchars($log["actor"] ?? ""); ?></td>
                        <td><?php echo htmlspecialchars($log["slot"]); ?></td>
                        <td><span class="result-indicator">✓ Recorded</span></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($logs)): ?>
                    <tr><td colspan="6" class="empty-row">No activity recorded yet. Updates will appear here as spaces change.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
(function () {
    var rows = document.querySelectorAll("#log-body tr[data-type]"), q = document.getElementById("log-search"), f = "all";
    function apply() {
        var s = q.value.toLowerCase();
        rows.forEach(function (r) {
            r.style.display = (f === "all" || r.dataset.type === f) && r.textContent.toLowerCase().indexOf(s) !== -1 ? "" : "none";
        });
    }
    q.addEventListener("input", apply);
    document.querySelectorAll(".log-tabs button").forEach(function (b) {
        b.addEventListener("click", function () {
            document.querySelectorAll(".log-tabs button").forEach(function (x) { x.classList.remove("on"); });
            b.classList.add("on"); f = b.dataset.filter; apply();
        });
    });
})();
</script>

<?php include "footer.php"; ?>

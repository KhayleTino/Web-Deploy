(function () {
  var bays = document.getElementById("bays");
  if (!bays) return;
  var token = document.querySelector('meta[name="csrf"]').content;
  var FULL = "Lot A is full. Entry is paused and the entrance gate is closed until a spot becomes available.";
  var OK = "Monitor occupancy, manage gates, and keep operations running smoothly.";
  function $(id) { return document.getElementById(id); }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return {"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]; }); }
  function toast(msg, type) {
    var t = document.createElement("div"); t.className = "toast " + (type || ""); t.textContent = msg; t.setAttribute("role", "status");
    document.body.appendChild(t);
    setTimeout(function () { t.classList.add("out"); setTimeout(function () { t.remove(); }, 300); }, 3000);
  }
  function post(data) {
    data.token = token;
    return fetch("api.php", { method: "POST", body: new URLSearchParams(data), credentials: "same-origin" }).then(function (r) { return r.json(); });
  }
  function render(d) {
    $("m-total").textContent = d.total; $("m-avail").textContent = d.available; $("m-occ").textContent = d.occupied;
    $("l-avail").textContent = d.available; $("l-occ").textContent = d.occupied;
    $("hero-title").textContent = d.full ? FULL : OK;
    var chip = $("lot-chip"); chip.className = "status-pill " + (d.full ? "status-red" : "status-green"); chip.textContent = d.occupancy + "% Occupied";
    bays.dataset.canEdit = d.canEdit ? "1" : "0";
    bays.innerHTML = d.slots.map(function (s) {
      return '<div class="parking-bay ' + s.status.toLowerCase() + '" data-slot="' + s.id + '" data-status="' + s.status + '" title="' +
        (d.canEdit ? "Click to mark " + (s.status === "Occupied" ? "available" : "occupied") : s.status) + '"><span class="bay-number">' + s.id + "</span></div>";
    }).join("");
    var open = d.gate === "Open";
    $("gate-ind").className = "gate-indicator " + (open ? "gate-open" : "gate-closed");
    $("gate-ind").innerHTML = "<i></i>MANUAL (" + (open ? "OPEN" : "CLOSED") + ")";
    $("gate-marker").textContent = open ? "🔓" : "🔒";
    $("recent-body").innerHTML = d.recent.length ? d.recent.map(function (l) {
      return '<tr><td class="log-time">' + esc(l.time) + "</td><td>" + esc(l.slot) + "</td><td>" + esc(l.action) + "</td><td>" + esc(l.actor) + "</td></tr>";
    }).join("") : '<tr><td colspan="4" class="empty-row">No activity recorded yet. Slot changes will appear here.</td></tr>';
  }
  function refresh() {
    fetch("api.php?action=status", { credentials: "same-origin" }).then(function (r) { return r.json(); })
      .then(function (d) { if (d.error) { location.reload(); return; } render(d); }).catch(function () {});
  }
  bays.addEventListener("click", function (e) {
    var b = e.target.closest(".parking-bay");
    if (!b || bays.dataset.canEdit !== "1") return;
    post({ action: "slot", slot: b.dataset.slot, status: b.dataset.status === "Occupied" ? "Available" : "Occupied" })
      .then(function (r) { toast(r.message, r.ok ? "ok" : "err"); refresh(); });
  });
  document.querySelectorAll(".gate-form").forEach(function (f) {
    f.addEventListener("submit", function (e) {
      e.preventDefault();
      var btn = f.querySelector("button"); btn.disabled = true;
      post({ action: "gate", command: f.querySelector('[name="gate_command"]').value })
        .then(function (r) { toast(r.message, r.ok ? "ok" : "err"); refresh(); })
        .catch(function () { toast("Network error. Try again.", "err"); })
        .then(function () { btn.disabled = false; });
    });
  });
  setInterval(refresh, 4000);
})();

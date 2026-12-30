<?php
session_start();
require_once "config/db.php";
if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "driver") {
    header("Location: login.php");
    exit;
}
$userId = (int)$_SESSION["user_id"];
if (empty($_SESSION["csrf_token"])) $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
function e($value): string { return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8"); }
$stmt = $conn->prepare("SELECT d.driver_id, d.owner_id, d.assigned_bus_id, b.bus_number, u.full_name FROM drivers d INNER JOIN users u ON u.user_id = d.user_id LEFT JOIN buses b ON b.bus_id = d.assigned_bus_id AND b.owner_id = d.owner_id WHERE d.user_id = ? AND u.role = 'driver' LIMIT 1");
$stmt->execute([$userId]);
$driver = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$driver) { http_response_code(404); exit("Driver account was not found."); }
$stmt = $conn->prepare("SELECT start_location, end_location, scheduled_departure, status FROM trips WHERE driver_id = ? AND owner_id = ? AND status IN ('scheduled', 'in_progress') AND (scheduled_departure >= NOW() OR status = 'in_progress') ORDER BY scheduled_departure LIMIT 5");
$stmt->execute([(int)$driver["driver_id"], (int)$driver["owner_id"]]);
$trips = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Driver Portal - Track.LK</title><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/modules.css"></head>
<body class="module-page"><aside class="sidebar"><h2 class="logo"><img class="brand-image" src="assets/images/tracklk-logo.svg" alt="Track.LK"></h2><nav><a class="active" href="driver_portal.php">Driver portal</a><a href="logout.php">Logout</a></nav></aside>
<main class="main"><header class="topbar"><h1>Hello, <?= e($driver["full_name"]) ?></h1><a href="logout.php">Log out</a></header>
<section class="panel"><h2>Location sharing</h2><p class="muted">Your location is shared with your fleet owner only while sharing is on. Track.LK stores your latest position and replaces it when a new one arrives.</p>
<p>Assigned bus: <strong><?= e($driver["bus_number"] ?? "Not assigned") ?></strong></p>
<button class="button" type="button" id="start-sharing">Start location sharing</button>
<button class="button secondary" type="button" id="stop-sharing" disabled>Stop sharing</button>
<p id="location-message" class="muted" role="status" aria-live="polite">Sharing is off.</p>
<form id="location-form" hidden><input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>"></form>
</section>
<section class="panel"><h2>Upcoming trips</h2>
<?php if (!$trips): ?><p class="muted">No upcoming trips have been assigned.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Route</th><th>Departure</th><th>Status</th></tr></thead><tbody><?php foreach ($trips as $trip): ?><tr><td><?= e($trip["start_location"] . " → " . $trip["end_location"]) ?></td><td><?= e(date("Y-m-d H:i", strtotime($trip["scheduled_departure"]))) ?></td><td><span class="status"><?= e(ucwords(str_replace("_", " ", $trip["status"]))) ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section></main>
<script>
(() => {
    const start = document.getElementById('start-sharing');
    const stop = document.getElementById('stop-sharing');
    const message = document.getElementById('location-message');
    const token = document.querySelector('[name="csrf_token"]').value;
    let watchId = null;
    let lastSent = 0;
    let sending = false;
    async function sendLocation(position) {
        if (sending || Date.now() - lastSent < 15000) return;
        sending = true;
        try {
            const body = new URLSearchParams({
                csrf_token: token,
                latitude: String(position.coords.latitude),
                longitude: String(position.coords.longitude),
                accuracy: String(position.coords.accuracy || '')
            });
            const response = await fetch('save_location.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body,
                credentials: 'same-origin'
            });
            const data = await response.json();
            if (!response.ok || !data.ok) throw new Error(data.message || 'Location update failed.');
            lastSent = Date.now();
            message.textContent = 'Sharing is on. Last update: ' + new Date().toLocaleTimeString();
        } catch (error) {
            message.textContent = error.message || 'Could not update location.';
        } finally {
            sending = false;
        }
    }
    function onError(error) {
        const messages = {
            1: 'Location permission was not granted.',
            2: 'Your device could not determine a location.',
            3: 'Location request timed out.'
        };
        message.textContent = messages[error.code] || 'Location sharing could not start.';
        start.disabled = false;
        stop.disabled = true;
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = null;
    }
    start.addEventListener('click', () => {
        if (!navigator.geolocation) { message.textContent = 'This browser does not support location sharing.'; return; }
        start.disabled = true;
        stop.disabled = false;
        message.textContent = 'Waiting for your device location…';
        watchId = navigator.geolocation.watchPosition(sendLocation, onError, {
            enableHighAccuracy: true, maximumAge: 5000, timeout: 20000
        });
    });
    stop.addEventListener('click', () => {
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = null;
        start.disabled = false;
        stop.disabled = true;
        message.textContent = 'Sharing is off. Your last saved location remains visible to the fleet owner.';
    });
})();
</script></body></html>

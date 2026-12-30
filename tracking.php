<?php
session_start();
require_once "config/db.php";
if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "owner") {
    header("Location: login.php");
    exit;
}
$ownerId = (int)$_SESSION["user_id"];
function e($value): string { return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8"); }

$stmt = $conn->prepare("SELECT d.driver_id, u.full_name, b.bus_number, l.latitude, l.longitude, l.accuracy_m, l.updated_at FROM drivers d INNER JOIN users u ON u.user_id = d.user_id LEFT JOIN buses b ON b.bus_id = d.assigned_bus_id AND b.owner_id = d.owner_id LEFT JOIN driver_locations l ON l.driver_id = d.driver_id AND l.owner_id = d.owner_id WHERE d.owner_id = ? AND u.role = 'driver' ORDER BY (l.updated_at IS NULL), l.updated_at DESC, u.full_name");
$stmt->execute([$ownerId]);
$drivers = $stmt->fetchAll(PDO::FETCH_ASSOC);
$sharingCount = 0;
foreach ($drivers as $driver) if (!empty($driver["updated_at"]) && strtotime($driver["updated_at"]) >= time() - 900) $sharingCount++;
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>GPS Tracking - Track.LK</title><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/modules.css">
<style>
.location-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px}.location-card{padding:20px;background:rgba(30,41,59,.76);border:1px solid rgba(148,163,184,.16);border-radius:14px}.location-card h3{margin:0 0 7px;color:#fff}.location-card p{margin:8px 0;color:#cbd5e1;overflow-wrap:anywhere}.location-card .muted{font-size:13px}.location-card .map-link{display:inline-block;margin-top:9px;padding:9px 12px;border-radius:8px;background:#2563eb;color:#fff;text-decoration:none}.live-dot{display:inline-block;width:8px;height:8px;margin-right:7px;border-radius:50%;background:#64748b}.live-dot.fresh{background:#34d399;box-shadow:0 0 10px #34d399}
</style></head>
<body class="module-page"><aside class="sidebar"><h2 class="logo"><img class="brand-image" src="assets/images/tracklk-logo.svg" alt="Track.LK"></h2><nav>
<a href="dashboard.php">Dashboard</a><a href="buses.php">Manage Buses</a><a href="drivers.php">Manage Drivers</a><a href="trips.php">Trip Management</a><a class="active" href="tracking.php">GPS Tracking</a><a href="maintenance.php">Maintenance</a><a href="reports.php">Reports</a><a href="logout.php">Logout</a>
</nav></aside><main class="main">
<header class="topbar"><h1>GPS Tracking</h1><a href="dashboard.php">Back to dashboard</a></header>
<section class="metrics"><div class="metric"><span>Drivers in fleet</span><strong><?= count($drivers) ?></strong></div><div class="metric"><span>Updated in the last 15 minutes</span><strong><?= $sharingCount ?></strong></div></section>
<section class="panel"><h2>Latest driver locations</h2><p class="muted">A driver must sign in and choose “Start location sharing” on their device. Only the latest position is stored.</p>
<div class="location-grid">
<?php foreach ($drivers as $driver):
    $fresh = !empty($driver["updated_at"]) && strtotime($driver["updated_at"]) >= time() - 900;
?>
<article class="location-card"><h3><span class="live-dot <?= $fresh ? "fresh" : "" ?>"></span><?= e($driver["full_name"]) ?></h3>
<p>Bus: <?= e($driver["bus_number"] ?? "Not assigned") ?></p>
<?php if ($driver["updated_at"]): ?>
<p>Latitude: <?= e($driver["latitude"]) ?><br>Longitude: <?= e($driver["longitude"]) ?></p>
<p class="muted">Last update: <?= e(date("Y-m-d H:i:s", strtotime($driver["updated_at"]))) ?><?= $fresh ? " · Recent" : " · Older than 15 minutes" ?></p>
<?php $lat = (float)$driver["latitude"]; $lon = (float)$driver["longitude"]; ?>
<a class="map-link" href="https://www.openstreetmap.org/?mlat=<?= rawurlencode((string)$lat) ?>&amp;mlon=<?= rawurlencode((string)$lon) ?>#map=15/<?= rawurlencode((string)$lat) ?>/<?= rawurlencode((string)$lon) ?>" target="_blank" rel="noopener noreferrer">Open map</a>
<?php else: ?><p class="muted">No location shared yet.</p><?php endif; ?></article>
<?php endforeach; ?>
<?php if (!$drivers): ?><p class="muted">Add a driver to your fleet to start using tracking.</p><?php endif; ?>
</div></section>
</main><script>setTimeout(() => window.location.reload(), 30000);</script></body></html>

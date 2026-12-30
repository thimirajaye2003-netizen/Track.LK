<?php
session_start();
require_once "config/db.php";
if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "owner") {
    header("Location: login.php");
    exit;
}
$ownerId = (int)$_SESSION["user_id"];
function e($value): string { return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8"); }
function isValidReportDate(string $value): bool {
    $date = DateTime::createFromFormat("!Y-m-d", $value);
    return $date && $date->format("Y-m-d") === $value;
}
$today = date("Y-m-d");
$firstOfMonth = date("Y-m-01");
$startDate = $_GET["start"] ?? $firstOfMonth;
$endDate = $_GET["end"] ?? $today;
if (!is_string($startDate) || !isValidReportDate($startDate)) $startDate = $firstOfMonth;
if (!is_string($endDate) || !isValidReportDate($endDate)) $endDate = $today;
if ($startDate > $endDate) [$startDate, $endDate] = [$endDate, $startDate];
$endExclusive = date("Y-m-d", strtotime($endDate . " +1 day"));

$stmt = $conn->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(status = 'completed'), 0) AS completed, COALESCE(SUM(status = 'in_progress'), 0) AS in_progress, COALESCE(SUM(status = 'cancelled'), 0) AS cancelled, COALESCE(SUM(fare_amount), 0) AS revenue FROM trips WHERE owner_id = ? AND scheduled_departure >= ? AND scheduled_departure < ?");
$stmt->execute([$ownerId, $startDate, $endExclusive]);
$tripSummary = $stmt->fetch(PDO::FETCH_ASSOC) ?: ["total" => 0, "completed" => 0, "in_progress" => 0, "cancelled" => 0, "revenue" => 0];
$stmt = $conn->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(cost), 0) AS total_cost, COALESCE(SUM(status = 'completed'), 0) AS completed FROM maintenance_records WHERE owner_id = ? AND service_date >= ? AND service_date < ?");
$stmt->execute([$ownerId, $startDate, $endExclusive]);
$maintenanceSummary = $stmt->fetch(PDO::FETCH_ASSOC) ?: ["total" => 0, "total_cost" => 0, "completed" => 0];
$stmt = $conn->prepare("SELECT b.bus_number, COALESCE(t.trip_count, 0) AS trip_count, COALESCE(t.revenue, 0) AS revenue, COALESCE(m.maintenance_cost, 0) AS maintenance_cost FROM buses b LEFT JOIN (SELECT owner_id, bus_id, COUNT(*) AS trip_count, SUM(fare_amount) AS revenue FROM trips WHERE owner_id = ? AND scheduled_departure >= ? AND scheduled_departure < ? GROUP BY owner_id, bus_id) t ON t.owner_id = b.owner_id AND t.bus_id = b.bus_id LEFT JOIN (SELECT owner_id, bus_id, SUM(cost) AS maintenance_cost FROM maintenance_records WHERE owner_id = ? AND service_date >= ? AND service_date < ? GROUP BY owner_id, bus_id) m ON m.owner_id = b.owner_id AND m.bus_id = b.bus_id WHERE b.owner_id = ? ORDER BY trip_count DESC, b.bus_number");
$stmt->execute([$ownerId, $startDate, $endExclusive, $ownerId, $startDate, $endExclusive, $ownerId]);
$busSummary = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Reports - Track.LK</title><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/modules.css"></head>
<body class="module-page"><aside class="sidebar"><h2 class="logo"><img class="brand-image" src="assets/images/tracklk-logo.svg" alt="Track.LK"></h2><nav>
<a href="dashboard.php">Dashboard</a><a href="buses.php">Manage Buses</a><a href="drivers.php">Manage Drivers</a><a href="trips.php">Trip Management</a><a href="tracking.php">GPS Tracking</a><a href="maintenance.php">Maintenance</a><a class="active" href="reports.php">Reports</a><a href="logout.php">Logout</a>
</nav></aside><main class="main">
<header class="topbar"><h1>Fleet Reports</h1><a href="dashboard.php">Back to dashboard</a></header>
<section class="panel"><h2>Report period</h2><form method="get" class="form-grid"><div class="field"><label for="start">From</label><input type="date" id="start" name="start" value="<?= e($startDate) ?>" required></div><div class="field"><label for="end">To</label><input type="date" id="end" name="end" value="<?= e($endDate) ?>" required></div><div class="field full-width"><button class="button" type="submit">Update report</button></div></form></section>
<section class="metrics">
<div class="metric"><span>Trips</span><strong><?= (int)$tripSummary["total"] ?></strong></div>
<div class="metric"><span>Completed trips</span><strong><?= (int)$tripSummary["completed"] ?></strong></div>
<div class="metric"><span>In progress</span><strong><?= (int)$tripSummary["in_progress"] ?></strong></div>
<div class="metric"><span>Cancelled trips</span><strong><?= (int)$tripSummary["cancelled"] ?></strong></div>
<div class="metric"><span>Trip fares (LKR)</span><strong><?= e(number_format((float)$tripSummary["revenue"], 2)) ?></strong></div>
<div class="metric"><span>Maintenance records</span><strong><?= (int)$maintenanceSummary["total"] ?></strong></div>
<div class="metric"><span>Maintenance cost</span><strong><?= e(number_format((float)$maintenanceSummary["total_cost"], 2)) ?></strong></div>
</section>
<section class="panel"><h2>Summary by bus</h2><p class="muted">Trip fares and recorded maintenance cost from <?= e($startDate) ?> through <?= e($endDate) ?> (LKR).</p><div class="table-wrap"><table><thead><tr><th>Bus</th><th>Trips</th><th>Trip fares</th><th>Maintenance cost</th></tr></thead><tbody>
<?php foreach ($busSummary as $bus): ?><tr><td><?= e($bus["bus_number"]) ?></td><td><?= (int)$bus["trip_count"] ?></td><td><?= e(number_format((float)$bus["revenue"], 2)) ?></td><td><?= e(number_format((float)$bus["maintenance_cost"], 2)) ?></td></tr><?php endforeach; ?>
<?php if (!$busSummary): ?><tr><td colspan="4" class="muted">No buses have been added yet.</td></tr><?php endif; ?>
</tbody></table></div></section>
</main></body></html>

<?php
session_start();
require_once "config/db.php";

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "owner") {
    header("Location: login.php");
    exit;
}

$ownerId = (int)$_SESSION["user_id"];
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function e($value): string {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}
function postText(string $key): string {
    $value = $_POST[$key] ?? "";
    return is_string($value) ? trim($value) : "";
}
function validDateTime(string $value): bool {
    $date = DateTime::createFromFormat("!Y-m-d H:i:s", $value);
    $issues = DateTime::getLastErrors();
    return $date !== false && ($issues === false || ($issues["warning_count"] === 0 && $issues["error_count"] === 0));
}

$error = "";
$success = $_SESSION["trip_success"] ?? "";
unset($_SESSION["trip_success"]);
$allowedStatuses = ["scheduled", "in_progress", "completed", "cancelled"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";
    $action = postText("action");
    if (!is_string($token) || !hash_equals($_SESSION["csrf_token"], $token)) {
        $error = "The form expired. Refresh the page and try again.";
    } elseif ($action === "delete") {
        $tripId = filter_input(INPUT_POST, "trip_id", FILTER_VALIDATE_INT);
        if (!$tripId || $tripId < 1) {
            $error = "Invalid trip.";
        } else {
            $stmt = $conn->prepare("DELETE FROM trips WHERE trip_id = ? AND owner_id = ?");
            $stmt->execute([$tripId, $ownerId]);
            $_SESSION["trip_success"] = $stmt->rowCount() ? "Trip deleted." : "Trip not found.";
            header("Location: trips.php");
            exit;
        }
    } elseif (in_array($action, ["create", "update"], true)) {
        $tripId = filter_var($_POST["trip_id"] ?? 0, FILTER_VALIDATE_INT);
        $busId = filter_var($_POST["bus_id"] ?? 0, FILTER_VALIDATE_INT);
        $driverId = filter_var($_POST["driver_id"] ?? 0, FILTER_VALIDATE_INT);
        $start = postText("start_location");
        $end = postText("end_location");
        $departureInput = postText("scheduled_departure");
        $arrivalInput = postText("scheduled_arrival");
        $status = postText("status") ?: "scheduled";
        $fareText = postText("fare_amount") ?: "0";
        $notes = postText("notes");
        $departure = str_replace("T", " ", $departureInput);
        $arrival = $arrivalInput === "" ? null : str_replace("T", " ", $arrivalInput);
        if (strlen($departure) === 16) $departure .= ":00";
        if ($arrival !== null && strlen($arrival) === 16) $arrival .= ":00";

        if (!$busId || $busId < 1 || !$driverId || $driverId < 1) {
            $error = "Choose a bus and a driver.";
        } elseif ($start === "" || $end === "" || strlen($start) > 150 || strlen($end) > 150) {
            $error = "Enter start and destination locations (up to 150 characters).";
        } elseif (!validDateTime($departure) || ($arrival !== null && !validDateTime($arrival))) {
            $error = "Enter valid departure and arrival times.";
        } elseif ($arrival !== null && strtotime($arrival) < strtotime($departure)) {
            $error = "Arrival time must be after departure time.";
        } elseif (!in_array($status, $allowedStatuses, true) || strlen($notes) > 1000) {
            $error = "Check the trip status and notes.";
        } elseif (!is_numeric($fareText) || (float)$fareText < 0 || (float)$fareText > 9999999999.99) {
            $error = "Enter a valid non-negative fare in LKR.";
        } else {
            $stmt = $conn->prepare("SELECT bus_id FROM buses WHERE bus_id = ? AND owner_id = ?");
            $stmt->execute([$busId, $ownerId]);
            $busExists = (bool)$stmt->fetchColumn();
            $stmt = $conn->prepare("SELECT driver_id FROM drivers WHERE driver_id = ? AND owner_id = ? AND (assigned_bus_id IS NULL OR assigned_bus_id = ?)");
            $stmt->execute([$driverId, $ownerId, $busId]);
            $driverExists = (bool)$stmt->fetchColumn();
            if (!$busExists || !$driverExists) {
                $error = "That bus or driver does not belong to your fleet, or the driver is assigned to another bus.";
            } elseif ($action === "update" && (!$tripId || $tripId < 1)) {
                $error = "Invalid trip.";
            } else {
                if ($action === "create") {
                    $stmt = $conn->prepare("INSERT INTO trips (owner_id, bus_id, driver_id, start_location, end_location, scheduled_departure, scheduled_arrival, status, fare_amount, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$ownerId, $busId, $driverId, $start, $end, $departure, $arrival, $status, number_format((float)$fareText, 2, ".", ""), $notes]);
                    $_SESSION["trip_success"] = "Trip created.";
                } else {
                    $stmt = $conn->prepare("UPDATE trips SET bus_id = ?, driver_id = ?, start_location = ?, end_location = ?, scheduled_departure = ?, scheduled_arrival = ?, status = ?, fare_amount = ?, notes = ? WHERE trip_id = ? AND owner_id = ?");
                    $stmt->execute([$busId, $driverId, $start, $end, $departure, $arrival, $status, number_format((float)$fareText, 2, ".", ""), $notes, $tripId, $ownerId]);
                    $_SESSION["trip_success"] = "Trip updated.";
                }
                header("Location: trips.php");
                exit;
            }
        }
    } else {
        $error = "Unknown request.";
    }
}

$stmt = $conn->prepare("SELECT bus_id, bus_number, bus_model FROM buses WHERE owner_id = ? ORDER BY bus_number");
$stmt->execute([$ownerId]);
$buses = $stmt->fetchAll(PDO::FETCH_ASSOC);
$stmt = $conn->prepare("SELECT d.driver_id, u.full_name, d.assigned_bus_id FROM drivers d INNER JOIN users u ON u.user_id = d.user_id WHERE d.owner_id = ? AND u.role = 'driver' ORDER BY u.full_name");
$stmt->execute([$ownerId]);
$drivers = $stmt->fetchAll(PDO::FETCH_ASSOC);
$editTrip = null;
$editId = filter_input(INPUT_GET, "edit", FILTER_VALIDATE_INT);
if ($editId && $editId > 0) {
    $stmt = $conn->prepare("SELECT * FROM trips WHERE trip_id = ? AND owner_id = ?");
    $stmt->execute([$editId, $ownerId]);
    $editTrip = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
$stmt = $conn->prepare("SELECT t.*, b.bus_number, u.full_name FROM trips t LEFT JOIN buses b ON b.bus_id = t.bus_id AND b.owner_id = t.owner_id LEFT JOIN drivers d ON d.driver_id = t.driver_id AND d.owner_id = t.owner_id LEFT JOIN users u ON u.user_id = d.user_id WHERE t.owner_id = ? ORDER BY t.scheduled_departure DESC");
$stmt->execute([$ownerId]);
$trips = $stmt->fetchAll(PDO::FETCH_ASSOC);
$stmt = $conn->prepare("SELECT status, COUNT(*) AS amount FROM trips WHERE owner_id = ? GROUP BY status");
$stmt->execute([$ownerId]);
$counts = array_fill_keys($allowedStatuses, 0);
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $counts[$row["status"]] = (int)$row["amount"];

function localDateTime($value): string {
    if (!$value) return "";
    return date("Y-m-d\\TH:i", strtotime($value));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trip Management - Track.LK</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/modules.css">
</head>
<body class="module-page">
<aside class="sidebar">
    <h2 class="logo"><img class="brand-image" src="assets/images/tracklk-logo.svg" alt="Track.LK"></h2>
    <nav>
        <a href="dashboard.php">Dashboard</a><a href="buses.php">Manage Buses</a><a href="drivers.php">Manage Drivers</a>
        <a class="active" href="trips.php">Trip Management</a><a href="tracking.php">GPS Tracking</a>
        <a href="maintenance.php">Maintenance</a><a href="reports.php">Reports</a><a href="logout.php">Logout</a>
    </nav>
</aside>
<main class="main">
    <header class="topbar"><h1>Trip Management</h1><a href="dashboard.php">Back to dashboard</a></header>
    <?php if ($success): ?><div class="message"><?= e($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="message error"><?= e($error) ?></div><?php endif; ?>
    <section class="metrics">
        <div class="metric"><span>Scheduled</span><strong><?= $counts["scheduled"] ?></strong></div>
        <div class="metric"><span>In progress</span><strong><?= $counts["in_progress"] ?></strong></div>
        <div class="metric"><span>Completed</span><strong><?= $counts["completed"] ?></strong></div>
        <div class="metric"><span>Cancelled</span><strong><?= $counts["cancelled"] ?></strong></div>
    </section>
    <section class="panel" id="trip-form">
        <h2><?= $editTrip ? "Edit trip" : "Schedule a trip" ?></h2>
        <?php if (!$buses || !$drivers): ?>
            <p class="muted">Add at least one bus and one driver before scheduling a trip.</p>
        <?php else: ?>
        <form method="post" action="trips.php<?= $editTrip ? "?edit=" . (int)$editTrip["trip_id"] : "" ?>">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>">
            <input type="hidden" name="action" value="<?= $editTrip ? "update" : "create" ?>">
            <?php if ($editTrip): ?><input type="hidden" name="trip_id" value="<?= (int)$editTrip["trip_id"] ?>"><?php endif; ?>
            <div class="form-grid">
                <div class="field"><label for="bus_id">Bus</label><select id="bus_id" name="bus_id" required>
                    <option value="">Select a bus</option><?php foreach ($buses as $bus): ?><option value="<?= (int)$bus["bus_id"] ?>" <?= (string)($editTrip["bus_id"] ?? "") === (string)$bus["bus_id"] ? "selected" : "" ?>><?= e($bus["bus_number"] . " — " . $bus["bus_model"]) ?></option><?php endforeach; ?>
                </select></div>
                <div class="field"><label for="driver_id">Driver</label><select id="driver_id" name="driver_id" required><option value="">Select a driver</option>
                    <?php foreach ($drivers as $driver): ?><option value="<?= (int)$driver["driver_id"] ?>" <?= (string)($editTrip["driver_id"] ?? "") === (string)$driver["driver_id"] ? "selected" : "" ?>><?= e($driver["full_name"]) ?><?= $driver["assigned_bus_id"] ? " (assigned bus)" : "" ?></option><?php endforeach; ?>
                </select></div>
                <div class="field"><label for="start_location">Starting point</label><input id="start_location" name="start_location" maxlength="150" required value="<?= e($editTrip["start_location"] ?? "") ?>"></div>
                <div class="field"><label for="end_location">Destination</label><input id="end_location" name="end_location" maxlength="150" required value="<?= e($editTrip["end_location"] ?? "") ?>"></div>
                <div class="field"><label for="scheduled_departure">Departure</label><input type="datetime-local" id="scheduled_departure" name="scheduled_departure" required value="<?= e(localDateTime($editTrip["scheduled_departure"] ?? "")) ?>"></div>
                <div class="field"><label for="scheduled_arrival">Expected arrival (optional)</label><input type="datetime-local" id="scheduled_arrival" name="scheduled_arrival" value="<?= e(localDateTime($editTrip["scheduled_arrival"] ?? "")) ?>"></div>
                <div class="field"><label for="status">Status</label><select id="status" name="status"><?php foreach ($allowedStatuses as $item): ?><option value="<?= e($item) ?>" <?= ($editTrip["status"] ?? "scheduled") === $item ? "selected" : "" ?>><?= e(ucwords(str_replace("_", " ", $item))) ?></option><?php endforeach; ?></select></div>
                <div class="field"><label for="fare_amount">Fare (LKR)</label><input type="number" id="fare_amount" name="fare_amount" min="0" step="0.01" value="<?= e($editTrip["fare_amount"] ?? "0.00") ?>"></div>
                <div class="field full-width"><label for="notes">Notes (optional)</label><textarea id="notes" name="notes" maxlength="1000"><?= e($editTrip["notes"] ?? "") ?></textarea></div>
            </div>
            <button class="button" type="submit"><?= $editTrip ? "Save trip" : "Create trip" ?></button>
            <?php if ($editTrip): ?> <a class="button secondary" href="trips.php">Cancel</a><?php endif; ?>
        </form>
        <?php endif; ?>
    </section>
    <section class="panel"><h2>Trips</h2><div class="table-wrap"><table>
        <thead><tr><th>Route</th><th>Departure</th><th>Bus</th><th>Driver</th><th>Fare (LKR)</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody><?php foreach ($trips as $trip): ?><tr>
            <td><?= e($trip["start_location"] . " → " . $trip["end_location"]) ?></td>
            <td><?= e(date("Y-m-d H:i", strtotime($trip["scheduled_departure"]))) ?></td>
            <td><?= e($trip["bus_number"] ?? "Unknown") ?></td><td><?= e($trip["full_name"] ?? "Unknown") ?></td>
            <td><?= e(number_format((float)$trip["fare_amount"], 2)) ?></td><td><span class="status"><?= e(ucwords(str_replace("_", " ", $trip["status"]))) ?></span></td>
            <td><a class="button secondary" href="trips.php?edit=<?= (int)$trip["trip_id"] ?>#trip-form">Edit</a>
                <form class="inline-form" method="post" action="trips.php" onsubmit="return confirm('Delete this trip?');">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="trip_id" value="<?= (int)$trip["trip_id"] ?>"><button class="button danger" type="submit">Delete</button>
                </form></td>
        </tr><?php endforeach; ?>
        <?php if (!$trips): ?><tr><td colspan="7" class="muted">No trips yet. Schedule the first trip above.</td></tr><?php endif; ?></tbody>
    </table></div></section>
</main>
</body>
</html>

<?php
session_start();
require_once "config/db.php";

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "owner") {
    header("Location: login.php");
    exit;
}
$ownerId = (int)$_SESSION["user_id"];
if (empty($_SESSION["csrf_token"])) $_SESSION["csrf_token"] = bin2hex(random_bytes(32));

function e($value): string { return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8"); }
function postText(string $key): string { $value = $_POST[$key] ?? ""; return is_string($value) ? trim($value) : ""; }
function validDate(string $value): bool {
    $date = DateTime::createFromFormat("!Y-m-d", $value);
    return $date && $date->format("Y-m-d") === $value;
}

$error = "";
$success = $_SESSION["maintenance_success"] ?? "";
unset($_SESSION["maintenance_success"]);
$types = ["service", "repair", "inspection", "other"];
$statuses = ["planned", "in_progress", "completed"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";
    $action = postText("action");
    if (!is_string($token) || !hash_equals($_SESSION["csrf_token"], $token)) {
        $error = "The form expired. Refresh the page and try again.";
    } elseif ($action === "delete") {
        $recordId = filter_var($_POST["maintenance_id"] ?? 0, FILTER_VALIDATE_INT);
        if (!$recordId || $recordId < 1) $error = "Invalid maintenance record.";
        else {
            $stmt = $conn->prepare("DELETE FROM maintenance_records WHERE maintenance_id = ? AND owner_id = ?");
            $stmt->execute([$recordId, $ownerId]);
            $_SESSION["maintenance_success"] = $stmt->rowCount() ? "Maintenance record deleted." : "Record not found.";
            header("Location: maintenance.php");
            exit;
        }
    } elseif (in_array($action, ["create", "update"], true)) {
        $recordId = filter_var($_POST["maintenance_id"] ?? 0, FILTER_VALIDATE_INT);
        $busId = filter_var($_POST["bus_id"] ?? 0, FILTER_VALIDATE_INT);
        $type = postText("service_type");
        $description = postText("description");
        $serviceDate = postText("service_date");
        $nextDueDate = postText("next_due_date");
        $costText = postText("cost") ?: "0";
        $status = postText("status") ?: "planned";
        if (!$busId || $busId < 1) $error = "Choose a bus.";
        elseif (!in_array($type, $types, true) || !in_array($status, $statuses, true)) $error = "Choose valid service and status values.";
        elseif ($description === "" || strlen($description) > 1000) $error = "Enter a description up to 1000 characters.";
        elseif (!validDate($serviceDate) || ($nextDueDate !== "" && !validDate($nextDueDate))) $error = "Enter valid service and due dates.";
        elseif ($nextDueDate !== "" && $nextDueDate < $serviceDate) $error = "The next due date must be on or after the service date.";
        elseif (!is_numeric($costText) || (float)$costText < 0 || (float)$costText > 9999999999.99) $error = "Enter a valid non-negative cost.";
        else {
            $stmt = $conn->prepare("SELECT bus_id FROM buses WHERE bus_id = ? AND owner_id = ?");
            $stmt->execute([$busId, $ownerId]);
            if (!$stmt->fetchColumn()) $error = "That bus does not belong to your fleet.";
            elseif ($action === "update" && (!$recordId || $recordId < 1)) $error = "Invalid maintenance record.";
            else {
                $nextDue = $nextDueDate === "" ? null : $nextDueDate;
                $cost = number_format((float)$costText, 2, ".", "");
                if ($action === "create") {
                    $stmt = $conn->prepare("INSERT INTO maintenance_records (owner_id, bus_id, service_type, description, service_date, next_due_date, cost, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$ownerId, $busId, $type, $description, $serviceDate, $nextDue, $cost, $status]);
                    $_SESSION["maintenance_success"] = "Maintenance record added.";
                } else {
                    $stmt = $conn->prepare("UPDATE maintenance_records SET bus_id = ?, service_type = ?, description = ?, service_date = ?, next_due_date = ?, cost = ?, status = ? WHERE maintenance_id = ? AND owner_id = ?");
                    $stmt->execute([$busId, $type, $description, $serviceDate, $nextDue, $cost, $status, $recordId, $ownerId]);
                    $_SESSION["maintenance_success"] = "Maintenance record updated.";
                }
                header("Location: maintenance.php");
                exit;
            }
        }
    } else $error = "Unknown request.";
}

$stmt = $conn->prepare("SELECT bus_id, bus_number, bus_model FROM buses WHERE owner_id = ? ORDER BY bus_number");
$stmt->execute([$ownerId]);
$buses = $stmt->fetchAll(PDO::FETCH_ASSOC);
$editRecord = null;
$editId = filter_input(INPUT_GET, "edit", FILTER_VALIDATE_INT);
if ($editId && $editId > 0) {
    $stmt = $conn->prepare("SELECT * FROM maintenance_records WHERE maintenance_id = ? AND owner_id = ?");
    $stmt->execute([$editId, $ownerId]);
    $editRecord = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
$stmt = $conn->prepare("SELECT m.*, b.bus_number FROM maintenance_records m LEFT JOIN buses b ON b.bus_id = m.bus_id AND b.owner_id = m.owner_id WHERE m.owner_id = ? ORDER BY m.service_date DESC, m.maintenance_id DESC");
$stmt->execute([$ownerId]);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);
$stmt = $conn->prepare("SELECT COUNT(*) AS total, SUM(status <> 'completed') AS open_count, COALESCE(SUM(cost), 0) AS total_cost FROM maintenance_records WHERE owner_id = ?");
$stmt->execute([$ownerId]);
$summary = $stmt->fetch(PDO::FETCH_ASSOC) ?: ["total" => 0, "open_count" => 0, "total_cost" => 0];
$stmt = $conn->prepare("SELECT COUNT(*) FROM maintenance_records WHERE owner_id = ? AND next_due_date IS NOT NULL AND next_due_date <= CURDATE() AND status <> 'completed'");
$stmt->execute([$ownerId]);
$dueCount = (int)$stmt->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Maintenance - Track.LK</title>
    <link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/modules.css">
</head>
<body class="module-page">
<aside class="sidebar"><h2 class="logo"><img class="brand-image" src="assets/images/tracklk-logo.svg" alt="Track.LK"></h2><nav>
    <a href="dashboard.php">Dashboard</a><a href="buses.php">Manage Buses</a><a href="drivers.php">Manage Drivers</a>
    <a href="trips.php">Trip Management</a><a href="tracking.php">GPS Tracking</a><a class="active" href="maintenance.php">Maintenance</a>
    <a href="reports.php">Reports</a><a href="logout.php">Logout</a>
</nav></aside>
<main class="main">
    <header class="topbar"><h1>Bus Maintenance</h1><a href="dashboard.php">Back to dashboard</a></header>
    <?php if ($success): ?><div class="message"><?= e($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="message error"><?= e($error) ?></div><?php endif; ?>
    <section class="metrics">
        <div class="metric"><span>All records</span><strong><?= (int)$summary["total"] ?></strong></div>
        <div class="metric"><span>Open work</span><strong><?= (int)$summary["open_count"] ?></strong></div>
        <div class="metric"><span>Due or overdue</span><strong><?= $dueCount ?></strong></div>
        <div class="metric"><span>Total recorded cost</span><strong><?= e(number_format((float)$summary["total_cost"], 2)) ?></strong></div>
    </section>
    <section class="panel" id="maintenance-form"><h2><?= $editRecord ? "Edit maintenance" : "Add maintenance record" ?></h2>
        <?php if (!$buses): ?><p class="muted">Add a bus before recording maintenance.</p><?php else: ?>
        <form method="post" action="maintenance.php<?= $editRecord ? "?edit=" . (int)$editRecord["maintenance_id"] : "" ?>">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>"><input type="hidden" name="action" value="<?= $editRecord ? "update" : "create" ?>">
            <?php if ($editRecord): ?><input type="hidden" name="maintenance_id" value="<?= (int)$editRecord["maintenance_id"] ?>"><?php endif; ?>
            <div class="form-grid">
                <div class="field"><label for="bus_id">Bus</label><select id="bus_id" name="bus_id" required><option value="">Select a bus</option><?php foreach ($buses as $bus): ?><option value="<?= (int)$bus["bus_id"] ?>" <?= (string)($editRecord["bus_id"] ?? "") === (string)$bus["bus_id"] ? "selected" : "" ?>><?= e($bus["bus_number"] . " — " . $bus["bus_model"]) ?></option><?php endforeach; ?></select></div>
                <div class="field"><label for="service_type">Type</label><select id="service_type" name="service_type"><?php foreach ($types as $type): ?><option value="<?= e($type) ?>" <?= ($editRecord["service_type"] ?? "service") === $type ? "selected" : "" ?>><?= e(ucfirst($type)) ?></option><?php endforeach; ?></select></div>
                <div class="field"><label for="service_date">Service date</label><input type="date" id="service_date" name="service_date" required value="<?= e($editRecord["service_date"] ?? date("Y-m-d")) ?>"></div>
                <div class="field"><label for="next_due_date">Next due date (optional)</label><input type="date" id="next_due_date" name="next_due_date" value="<?= e($editRecord["next_due_date"] ?? "") ?>"></div>
                <div class="field"><label for="cost">Cost</label><input type="number" id="cost" name="cost" min="0" step="0.01" value="<?= e($editRecord["cost"] ?? "0.00") ?>" required></div>
                <div class="field"><label for="status">Status</label><select id="status" name="status"><?php foreach ($statuses as $status): ?><option value="<?= e($status) ?>" <?= ($editRecord["status"] ?? "planned") === $status ? "selected" : "" ?>><?= e(ucwords(str_replace("_", " ", $status))) ?></option><?php endforeach; ?></select></div>
                <div class="field full-width"><label for="description">Description</label><textarea id="description" name="description" maxlength="1000" required><?= e($editRecord["description"] ?? "") ?></textarea></div>
            </div>
            <button class="button" type="submit"><?= $editRecord ? "Save record" : "Add record" ?></button><?php if ($editRecord): ?> <a class="button secondary" href="maintenance.php">Cancel</a><?php endif; ?>
        </form><?php endif; ?>
    </section>
    <section class="panel"><h2>Maintenance history</h2><div class="table-wrap"><table>
        <thead><tr><th>Bus</th><th>Type</th><th>Description</th><th>Service date</th><th>Next due</th><th>Cost</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody><?php foreach ($records as $record): ?><tr>
            <td><?= e($record["bus_number"] ?? "Unknown") ?></td><td><?= e(ucfirst($record["service_type"])) ?></td><td><?= e($record["description"]) ?></td>
            <td><?= e($record["service_date"]) ?></td><td><?= e($record["next_due_date"] ?: "—") ?></td><td><?= e(number_format((float)$record["cost"], 2)) ?></td><td><span class="status"><?= e(ucwords(str_replace("_", " ", $record["status"]))) ?></span></td>
            <td><a class="button secondary" href="maintenance.php?edit=<?= (int)$record["maintenance_id"] ?>#maintenance-form">Edit</a>
                <form class="inline-form" method="post" onsubmit="return confirm('Delete this maintenance record?');"><input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_token"]) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="maintenance_id" value="<?= (int)$record["maintenance_id"] ?>"><button class="button danger" type="submit">Delete</button></form></td>
        </tr><?php endforeach; ?><?php if (!$records): ?><tr><td colspan="8" class="muted">No maintenance records yet.</td></tr><?php endif; ?></tbody>
    </table></div></section>
</main></body></html>

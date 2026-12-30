
<?php
session_start();
require_once "config/db.php";

// Check owner login
if (!isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "owner") {
    header("Location: login.php");
    exit;
}

$ownerId = $_SESSION["user_id"];
$error = "";

// Get driver ID
$driverId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$driverId || $driverId <= 0) {
    header("Location: drivers.php");
    exit;
}

// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Escape output
function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// Get driver information
$stmt = $conn->prepare(
    "SELECT d.driver_id, d.license_number,
            d.assigned_bus_id, u.full_name, b.bus_number
     FROM drivers d
     INNER JOIN users u ON d.user_id = u.user_id
     LEFT JOIN buses b ON d.assigned_bus_id = b.bus_id
        AND b.owner_id = d.owner_id
     WHERE d.driver_id = ?
       AND d.owner_id = ?
       AND u.role = 'driver'"
);

$stmt->execute([$driverId, $ownerId]);
$driver = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$driver) {
    http_response_code(404);
    exit("Driver not found or access denied.");
}

// Get owner's buses
$stmt = $conn->prepare(
    "SELECT bus_id, bus_number, bus_model, status
     FROM buses
     WHERE owner_id = ?
     ORDER BY bus_number ASC"
);

$stmt->execute([$ownerId]);
$buses = $stmt->fetchAll(PDO::FETCH_ASSOC);

$selectedBus = $driver["assigned_bus_id"];

// Process form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";
    $busId = filter_input(INPUT_POST, "bus_id", FILTER_VALIDATE_INT);

    if (!is_string($token) ||
        !hash_equals($_SESSION["csrf_token"], $token)) {

        $error = "Invalid request. Please try again.";

    } elseif ($busId === false || $busId === null || $busId < 0) {

        $error = "Please select a valid bus.";

    } else {

        try {
            $conn->beginTransaction();

            $stmt = $conn->prepare(
                "SELECT driver_id FROM drivers
                 WHERE driver_id = ? AND owner_id = ?
                 FOR UPDATE"
            );

            $stmt->execute([$driverId, $ownerId]);

            if (!$stmt->fetch()) {
                throw new RuntimeException("Driver not found.");
            }

            if ($busId === 0) {
                $selectedBus = null;
            } else {

                $stmt = $conn->prepare(
                    "SELECT bus_id FROM buses
                     WHERE bus_id = ? AND owner_id = ?
                     FOR UPDATE"
                );

                $stmt->execute([$busId, $ownerId]);

                if (!$stmt->fetch()) {
                    throw new RuntimeException("Invalid bus selection.");
                }

                $selectedBus = $busId;
            }

            $stmt = $conn->prepare(
                "UPDATE drivers
                 SET assigned_bus_id = ?
                 WHERE driver_id = ? AND owner_id = ?"
            );

            $stmt->execute([$selectedBus, $driverId, $ownerId]);

            $conn->commit();

            $_SESSION["driver_success"] = $selectedBus === null
                ? "Driver unassigned successfully."
                : "Driver assigned to bus successfully.";

            header("Location: drivers.php");
            exit;

        } catch (Throwable $ex) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            error_log($ex->getMessage());
            $error = "Unable to update bus assignment.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Assign Driver | Track.LK</title>

<link rel="stylesheet" href="assets/css/style.css">

<style>

/* Page Header */

.page-heading {
    margin: 25px 0;
}

.page-heading h2 {
    font-size: 22px;
    color: #1e293b;
    margin-bottom: 6px;
}

.page-heading p {
    color: #64748b;
    font-size: 14px;
}

/* Main Layout */

.assignment-container {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 22px;
    align-items: start;
}

/* Cards */

.assignment-card {
    background: #ffffff;
    padding: 28px;
    border-radius: 12px;
    box-shadow: 0 3px 12px #0000000a;
    min-width: 0;
}

.card-heading {
    font-size: 18px;
    color: #1e293b;
    margin: 0 0 8px;
}

.card-description {
    color: #64748b;
    font-size: 14px;
    margin-bottom: 25px;
}

/* Driver Information */

.driver-avatar {
    width: 58px;
    height: 58px;
    border-radius: 12px;
    background: #dbeafe;
    color: #2563eb;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 25px;
    font-weight: bold;
    margin-bottom: 18px;
}

.driver-name {
    font-size: 21px;
    color: #1e293b;
    margin-bottom: 20px;
}

.info-row {
    padding: 15px 0;
    border-top: 1px solid #e2e8f0;
}

.info-label {
    display: block;
    font-size: 13px;
    color: #64748b;
    margin-bottom: 6px;
}

.info-value {
    font-weight: 600;
    color: #334155;
    overflow-wrap: anywhere;
}

/* Assignment Status */

.current-status {
    display: inline-block;
    padding: 7px 12px;
    border-radius: 7px;
    background: #dcfce7;
    color: #15803d;
    font-size: 13px;
    font-weight: 600;
}

.unassigned-status {
    background: #f1f5f9;
    color: #64748b;
}

/* Form */

.form-group {
    margin-bottom: 23px;
}

.form-group label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #334155;
    margin-bottom: 10px;
}

.form-group select {
    width: 100%;
    padding: 14px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: #ffffff;
    color: #334155;
    font-size: 14px;
}

.form-group select:focus {
    outline: none;
    border-color: #2563eb;
    box-shadow: 0 0 0 3px #2563eb20;
}

.form-hint {
    font-size: 12px;
    color: #64748b;
    margin-top: 9px;
}

/* Messages */

.error {
    background: #fee2e2;
    color: #b91c1c;
    padding: 13px;
    border-radius: 8px;
    margin-bottom: 20px;
    font-size: 14px;
}

.no-buses {
    background: #fff7ed;
    color: #9a3412;
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 20px;
    font-size: 14px;
}

.no-buses a {
    color: #2563eb;
    font-weight: bold;
}

/* Buttons */

.button-group {
    display: flex;
    gap: 12px;
    margin-top: 28px;
}

.save-btn {
    background: #2563eb;
    color: white;
    border: none;
    padding: 13px 22px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 600;
    transition: 0.2s;
}

.save-btn:hover {
    background: #1d4ed8;
}

.save-btn:disabled {
    background: #94a3b8;
    cursor: not-allowed;
}

.cancel-btn {
    background: #f1f5f9;
    color: #334155;
    padding: 13px 22px;
    border-radius: 8px;
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
}

.cancel-btn:hover {
    background: #e2e8f0;
}

/* Responsive */

@media(max-width: 1000px) {
    .assignment-container {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 768px) {
    .main {
        padding: 18px !important;
    }

    .assignment-card {
        padding: 20px;
    }

    .button-group {
        flex-direction: column;
    }

    .button-group button,
    .button-group a {
        width: 100%;
        text-align: center;
    }
}

</style>
</head>

<body>

<!-- Sidebar -->

<aside class="sidebar">

    <h2 class="logo"><img class="brand-image" src="assets/images/tracklk-logo.svg" alt="Track.LK"></h2>

    <nav>
        <a href="dashboard.php">Dashboard</a>
        <a href="buses.php">Manage Buses</a>
        <a href="drivers.php" class="active">Manage Drivers</a>
        <a href="trips.php">Trip Management</a>
        <a href="tracking.php">GPS Tracking</a>
        <a href="maintenance.php">Maintenance</a>
        <a href="reports.php">Reports</a>
        <a href="logout.php">Logout</a>
    </nav>

</aside>

<!-- Main Content -->

<main class="main">

    <!-- Header -->

    <header class="topbar">
        <div>
            <h1>Assign Driver to Bus</h1>
            <p style="color:#64748b; margin:7px 0 0;">
                Track.LK / Manage Drivers / Assign Bus
            </p>
        </div>
    </header>

    <section class="page-heading">
        <h2>Driver Assignment</h2>
        <p>Assign a registered driver to one of your buses.</p>
    </section>

    <div class="assignment-container">

        <!-- Driver Information Card -->

        <section class="assignment-card">

            <h2 class="card-heading">Driver Information</h2>

            <p class="card-description">
                Selected driver details.
            </p>

            <div class="driver-avatar">D</div>

            <h3 class="driver-name">
                <?= e($driver["full_name"]) ?>
            </h3>

            <div class="info-row">
                <span class="info-label">License Number</span>
                <span class="info-value">
                    <?= e($driver["license_number"]) ?>
                </span>
            </div>

            <div class="info-row">
                <span class="info-label">Driver ID</span>
                <span class="info-value">
                    #<?= (int)$driver["driver_id"] ?>
                </span>
            </div>

            <div class="info-row">
                <span class="info-label">Current Bus</span>

                <?php if ($driver["bus_number"]): ?>
                    <span class="current-status">
                        <?= e($driver["bus_number"]) ?>
                    </span>
                <?php else: ?>
                    <span class="current-status unassigned-status">
                        Unassigned
                    </span>
                <?php endif; ?>

            </div>

        </section>

        <!-- Assignment Form Card -->

        <section class="assignment-card">

            <h2 class="card-heading">Bus Assignment</h2>

            <p class="card-description">
                Select a bus for this driver.
            </p>

            <?php if ($error): ?>
                <div class="error">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <?php if (empty($buses)): ?>
                <div class="no-buses">
                    No buses registered yet.
                    <br><br>
                    <a href="add_bus.php">+ Add a New Bus</a>
                </div>
            <?php endif; ?>

            <form method="POST"
                  action="assign_bus.php?id=<?= (int)$driverId ?>">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION["csrf_token"]) ?>">

                <div class="form-group">

                    <label for="bus_id">Select Bus</label>

                    <select name="bus_id" id="bus_id" required>

                        <option value="0"
                            <?= $selectedBus === null ? "selected" : "" ?>>
                            Unassigned - No Bus
                        </option>

                        <?php foreach ($buses as $bus): ?>

                            <option
                                value="<?= (int)$bus["bus_id"] ?>"
                                <?= (string)$selectedBus ===
                                    (string)$bus["bus_id"]
                                    ? "selected" : "" ?>>

                                <?= e($bus["bus_number"]) ?>
                                - <?= e($bus["bus_model"]) ?>
                                (<?= e($bus["status"]) ?>)

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <p class="form-hint">
                        Choose a registered bus or select Unassigned.
                    </p>

                </div>

                <div class="button-group">

                    <button type="submit"
                            class="save-btn"
                            <?= empty($buses) ? "disabled" : "" ?>>
                        Save Assignment
                    </button>

                    <a href="drivers.php" class="cancel-btn">
                        Cancel
                    </a>

                </div>

            </form>

        </section>

    </div>

</main>

</body>
</html>

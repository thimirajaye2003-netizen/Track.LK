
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

// Get driver ID from URL
$driverId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$driverId || $driverId <= 0) {
    header("Location: drivers.php");
    exit;
}

// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] =
        bin2hex(random_bytes(32));
}

// Get driver information
$stmt = $conn->prepare(
    "SELECT
        d.driver_id,
        d.license_number,
        d.assigned_bus_id,
        u.full_name,
        b.bus_number
     FROM drivers d
     INNER JOIN users u
        ON d.user_id = u.user_id
     LEFT JOIN buses b
        ON d.assigned_bus_id = b.bus_id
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

// Get buses belonging to the owner
$stmt = $conn->prepare(
    "SELECT bus_id, bus_number, bus_model, status
     FROM buses
     WHERE owner_id = ?
     ORDER BY bus_number ASC"
);

$stmt->execute([$ownerId]);

$buses = $stmt->fetchAll(PDO::FETCH_ASSOC);

$selectedBus = $driver["assigned_bus_id"];

// Escape HTML output
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Process assignment form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    $busId = filter_input(
        INPUT_POST,
        "bus_id",
        FILTER_VALIDATE_INT
    );

    if (!is_string($token) ||
        !hash_equals($_SESSION["csrf_token"], $token)) {

        $error = "Invalid request.";

    } elseif (
        $busId === false ||
        $busId === null ||
        $busId < 0
    ) {

        $error = "Please select a valid bus.";

    } else {

        try {

            $conn->beginTransaction();

            // Recheck driver ownership
            $stmt = $conn->prepare(
                "SELECT driver_id
                 FROM drivers
                 WHERE driver_id = ?
                   AND owner_id = ?
                 FOR UPDATE"
            );

            $stmt->execute([$driverId, $ownerId]);

            if (!$stmt->fetch()) {
                throw new RuntimeException(
                    "Driver not found."
                );
            }

            // 0 means unassign the bus
            if ($busId === 0) {

                $selectedBus = null;

            } else {

                // Check bus ownership
                $stmt = $conn->prepare(
                    "SELECT bus_id
                     FROM buses
                     WHERE bus_id = ?
                       AND owner_id = ?
                     FOR UPDATE"
                );

                $stmt->execute([$busId, $ownerId]);

                if (!$stmt->fetch()) {

                    throw new RuntimeException(
                        "Invalid bus selection."
                    );
                }

                $selectedBus = $busId;
            }

            // Update driver assignment
            $stmt = $conn->prepare(
                "UPDATE drivers
                 SET assigned_bus_id = ?
                 WHERE driver_id = ?
                   AND owner_id = ?"
            );

            $stmt->execute([
                $selectedBus,
                $driverId,
                $ownerId
            ]);

            $conn->commit();

            if ($selectedBus === null) {

                $_SESSION["driver_success"] =
                    "Driver unassigned successfully.";

            } else {

                $_SESSION["driver_success"] =
                    "Driver assigned to bus successfully.";
            }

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

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Assign Bus - Track.LK</title>

    <link rel="stylesheet"
          href="assets/css/style.css">

    <style>

        .form-box {
            max-width: 650px;
            background: white;
            padding: 30px;
            margin-top: 25px;
            border-radius: 12px;
        }

        .driver-info {
            background: #eff6ff;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 25px;
        }

        .driver-info h3 {
            color: #1e40af;
            margin-bottom: 10px;
        }

        .form-box label {
            display: block;
            font-weight: bold;
            margin-bottom: 10px;
        }

        .form-box select {
            width: 100%;
            padding: 12px;
            box-sizing: border-box;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 15px;
            margin-bottom: 25px;
        }

        .save-btn {
            background: #2563eb;
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 15px;
        }

        .save-btn:hover {
            background: #1d4ed8;
        }

        .cancel-btn {
            display: inline-block;
            background: #e2e8f0;
            color: #334155;
            padding: 12px 25px;
            border-radius: 8px;
            text-decoration: none;
        }

        .error {
            background: #fee2e2;
            color: #dc2626;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

    </style>

</head>

<body>

<aside class="sidebar">

    <h2 class="logo">Track.LK</h2>

    <nav>

        <a href="dashboard.php">Dashboard</a>

        <a href="buses.php">Manage Buses</a>

        <a href="drivers.php" class="active">
            Manage Drivers
        </a>

        <a href="dashboard.php#trips">
            Trip Management
        </a>

        <a href="dashboard.php#tracking">
            GPS Tracking
        </a>

        <a href="dashboard.php#maintenance">
            Maintenance
        </a>

        <a href="dashboard.php#reports">
            Reports
        </a>

        <a href="logout.php">Logout</a>

    </nav>

</aside>

<main class="main">

    <header class="topbar">
        <h1>Assign Driver to Bus</h1>
    </header>

    <section class="form-box">

        <div class="driver-info">

            <h3><?= e($driver["full_name"]) ?></h3>

            <p>
                License Number:
                <?= e($driver["license_number"]) ?>
            </p>

            <p>
                Current Bus:
                <strong>
                    <?= e($driver["bus_number"]
                        ?? "Unassigned") ?>
                </strong>
            </p>

        </div>

        <?php if ($error): ?>

            <p class="error">
                <?= e($error) ?>
            </p>

        <?php endif; ?>

        <?php if (empty($buses)): ?>

            <p>
                No buses registered yet.
                <a href="add_bus.php">Add a bus</a>
            </p>

        <?php endif; ?>

        <form method="POST"
              action="assign_bus.php?id=<?= (int)$driverId ?>">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION["csrf_token"]) ?>">

            <label for="bus_id">Select Bus</label>

            <select name="bus_id" id="bus_id" required>

                <option value="0"
                    <?= $selectedBus === null
                        ? "selected" : "" ?>>

                    Unassigned - No Bus

                </option>

                <?php foreach ($buses as $bus): ?>

                    <option
                        value="<?= (int)$bus["bus_id"] ?>"

                        <?= (string)$selectedBus ===
                            (string)$bus["bus_id"]
                            ? "selected" : "" ?>>

                        <?= e($bus["bus_number"]) ?>
                        -
                        <?= e($bus["bus_model"]) ?>
                        (<?= e($bus["status"]) ?>)

                    </option>

                <?php endforeach; ?>

            </select>

            <button type="submit" class="save-btn">
                Save Assignment
            </button>

            <a href="drivers.php" class="cancel-btn">
                Cancel
            </a>

        </form>

    </section>

</main>

</body>
</html>

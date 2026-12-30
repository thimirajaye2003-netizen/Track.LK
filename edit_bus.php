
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

// Get bus ID from URL
$busId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$busId || $busId <= 0) {
    header("Location: buses.php");
    exit;
}

// Get existing bus details
$stmt = $conn->prepare(
    "SELECT * FROM buses
     WHERE bus_id = ? AND owner_id = ?"
);

$stmt->execute([$busId, $ownerId]);
$bus = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$bus) {
    http_response_code(404);
    exit("Bus not found.");
}

// CSRF security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Update bus details
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $busNumber = strtoupper(trim($_POST["bus_number"] ?? ""));
    $busModel = trim($_POST["bus_model"] ?? "");

    $capacity = filter_var(
        $_POST["seating_capacity"] ?? "",
        FILTER_VALIDATE_INT
    );

    $status = $_POST["status"] ?? "";

    if (!hash_equals(
        $_SESSION["csrf_token"],
        $_POST["csrf_token"] ?? ""
    )) {
        $error = "Invalid request.";

    } elseif (
        $busNumber === "" ||
        strlen($busNumber) > 30 ||
        $busModel === "" ||
        strlen($busModel) > 100 ||
        $capacity === false ||
        $capacity <= 0 ||
        $capacity > 2147483647 ||
        !in_array($status, [
            "active", "inactive", "maintenance"
        ], true)
    ) {
        $error = "Please enter valid bus details.";

    } else {

        try {

            $stmt = $conn->prepare(
                "UPDATE buses
                 SET bus_number = ?,
                     bus_model = ?,
                     seating_capacity = ?,
                     status = ?
                 WHERE bus_id = ? AND owner_id = ?"
            );

            $stmt->execute([
                $busNumber,
                $busModel,
                $capacity,
                $status,
                $busId,
                $ownerId
            ]);

            header("Location: buses.php");
            exit;

        } catch (PDOException $e) {

            if ($e->getCode() === "23000") {
                $error = "Bus number already exists.";
            } else {
                error_log($e->getMessage());
                $error = "Unable to update bus.";
            }
        }
    }

    // Preserve entered values after validation errors
    $bus["bus_number"] = $busNumber;
    $bus["bus_model"] = $busModel;
    $bus["seating_capacity"] = $_POST["seating_capacity"] ?? "";
    $bus["status"] = $status;
}

// Escape HTML output
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Edit Bus - Track.LK</title>

    <link rel="stylesheet"
          href="assets/css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            background: #0b1120;
            color: #e2e8f0;
            font-family: Arial, sans-serif;
            margin: 0;
        }

        .sidebar {
            background: #111c31 !important;
            border-right: 1px solid #26354e;
        }

        .logo {
            color: #60a5fa !important;
            padding: 20px;
            font-size: 25px;
        }

        .sidebar nav a {
            display: block;
            color: #a8b6cc !important;
            padding: 14px 20px;
            text-decoration: none;
            border-radius: 8px;
            margin: 5px 10px;
            transition: 0.3s;
        }

        .sidebar nav a:hover,
        .sidebar nav a.active {
            background: #1e3a5f !important;
            color: #60a5fa !important;
        }

        .main {
            background: #0b1120;
            min-height: 100vh;
            padding: 30px;
        }

        .topbar {
            background: #111c31 !important;
            padding: 20px 25px;
            border: 1px solid #26354e;
            border-radius: 12px;
            margin-bottom: 30px;
        }

        .topbar h1 {
            color: #f1f5f9;
            margin: 0;
            font-size: 25px;
        }

        .form-box {
            max-width: 700px;
            background: #111c31;
            padding: 35px;
            margin: 0 auto;
            border: 1px solid #26354e;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        }

        .form-box h2 {
            color: #f1f5f9;
            font-size: 23px;
            margin-top: 0;
            margin-bottom: 10px;
        }

        .form-box p {
            color: #94a3b8;
            margin-bottom: 25px;
        }

        .bus-id {
            display: inline-block;
            background: #1e3a5f;
            color: #60a5fa !important;
            padding: 7px 12px;
            border-radius: 7px;
            font-size: 13px;
            margin-bottom: 20px;
        }

        label {
            display: block;
            color: #cbd5e1;
            font-weight: 600;
            margin-bottom: 9px;
            font-size: 14px;
        }

        input,
        select {
            display: block;
            width: 100%;
            padding: 14px;
            margin-bottom: 22px;
            background: #0b1120;
            color: #f1f5f9;
            border: 1px solid #334155;
            border-radius: 9px;
            font-size: 15px;
            outline: none;
            transition: 0.3s;
        }

        input:focus,
        select:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
        }

        select option {
            background: #111c31;
            color: #f1f5f9;
        }

        .form-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 10px;
        }

        .update-btn {
            background: linear-gradient(135deg, #2563eb, #3b82f6);
            color: white;
            padding: 13px 28px;
            border: none;
            border-radius: 9px;
            cursor: pointer;
            font-size: 15px;
            font-weight: bold;
            transition: 0.3s;
        }

        .update-btn:hover {
            background: linear-gradient(135deg, #1d4ed8, #2563eb);
            transform: translateY(-2px);
        }

        .cancel-btn {
            display: inline-block;
            background: #26354e;
            color: #cbd5e1;
            padding: 13px 28px;
            border-radius: 9px;
            text-decoration: none;
            transition: 0.3s;
        }

        .cancel-btn:hover {
            background: #334155;
            color: white;
        }

        .error {
            color: #fca5a5 !important;
            background: rgba(220, 38, 38, 0.12);
            border: 1px solid rgba(248, 113, 113, 0.3);
            padding: 14px;
            border-radius: 9px;
            margin-bottom: 22px;
        }

        @media (max-width: 768px) {
            .main {
                padding: 15px;
            }

            .form-box {
                padding: 22px;
            }

            .topbar h1 {
                font-size: 21px;
            }

            .form-actions {
                flex-direction: column;
            }

            .update-btn,
            .cancel-btn {
                text-align: center;
                width: 100%;
            }
        }
    </style>

</head>

<body>

<aside class="sidebar">

    <h2 class="logo"><img class="brand-image" src="assets/images/tracklk-logo.svg" alt="Track.LK"></h2>

    <nav>

        <a href="dashboard.php">Dashboard</a>

        <a href="buses.php" class="active">
            Manage Buses
        </a>

        <a href="drivers.php">Manage Drivers</a>

        <a href="trips.php">
            Trip Management
        </a>

        <a href="tracking.php">
            GPS Tracking
        </a>

        <a href="maintenance.php">
            Maintenance
        </a>

        <a href="reports.php">
            Reports
        </a>

        <a href="logout.php">Logout</a>

    </nav>

</aside>

<main class="main">

    <header class="topbar">
        <h1>Edit Bus Details</h1>
    </header>

    <section class="form-box">

        <h2>Update Bus Information</h2>

        <p>Modify your existing vehicle details below.</p>

        <div class="bus-id">
            Bus ID: #<?= e($busId) ?>
        </div>

        <?php if ($error): ?>

            <p class="error">
                <?= e($error) ?>
            </p>

        <?php endif; ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION["csrf_token"]) ?>"
            >

            <label>Bus Number</label>

            <input
                type="text"
                name="bus_number"
                value="<?= e($bus["bus_number"]) ?>"
                maxlength="30"
                placeholder="NC-1234"
                required
            >

            <label>Bus Model</label>

            <input
                type="text"
                name="bus_model"
                value="<?= e($bus["bus_model"]) ?>"
                maxlength="100"
                placeholder="Ashok Leyland"
                required
            >

            <label>Seating Capacity</label>

            <input
                type="number"
                name="seating_capacity"
                value="<?= e($bus["seating_capacity"]) ?>"
                min="1"
                max="2147483647"
                required
            >

            <label>Bus Status</label>

            <select name="status" required>

                <option value="active"
                    <?= $bus["status"] === "active"
                        ? "selected" : "" ?>>
                    Active
                </option>

                <option value="inactive"
                    <?= $bus["status"] === "inactive"
                        ? "selected" : "" ?>>
                    Inactive
                </option>

                <option value="maintenance"
                    <?= $bus["status"] === "maintenance"
                        ? "selected" : "" ?>>
                    Maintenance
                </option>

            </select>

            <div class="form-actions">

                <button type="submit" class="update-btn">
                    Update Bus
                </button>

                <a href="buses.php" class="cancel-btn">
                    Cancel
                </a>

            </div>

        </form>

    </section>

</main>

</body>
</html>

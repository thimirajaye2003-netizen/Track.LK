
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

// CSRF security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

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
        !in_array($status, [
            "active", "inactive", "maintenance"
        ], true)
    ) {
        $error = "Please enter valid bus details.";

    } else {

        try {

            $stmt = $conn->prepare(
                "INSERT INTO buses
                (owner_id, bus_number, bus_model,
                 seating_capacity, status)
                VALUES (?, ?, ?, ?, ?)"
            );

            $stmt->execute([
                $ownerId,
                $busNumber,
                $busModel,
                $capacity,
                $status
            ]);

            header("Location: buses.php");
            exit;

        } catch (PDOException $e) {

            if ($e->getCode() === "23000") {
                $error = "Bus number already exists.";
            } else {
                error_log($e->getMessage());
                $error = "Unable to add bus.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Add Bus - Track.LK</title>

    <link rel="stylesheet" href="assets/css/style.css">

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
            color: #a8b6cc !important;
            display: block;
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

        input::placeholder {
            color: #64748b;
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

        .save-btn {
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

        .save-btn:hover {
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

            .save-btn,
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

        <a href="trips.php">Trip Management</a>

        <a href="tracking.php">GPS Tracking</a>

        <a href="maintenance.php">Maintenance</a>

        <a href="reports.php">Reports</a>

        <a href="logout.php">Logout</a>
    </nav>

</aside>

<main class="main">

    <header class="topbar">
        <h1>Add New Bus</h1>
    </header>

    <section class="form-box">

        <h2>Bus Information</h2>

        <p>Enter your vehicle details below.</p>

        <?php if ($error): ?>
            <p class="error">
                <?= htmlspecialchars($error) ?>
            </p>
        <?php endif; ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
            >

            <label>Bus Number</label>

            <input
                type="text"
                name="bus_number"
                placeholder="NC-1234"
                maxlength="30"
                value="<?= htmlspecialchars($_POST["bus_number"] ?? "") ?>"
                required
            >

            <label>Bus Model</label>

            <input
                type="text"
                name="bus_model"
                placeholder="Ashok Leyland"
                maxlength="100"
                value="<?= htmlspecialchars($_POST["bus_model"] ?? "") ?>"
                required
            >

            <label>Seating Capacity</label>

            <input
                type="number"
                name="seating_capacity"
                placeholder="54"
                min="1"
                value="<?= htmlspecialchars($_POST["seating_capacity"] ?? "") ?>"
                required
            >

            <label>Bus Status</label>

            <select name="status" required>

                <option value="active"
                    <?= ($_POST["status"] ?? "active") === "active" ? "selected" : "" ?>>
                    Active
                </option>

                <option value="inactive"
                    <?= ($_POST["status"] ?? "") === "inactive" ? "selected" : "" ?>>
                    Inactive
                </option>

                <option value="maintenance"
                    <?= ($_POST["status"] ?? "") === "maintenance" ? "selected" : "" ?>>
                    Maintenance
                </option>

            </select>

            <div class="form-actions">

                <button type="submit" class="save-btn">
                    + Save Bus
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

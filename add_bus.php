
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
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Add Bus - Track.LK</title>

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

        label {
            display: block;
            font-weight: bold;
            margin-bottom: 8px;
        }

        input, select {
            width: 100%;
            padding: 12px;
            margin-bottom: 20px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 15px;
        }

        .save-btn {
            background: #2563eb;
            color: white;
            padding: 12px 25px;
            border: none;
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
            color: #dc2626;
            background: #fee2e2;
            padding: 12px;
            border-radius: 8px;
        }
    </style>
</head>

<body>

<aside class="sidebar">

    <h2 class="logo">Track.LK</h2>

    <nav>
        <a href="dashboard.php">Dashboard</a>
        <a href="buses.php" class="active">
            Manage Buses
        </a>
        <a href="dashboard.php#drivers">Manage Drivers</a>
        <a href="dashboard.php#trips">Trip Management</a>
        <a href="dashboard.php#tracking">GPS Tracking</a>
        <a href="dashboard.php#maintenance">Maintenance</a>
        <a href="dashboard.php#reports">Reports</a>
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

            <input type="hidden"
                   name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

            <label>Bus Number</label>

            <input type="text"
                   name="bus_number"
                   placeholder="NC-1234"
                   maxlength="30"
                   required>

            <label>Bus Model</label>

            <input type="text"
                   name="bus_model"
                   placeholder="Ashok Leyland"
                   maxlength="100"
                   required>

            <label>Seating Capacity</label>

            <input type="number"
                   name="seating_capacity"
                   placeholder="54"
                   min="1"
                   required>

            <label>Status</label>

            <select name="status" required>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
                <option value="maintenance">
                    Maintenance
                </option>
            </select>

            <button type="submit" class="save-btn">
                Save Bus
            </button>

            <a href="buses.php" class="cancel-btn">
                Cancel
            </a>

        </form>

    </section>

</main>

</body>
</html>

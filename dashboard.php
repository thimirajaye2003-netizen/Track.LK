
<?php
session_start();
require_once "config/db.php";

if (!isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "owner") {
    header("Location: login.php");
    exit;
}

$ownerId = $_SESSION["user_id"];

$name = htmlspecialchars(
    $_SESSION["name"] ?? "Owner",
    ENT_QUOTES,
    "UTF-8"
);

// Count owner's buses
$stmt = $conn->prepare(
    "SELECT COUNT(*) FROM buses WHERE owner_id = ?"
);
$stmt->execute([$ownerId]);
$totalBuses = $stmt->fetchColumn();

// Count active buses
$stmt = $conn->prepare(
    "SELECT COUNT(*) FROM buses
     WHERE owner_id = ? AND status = 'active'"
);
$stmt->execute([$ownerId]);
$activeBuses = $stmt->fetchColumn();

// Count drivers assigned to owner's buses
$stmt = $conn->prepare(
    "SELECT COUNT(DISTINCT d.driver_id)
     FROM drivers d
     INNER JOIN buses b
       ON d.assigned_bus_id = b.bus_id
     WHERE b.owner_id = ?"
);
$stmt->execute([$ownerId]);
$totalDrivers = $stmt->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">
    <title>Owner Dashboard - Track.LK</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

    <aside class="sidebar">
        <h2 class="logo">Track.LK</h2>

        <nav>
            <a href="dashboard.php" class="active">
                Dashboard
            </a>
            <a href="buses.php">Manage Buses</a>
            <a href="#drivers">Manage Drivers</a>
            <a href="#trips">Trip Management</a>
            <a href="#tracking">GPS Tracking</a>
            <a href="#maintenance">Maintenance</a>
            <a href="#reports">Reports</a>
            <a href="logout.php">Logout</a>
        </nav>
    </aside>

    <main class="main">

        <header class="topbar">
            <h1>Owner Dashboard</h1>
            <div>
                Welcome, <strong><?= $name ?></strong>
                |
                <a class="logout" href="logout.php">
                    Logout
                </a>
            </div>
        </header>

        <section class="cards">

            <div class="card">
                <h3>Total Buses</h3>
                <div class="number">
                    <?= $totalBuses ?>
                </div>
            </div>

            <div class="card">
                <h3>Active Buses</h3>
                <div class="number">
                    <?= $activeBuses ?>
                </div>
            </div>

            <div class="card">
                <h3>Assigned Drivers</h3>
                <div class="number">
                    <?= $totalDrivers ?>
                </div>
            </div>

        </section>

        <section class="panel">
            <h2>Fleet Overview</h2>
            <p>
                Welcome to your Track.LK fleet management
                dashboard.
            </p>
            <p>
                Manage your buses, drivers, trips and
                maintenance from one place.
            </p>
        </section>

        <section class="panel" id="buses">
            <h2>Bus Management</h2>
            <p>Bus management will be added in Step 8.</p>
        </section>

        <section class="panel" id="drivers">
            <h2>Driver Management</h2>
            <p>Driver management is coming soon.</p>
        </section>

        <section class="panel" id="trips">
            <h2>Trip Management</h2>
            <p>Trip scheduling is coming soon.</p>
        </section>

        <section class="panel" id="tracking">
            <h2>GPS Tracking</h2>
            <p>Live location tracking is coming soon.</p>
        </section>

        <section class="panel" id="maintenance">
            <h2>Maintenance</h2>
            <p>Maintenance records are coming soon.</p>
        </section>

        <section class="panel" id="reports">
            <h2>Reports</h2>
            <p>Financial reports are coming soon.</p>
        </section>

    </main>

</body>
</html>

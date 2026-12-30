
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

// Count all drivers
$stmt = $conn->prepare(
    "SELECT COUNT(*) FROM drivers WHERE owner_id = ?"
);
$stmt->execute([$ownerId]);
$totalDrivers = $stmt->fetchColumn();

$totalTrips = 0;
$activeTrips = 0;
$openMaintenance = 0;
$recentLocations = 0;
try {
    $stmt = $conn->prepare("SELECT COUNT(*), COALESCE(SUM(status = 'in_progress'), 0) FROM trips WHERE owner_id = ?");
    $stmt->execute([$ownerId]);
    [$totalTrips, $activeTrips] = $stmt->fetch(PDO::FETCH_NUM);

    $stmt = $conn->prepare("SELECT COUNT(*) FROM maintenance_records WHERE owner_id = ? AND status <> 'completed'");
    $stmt->execute([$ownerId]);
    $openMaintenance = $stmt->fetchColumn();

    $stmt = $conn->prepare("SELECT COUNT(*) FROM driver_locations WHERE owner_id = ? AND updated_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
    $stmt->execute([$ownerId]);
    $recentLocations = $stmt->fetchColumn();
} catch (PDOException $e) {
    // Feature tables are created by database/tracklk_modules.sql.
    error_log($e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Owner Dashboard - Track.LK</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            color: #e2e8f0;
            background:
                radial-gradient(ellipse at 80% 10%,
                    rgba(37, 99, 235, 0.25), transparent 40%),
                radial-gradient(ellipse at 10% 90%,
                    rgba(124, 58, 237, 0.20), transparent 40%),
                linear-gradient(135deg, #071426, #101b35 55%, #111827);
            background-attachment: fixed;
            min-height: 100vh;
        }

        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 250px;
            height: 100vh;
            padding: 30px 20px;
            background: rgba(7, 20, 38, 0.95);
            border-right: 1px solid rgba(148, 163, 184, 0.15);
            backdrop-filter: blur(15px);
            z-index: 10;
        }

        .logo {
            color: #60a5fa;
            font-size: 28px;
            margin: 0 0 40px;
            letter-spacing: 1px;
        }

        .sidebar nav {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .sidebar nav a {
            color: #cbd5e1;
            text-decoration: none;
            padding: 14px 16px;
            border-radius: 10px;
            transition: 0.3s;
            display: block;
        }

        .sidebar nav a:hover,
        .sidebar nav a.active {
            color: white;
            background: linear-gradient(90deg,
                #2563eb, #4f46e5);
            transform: translateX(4px);
        }

        .main {
            margin-left: 250px;
            padding: 30px 35px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 30px;
            padding: 22px 25px;
            background: rgba(30, 41, 59, 0.65);
            border: 1px solid rgba(148, 163, 184, 0.15);
            border-radius: 16px;
            backdrop-filter: blur(12px);
        }

        .topbar h1 {
            color: white;
            margin: 0;
            font-size: 25px;
        }

        .topbar div {
            color: #cbd5e1;
        }

        .topbar strong {
            color: #60a5fa;
        }

        .logout {
            color: #f87171;
            text-decoration: none;
            margin-left: 8px;
        }

        .logout:hover {
            color: #fca5a5;
        }

        .welcome-banner {
            padding: 35px;
            margin-bottom: 28px;
            border-radius: 18px;
            background:
                radial-gradient(circle at 85% 20%,
                    rgba(96, 165, 250, 0.35), transparent 35%),
                linear-gradient(120deg,
                    #1d4ed8, #4338ca, #312e81);
            border: 1px solid rgba(147, 197, 253, 0.25);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.2);
        }

        .welcome-banner h2 {
            color: white;
            font-size: 28px;
            margin: 0 0 12px;
        }

        .welcome-banner p {
            color: #dbeafe;
            margin: 0;
            line-height: 1.7;
        }

        .cards {
            display: grid;
            grid-template-columns:
                repeat(auto-fit, minmax(200px, 1fr));
            gap: 22px;
            margin-bottom: 30px;
        }

        .card {
            padding: 25px;
            border-radius: 16px;
            background: rgba(30, 41, 59, 0.78);
            border: 1px solid rgba(148, 163, 184, 0.15);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
            transition: 0.3s;
        }

        .card:hover {
            transform: translateY(-5px);
            border-color: rgba(96, 165, 250, 0.5);
        }

        .card h3 {
            color: #cbd5e1;
            font-size: 15px;
            margin: 0 0 15px;
        }

        .number {
            font-size: 36px;
            font-weight: bold;
        }

        .card:nth-child(1) .number {
            color: #60a5fa;
        }

        .card:nth-child(2) .number {
            color: #4ade80;
        }

        .card:nth-child(3) .number {
            color: #c084fc;
        }

        .panel {
            padding: 25px;
            margin-bottom: 22px;
            background: rgba(30, 41, 59, 0.75);
            border: 1px solid rgba(148, 163, 184, 0.15);
            border-radius: 16px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.12);
        }

        .panel h2 {
            color: #93c5fd;
            margin-top: 0;
            font-size: 20px;
        }

        .panel p {
            color: #cbd5e1;
            line-height: 1.7;
        }

        .panel a {
            display: inline-block;
            margin-top: 8px;
            padding: 10px 18px;
            background: #2563eb;
            color: white;
            border-radius: 8px;
            text-decoration: none;
            transition: 0.3s;
        }

        .panel a:hover {
            background: #1d4ed8;
            transform: translateY(-2px);
        }

        @media (max-width: 768px) {
            .sidebar {
                position: relative;
                width: 100%;
                height: auto;
                padding: 18px;
            }

            .logo {
                margin-bottom: 18px;
            }

            .sidebar nav {
                flex-direction: row;
                flex-wrap: wrap;
            }

            .sidebar nav a {
                padding: 10px 12px;
                font-size: 13px;
            }

            .main {
                margin-left: 0;
                padding: 18px;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .welcome-banner {
                padding: 25px;
            }

            .welcome-banner h2 {
                font-size: 23px;
            }
        }
    </style>
    <link rel="stylesheet" href="assets/css/dashboard-visual.css">
</head>

<body>

    <aside class="sidebar">

        <h2 class="logo"><img class="brand-image" src="assets/images/tracklk-logo.svg" alt="Track.LK"></h2>

        <nav>
            <a href="dashboard.php" class="active">Dashboard</a>
            <a href="buses.php">Manage Buses</a>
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

            <h1>Owner Dashboard</h1>

            <div>
                Welcome, <strong><?= $name ?></strong>
                |
                <a class="logout" href="logout.php">Logout</a>
            </div>

        </header>

        <section class="welcome-banner">

            <h2>Welcome to Track.LK 👋</h2>

            <p>
                Manage your buses, drivers and fleet operations
                from one place.
                Your transportation management starts here.
            </p>

        </section>

        <section class="cards">

            <div class="card">
                <h3>🚌 Total Buses</h3>
                <div class="number"><?= $totalBuses ?></div>
            </div>

            <div class="card">
                <h3>🟢 Active Buses</h3>
                <div class="number"><?= $activeBuses ?></div>
            </div>

            <div class="card">
                <h3>👨‍✈️ Total Drivers</h3>
                <div class="number"><?= $totalDrivers ?></div>
            </div>

            <div class="card">
                <h3>📅 Total Trips</h3>
                <div class="number"><?= (int)$totalTrips ?></div>
            </div>

            <div class="card">
                <h3>🟢 Active Trips</h3>
                <div class="number"><?= (int)$activeTrips ?></div>
            </div>

            <div class="card">
                <h3>📍 Drivers Sharing</h3>
                <div class="number"><?= (int)$recentLocations ?></div>
            </div>

        </section>

        <section class="panel">
            <h2>Fleet Overview</h2>
            <p>
                Welcome to your Track.LK fleet management dashboard.
            </p>
            <p>
                Manage your buses, drivers, trips and maintenance
                from one place.
            </p>
        </section>

        <div class="module-links">
        <section class="panel" id="buses">
            <h2>🚌 Bus Management</h2>
            <p>Manage your registered buses and fleet details.</p>
            <a href="buses.php">Manage Buses →</a>
        </section>

        <section class="panel" id="drivers">
            <h2>👨‍✈️ Driver Management</h2>
            <p>Manage your registered drivers and assignments.</p>
            <a href="drivers.php">Manage Drivers →</a>
        </section>

        <section class="panel" id="trips">
            <h2>📅 Trip Management</h2>
            <p>Schedule trips, choose a bus and driver, and track each trip's status.</p>
            <a href="trips.php">Manage Trips →</a>
        </section>

        <section class="panel" id="tracking">
            <h2>📍 GPS Tracking</h2>
            <p><?= (int)$recentLocations ?> driver location updates received in the last 15 minutes.</p>
            <a href="tracking.php">View Live Tracking →</a>
        </section>

        <section class="panel" id="maintenance">
            <h2>🔧 Maintenance</h2>
            <p><?= (int)$openMaintenance ?> maintenance items are still open.</p>
            <a href="maintenance.php">Manage Maintenance →</a>
        </section>

        <section class="panel" id="reports">
            <h2>📊 Reports</h2>
            <p>Review trips and recorded maintenance costs over a selected date range.</p>
            <a href="reports.php">View Reports →</a>
        </section>
        </div>

    </main>

</body>
</html>

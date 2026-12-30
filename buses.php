
<?php
session_start();
require_once "config/db.php";

if (!isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "owner") {
    header("Location: login.php");
    exit;
}

$ownerId = $_SESSION["user_id"];

// Create CSRF security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] =
        bin2hex(random_bytes(32));
}

$stmt = $conn->prepare(
    "SELECT * FROM buses
     WHERE owner_id = ?
     ORDER BY bus_id DESC"
);

$stmt->execute([$ownerId]);
$buses = $stmt->fetchAll(PDO::FETCH_ASSOC);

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

    <title>Manage Buses - Track.LK</title>

    <link rel="stylesheet"
          href="assets/css/style.css">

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
                linear-gradient(135deg,
                    #071426, #101b35 55%, #111827);

            background-attachment: fixed;
            min-height: 100vh;
        }

        /* Sidebar */

        .sidebar {
            position: fixed !important;
            top: 0;
            left: 0;
            width: 250px !important;
            height: 100vh !important;
            padding: 30px 20px;
            background: rgba(7, 20, 38, 0.95);
            border-right: 1px solid rgba(148,163,184,0.15);
            z-index: 10;
        }

        .logo {
            color: #60a5fa !important;
            font-size: 28px;
            margin: 0 0 40px;
            text-align: left;
        }

        .sidebar nav {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .sidebar nav a {
            display: block;
            color: #cbd5e1;
            text-decoration: none;
            padding: 14px 16px;
            border-radius: 10px;
            transition: 0.3s;
        }

        .sidebar nav a:hover,
        .sidebar nav a.active {
            color: white;
            background: linear-gradient(90deg,
                #2563eb, #4f46e5);
        }

        /* Main Content */

        .main {
            width: calc(100% - 250px) !important;
            min-width: 0;
            margin-left: 250px !important;
            padding: 30px 35px !important;
        }

        .topbar {
            background: rgba(30,41,59,0.75);
            border: 1px solid rgba(148,163,184,0.15);
            padding: 22px 25px;
            border-radius: 16px;
            margin-bottom: 25px;
            color: white;
            box-shadow: 0 10px 25px rgba(0,0,0,0.15);
        }

        .topbar h1 {
            color: white;
            margin: 0;
            font-size: 25px;
        }

        /* Panel */

        .panel {
            background: rgba(30,41,59,0.78);
            border: 1px solid rgba(148,163,184,0.15);
            padding: 28px;
            border-radius: 16px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.15);
            margin-top: 0;
        }

        .panel h2 {
            color: #93c5fd;
            margin-top: 0;
            font-size: 22px;
        }

        .panel p {
            color: #cbd5e1;
            line-height: 1.6;
        }

        /* Add Button */

        .add-btn {
            display: inline-block;
            background: linear-gradient(90deg,
                #2563eb, #4f46e5);
            color: white;
            padding: 12px 20px;
            border-radius: 9px;
            text-decoration: none;
            font-weight: bold;
            margin: 10px 0 15px;
            transition: 0.3s;
        }

        .add-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 18px rgba(37,99,235,0.35);
        }

        /* Table */

        .table-wrap {
            width: 100%;
            overflow-x: auto;
            margin-top: 15px;
            border-radius: 10px;
        }

        table {
            width: 100%;
            min-width: 650px;
            border-collapse: collapse;
            color: #e2e8f0;
        }

        th, td {
            padding: 16px 14px;
            text-align: left;
            border-bottom: 1px solid rgba(148,163,184,0.15);
        }

        th {
            background: #172b49;
            color: #93c5fd;
            font-size: 14px;
            white-space: nowrap;
        }

        td {
            color: #cbd5e1;
            font-size: 14px;
        }

        tbody tr {
            background: rgba(15,23,42,0.35);
            transition: 0.2s;
        }

        tbody tr:hover {
            background: rgba(37,99,235,0.12);
        }

        /* Status */

        td:nth-child(4) {
            text-transform: capitalize;
        }

        /* Edit Button */

        .edit-btn {
            display: inline-block;
            color: #60a5fa;
            background: rgba(37,99,235,0.15);
            padding: 8px 13px;
            border-radius: 6px;
            text-decoration: none;
            margin-right: 5px;
            font-size: 13px;
        }

        .edit-btn:hover {
            background: #2563eb;
            color: white;
        }

        /* Delete Button */

        .delete-btn {
            background: #dc2626;
            color: white;
            border: none;
            padding: 8px 13px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 13px;
        }

        .delete-btn:hover {
            background: #b91c1c;
        }

        /* Messages */

        .success-message {
            background: rgba(22,163,74,0.15);
            color: #86efac;
            border: 1px solid rgba(34,197,94,0.3);
            padding: 13px;
            border-radius: 8px;
            margin: 15px 0;
        }

        .error-message {
            background: rgba(220,38,38,0.15);
            color: #fca5a5;
            border: 1px solid rgba(248,113,113,0.3);
            padding: 13px;
            border-radius: 8px;
            margin: 15px 0;
        }

        /* Responsive */

        @media (max-width: 768px) {

            .sidebar {
                position: relative !important;
                width: 100% !important;
                height: auto !important;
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
                width: 100% !important;
                margin-left: 0 !important;
                padding: 18px !important;
            }

            .panel {
                padding: 18px;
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

        <h1>🚌 Bus Management</h1>

    </header>

    <section class="panel">

        <h2>My Buses</h2>

        <?php if (isset($_SESSION["success"])): ?>

            <div class="success-message">
                <?= e($_SESSION["success"]) ?>
            </div>

            <?php unset($_SESSION["success"]); ?>

        <?php endif; ?>

        <?php if (isset($_SESSION["error"])): ?>

            <div class="error-message">
                <?= e($_SESSION["error"]) ?>
            </div>

            <?php unset($_SESSION["error"]); ?>

        <?php endif; ?>

        <p>Manage your registered buses and fleet details.</p>

        <a href="add_bus.php" class="add-btn">
            + Add New Bus
        </a>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>Bus Number</th>
                        <th>Bus Model</th>
                        <th>Capacity</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($buses as $bus): ?>

                    <tr>

                        <td><?= e($bus["bus_number"]) ?></td>

                        <td><?= e($bus["bus_model"]) ?></td>

                        <td><?= e($bus["seating_capacity"]) ?></td>

                        <td><?= e($bus["status"]) ?></td>

                        <td>

                            <a class="edit-btn"
                               href="edit_bus.php?id=<?= (int)$bus["bus_id"] ?>">
                                Edit
                            </a>

                            <form method="POST"
                                  action="delete_bus.php"
                                  style="display:inline;"
                                  onsubmit="return confirm('Are you sure you want to delete this bus? This action cannot be undone.');">

                                <input type="hidden"
                                       name="bus_id"
                                       value="<?= (int)$bus["bus_id"] ?>">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= e($_SESSION["csrf_token"]) ?>">

                                <button type="submit"
                                        class="delete-btn">
                                    Delete
                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (empty($buses)): ?>

                    <tr>
                        <td colspan="5">
                            No buses registered yet.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

</body>
</html>

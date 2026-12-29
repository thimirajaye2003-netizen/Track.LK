
<?php
session_start();
require_once "config/db.php";

// Check owner login
if (!isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "owner") {
    header("Location: login.php");
    exit;
}

// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] =
        bin2hex(random_bytes(32));
}

$ownerId = $_SESSION["user_id"];

// Get drivers belonging to this owner
$stmt = $conn->prepare(
    "SELECT
        d.driver_id,
        u.full_name,
        u.email,
        d.license_number,
        d.phone,
        d.assigned_bus_id,
        b.bus_number
     FROM drivers d
     INNER JOIN users u
        ON d.user_id = u.user_id
     LEFT JOIN buses b
        ON d.assigned_bus_id = b.bus_id
        AND b.owner_id = d.owner_id
     WHERE d.owner_id = ?
     ORDER BY d.driver_id DESC"
);

$stmt->execute([$ownerId]);

$drivers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate driver counts
$totalDrivers = count($drivers);
$assignedDrivers = 0;

foreach ($drivers as $driver) {
    if ($driver["bus_number"] !== null) {
        $assignedDrivers++;
    }
}

$unassignedDrivers =
    $totalDrivers - $assignedDrivers;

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

    <title>Driver Management - Track.LK</title>

    <link rel="stylesheet"
          href="assets/css/style.css">

    <style>

        .driver-cards {
            display: grid;
            grid-template-columns:
                repeat(auto-fit, minmax(160px, 1fr));
            gap: 20px;
            margin: 25px 0;
        }

        .driver-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }

        .driver-card h3 {
            color: #64748b;
            font-size: 15px;
            margin-bottom: 10px;
        }

        .driver-number {
            font-size: 32px;
            font-weight: bold;
            color: #2563eb;
        }

        .driver-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .driver-table th,
        .driver-table td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }

        .driver-table th {
            background: #f1f5f9;
        }

        .table-wrap {
            overflow-x: auto;
        }

        .add-btn {
            display: inline-block;
            background: #2563eb;
            color: white;
            padding: 12px 20px;
            border-radius: 8px;
            text-decoration: none;
        }

        .assigned {
            background: #dcfce7;
            color: #166534;
            padding: 6px 10px;
            border-radius: 6px;
        }

        .unassigned {
            background: #fef3c7;
            color: #92400e;
            padding: 6px 10px;
            border-radius: 6px;
        }

        .action-link {
            color: #2563eb;
            text-decoration: none;
            margin-right: 10px;
        }

        .success-message {
    background: #dcfce7;
    color: #166534;
    padding: 12px;
    border-radius: 8px;
    margin: 15px 0;
}


.delete-form {
    display: inline-block;
    margin-left: 5px;
}

.delete-btn {
    background: #dc2626;
    color: white;
    border: none;
    padding: 8px 12px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 13px;
}

.delete-btn:hover {
    background: #b91c1c;
}

.error-message {
    background: #fee2e2;
    color: #991b1b;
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

        <a href="dashboard.php">
            Dashboard
        </a>

        <a href="buses.php">
            Manage Buses
        </a>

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

        <a href="logout.php">
            Logout
        </a>

    </nav>

</aside>

<main class="main">

    <header class="topbar">
        <h1>Driver Management</h1>
    </header>

    <section class="driver-cards">

        <div class="driver-card">
            <h3>Total Drivers</h3>

            <div class="driver-number">
                <?= $totalDrivers ?>
            </div>
        </div>

        <div class="driver-card">
            <h3>Assigned Drivers</h3>

            <div class="driver-number">
                <?= $assignedDrivers ?>
            </div>
        </div>

        <div class="driver-card">
            <h3>Unassigned Drivers</h3>

            <div class="driver-number">
                <?= $unassignedDrivers ?>
            </div>
        </div>

    </section>

    <section class="panel">

        <h2>My Drivers</h2>


<?php if (isset($_SESSION["driver_success"])): ?>

    <div class="success-message">

        <?= e($_SESSION["driver_success"]) ?>

    </div>

    <?php unset($_SESSION["driver_success"]); ?>

<?php endif; ?>

<?php if (isset($_SESSION["driver_error"])): ?>

    <div class="error-message">
        <?= e($_SESSION["driver_error"]) ?>
    </div>

    <?php unset($_SESSION["driver_error"]); ?>

<?php endif; ?>


        <p>Manage your registered drivers.</p>

        <a href="add_driver.php" class="add-btn">
            + Add New Driver
        </a>

        <div class="table-wrap">

            <table class="driver-table">

                <thead>
                    <tr>
                        <th>Driver Name</th>
                        <th>Email</th>
                        <th>License Number</th>
                        <th>Phone</th>
                        <th>Assigned Bus</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($drivers as $driver): ?>

                    <tr>

                        <td>
                            <?= e($driver["full_name"]) ?>
                        </td>

                        <td>
                            <?= e($driver["email"]) ?>
                        </td>

                        <td>
                            <?= e($driver["license_number"]) ?>
                        </td>

                        <td>
                            <?= e($driver["phone"]) ?>
                        </td>

                        <td>

                            <?php if ($driver["bus_number"] !== null): ?>

                                <span class="assigned">
                                    <?= e($driver["bus_number"]) ?>
                                </span>

                            <?php else: ?>

                                <span class="unassigned">
                                    Unassigned
                                </span>

                            <?php endif; ?>

                        </td>

                        <td>

                            <a class="action-link"
                               href="edit_driver.php?id=<?= (int)$driver["driver_id"] ?>">
                                Edit
                            </a>

                            <a class="action-link"
                               href="assign_bus.php?id=<?= (int)$driver["driver_id"] ?>">
                                Assign Bus
                            </a>


<form method="POST"
      action="delete_driver.php"
      class="delete-form"
      onsubmit="return confirm('Are you sure you want to delete this driver? This action cannot be undone.');">

    <input type="hidden"
           name="driver_id"
           value="<?= (int)$driver["driver_id"] ?>">

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION["csrf_token"]) ?>">

    <button type="submit" class="delete-btn">
        Delete
    </button>

</form>


                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (empty($drivers)): ?>

                    <tr>
                        <td colspan="6">
                            No drivers registered yet.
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

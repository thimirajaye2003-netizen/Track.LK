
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
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        th, td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }

        th {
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

        .edit-btn {
            color: #2563eb;
            text-decoration: none;
        }
        .delete-btn {
    background: #dc2626;
    color: white;
    border: none;
    padding: 8px 14px;
    border-radius: 6px;
    cursor: pointer;
    margin-left: 8px;
    font-size: 13px;
}

.delete-btn:hover {
    background: #b91c1c;
}

.success-message {
    background: #dcfce7;
    color: #166534;
    padding: 12px;
    border-radius: 8px;
    margin: 15px 0;
}

.error-message {
    background: #fee2e2;
    color: #dc2626;
    padding: 12px;
    border-radius: 8px;
    margin: 15px 0;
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
        <h1>Bus Management</h1>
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


        <p>Manage your registered buses.</p>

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
          style="display: inline;"
          onsubmit="return confirm('Are you sure you want to delete this bus? This action cannot be undone.');">

        <input type="hidden"
               name="bus_id"
               value="<?= (int)$bus["bus_id"] ?>">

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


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

// Create CSRF security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] =
        bin2hex(random_bytes(32));
}

// Get driver details
$stmt = $conn->prepare(
    "SELECT
        d.driver_id,
        d.user_id,
        d.license_number,
        d.phone,
        u.full_name,
        u.email
     FROM drivers d
     INNER JOIN users u
        ON d.user_id = u.user_id
     WHERE d.driver_id = ?
       AND d.owner_id = ?
       AND u.role = 'driver'"
);

$stmt->execute([$driverId, $ownerId]);

$driver = $stmt->fetch(PDO::FETCH_ASSOC);

// Check driver exists
if (!$driver) {
    http_response_code(404);
    exit("Driver not found or access denied.");
}

// Store current driver details
$fullName = $driver["full_name"];
$email = $driver["email"];
$license = $driver["license_number"];
$phone = $driver["phone"];

// Escape HTML output
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Process update form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $fullName = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $license = strtoupper(trim(
        $_POST["license_number"] ?? ""
    ));
    $phone = trim($_POST["phone"] ?? "");
    $token = $_POST["csrf_token"] ?? "";

    // Validate form data
    if (!is_string($token) ||
        !hash_equals($_SESSION["csrf_token"], $token)) {

        $error = "Invalid request.";

    } elseif (
        $fullName === "" ||
        strlen($fullName) > 100 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 100 ||
        $license === "" ||
        strlen($license) > 50 ||
        !preg_match('/^07[0-9]{8}$/', $phone)
    ) {

        $error = "Please enter valid driver details.";

    } else {

        try {

            // Start transaction
            $conn->beginTransaction();

            // Recheck and lock driver ownership
            $stmt = $conn->prepare(
                "SELECT user_id
                 FROM drivers
                 WHERE driver_id = ?
                   AND owner_id = ?
                 FOR UPDATE"
            );

            $stmt->execute([$driverId, $ownerId]);

            $lockedDriver =
                $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$lockedDriver) {
                throw new RuntimeException(
                    "Driver not found."
                );
            }

            // Update users table
            $stmt = $conn->prepare(
                "UPDATE users
                 SET full_name = ?, email = ?
                 WHERE user_id = ?
                   AND role = 'driver'"
            );

            $stmt->execute([
                $fullName,
                $email,
                $lockedDriver["user_id"]
            ]);

            // Update drivers table
            $stmt = $conn->prepare(
                "UPDATE drivers
                 SET license_number = ?, phone = ?
                 WHERE driver_id = ?
                   AND owner_id = ?"
            );

            $stmt->execute([
                $license,
                $phone,
                $driverId,
                $ownerId
            ]);

            // Save both updates
            $conn->commit();

            $_SESSION["driver_success"] =
                "Driver details updated successfully.";

            header("Location: drivers.php");
            exit;

        } catch (Throwable $ex) {

            // Undo changes if an error occurs
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            if ($ex instanceof PDOException &&
                $ex->getCode() === "23000") {

                $error =
                    "Email or license number already exists.";

            } else {

                error_log($ex->getMessage());

                $error =
                    "Unable to update driver details.";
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

    <title>Edit Driver - Track.LK</title>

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

        .form-box label {
            display: block;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .form-box input {
            width: 100%;
            box-sizing: border-box;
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
        <h1>Edit Driver Details</h1>
    </header>

    <section class="form-box">

        <h2>Driver Information</h2>

        <p>Update your driver's information.</p>

        <?php if ($error): ?>

            <p class="error">
                <?= e($error) ?>
            </p>

        <?php endif; ?>

        <form method="POST"
              action="edit_driver.php?id=<?= (int)$driverId ?>">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION["csrf_token"]) ?>">

            <label for="full_name">Full Name</label>

            <input type="text"
                   id="full_name"
                   name="full_name"
                   value="<?= e($fullName) ?>"
                   maxlength="100"
                   required>

            <label for="email">Email Address</label>

            <input type="email"
                   id="email"
                   name="email"
                   value="<?= e($email) ?>"
                   maxlength="100"
                   required>

            <label for="license_number">
                License Number
            </label>

            <input type="text"
                   id="license_number"
                   name="license_number"
                   value="<?= e($license) ?>"
                   maxlength="50"
                   required>

            <label for="phone">Phone Number</label>

            <input type="tel"
                   id="phone"
                   name="phone"
                   value="<?= e($phone) ?>"
                   pattern="07[0-9]{8}"
                   maxlength="10"
                   required>

            <button type="submit" class="save-btn">
                Update Driver
            </button>

            <a href="drivers.php" class="cancel-btn">
                Cancel
            </a>

        </form>

    </section>

</main>

</body>
</html>

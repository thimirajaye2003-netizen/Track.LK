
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

// Create CSRF security token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] =
        bin2hex(random_bytes(32));
}

// Escape HTML output
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Process registration form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $fullName = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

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
        strlen($password) < 8 ||
        strlen($password) > 72 ||
        $license === "" ||
        strlen($license) > 50 ||
        !preg_match('/^07[0-9]{8}$/', $phone)
    ) {

        $error = "Please enter valid driver details.";

    } else {

        try {

            // Start database transaction
            $conn->beginTransaction();

            // Hash driver password
            $hashedPassword = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Insert into users table
            $stmt = $conn->prepare(
                "INSERT INTO users
                (full_name, email, password, role)
                VALUES (?, ?, ?, 'driver')"
            );

            $stmt->execute([
                $fullName,
                $email,
                $hashedPassword
            ]);

            // Get newly created user ID
            $driverUserId = $conn->lastInsertId();

            // Insert into drivers table
            $stmt = $conn->prepare(
                "INSERT INTO drivers
                (user_id, owner_id, license_number,
                 phone, assigned_bus_id)
                VALUES (?, ?, ?, ?, NULL)"
            );

            $stmt->execute([
                $driverUserId,
                $ownerId,
                $license,
                $phone
            ]);

            // Save both records permanently
            $conn->commit();

            $_SESSION["driver_success"] =
                "Driver registered successfully.";

            header("Location: drivers.php");
            exit;

        } catch (PDOException $e) {

            // Undo changes if an error occurs
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            if ($e->getCode() === "23000") {

                $error =
                    "Email or license number already exists.";

            } else {

                error_log($e->getMessage());
                $error = "Unable to register driver.";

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

    <title>Add Driver - Track.LK</title>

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

        label {
            display: block;
            color: #cbd5e1;
            font-weight: 600;
            margin-bottom: 9px;
            font-size: 14px;
        }

        input {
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

        input:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
        }

        input::placeholder {
            color: #64748b;
        }

        .password-note {
            color: #94a3b8;
            font-size: 12px;
            margin-top: -15px;
            margin-bottom: 20px;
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

        <a href="buses.php">Manage Buses</a>

        <a href="drivers.php" class="active">
            Manage Drivers
        </a>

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
        <h1>Add New Driver</h1>
    </header>

    <section class="form-box">

        <h2>Driver Information</h2>

        <p>Register a new driver for your fleet.</p>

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

            <label for="full_name">Full Name</label>

            <input
                type="text"
                id="full_name"
                name="full_name"
                placeholder="Kamal Perera"
                value="<?= e($fullName ?? "") ?>"
                maxlength="100"
                required
            >

            <label for="email">Email Address</label>

            <input
                type="email"
                id="email"
                name="email"
                placeholder="kamal@example.com"
                value="<?= e($email ?? "") ?>"
                maxlength="100"
                required
            >

            <label for="password">Password</label>

            <input
                type="password"
                id="password"
                name="password"
                placeholder="Minimum 8 characters"
                minlength="8"
                maxlength="72"
                autocomplete="new-password"
                required
            >

            <div class="password-note">
                Password must contain at least 8 characters.
            </div>

            <label for="license_number">
                License Number
            </label>

            <input
                type="text"
                id="license_number"
                name="license_number"
                placeholder="B1234567"
                value="<?= e($license ?? "") ?>"
                maxlength="50"
                required
            >

            <label for="phone">Phone Number</label>

            <input
                type="tel"
                id="phone"
                name="phone"
                placeholder="0771234567"
                value="<?= e($phone ?? "") ?>"
                pattern="07[0-9]{8}"
                maxlength="10"
                required
            >

            <div class="form-actions">

                <button type="submit" class="save-btn">
                    + Register Driver
                </button>

                <a href="drivers.php" class="cancel-btn">
                    Cancel
                </a>

            </div>

        </form>

    </section>

</main>

</body>
</html>

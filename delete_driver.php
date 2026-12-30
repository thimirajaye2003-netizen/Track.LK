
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

// Allow POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    header("Location: drivers.php");
    exit;
}

// Validate CSRF token
$token = $_POST["csrf_token"] ?? "";

if (empty($_SESSION["csrf_token"]) ||
    !is_string($token) ||
    !hash_equals($_SESSION["csrf_token"], $token)) {

    $_SESSION["driver_error"] = "Invalid request.";

    header("Location: drivers.php");
    exit;
}

// Get driver ID
$driverId = filter_input(
    INPUT_POST,
    "driver_id",
    FILTER_VALIDATE_INT
);

if (!$driverId || $driverId <= 0) {

    $_SESSION["driver_error"] = "Invalid driver ID.";

    header("Location: drivers.php");
    exit;
}

try {

    // Start transaction
    $conn->beginTransaction();

    // Find driver belonging to this owner
    $stmt = $conn->prepare(
        "SELECT d.user_id
         FROM drivers d
         INNER JOIN users u
            ON d.user_id = u.user_id
         WHERE d.driver_id = ?
           AND d.owner_id = ?
           AND u.role = 'driver'
         FOR UPDATE"
    );

    $stmt->execute([$driverId, $ownerId]);

    $driver = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$driver) {

        throw new RuntimeException(
            "Driver not found or access denied."
        );
    }

    // Keep trip history intact; reassign or remove trips first.
    if ($conn->query("SHOW TABLES LIKE 'trips'")->fetchColumn()) {
        $stmt = $conn->prepare(
            "SELECT COUNT(*)
             FROM trips
             WHERE driver_id = ?
               AND owner_id = ?"
        );
        $stmt->execute([$driverId, $ownerId]);

        if ((int)$stmt->fetchColumn() > 0) {
            throw new DomainException(
                "This driver has trip records. Reassign or delete those trips first."
            );
        }
    }

    // Remove the last known location when the driver account is removed.
    if ($conn->query("SHOW TABLES LIKE 'driver_locations'")->fetchColumn()) {
        $stmt = $conn->prepare(
            "DELETE FROM driver_locations
             WHERE driver_id = ?
               AND owner_id = ?"
        );
        $stmt->execute([$driverId, $ownerId]);
    }

    $driverUserId = $driver["user_id"];

    // Delete from drivers table
    $stmt = $conn->prepare(
        "DELETE FROM drivers
         WHERE driver_id = ?
           AND owner_id = ?"
    );

    $stmt->execute([$driverId, $ownerId]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException(
            "Driver deletion failed."
        );
    }

    // Delete driver login account
    $stmt = $conn->prepare(
        "DELETE FROM users
         WHERE user_id = ?
           AND role = 'driver'"
    );

    $stmt->execute([$driverUserId]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException(
            "Account deletion failed."
        );
    }

    // Save changes
    $conn->commit();

    $_SESSION["driver_success"] =
        "Driver deleted successfully.";

} catch (Throwable $ex) {

    // Undo changes if an error occurs
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log($ex->getMessage());

    if ($ex instanceof DomainException) {

        $_SESSION["driver_error"] = $ex->getMessage();

    } elseif ($ex instanceof PDOException &&
        (string)$ex->getCode() === "23000") {

        $_SESSION["driver_error"] =
            "Cannot delete driver because related records exist.";

    } else {

        $_SESSION["driver_error"] =
            "Unable to delete driver.";
    }
}

// Return to driver management page
header("Location: drivers.php");
exit;

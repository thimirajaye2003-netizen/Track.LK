
<?php
session_start();
require_once "config/db.php";

// Check owner login
if (!isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "owner") {
    header("Location: login.php");
    exit;
}

// Allow only POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: buses.php");
    exit;
}

$ownerId = $_SESSION["user_id"];

// Validate CSRF token
$token = $_POST["csrf_token"] ?? "";

if (empty($_SESSION["csrf_token"]) ||
    !is_string($token) ||
    !hash_equals($_SESSION["csrf_token"], $token)) {
    http_response_code(403);
    exit("Invalid request.");
}

// Get bus ID
$busId = filter_input(
    INPUT_POST,
    "bus_id",
    FILTER_VALIDATE_INT
);

if (!$busId || $busId <= 0) {
    header("Location: buses.php");
    exit;
}

try {

    $stmt = $conn->prepare(
        "SELECT COUNT(*) FROM drivers WHERE assigned_bus_id = ? AND owner_id = ?"
    );
    $stmt->execute([$busId, $ownerId]);
    if ((int)$stmt->fetchColumn() > 0) {
        $_SESSION["error"] = "Unassign this bus from its drivers before deleting it.";
        header("Location: buses.php");
        exit;
    }

    $tripCount = 0;
    if ($conn->query("SHOW TABLES LIKE 'trips'")->fetchColumn()) {
        $stmt = $conn->prepare(
            "SELECT COUNT(*) FROM trips WHERE bus_id = ? AND owner_id = ?"
        );
        $stmt->execute([$busId, $ownerId]);
        $tripCount = (int)$stmt->fetchColumn();
    }

    $maintenanceCount = 0;
    if ($conn->query("SHOW TABLES LIKE 'maintenance_records'")->fetchColumn()) {
        $stmt = $conn->prepare(
            "SELECT COUNT(*) FROM maintenance_records WHERE bus_id = ? AND owner_id = ?"
        );
        $stmt->execute([$busId, $ownerId]);
        $maintenanceCount = (int)$stmt->fetchColumn();
    }

    if ($tripCount > 0 || $maintenanceCount > 0) {
        $_SESSION["error"] =
            "This bus has trip or maintenance records. Remove those records first.";
        header("Location: buses.php");
        exit;
    }

    // Delete only the owner's bus
    $stmt = $conn->prepare(
        "DELETE FROM buses
         WHERE bus_id = ? AND owner_id = ?"
    );

    $stmt->execute([$busId, $ownerId]);

    if ($stmt->rowCount() > 0) {
        $_SESSION["success"] =
            "Bus deleted successfully.";
    } else {
        $_SESSION["error"] =
            "Bus not found or access denied.";
    }

} catch (PDOException $e) {

    if ($e->getCode() === "23000") {
        $_SESSION["error"] =
            "Cannot delete this bus because it has related records.";
    } else {
        error_log($e->getMessage());

        $_SESSION["error"] =
            "Unable to delete bus.";
    }
}

header("Location: buses.php");
exit;
?>

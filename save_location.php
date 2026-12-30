<?php
session_start();
require_once "config/db.php";
header("Content-Type: application/json; charset=utf-8");
if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "driver") {
    http_response_code(401);
    echo json_encode(["ok" => false, "message" => "Please sign in again."]);
    exit;
}
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["ok" => false, "message" => "POST required."]);
    exit;
}
$token = $_POST["csrf_token"] ?? "";
if (!is_string($token) || empty($_SESSION["csrf_token"]) || !hash_equals($_SESSION["csrf_token"], $token)) {
    http_response_code(403);
    echo json_encode(["ok" => false, "message" => "Invalid request. Refresh the driver page."]);
    exit;
}
$latText = $_POST["latitude"] ?? "";
$lonText = $_POST["longitude"] ?? "";
$accuracyText = $_POST["accuracy"] ?? "";
if (!is_string($latText) || !is_string($lonText) || !is_numeric($latText) || !is_numeric($lonText)) {
    http_response_code(422);
    echo json_encode(["ok" => false, "message" => "Invalid location coordinates."]);
    exit;
}
$latitude = (float)$latText;
$longitude = (float)$lonText;
$accuracy = $accuracyText === "" || !is_numeric($accuracyText) ? null : max(0, min(999999.99, (float)$accuracyText));
if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
    http_response_code(422);
    echo json_encode(["ok" => false, "message" => "Coordinates are outside valid ranges."]);
    exit;
}
$stmt = $conn->prepare("SELECT driver_id, owner_id, assigned_bus_id FROM drivers WHERE user_id = ? LIMIT 1");
$stmt->execute([(int)$_SESSION["user_id"]]);
$driver = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$driver) {
    http_response_code(403);
    echo json_encode(["ok" => false, "message" => "Driver account was not found."]);
    exit;
}
$stmt = $conn->prepare("INSERT INTO driver_locations (driver_id, owner_id, bus_id, latitude, longitude, accuracy_m) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE owner_id = VALUES(owner_id), bus_id = VALUES(bus_id), latitude = VALUES(latitude), longitude = VALUES(longitude), accuracy_m = VALUES(accuracy_m), updated_at = CURRENT_TIMESTAMP");
$stmt->execute([(int)$driver["driver_id"], (int)$driver["owner_id"], $driver["assigned_bus_id"] ? (int)$driver["assigned_bus_id"] : null, $latitude, $longitude, $accuracy]);
echo json_encode(["ok" => true]);

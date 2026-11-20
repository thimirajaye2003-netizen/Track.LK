
<?php
session_start();
require_once "config/db.php";

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST["name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($name === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid name and email.";
    } elseif (strlen($password) < 8) {
        $error = "Password must contain at least 8 characters.";
    } else {
        $stmt = $conn->prepare(
            "SELECT user_id FROM users WHERE email = ?"
        );
        $stmt->execute([$email]);

        if ($stmt->fetch()) {
            $error = "Email already registered.";
        } else {
            $hashedPassword = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            try {
                $stmt = $conn->prepare(
                    "INSERT INTO users
                    (full_name, email, password, role)
                    VALUES (?, ?, ?, 'owner')"
                );

                $stmt->execute([
                    $name,
                    $email,
                    $hashedPassword
                ]);

                $success = "Registration successful! You can now login.";
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $error = "Registration failed. Please try again.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - Track.LK</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #eef3f9;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
        }
        .box {
            background: white;
            padding: 30px;
            width: 340px;
            max-width: 85%;
            border-radius: 12px;
            box-shadow: 0 4px 20px #0001;
        }
        h2 { text-align: center; color: #1565c0; }
        input {
            width: 100%;
            padding: 12px;
            margin: 8px 0;
            box-sizing: border-box;
            border: 1px solid #ccc;
            border-radius: 6px;
        }
        button {
            width: 100%;
            padding: 12px;
            background: #1565c0;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
        }
        p { text-align: center; }
        .error { color: #c62828; }
        .success { color: #2e7d32; }
    </style>
</head>
<body>
    <div class="box">
        <h2>Track.LK Registration</h2>

        <?php if ($error): ?>
            <p class="error">
                <?= htmlspecialchars($error) ?>
            </p>
        <?php endif; ?>

        <?php if ($success): ?>
            <p class="success">
                <?= htmlspecialchars($success) ?>
            </p>
        <?php endif; ?>

        <form method="POST">
            <input type="text" name="name"
                   placeholder="Full Name" required>

            <input type="email" name="email"
                   placeholder="Email Address" required>

            <input type="password" name="password"
                   placeholder="Password (min 8 characters)"
                   minlength="8" required>

            <button type="submit">Register</button>
        </form>

        <p>Already have an account?
            <a href="login.php">Login</a>
        </p>
    </div>
</body>
</html>

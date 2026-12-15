<?php
session_start();
include "db.php";

if (isset($_SESSION["admin"])) {
    header("Location: dashboard.php");
    exit;
}

$error = "";
$success = "";

if (isset($_GET["reset"])) {
    $success = "Admin password has been reset. Please sign in with your new password.";
} elseif (isset($_GET["logged_out"])) {
    $success = "You have been logged out.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if (!($conn instanceof mysqli) || $conn->connect_error) {
        $error = "Database connection unavailable. Please start MySQL in XAMPP Control Panel.";
    } else {
        $stmt = $conn->prepare("SELECT id, username, full_name, password FROM admin WHERE username = ? OR email = ? LIMIT 1");
    $stmt->bind_param("ss", $username, $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows === 1) {
            $admin = $result->fetch_assoc();
            if (password_verify($password, $admin["password"])) {
                session_regenerate_id(true);
                unset($_SESSION["student_id"], $_SESSION["student_name"], $_SESSION["user_id"]);
                $_SESSION["admin"] = $admin["username"];
                $_SESSION["admin_id"] = (int)$admin["id"];
                $_SESSION["role"] = "admin";
                header("Location: dashboard.php");
                exit;
            }
        }
        $error = "Invalid username/email or password!";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - EduManage</title>
    <link rel="stylesheet" href="style.css">
    <script src="script.js" defer></script>
</head>
<body class="auth-page">
    <main class="auth-card">
        <a class="auth-brand" href="index.php"><span class="auth-brand-mark">E</span> EduManage</a>
        <p class="eyebrow">ADMINISTRATION</p>
        <h1>Welcome back</h1>
        <p class="auth-description">Sign in to manage students, academics, and institutional records.</p>

        <?php if ($success): ?>
            <div class="alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" class="auth-form">
            <div class="form-group">
                <label for="username">Username or Email</label>
                <input type="text" name="username" id="username" autocomplete="username" value="<?php echo htmlspecialchars($_POST["username"] ?? ""); ?>" required>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <div class="password-wrap">
                    <input type="password" name="password" id="password" autocomplete="current-password" required>
                    <button type="button" class="toggle-pass" onclick="togglePassword('password', this)">Show</button>
                </div>
            </div>

            <div style="display:flex;justify-content:flex-end;margin-bottom:10px;font-size:13px;">
                <a href="forgot_password.php?type=admin" style="text-decoration:none;font-weight:600;">Forgot Password?</a>
            </div>

            <button type="submit" class="btn auth-submit">Sign in to admin</button>
        </form>

        <div class="auth-footer">
            <a href="student_login.php">User / Student login</a>
            <a href="signup.php">User Sign Up</a>
            <a href="index.php">Back to home</a>
        </div>
    </main>
</body>
</html>

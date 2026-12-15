<?php
session_start();
include "db.php";

$type = ($_REQUEST["type"] ?? "user") === "admin" ? "admin" : "user";
$token = trim($_REQUEST["token"] ?? "");
$table = $type === "admin" ? "admin" : "users";

$error = "";
$validAccount = null;

if ($token !== "" && $conn instanceof mysqli && !$conn->connect_error) {
    $tokenHash = hash("sha256", $token);
    $stmt = $conn->prepare("SELECT id, username, reset_expires FROM `{$table}` WHERE reset_token = ? LIMIT 1");
    $stmt->bind_param("s", $tokenHash);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row && !empty($row["reset_expires"]) && strtotime($row["reset_expires"]) >= time()) {
        $validAccount = $row;
    } else {
        $error = "This password reset link is invalid or has expired.";
    }
} else {
    $error = "Missing password reset token.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && $validAccount) {
    $newPassword = $_POST["password"] ?? "";
    $confirm = $_POST["confirm_password"] ?? "";

    if (strlen($newPassword) < 6) {
        $error = "New password must be at least 6 characters.";
    } elseif ($newPassword !== $confirm) {
        $error = "Passwords do not match.";
    } else {
        $hashed = password_hash($newPassword, PASSWORD_DEFAULT);
        $upd = $conn->prepare("UPDATE `{$table}` SET password = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?");
        $upd->bind_param("si", $hashed, $validAccount["id"]);
        if ($upd->execute()) {
            $upd->close();

            // Keep student_accounts synced if this user is also in students
            if ($type === "user") {
                $uEmailRes = $conn->prepare("SELECT email FROM users WHERE id = ?");
                if ($uEmailRes) {
                    $uEmailRes->bind_param("i", $validAccount["id"]);
                    $uEmailRes->execute();
                    $uRow = $uEmailRes->get_result()->fetch_assoc();
                    $uEmailRes->close();

                    if ($uRow && !empty($uRow["email"])) {
                        $sFind = $conn->prepare("SELECT id FROM students WHERE email = ? LIMIT 1");
                        if ($sFind) {
                            $sFind->bind_param("s", $uRow["email"]);
                            $sFind->execute();
                            $sRow = $sFind->get_result()->fetch_assoc();
                            $sFind->close();
                            if ($sRow) {
                                $sUpd = $conn->prepare("INSERT INTO student_accounts (student_id, password_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)");
                                if ($sUpd) {
                                    $sUpd->bind_param("is", $sRow["id"], $hashed);
                                    $sUpd->execute();
                                    $sUpd->close();
                                }
                            }
                        }
                    }
                }
                header("Location: student_login.php?reset=1");
                exit;
            }

            header("Location: login.php?reset=1");
            exit;
        }
        $upd->close();
        $error = "Failed to update password. Please try again.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - EduManage</title>
    <link rel="stylesheet" href="style.css">
    <script src="script.js" defer></script>
</head>
<body class="auth-page">
    <main class="auth-card">
        <a class="auth-brand" href="index.php"><span class="auth-brand-mark">E</span> EduManage</a>
        <p class="eyebrow">SET NEW PASSWORD</p>
        <h1>Reset <?php echo $type === "admin" ? "Admin" : "User"; ?> Password</h1>
        <?php if ($validAccount): ?>
            <p class="auth-description">Updating password for <strong><?php echo htmlspecialchars($validAccount["username"]); ?></strong>.</p>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <?php if ($validAccount): ?>
            <form method="POST" class="auth-form">
                <input type="hidden" name="type" value="<?php echo htmlspecialchars($type); ?>">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

                <div class="form-group">
                    <label for="newPassword">New Password</label>
                    <div class="password-wrap">
                        <input type="password" id="newPassword" name="password" placeholder="Minimum 6 characters" required>
                        <button type="button" class="toggle-pass" onclick="togglePassword('newPassword', this)">Show</button>
                    </div>
                    <div class="strength-meter"><div id="resetStrengthBar" class="strength-bar"></div></div>
                    <span id="resetStrengthText" class="strength-text">Enter at least 6 characters</span>
                </div>

                <div class="form-group">
                    <label for="confirmNewPassword">Confirm New Password</label>
                    <div class="password-wrap">
                        <input type="password" id="confirmNewPassword" name="confirm_password" placeholder="Re-enter password" required>
                        <button type="button" class="toggle-pass" onclick="togglePassword('confirmNewPassword', this)">Show</button>
                    </div>
                    <span id="resetMatchHint" class="field-hint"></span>
                </div>

                <button type="submit" class="btn auth-submit">Update Password</button>
            </form>
        <?php else: ?>
            <a href="forgot_password.php?type=<?php echo htmlspecialchars($type); ?>" class="btn auth-submit">Request a New Reset Link</a>
        <?php endif; ?>

        <div class="auth-footer">
            <a href="<?php echo $type === "admin" ? "login.php" : "student_login.php"; ?>">Back to Login</a>
            <a href="index.php">Home</a>
        </div>
    </main>

    <script>
    document.addEventListener("DOMContentLoaded", () => {
        attachPasswordStrength("newPassword", "resetStrengthBar", "resetStrengthText", "confirmNewPassword", "resetMatchHint");
    });
    </script>
</body>
</html>

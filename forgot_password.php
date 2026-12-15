<?php
session_start();
include "db.php";

$accountType = ($_POST["account_type"] ?? $_GET["type"] ?? "user") === "admin" ? "admin" : "user";
$error = "";
$success = "";
$resetLink = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $accountType = ($_POST["account_type"] ?? "user") === "admin" ? "admin" : "user";
    $identifier = trim($_POST["identifier"] ?? "");

    if ($identifier === "") {
        $error = "Please enter your registered username, roll number, or email.";
    } elseif (!($conn instanceof mysqli) || $conn->connect_error) {
        $error = "Database connection unavailable. Please start MySQL in XAMPP Control Panel.";
    } else {
        if ($accountType === "admin") {
            $stmt = $conn->prepare("SELECT id, username, email FROM admin WHERE username = ? OR email = ? LIMIT 1");
            $stmt->bind_param("ss", $identifier, $identifier);
            $stmt->execute();
            $account = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$account) {
                $error = "No matching Admin account found for that username or email.";
            } else {
                $rawToken = bin2hex(random_bytes(32));
                $tokenHash = hash("sha256", $rawToken);
                $expiresAt = date("Y-m-d H:i:s", time() + 1800);

                $upd = $conn->prepare("UPDATE admin SET reset_token = ?, reset_expires = ? WHERE id = ?");
                $upd->bind_param("ssi", $tokenHash, $expiresAt, $account["id"]);
                $upd->execute();
                $upd->close();

                $resetLink = "reset_password.php?type=admin&token=" . urlencode($rawToken);
                $success = "Password reset link generated for Admin (" . htmlspecialchars($account["username"]) . "). Valid for 30 minutes.";
            }
        } else {
            // Look up in users first; if not found, check students table and auto-provision a linked users row if needed
            $stmt = $conn->prepare("SELECT id, username, email FROM users WHERE username = ? OR email = ? LIMIT 1");
            $stmt->bind_param("ss", $identifier, $identifier);
            $stmt->execute();
            $account = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$account) {
                $sStmt = $conn->prepare("SELECT id, roll_no, name, email, course, phone FROM students WHERE email = ? OR roll_no = ? LIMIT 1");
                if ($sStmt) {
                    $sStmt->bind_param("ss", $identifier, $identifier);
                    $sStmt->execute();
                    $stu = $sStmt->get_result()->fetch_assoc();
                    $sStmt->close();

                    if ($stu) {
                        $genUser = !empty($stu["roll_no"]) ? strtolower($stu["roll_no"]) : ("student_" . $stu["id"]);
                        $tempHash = password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT);
                        $roleVal = "student";
                        $insU = $conn->prepare("INSERT IGNORE INTO users (full_name, username, email, phone, role, course, password) VALUES (?, ?, ?, ?, ?, ?, ?)");
                        if ($insU) {
                            $insU->bind_param("sssssss", $stu["name"], $genUser, $stu["email"], $stu["phone"], $roleVal, $stu["course"], $tempHash);
                            $insU->execute();
                            $insU->close();
                        }
                        $reStmt = $conn->prepare("SELECT id, username, email FROM users WHERE email = ? LIMIT 1");
                        if ($reStmt) {
                            $reStmt->bind_param("s", $stu["email"]);
                            $reStmt->execute();
                            $account = $reStmt->get_result()->fetch_assoc();
                            $reStmt->close();
                        }
                    }
                }
            }

            if (!$account) {
                $error = "No matching User or Student account found for that username, roll number, or email.";
            } else {
                $rawToken = bin2hex(random_bytes(32));
                $tokenHash = hash("sha256", $rawToken);
                $expiresAt = date("Y-m-d H:i:s", time() + 1800);

                $upd = $conn->prepare("UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?");
                $upd->bind_param("ssi", $tokenHash, $expiresAt, $account["id"]);
                $upd->execute();
                $upd->close();

                $resetLink = "reset_password.php?type=user&token=" . urlencode($rawToken);
                $success = "Password reset link generated for User account (" . htmlspecialchars($account["username"]) . "). Valid for 30 minutes.";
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
    <title>Forgot Password - EduManage</title>
    <link rel="stylesheet" href="style.css">
    <script src="script.js" defer></script>
</head>
<body class="auth-page">
    <main class="auth-card">
        <a class="auth-brand" href="index.php"><span class="auth-brand-mark">E</span> EduManage</a>
        <p class="eyebrow">ACCOUNT RECOVERY</p>
        <h1>Forgot Password</h1>
        <p class="auth-description">Select your account type and enter your username, roll number, or email to reset your password.</p>

        <div class="auth-tabs" role="tablist">
            <button type="button" class="auth-tab <?php echo $accountType === "user" ? "active" : ""; ?>" data-type="user" onclick="switchResetType('user')">User / Student</button>
            <button type="button" class="auth-tab <?php echo $accountType === "admin" ? "active" : ""; ?>" data-type="admin" onclick="switchResetType('admin')">Administrator</button>
        </div>

        <?php if ($error): ?>
            <div class="alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert-success"><?php echo $success; ?></div>
            <div class="info-box">
                <strong>Reset Link Ready:</strong><br>
                <a href="<?php echo htmlspecialchars($resetLink); ?>" class="btn btn-sm" style="margin-top:8px;">Proceed to Reset Password &rarr;</a>
            </div>
        <?php endif; ?>

        <form method="POST" class="auth-form">
            <input type="hidden" name="account_type" id="accountTypeInput" value="<?php echo htmlspecialchars($accountType); ?>">
            <div class="form-group">
                <label for="identifier">Username, Roll Number, or Email</label>
                <input type="text" id="identifier" name="identifier" placeholder="Enter your username, roll no, or email" value="<?php echo htmlspecialchars($_POST["identifier"] ?? ""); ?>" required>
            </div>
            <button type="submit" class="btn auth-submit">Generate Reset Link</button>
        </form>

        <div class="auth-footer">
            <a href="student_login.php">User / Student Login</a>
            <a href="login.php">Admin Login</a>
            <a href="index.php">Home</a>
        </div>
    </main>

    <script>
    function switchResetType(type) {
        document.getElementById("accountTypeInput").value = type;
        document.querySelectorAll(".auth-tab").forEach((btn) => {
            btn.classList.toggle("active", btn.getAttribute("data-type") === type);
        });
    }
    </script>
</body>
</html>

<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$adminUsername = $_SESSION["admin"];
$success = "";
$err = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";
    if ($action === "update_profile") {
        $fullName = trim($_POST["full_name"] ?? "");
        $email    = trim($_POST["email"] ?? "");

        if ($fullName === "") {
            $err = "Full name is required.";
        } elseif ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err = "Please enter a valid email address.";
        } else {
            $emailVal = $email === "" ? null : $email;
            $upd = $conn->prepare("UPDATE admin SET full_name = ?, email = ? WHERE username = ?");
            $upd->bind_param("sss", $fullName, $emailVal, $adminUsername);
            if ($upd->execute()) {
                $success = "Admin profile details updated successfully!";
            } else {
                $err = "Error updating profile: " . $conn->error;
            }
            $upd->close();
        }
    } elseif ($action === "change_password") {
        $cur = $_POST["current_password"] ?? "";
        $new = $_POST["new_password"] ?? "";
        $cnf = $_POST["confirm_password"] ?? "";

        $stmt = $conn->prepare("SELECT password FROM admin WHERE username = ?");
        $stmt->bind_param("s", $adminUsername);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || !password_verify($cur, $row["password"])) {
            $err = "Current password is incorrect.";
        } elseif (strlen($new) < 6) {
            $err = "New password must be at least 6 characters.";
        } elseif ($new !== $cnf) {
            $err = "New passwords do not match.";
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $upd = $conn->prepare("UPDATE admin SET password = ? WHERE username = ?");
            $upd->bind_param("ss", $hash, $adminUsername);
            $upd->execute();
            $upd->close();
            $success = "Admin password updated successfully!";
        }
    }
}

$stmt = $conn->prepare("SELECT id, username, email, full_name, created_at FROM admin WHERE username = ?");
$stmt->bind_param("s", $adminUsername);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();
$stmt->close();

$page_title = "Admin Profile";
$active_page = "profile";
include "header.php";
?>

<div class="page-header">
    <div>
        <h1>Admin Profile &amp; Security</h1>
        <p style="color:#64748b;">Manage administrator recovery email and account credentials.</p>
    </div>
</div>

<?php if ($success): ?><div class="alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

<div class="dashboard-content-grid">
    <div class="panel">
        <h3>⚙️ Account Details</h3>
        <form method="POST">
            <input type="hidden" name="action" value="update_profile">
            <div class="form-group">
                <label>Admin Username</label>
                <input value="<?php echo htmlspecialchars($admin["username"]); ?>" disabled>
            </div>
            <div class="form-group">
                <label>Full Name</label>
                <input name="full_name" value="<?php echo htmlspecialchars($admin["full_name"] ?? "Administrator"); ?>" required>
            </div>
            <div class="form-group">
                <label>Recovery Email (used for Forgot Password)</label>
                <input type="email" name="email" placeholder="admin@edumanage.edu" value="<?php echo htmlspecialchars($admin["email"] ?? ""); ?>">
            </div>
            <button type="submit" class="btn">Save Details</button>
        </form>
    </div>

    <div class="panel">
        <h3>🔐 Change Password</h3>
        <form method="POST">
            <input type="hidden" name="action" value="change_password">
            <div class="form-group">
                <label>Current Password</label>
                <div class="password-wrap">
                    <input type="password" id="a_cur" name="current_password" required>
                    <button type="button" class="toggle-pass" onclick="togglePassword('a_cur', this)">Show</button>
                </div>
            </div>
            <div class="form-group">
                <label>New Password</label>
                <div class="password-wrap">
                    <input type="password" id="a_new" name="new_password" required>
                    <button type="button" class="toggle-pass" onclick="togglePassword('a_new', this)">Show</button>
                </div>
                <div class="strength-meter"><div id="adminStrengthBar" class="strength-bar"></div></div>
                <span id="adminStrengthText" class="strength-text">Enter at least 6 characters</span>
            </div>
            <div class="form-group">
                <label>Confirm New Password</label>
                <div class="password-wrap">
                    <input type="password" id="a_conf" name="confirm_password" required>
                    <button type="button" class="toggle-pass" onclick="togglePassword('a_conf', this)">Show</button>
                </div>
                <span id="adminMatchHint" class="field-hint"></span>
            </div>
            <button type="submit" class="btn">Update Password</button>
        </form>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", () => {
    attachPasswordStrength("a_new", "adminStrengthBar", "adminStrengthText", "a_conf", "adminMatchHint");
});
</script>

<?php include "footer.php"; ?>

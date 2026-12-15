<?php
session_start();
include "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php?role=user");
    exit;
}

$userId = (int)$_SESSION["user_id"];
$success = "";
$error = "";

// Handle profile update or password change
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";
    if ($action === "update_profile") {
        $fullName = trim($_POST["full_name"] ?? "");
        $email    = trim($_POST["email"] ?? "");
        $phone    = trim($_POST["phone"] ?? "");
        $course   = trim($_POST["course"] ?? "");

        if (strlen($fullName) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Enter a valid full name and email address.";
        } else {
            $chk = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $chk->bind_param("si", $email, $userId);
            $chk->execute();
            $dup = $chk->get_result()->num_rows > 0;
            $chk->close();

            if ($dup) {
                $error = "That email is already used by another user.";
            } else {
                $upd = $conn->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, course = ? WHERE id = ?");
                $upd->bind_param("ssssi", $fullName, $email, $phone, $course, $userId);
                if ($upd->execute()) {
                    $_SESSION["user_name"] = $fullName;
                    $_SESSION["user_email"] = $email;
                    $_SESSION["user_course"] = $course;
                    $success = "Profile updated successfully!";
                } else {
                    $error = "Could not update profile.";
                }
                $upd->close();
            }
        }
    } elseif ($action === "change_password") {
        $currentPw = $_POST["current_password"] ?? "";
        $newPw     = $_POST["new_password"] ?? "";
        $confirmPw = $_POST["confirm_password"] ?? "";

        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || !password_verify($currentPw, $row["password"])) {
            $error = "Current password is incorrect.";
        } elseif (strlen($newPw) < 6) {
            $error = "New password must be at least 6 characters.";
        } elseif ($newPw !== $confirmPw) {
            $error = "New passwords do not match.";
        } else {
            $hashed = password_hash($newPw, PASSWORD_DEFAULT);
            $upd = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $upd->bind_param("si", $hashed, $userId);
            $upd->execute();
            $upd->close();
            $success = "Password changed successfully!";
        }
    }
}

// Fetch fresh user info
$stmt = $conn->prepare("SELECT id, full_name, username, email, phone, role, course, created_at FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    header("Location: logout.php");
    exit;
}

$courses = getCourseOptions($conn);
$notices = [];
$nRes = $conn->query("SELECT title, content, COALESCE(NULLIF(category, ''), 'General') AS category, created_at FROM notices WHERE LOWER(audience) IN ('all', 'students') ORDER BY id DESC LIMIT 6");
if ($nRes) {
    while ($r = $nRes->fetch_assoc()) {
        $notices[] = $r;
    }
}

$studentCountRes = $conn->query("SELECT COUNT(*) AS cnt FROM students");
$totalStudents = $studentCountRes ? (int)$studentCountRes->fetch_assoc()["cnt"] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>User Portal | EduManage</title>
    <link rel="stylesheet" href="style.css">
    <script src="script.js" defer></script>
</head>
<body>
<header class="navbar">
    <h2>🎓 EduManage User Portal</h2>
    <nav>
        <span>Welcome, <strong><?php echo htmlspecialchars($user["full_name"]); ?></strong></span>
        <a href="index.php">Home</a>
        <button type="button" id="themeToggle" class="theme-btn">🌙 Dark Mode</button>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<div class="container">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
        <div>
            <h1>Hello, <?php echo htmlspecialchars($user["full_name"]); ?></h1>
            <p style="color:var(--muted);">
                Role: <span class="badge badge-green"><?php echo htmlspecialchars(ucfirst($user["role"])); ?></span>
                <?php if (!empty($user["course"])): ?>
                    &bull; Course: <span class="badge badge-blue"><?php echo htmlspecialchars($user["course"]); ?></span>
                <?php endif; ?>
                &bull; Member since <?php echo htmlspecialchars(date("M Y", strtotime($user["created_at"]))); ?>
            </p>
        </div>
        <?php if ($user["role"] === "faculty"): ?>
            <div>
                <a href="faculty_portal.php" class="btn">📋 Open Department Leave Portal &rarr;</a>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($success): ?>
        <p class="success"><?php echo htmlspecialchars($success); ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p class="error"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <div class="stats-grid">
        <div class="dashboard-card">
            <h3>Available Courses</h3>
            <h1 data-count="<?php echo count($courses); ?>"><?php echo count($courses); ?></h1>
        </div>
        <div class="dashboard-card">
            <h3>Campus Announcements</h3>
            <h1 data-count="<?php echo count($notices); ?>"><?php echo count($notices); ?></h1>
        </div>
        <div class="dashboard-card">
            <h3>Enrolled Students</h3>
            <h1 data-count="<?php echo $totalStudents; ?>"><?php echo $totalStudents; ?></h1>
        </div>
    </div>

    <div class="grid-2">
        <div class="panel">
            <h3>My Profile</h3>
            <form method="POST">
                <input type="hidden" name="action" value="update_profile">
                <div class="form-group">
                    <label>Username</label>
                    <input value="<?php echo htmlspecialchars($user["username"]); ?>" disabled>
                </div>
                <div class="form-group">
                    <label for="u_name">Full Name</label>
                    <input id="u_name" name="full_name" value="<?php echo htmlspecialchars($user["full_name"]); ?>" required>
                </div>
                <div class="form-group">
                    <label for="u_email">Email Address</label>
                    <input id="u_email" type="email" name="email" value="<?php echo htmlspecialchars($user["email"]); ?>" required>
                </div>
                <div class="form-group">
                    <label for="u_phone">Phone</label>
                    <input id="u_phone" name="phone" value="<?php echo htmlspecialchars($user["phone"] ?? ""); ?>">
                </div>
                <div class="form-group">
                    <label for="u_course">Course</label>
                    <select id="u_course" name="course">
                        <option value="">None Selected</option>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?php echo htmlspecialchars($c["code"]); ?>" <?php echo ($user["course"] === $c["code"]) ? "selected" : ""; ?>>
                                <?php echo htmlspecialchars($c["code"] . " - " . $c["name"]); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit">Save Profile</button>
            </form>
        </div>

        <div class="panel">
            <h3>Change Password</h3>
            <form method="POST">
                <input type="hidden" name="action" value="change_password">
                <div class="form-group">
                    <label for="curPw">Current Password</label>
                    <div class="password-wrap">
                        <input type="password" id="curPw" name="current_password" required>
                        <button type="button" class="toggle-pass" onclick="togglePassword('curPw', this)">Show</button>
                    </div>
                </div>
                <div class="form-group">
                    <label for="userNewPw">New Password</label>
                    <div class="password-wrap">
                        <input type="password" id="userNewPw" name="new_password" required>
                        <button type="button" class="toggle-pass" onclick="togglePassword('userNewPw', this)">Show</button>
                    </div>
                    <div class="strength-meter"><div id="userStrengthBar" class="strength-bar"></div></div>
                    <span id="userStrengthText" class="strength-text">Enter at least 6 characters</span>
                </div>
                <div class="form-group">
                    <label for="userConfPw">Confirm New Password</label>
                    <div class="password-wrap">
                        <input type="password" id="userConfPw" name="confirm_password" required>
                        <button type="button" class="toggle-pass" onclick="togglePassword('userConfPw', this)">Show</button>
                    </div>
                    <span id="userMatchHint" class="field-hint"></span>
                </div>
                <button type="submit">Update Password</button>
            </form>
        </div>
    </div>

    <div class="panel">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
            <h3 style="margin:0;">Dynamic Course Explorer</h3>
            <input type="search" id="courseSearchInput" placeholder="Filter courses by code, name, or department..." style="max-width:320px;margin:0;">
        </div>
        <div class="stats-grid" style="margin:0;">
            <?php foreach ($courses as $c): ?>
                <div class="dashboard-card" data-course-card="1">
                    <span class="badge badge-blue"><?php echo htmlspecialchars($c["code"]); ?></span>
                    <h4 style="margin:10px 0 6px;"><?php echo htmlspecialchars($c["name"]); ?></h4>
                    <p style="font-size:13px;color:var(--muted);">
                        Dept: <?php echo htmlspecialchars($c["department"]); ?><br>
                        Duration: <?php echo htmlspecialchars($c["duration"]); ?> &bull; Credits: <?php echo (int)$c["credits"]; ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="panel">
        <h3>Campus Notices &amp; Announcements</h3>
        <?php if (empty($notices)): ?>
            <p style="color:var(--muted);">No notices at the moment.</p>
        <?php else: ?>
            <?php foreach ($notices as $n): ?>
                <div class="notice-item">
                    <div class="notice-meta">
                        <span class="badge badge-amber"><?php echo htmlspecialchars($n["category"]); ?></span>
                        &bull; <?php echo htmlspecialchars(date("M d, Y", strtotime($n["created_at"]))); ?>
                    </div>
                    <h4><?php echo htmlspecialchars($n["title"]); ?></h4>
                    <p><?php echo nl2br(htmlspecialchars($n["content"])); ?></p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", () => {
    attachPasswordStrength("userNewPw", "userStrengthBar", "userStrengthText", "userConfPw", "userMatchHint");
});
</script>
</body>
</html>

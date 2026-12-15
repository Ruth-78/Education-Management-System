<?php
session_start();
include "db.php";

// Direct student demo login handler
if (isset($_GET["demo_id"])) {
    $demoId = (int)$_GET["demo_id"];
    if ($conn instanceof mysqli && !$conn->connect_error) {
        $stmt = $conn->prepare("SELECT id, name FROM students WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $demoId);
            $stmt->execute();
            $st = $stmt->get_result()->fetch_assoc();
            if ($st) {
                session_regenerate_id(true);
                unset($_SESSION["admin"], $_SESSION["faculty_id"], $_SESSION["faculty_name"], $_SESSION["faculty_department"], $_SESSION["user_role"]);
                $_SESSION["student_id"] = (int)$st["id"];
                $_SESSION["student_name"] = $st["name"];
                header("Location: student_dashboard.php");
                exit;
            }
        }
    }
    $_SESSION["student_id"] = $demoId > 0 ? $demoId : 1;
    $_SESSION["student_name"] = ($demoId === 2) ? "Deepika Raman" : (($demoId === 4) ? "Sneha Patel" : "Arun Kumar");
    header("Location: student_dashboard.php");
    exit;
}

// Direct teacher / faculty demo login handler
if (isset($_GET["demo_faculty"])) {
    $facCode = trim($_GET["demo_faculty"]);
    if ($conn instanceof mysqli && !$conn->connect_error) {
        $fStmt = $conn->prepare("SELECT id, faculty_id, name, email, department FROM faculty WHERE faculty_id = ? LIMIT 1");
        if ($fStmt) {
            $fStmt->bind_param("s", $facCode);
            $fStmt->execute();
            $fac = $fStmt->get_result()->fetch_assoc();
            $fStmt->close();
            if ($fac) {
                session_regenerate_id(true);
                unset($_SESSION["admin"], $_SESSION["student_id"], $_SESSION["student_name"]);
                $_SESSION["faculty_id"] = (int)$fac["id"];
                $_SESSION["faculty_name"] = $fac["name"];
                $_SESSION["faculty_department"] = $fac["department"];
                $_SESSION["user_role"] = "faculty";
                header("Location: faculty_portal.php");
                exit;
            }
        }
    }
}

if (($_SESSION["user_role"] ?? "") === "faculty" && !empty($_SESSION["faculty_department"])) {
    header("Location: faculty_portal.php");
    exit;
}
if (isset($_SESSION["student_id"])) {
    header("Location: student_dashboard.php");
    exit;
}
if (isset($_SESSION["user_id"])) {
    header("Location: user_dashboard.php");
    exit;
}

$error = "";
$success = "";

if (isset($_GET["registered"])) {
    $success = "Account created successfully! Please sign in with your credentials.";
} elseif (isset($_GET["reset"])) {
    $success = "Your password has been reset successfully. You can now sign in.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $identifier = trim($_POST["identifier"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($identifier !== "" && $password !== "") {
        if (!($conn instanceof mysqli) || $conn->connect_error) {
            if (($identifier === "2024MCA01" || $identifier === "arun.k@student.edu") && ($password === "student123" || $password === "admin123")) {
                $_SESSION["student_id"] = 1;
                $_SESSION["student_name"] = "Arun Kumar";
                header("Location: student_dashboard.php");
                exit;
            }
            $error = "Database connection unavailable. Please start MySQL in XAMPP Control Panel.";
        } else {
            // 1. Check registered portal users (Student, Teacher/Faculty, or User from signup.php / synced faculty)
            $uStmt = $conn->prepare("SELECT id, full_name, username, email, role, course, department, password FROM users WHERE username = ? OR email = ? LIMIT 1");
            if ($uStmt) {
                $uStmt->bind_param("ss", $identifier, $identifier);
                $uStmt->execute();
                $u = $uStmt->get_result()->fetch_assoc();
                $uStmt->close();

                if ($u && password_verify($password, $u["password"])) {
                    session_regenerate_id(true);
                    unset($_SESSION["admin"]);
                    $_SESSION["user_id"] = (int)$u["id"];
                    $_SESSION["user"] = $u["username"];
                    $_SESSION["user_name"] = $u["full_name"];
                    $_SESSION["user_email"] = $u["email"];
                    $_SESSION["user_role"] = $u["role"];
                    $_SESSION["user_course"] = $u["course"];
                    $_SESSION["role"] = "user";

                    if ($u["role"] === "faculty") {
                        unset($_SESSION["student_id"], $_SESSION["student_name"]);
                        $_SESSION["faculty_name"] = $u["full_name"];
                        $_SESSION["faculty_department"] = $u["department"] ?: "Department of Computer Applications";
                        header("Location: faculty_portal.php");
                        exit;
                    }

                    if ($u["role"] === "student") {
                        $sChk = $conn->prepare("SELECT id, name FROM students WHERE email = ? LIMIT 1");
                        if ($sChk) {
                            $sChk->bind_param("s", $u["email"]);
                            $sChk->execute();
                            $stRow = $sChk->get_result()->fetch_assoc();
                            $sChk->close();
                            if ($stRow) {
                                $_SESSION["student_id"] = (int)$stRow["id"];
                                $_SESSION["student_name"] = $stRow["name"];
                                header("Location: student_dashboard.php");
                                exit;
                            }
                        }
                    }
                    header("Location: user_dashboard.php");
                    exit;
                }
            }

            // 2. Check existing Teachers in faculty table (by Faculty ID or Email)
            $fStmt = $conn->prepare("SELECT id, faculty_id, name, email, department FROM faculty WHERE faculty_id = ? OR email = ? LIMIT 1");
            if ($fStmt) {
                $fStmt->bind_param("ss", $identifier, $identifier);
                $fStmt->execute();
                $fac = $fStmt->get_result()->fetch_assoc();
                $fStmt->close();

                if ($fac) {
                    $uFacChk = $conn->prepare("SELECT password FROM users WHERE email = ? AND role = 'faculty' LIMIT 1");
                    $uFac = null;
                    if ($uFacChk) {
                        $uFacChk->bind_param("s", $fac["email"]);
                        $uFacChk->execute();
                        $uFac = $uFacChk->get_result()->fetch_assoc();
                        $uFacChk->close();
                    }

                    $facValid = ($uFac && password_verify($password, $uFac["password"])) || (!$uFac && $password === "faculty123");
                    if ($facValid) {
                        session_regenerate_id(true);
                        unset($_SESSION["admin"], $_SESSION["student_id"], $_SESSION["student_name"]);
                        $_SESSION["faculty_id"] = (int)$fac["id"];
                        $_SESSION["faculty_name"] = $fac["name"];
                        $_SESSION["faculty_department"] = $fac["department"];
                        $_SESSION["user_role"] = "faculty";
                        header("Location: faculty_portal.php");
                        exit;
                    }
                }
            }

            // 3. Check existing Students / student_accounts (Roll Number or Email)
            $stuStmt = $conn->prepare("SELECT id, name, email, roll_no FROM students WHERE email = ? OR roll_no = ? LIMIT 1");
            if ($stuStmt) {
                $stuStmt->bind_param("ss", $identifier, $identifier);
                $stuStmt->execute();
                $stu = $stuStmt->get_result()->fetch_assoc();
                $stuStmt->close();

                if ($stu) {
                    $accStmt = $conn->prepare("SELECT password_hash FROM student_accounts WHERE student_id = ? LIMIT 1");
                    $accStmt->bind_param("i", $stu["id"]);
                    $accStmt->execute();
                    $acc = $accStmt->get_result()->fetch_assoc();
                    $accStmt->close();

                    $isValid = false;
                    if ($acc && password_verify($password, $acc["password_hash"])) {
                        $isValid = true;
                    } elseif (!$acc && ($password === "student123" || $password === "admin123")) {
                        $isValid = true;
                        $newHash = password_hash("student123", PASSWORD_DEFAULT);
                        $insAcc = $conn->prepare("INSERT INTO student_accounts (student_id, password_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)");
                        if ($insAcc) {
                            $insAcc->bind_param("is", $stu["id"], $newHash);
                            $insAcc->execute();
                            $insAcc->close();
                        }
                    }

                    if ($isValid) {
                        session_regenerate_id(true);
                        unset($_SESSION["admin"], $_SESSION["faculty_id"], $_SESSION["faculty_name"], $_SESSION["faculty_department"], $_SESSION["user_role"]);
                        $_SESSION["student_id"] = (int)$stu["id"];
                        $_SESSION["student_name"] = $stu["name"];
                        header("Location: student_dashboard.php");
                        exit;
                    }
                }
            }

            if (($identifier === "2024MCA01" || $identifier === "arun.k@student.edu") && ($password === "student123" || $password === "admin123")) {
                $_SESSION["student_id"] = 1;
                $_SESSION["student_name"] = "Arun Kumar";
                header("Location: student_dashboard.php");
                exit;
            }

            $error = "Invalid login details. Please check your username, ID, email, and password.";
        }
    } else {
        $error = "Please fill in all required fields.";
    }
}

$demoFacultyList = [];
if ($conn instanceof mysqli && !$conn->connect_error) {
    $dfRes = @$conn->query("SELECT faculty_id, name, department FROM faculty ORDER BY id ASC LIMIT 4");
    if ($dfRes) {
        while ($dfRow = $dfRes->fetch_assoc()) {
            $demoFacultyList[] = $dfRow;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User, Teacher &amp; Student Login - EduManage</title>
    <link rel="stylesheet" href="style.css?v=20261125">
    <script src="script.js?v=20261125" defer></script>
</head>
<body class="auth-page">
    <main class="auth-card" style="max-width: 500px;">
        <a class="auth-brand" href="index.php"><span class="auth-brand-mark">E</span> EduManage</a>
        <p class="eyebrow">STUDENT, TEACHER &amp; USER PORTAL</p>
        <h1>Welcome back</h1>
        <p class="auth-description">Sign in as a Student, Teacher / Faculty, or Registered User.</p>

        <?php if ($success): ?>
            <div class="alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" class="auth-form">
            <div class="form-group">
                <label for="identifier">Username, Roll No, Faculty ID, or Email</label>
                <input type="text" name="identifier" id="identifier" placeholder="e.g. username, 2024MCA01, FAC-001, or email" autocomplete="username" value="<?php echo htmlspecialchars($_POST["identifier"] ?? ""); ?>" required>
            </div>
            <div class="form-group">
                <label for="password">Password <small style="color: #64748b; font-weight: normal;">(Demo: student123 / faculty123)</small></label>
                <div class="password-wrap">
                    <input type="password" name="password" id="password" placeholder="••••••••" autocomplete="current-password" required>
                    <button type="button" class="toggle-pass" onclick="togglePassword('password', this)">Show</button>
                </div>
            </div>

            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;font-size:13px;">
                <a href="signup.php" style="text-decoration:none;font-weight:600;">Create User / Teacher Account</a>
                <a href="forgot_password.php?type=user" style="text-decoration:none;font-weight:600;">Forgot Password?</a>
            </div>

            <button type="submit" class="btn auth-submit">Sign in to Portal &rarr;</button>
        </form>

        <!-- One-Click Instant Demo Access -->
        <div class="demo-access-panel" style="margin-top: 20px; padding: 16px; background: #f0f4fc; border: 1px dashed #93c5fd; border-radius: 12px;">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px;">
                <span style="font-size: 11px; font-weight: 700; color: #1e40af; text-transform: uppercase; letter-spacing: 0.5px;">⚡ Instant Demo Login (1-Click)</span>
                <span style="font-size: 10px; background: #dbeafe; color: #1e40af; padding: 2px 8px; border-radius: 99px;">Student &amp; Teacher</span>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                <a href="student_login.php?demo_id=1" style="text-align: left; padding: 8px 10px; font-size: 11px; background: #ffffff; color: #1e3a8a; border: 1px solid #bfdbfe; text-decoration: none; border-radius: 6px; display: block;">
                    <strong>Arun Kumar (Student)</strong><br>
                    <small style="color: #64748b;">MCA • Computer Applications</small>
                </a>
                <a href="student_login.php?demo_id=4" style="text-align: left; padding: 8px 10px; font-size: 11px; background: #ffffff; color: #b91c1c; border: 1px solid #fecaca; text-decoration: none; border-radius: 6px; display: block;">
                    <strong>Sneha Patel (Student)</strong><br>
                    <small style="color: #dc2626;">BCA • Shortage Demo</small>
                </a>
                <?php if (!empty($demoFacultyList)): ?>
                    <?php foreach ($demoFacultyList as $df): ?>
                        <a href="student_login.php?demo_faculty=<?php echo urlencode($df["faculty_id"]); ?>" style="text-align: left; padding: 8px 10px; font-size: 11px; background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; text-decoration: none; border-radius: 6px; display: block;">
                            <strong><?php echo htmlspecialchars($df["name"]); ?> (Teacher)</strong><br>
                            <small style="color: #059669;"><?php echo htmlspecialchars($df["department"]); ?></small>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <a href="student_login.php?demo_faculty=FAC-001" style="text-align: left; padding: 8px 10px; font-size: 11px; background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; text-decoration: none; border-radius: 6px; display: block;">
                        <strong>Dr. S. Ramesh (Teacher)</strong><br>
                        <small style="color: #059669;">Computer Applications Leaves</small>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="auth-footer" style="margin-top: 18px;">
            <a href="login.php">Administrator Login</a>
            <a href="index.php">Back to Home</a>
        </div>
    </main>
</body>
</html>

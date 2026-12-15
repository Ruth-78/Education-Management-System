<?php
session_start();
include "db.php";

$courses = getCourseOptions($conn);
$departments = getDepartmentOptions($conn);
$validCourseCodes = array_map(fn($c) => (string)$c["code"], $courses);
$validDeptNames = array_map(fn($d) => (string)$d["dept_name"], $departments);

$error = "";
$fieldErrors = [];
$fullName = trim(preg_replace('/\s+/', ' ', $_POST["full_name"] ?? ""));
$username = trim($_POST["username"] ?? "");
$email    = trim($_POST["email"] ?? "");
$phone    = trim($_POST["phone"] ?? "");
$role     = $_POST["role"] ?? "student";
$course   = trim($_POST["course"] ?? "MCA");
$department = trim($_POST["department"] ?? "");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $password = $_POST["password"] ?? "";
    $confirm  = $_POST["confirm_password"] ?? "";

    // Section 1: Personal & Contact Validation
    if (strlen($fullName) < 3 || strlen($fullName) > 100) {
        $fieldErrors["full_name"] = "Full name must be between 3 and 100 characters.";
    } elseif (!preg_match('/^[A-Za-z][A-Za-z\s.\'-]{2,99}$/', $fullName)) {
        $fieldErrors["full_name"] = "Full name must start with a letter and contain only letters, spaces, dots, hyphens, or apostrophes.";
    }

    if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $username) || !preg_match('/[A-Za-z]/', $username)) {
        $fieldErrors["username"] = "Username must be 3–30 characters (letters, numbers, _) and include at least 1 letter.";
    }

    if (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $fieldErrors["email"] = "Please enter a valid email address (e.g. you@example.com).";
    }

    if ($phone !== "") {
        $phoneDigits = preg_replace('/\D/', '', $phone);
        if (!preg_match('/^\+?[0-9\s\-()]{10,18}$/', $phone) || strlen($phoneDigits) < 10 || strlen($phoneDigits) > 15) {
            $fieldErrors["phone"] = "Phone number must contain 10–15 digits (optional +, spaces, or dashes).";
        }
    }

    // Section 2: Account Role & Academic Routing Validation
    if (!in_array($role, ["student", "faculty", "user"], true)) {
        $fieldErrors["role"] = "Please select a valid account role.";
    }

    if ($role === "faculty") {
        $course = "";
        if ($department === "" || !in_array($department, $validDeptNames, true)) {
            $fieldErrors["department"] = "Please select a valid department for a Teacher / Faculty account.";
        }
    } elseif ($role === "student") {
        if ($course === "" || !in_array($course, $validCourseCodes, true)) {
            $fieldErrors["course"] = "Please select your enrolled course.";
        }
        if ($department !== "" && !in_array($department, $validDeptNames, true)) {
            $fieldErrors["department"] = "Please select a valid department or leave blank for auto-assignment.";
        }
        if ($department === "" && $course !== "" && !isset($fieldErrors["course"])) {
            $department = resolveDepartmentForCourse($conn, $course);
        }
    } else {
        if ($course !== "" && !in_array($course, $validCourseCodes, true)) {
            $fieldErrors["course"] = "Selected course is invalid.";
        }
        if ($department !== "" && !in_array($department, $validDeptNames, true)) {
            $fieldErrors["department"] = "Selected department is invalid.";
        }
    }

    // Section 3: Password & Security Validation
    $pwIssues = [];
    if (strlen($password) < 6 || strlen($password) > 72) {
        $pwIssues[] = "6–72 characters";
    }
    if (!preg_match('/[A-Za-z]/', $password)) {
        $pwIssues[] = "at least 1 letter";
    }
    if (!preg_match('/\d/', $password)) {
        $pwIssues[] = "at least 1 number";
    }
    if ($password !== "" && trim($password) === "") {
        $pwIssues[] = "cannot be only spaces";
    }
    if (!empty($pwIssues)) {
        $fieldErrors["password"] = "Password must include: " . implode(", ", $pwIssues) . ".";
    }

    if ($confirm === "") {
        $fieldErrors["confirm_password"] = "Please re-enter your password.";
    } elseif ($password !== $confirm) {
        $fieldErrors["confirm_password"] = "Passwords do not match.";
    }

    if (!($conn instanceof mysqli) || $conn->connect_error) {
        $error = "Database connection unavailable. Please make sure MySQL is started in XAMPP Control Panel.";
    } elseif (!empty($fieldErrors)) {
        $error = "Please correct the highlighted fields in each section before submitting.";
    } else {
        // Uniqueness checks per field
        $chkUser = $conn->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
        if ($chkUser) {
            $chkUser->bind_param("s", $username);
            $chkUser->execute();
            if ($chkUser->get_result()->num_rows > 0) {
                $fieldErrors["username"] = "This username is already taken.";
            }
            $chkUser->close();
        }

        $chkEmail = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        if ($chkEmail) {
            $chkEmail->bind_param("s", $email);
            $chkEmail->execute();
            if ($chkEmail->get_result()->num_rows > 0) {
                $fieldErrors["email"] = "This email address is already registered.";
            }
            $chkEmail->close();
        }

        if (!empty($fieldErrors)) {
            $error = "That username or email is already registered.";
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (full_name, username, email, phone, role, course, department, password) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssssss", $fullName, $username, $email, $phone, $role, $course, $department, $hashed);
            if ($stmt->execute()) {
                $stmt->close();

                // Link Student Portal profile when registering as Student
                if ($role === "student") {
                    $sCourse = $course !== "" ? $course : "MCA";
                    $sChk = $conn->prepare("SELECT id FROM students WHERE email = ? LIMIT 1");
                    $sChk->bind_param("s", $email);
                    $sChk->execute();
                    $existingStu = $sChk->get_result()->fetch_assoc();
                    $sChk->close();

                    $stuId = 0;
                    if ($existingStu) {
                        $stuId = (int)$existingStu["id"];
                    } else {
                        $rollNo = strtoupper(date("Y") . preg_replace('/[^A-Za-z0-9]/', '', $sCourse) . str_pad((string)mt_rand(10, 999), 3, "0", STR_PAD_LEFT));
                        $sIns = $conn->prepare("INSERT INTO students (roll_no, name, email, course, phone) VALUES (?, ?, ?, ?, ?)");
                        if ($sIns) {
                            $sIns->bind_param("sssss", $rollNo, $fullName, $email, $sCourse, $phone);
                            if ($sIns->execute()) {
                                $stuId = (int)$sIns->insert_id;
                            }
                            $sIns->close();
                        }
                    }

                    if ($stuId > 0) {
                        $acc = $conn->prepare("INSERT INTO student_accounts (student_id, password_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)");
                        if ($acc) {
                            $acc->bind_param("is", $stuId, $hashed);
                            $acc->execute();
                            $acc->close();
                        }
                    }
                } elseif ($role === "faculty") {
                    // Register in faculty table if not already present so department faculty list stays synced
                    $fChk = $conn->prepare("SELECT id FROM faculty WHERE email = ? LIMIT 1");
                    if ($fChk) {
                        $fChk->bind_param("s", $email);
                        $fChk->execute();
                        $hasFac = $fChk->get_result()->num_rows > 0;
                        $fChk->close();
                        if (!$hasFac) {
                            $facCode = "FAC-" . str_pad((string)mt_rand(100, 999), 3, "0", STR_PAD_LEFT);
                            $desig = "Assistant Professor";
                            $joinDate = date("Y-m-d");
                            $fIns = $conn->prepare("INSERT INTO faculty (faculty_id, name, email, phone, department, designation, joining_date) VALUES (?, ?, ?, ?, ?, ?, ?)");
                            if ($fIns) {
                                $fIns->bind_param("sssssss", $facCode, $fullName, $email, $phone, $department, $desig, $joinDate);
                                $fIns->execute();
                                $fIns->close();
                            }
                        }
                    }
                }

                header("Location: student_login.php?registered=1");
                exit;
            }
            $stmt->close();
            $error = "Could not create account. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Sign Up - EduManage</title>
    <link rel="stylesheet" href="style.css?v=20261127">
    <script src="script.js?v=20261127" defer></script>
</head>
<body class="auth-page">
    <main class="auth-card" style="max-width: 560px;">
        <a class="auth-brand" href="index.php"><span class="auth-brand-mark">E</span> EduManage</a>
        <p class="eyebrow">CREATE ACCOUNT</p>
        <h1>User Sign Up</h1>
        <p class="auth-description">Register as a Student, Teacher / Faculty, or Portal User to access EduManage.</p>

        <?php if ($error): ?>
            <div class="alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" class="auth-form" id="signupForm" novalidate>
            <!-- SECTION 1: PERSONAL & CONTACT DETAILS -->
            <div class="signup-section <?php echo (isset($fieldErrors['full_name']) || isset($fieldErrors['username']) || isset($fieldErrors['email']) || isset($fieldErrors['phone'])) ? 'section-error' : ''; ?>" id="section-personal">
                <div class="signup-section-header">
                    <div class="signup-section-title">
                        <span class="signup-section-step">1</span>
                        Personal &amp; Contact Details
                    </div>
                    <span class="signup-section-status" id="status-personal">Incomplete</span>
                </div>

                <div class="form-group">
                    <label for="full_name">Full Name <span class="req-star">*</span></label>
                    <input type="text" id="full_name" name="full_name" placeholder="e.g. Priya Sharma" maxlength="100"
                           class="<?php echo isset($fieldErrors['full_name']) ? 'is-invalid' : ''; ?>"
                           value="<?php echo htmlspecialchars($fullName); ?>" required>
                    <span id="fullNameHint" class="field-hint <?php echo isset($fieldErrors['full_name']) ? 'err' : ''; ?>"><?php echo htmlspecialchars($fieldErrors['full_name'] ?? 'Letters and spaces only (3–100 characters).'); ?></span>
                </div>

                <div class="form-grid" style="margin-bottom:0;">
                    <div class="form-group">
                        <label for="signupUsername">Username <span class="req-star">*</span></label>
                        <input type="text" id="signupUsername" name="username" placeholder="Letters, numbers, _" maxlength="30"
                               class="<?php echo isset($fieldErrors['username']) ? 'is-invalid' : ''; ?>"
                               value="<?php echo htmlspecialchars($username); ?>" required>
                        <span id="usernameHint" class="field-hint <?php echo isset($fieldErrors['username']) ? 'err' : ''; ?>"><?php echo htmlspecialchars($fieldErrors['username'] ?? '3–30 chars, letters/numbers/_'); ?></span>
                    </div>
                    <div class="form-group">
                        <label for="signupEmail">Email Address <span class="req-star">*</span></label>
                        <input type="email" id="signupEmail" name="email" placeholder="you@example.com" maxlength="100"
                               class="<?php echo isset($fieldErrors['email']) ? 'is-invalid' : ''; ?>"
                               value="<?php echo htmlspecialchars($email); ?>" required>
                        <span id="emailHint" class="field-hint <?php echo isset($fieldErrors['email']) ? 'err' : ''; ?>"><?php echo htmlspecialchars($fieldErrors['email'] ?? 'Valid email used for portal sign-in.'); ?></span>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label for="phone">Phone Number</label>
                    <input type="tel" id="phone" name="phone" placeholder="Optional (e.g. 9876543210)" maxlength="18"
                           class="<?php echo isset($fieldErrors['phone']) ? 'is-invalid' : ''; ?>"
                           value="<?php echo htmlspecialchars($phone); ?>">
                    <span id="phoneHint" class="field-hint <?php echo isset($fieldErrors['phone']) ? 'err' : ''; ?>"><?php echo htmlspecialchars($fieldErrors['phone'] ?? 'Optional — 10 to 15 digits if provided'); ?></span>
                </div>
            </div>

            <!-- SECTION 2: ACCOUNT ROLE & ACADEMIC ROUTING -->
            <div class="signup-section <?php echo (isset($fieldErrors['role']) || isset($fieldErrors['course']) || isset($fieldErrors['department'])) ? 'section-error' : ''; ?>" id="section-academic">
                <div class="signup-section-header">
                    <div class="signup-section-title">
                        <span class="signup-section-step">2</span>
                        Account Role &amp; Academic Routing
                    </div>
                    <span class="signup-section-status" id="status-academic">Incomplete</span>
                </div>

                <div class="form-group">
                    <label for="role">Account Role <span class="req-star">*</span></label>
                    <select id="role" name="role" onchange="toggleSignupFields()"
                            class="<?php echo isset($fieldErrors['role']) ? 'is-invalid' : ''; ?>">
                        <option value="student" <?php echo $role === "student" ? "selected" : ""; ?>>Student</option>
                        <option value="faculty" <?php echo $role === "faculty" ? "selected" : ""; ?>>Teacher / Faculty</option>
                        <option value="user" <?php echo $role === "user" ? "selected" : ""; ?>>General User</option>
                    </select>
                    <span id="roleHint" class="field-hint <?php echo isset($fieldErrors['role']) ? 'err' : ''; ?>"><?php echo htmlspecialchars($fieldErrors['role'] ?? 'Student account: Course selection is required.'); ?></span>
                </div>

                <div class="form-group" id="courseFieldWrap">
                    <label for="course">Course <span class="req-star" id="courseReqStar">*</span></label>
                    <select id="course" name="course" class="<?php echo isset($fieldErrors['course']) ? 'is-invalid' : ''; ?>">
                        <option value="">-- Select Course --</option>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?php echo htmlspecialchars($c["code"]); ?>" <?php echo $course === $c["code"] ? "selected" : ""; ?>>
                                <?php echo htmlspecialchars($c["code"] . " - " . $c["name"]); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <span id="courseHint" class="field-hint <?php echo isset($fieldErrors['course']) ? 'err' : ''; ?>"><?php echo htmlspecialchars($fieldErrors['course'] ?? ''); ?></span>
                </div>

                <div class="form-group" id="deptFieldWrap" style="margin-bottom:0;">
                    <label for="department">Department <span class="req-star" id="deptReqStar" style="display:none;">*</span><span id="deptOptLabel">(For Teachers / Department Routing)</span></label>
                    <select id="department" name="department" class="<?php echo isset($fieldErrors['department']) ? 'is-invalid' : ''; ?>">
                        <option value="">-- Select Department --</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?php echo htmlspecialchars($d["dept_name"]); ?>" <?php echo $department === $d["dept_name"] ? "selected" : ""; ?>>
                                <?php echo htmlspecialchars($d["dept_name"]); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <span id="departmentHint" class="field-hint <?php echo isset($fieldErrors['department']) ? 'err' : ''; ?>"><?php echo htmlspecialchars($fieldErrors['department'] ?? 'Auto-assigned from your course if left blank'); ?></span>
                </div>
            </div>

            <!-- SECTION 3: ACCOUNT SECURITY & PASSWORD -->
            <div class="signup-section <?php echo (isset($fieldErrors['password']) || isset($fieldErrors['confirm_password'])) ? 'section-error' : ''; ?>" id="section-security">
                <div class="signup-section-header">
                    <div class="signup-section-title">
                        <span class="signup-section-step">3</span>
                        Account Security &amp; Password
                    </div>
                    <span class="signup-section-status" id="status-security">Incomplete</span>
                </div>

                <div class="form-group">
                    <label for="signupPassword">Password <span class="req-star">*</span></label>
                    <div class="password-wrap">
                        <input type="password" id="signupPassword" name="password" placeholder="Min 6 chars with letters & numbers" maxlength="72"
                               class="<?php echo isset($fieldErrors['password']) ? 'is-invalid' : ''; ?>" required>
                        <button type="button" class="toggle-pass" onclick="togglePassword('signupPassword', this)">Show</button>
                    </div>
                    <div class="strength-meter"><div id="signupStrengthBar" class="strength-bar"></div></div>
                    <span id="signupStrengthText" class="strength-text">Enter at least 6 characters</span>
                    <span id="passwordHint" class="field-hint <?php echo isset($fieldErrors['password']) ? 'err' : ''; ?>"><?php echo htmlspecialchars($fieldErrors['password'] ?? 'Must be 6+ characters with at least 1 letter and 1 number.'); ?></span>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label for="confirmPassword">Confirm Password <span class="req-star">*</span></label>
                    <div class="password-wrap">
                        <input type="password" id="confirmPassword" name="confirm_password" placeholder="Re-enter password" maxlength="72"
                               class="<?php echo isset($fieldErrors['confirm_password']) ? 'is-invalid' : ''; ?>" required>
                        <button type="button" class="toggle-pass" onclick="togglePassword('confirmPassword', this)">Show</button>
                    </div>
                    <span id="matchHint" class="field-hint <?php echo isset($fieldErrors['confirm_password']) ? 'err' : ''; ?>"><?php echo htmlspecialchars($fieldErrors['confirm_password'] ?? ''); ?></span>
                </div>
            </div>

            <button type="submit" class="btn auth-submit">Create User Account</button>
        </form>

        <div class="auth-footer">
            <a href="student_login.php">Already registered? User Login</a>
            <a href="index.php">Back to Home</a>
        </div>
    </main>

    <script>
    function toggleSignupFields() {
        const role = document.getElementById("role").value;
        const courseWrap = document.getElementById("courseFieldWrap");
        const courseEl = document.getElementById("course");
        const courseStar = document.getElementById("courseReqStar");
        const deptEl = document.getElementById("department");
        const deptStar = document.getElementById("deptReqStar");
        const deptOpt = document.getElementById("deptOptLabel");

        courseWrap.style.display = (role === "faculty") ? "none" : "block";
        courseEl.required = (role === "student");
        if (courseStar) courseStar.style.display = (role === "student") ? "inline" : "none";

        deptEl.required = (role === "faculty");
        if (deptStar) deptStar.style.display = (role === "faculty") ? "inline" : "none";
        if (deptOpt) deptOpt.textContent = (role === "faculty") ? " (Required for Teachers)" : " (For Teachers / Department Routing)";
    }
    document.addEventListener("DOMContentLoaded", () => {
        toggleSignupFields();
        attachPasswordStrength("signupPassword", "signupStrengthBar", "signupStrengthText", "confirmPassword", "matchHint");
        attachAvailabilityCheck("signupUsername", "usernameHint", "username");
        attachAvailabilityCheck("signupEmail", "emailHint", "email");
        initSignupValidation();
    });
    </script>
</body>
</html>

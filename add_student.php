<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$courses = getCourseOptions($conn);
$err = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $rollNo = strtoupper(trim($_POST["roll_no"] ?? ""));
    $name   = trim($_POST["name"] ?? "");
    $email  = trim($_POST["email"] ?? "");
    $course = trim($_POST["course"] ?? "");
    $phone  = trim($_POST["phone"] ?? "");
    $portalPass = $_POST["portal_password"] ?? "student123";

    if (strlen($name) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL) || $course === "") {
        $err = "Please enter a valid student name, email address, and course.";
    } else {
        $rollVal = $rollNo === "" ? null : $rollNo;
        $stmt = $conn->prepare("INSERT INTO students (roll_no, name, email, course, phone) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $rollVal, $name, $email, $course, $phone);
        if ($stmt->execute()) {
            $newId = (int)$stmt->insert_id;
            $stmt->close();

            // Enable Student Portal login with default or supplied password
            $hash = password_hash($portalPass !== "" ? $portalPass : "student123", PASSWORD_DEFAULT);
            $acc = $conn->prepare("INSERT INTO student_accounts (student_id, password_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)");
            if ($acc) {
                $acc->bind_param("is", $newId, $hash);
                $acc->execute();
                $acc->close();
            }

            header("Location: view_students.php?success=1");
            exit;
        }
        $err = "Error adding student: " . $conn->error;
        $stmt->close();
    }
}

$page_title = "Add Student";
$active_page = "students";
include "header.php";
?>

<div class="page-header">
    <div>
        <h1>Add New Student</h1>
        <p style="color:#64748b;">Enroll a new student and optionally configure Student Portal access.</p>
    </div>
    <div>
        <a href="view_students.php" class="btn btn-secondary">&larr; Back to Students</a>
    </div>
</div>

<div class="panel" style="max-width:720px;">
    <?php if ($err): ?><div class="alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

    <form method="POST" onsubmit="return validateStudent()">
        <div class="form-grid">
            <div class="form-group">
                <label for="roll_no">Roll Number</label>
                <input type="text" id="roll_no" name="roll_no" placeholder="e.g. 2026MCA005">
            </div>
            <div class="form-group">
                <label for="name">Full Name *</label>
                <input type="text" id="name" name="name" placeholder="Student Full Name" required>
            </div>
        </div>
        <div class="form-grid">
            <div class="form-group">
                <label for="email">Email Address *</label>
                <input type="email" id="email" name="email" placeholder="student@edu.com" required>
            </div>
            <div class="form-group">
                <label for="course">Course *</label>
                <select id="course" name="course" required>
                    <option value="">-- Select Course --</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?php echo htmlspecialchars($c["code"]); ?>">
                            <?php echo htmlspecialchars($c["code"] . " - " . $c["name"]); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-grid">
            <div class="form-group">
                <label for="phone">Phone Number</label>
                <input type="text" id="phone" name="phone" placeholder="10-digit phone number">
            </div>
            <div class="form-group">
                <label for="portal_password">Student Portal Password</label>
                <input type="text" id="portal_password" name="portal_password" value="student123">
            </div>
        </div>
        <button type="submit" class="btn btn-success">Save Student</button>
    </form>
</div>

<?php include "footer.php"; ?>

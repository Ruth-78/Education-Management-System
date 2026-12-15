<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$id = intval($_GET["id"] ?? 0);
$stmt = $conn->prepare("SELECT * FROM students WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$student) {
    header("Location: view_students.php");
    exit;
}

$courses = getCourseOptions($conn);
$err = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $rollNo = strtoupper(trim($_POST["roll_no"] ?? ""));
    $name   = trim($_POST["name"] ?? "");
    $email  = trim($_POST["email"] ?? "");
    $course = trim($_POST["course"] ?? "");
    $phone  = trim($_POST["phone"] ?? "");

    if (strlen($name) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL) || $course === "") {
        $err = "Please enter a valid name, email, and course.";
    } else {
        $rollVal = $rollNo === "" ? null : $rollNo;
        $upd = $conn->prepare("UPDATE students SET roll_no = ?, name = ?, email = ?, course = ?, phone = ? WHERE id = ?");
        $upd->bind_param("sssssi", $rollVal, $name, $email, $course, $phone, $id);
        if ($upd->execute()) {
            $upd->close();
            header("Location: view_students.php?updated=1");
            exit;
        }
        $err = "Error updating student: " . $conn->error;
        $upd->close();
    }
}

$page_title = "Edit Student";
$active_page = "students";
include "header.php";
?>

<div class="page-header">
    <div>
        <h1>Edit Student: <?php echo htmlspecialchars($student["name"]); ?></h1>
        <p style="color:#64748b;">Update student profile and academic course enrollment.</p>
    </div>
    <div>
        <a href="view_students.php" class="btn btn-secondary">&larr; Back to Students</a>
    </div>
</div>

<div class="panel" style="max-width:720px;">
    <?php if ($err): ?><div class="alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

    <form method="POST">
        <div class="form-grid">
            <div class="form-group">
                <label for="roll_no">Roll Number</label>
                <input type="text" id="roll_no" name="roll_no" value="<?php echo htmlspecialchars($student["roll_no"] ?? ""); ?>">
            </div>
            <div class="form-group">
                <label for="name">Full Name *</label>
                <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($student["name"]); ?>" required>
            </div>
        </div>
        <div class="form-grid">
            <div class="form-group">
                <label for="email">Email Address *</label>
                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($student["email"]); ?>" required>
            </div>
            <div class="form-group">
                <label for="course">Course *</label>
                <select id="course" name="course" required>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?php echo htmlspecialchars($c["code"]); ?>" <?php echo ($student["course"] === $c["code"]) ? "selected" : ""; ?>>
                            <?php echo htmlspecialchars($c["code"] . " - " . $c["name"]); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label for="phone">Phone Number</label>
            <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($student["phone"] ?? ""); ?>">
        </div>
        <button type="submit" class="btn">Update Student</button>
    </form>
</div>

<?php include "footer.php"; ?>

<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$id = intval($_GET["id"] ?? 0);
$stmt = $conn->prepare("SELECT * FROM courses WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$course = $stmt->get_result()->fetch_assoc();

if (!$course) {
    header("Location: courses.php");
    exit;
}

$err = "";

// Department list
$dept_res = $conn->query("SELECT dept_name FROM departments ORDER BY dept_name ASC");
$depts = [];
if ($dept_res) {
    while ($d = $dept_res->fetch_assoc()) {
        $depts[] = $d["dept_name"];
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $code = strtoupper(trim($_POST["course_code"] ?? ""));
    $name = trim($_POST["course_name"] ?? "");
    $dept = trim($_POST["department"] ?? "");
    $duration = intval($_POST["duration_years"] ?? 3);
    $sems = intval($_POST["semester_count"] ?? 6);
    $fees = floatval($_POST["fees"] ?? 0);

    if (empty($code) || empty($name)) {
        $err = "Course Code and Course Name are required.";
    } else {
        $stmt = $conn->prepare("UPDATE courses SET course_code = ?, course_name = ?, department = ?, duration_years = ?, semester_count = ?, fees = ? WHERE id = ?");
        $stmt->bind_param("sssiddi", $code, $name, $dept, $duration, $sems, $fees, $id);
        if ($stmt->execute()) {
            header("Location: courses.php?updated=1");
            exit;
        } else {
            $err = "Error updating course: " . $conn->error;
        }
    }
}

$page_title = "Edit Course";
$active_page = "courses";
include "header.php";
?>

<div class="page-header">
    <h1>Edit Course: <?php echo htmlspecialchars($course["course_name"]); ?></h1>
    <a href="courses.php" class="btn btn-secondary">&larr; Back to Courses</a>
</div>

<div class="panel" style="max-width:700px; margin:0 auto;">
    <?php if ($err): ?>
        <div class="alert-danger"><?php echo htmlspecialchars($err); ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-grid">
            <div class="form-group">
                <label>Course Code *</label>
                <input type="text" name="course_code" value="<?php echo htmlspecialchars($course["course_code"]); ?>" required>
            </div>
            <div class="form-group">
                <label>Course Name *</label>
                <input type="text" name="course_name" value="<?php echo htmlspecialchars($course["course_name"]); ?>" required>
            </div>
            <div class="form-group">
                <label>Offering Department *</label>
                <select name="department" required>
                    <?php foreach ($depts as $d): ?>
                        <option value="<?php echo htmlspecialchars($d); ?>" <?php echo $course["department"] === $d ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($d); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label>Duration (Years)</label>
                <input type="number" name="duration_years" value="<?php echo (int)$course["duration_years"]; ?>">
            </div>
            <div class="form-group">
                <label>Total Semesters</label>
                <input type="number" name="semester_count" value="<?php echo (int)$course["semester_count"]; ?>">
            </div>
            <div class="form-group">
                <label>Tuition Fee (₹)</label>
                <input type="number" step="0.01" name="fees" value="<?php echo (float)$course["fees"]; ?>">
            </div>
        </div>

        <div style="margin-top:20px; display:flex; gap:12px;">
            <button type="submit" class="btn btn-success">Save Changes</button>
            <a href="courses.php" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>

<?php include "footer.php"; ?>

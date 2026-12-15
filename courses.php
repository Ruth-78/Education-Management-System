<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$action = $_GET["action"] ?? "";
$err = "";

if ($action === "delete") {
    $delId = intval($_GET["id"] ?? 0);
    if ($delId > 0) {
        $stmt = $conn->prepare("DELETE FROM courses WHERE id = ?");
        $stmt->bind_param("i", $delId);
        $stmt->execute();
        $stmt->close();
        header("Location: courses.php?deleted=1");
        exit;
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_course"])) {
    $code = strtoupper(trim($_POST["course_code"] ?? ""));
    $name = trim($_POST["course_name"] ?? "");
    $dept = trim($_POST["department"] ?? "");
    $duration = max(1, intval($_POST["duration_years"] ?? 3));
    $sems = max(1, intval($_POST["semester_count"] ?? 6));
    $fees = floatval($_POST["fees"] ?? 0);
    $durStr = $duration . ($duration === 1 ? " Year" : " Years");
    $credits = $sems * 20;

    if ($code === "" || $name === "" || $dept === "") {
        $err = "Course Code, Course Name, and Offering Department are required.";
    } else {
        $stmt = $conn->prepare("INSERT INTO courses (course_code, course_name, code, name, department, duration_years, semester_count, fees, credits, duration) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssiidis", $code, $name, $code, $name, $dept, $duration, $sems, $fees, $credits, $durStr);
        if ($stmt->execute()) {
            $stmt->close();
            header("Location: courses.php?success=1");
            exit;
        }
        $err = "Error adding course: " . $conn->error;
        $stmt->close();
    }
}

$dept_res = $conn->query("SELECT dept_name FROM departments ORDER BY dept_name ASC");
$depts = [];
if ($dept_res) {
    while ($d = $dept_res->fetch_assoc()) {
        $depts[] = $d["dept_name"];
    }
}

$courses = $conn->query("
    SELECT c.*,
           COALESCE(NULLIF(c.course_code, ''), c.code) AS display_code,
           COALESCE(NULLIF(c.course_name, ''), c.name) AS display_name,
           (SELECT COUNT(*) FROM students s WHERE s.course = COALESCE(NULLIF(c.course_code, ''), c.code)) AS enrolled_count
    FROM courses c
    ORDER BY c.id DESC
");

$page_title = "Course Management";
$active_page = "courses";
include "header.php";
?>

<div class="page-header">
    <div>
        <h1>Course Management</h1>
        <p style="color:#64748b;">Configure academic programs, curriculum durations, and tuition fees.</p>
    </div>
    <div>
        <a href="#courseForm" class="btn btn-success">+ Add New Course</a>
    </div>
</div>

<?php if (isset($_GET["success"])): ?>
    <div class="alert-success">Academic course added successfully!</div>
<?php elseif (isset($_GET["updated"])): ?>
    <div class="alert-success">Course updated successfully!</div>
<?php elseif (isset($_GET["deleted"])): ?>
    <div class="alert-success">Course deleted successfully.</div>
<?php elseif ($err): ?>
    <div class="alert-danger"><?php echo htmlspecialchars($err); ?></div>
<?php endif; ?>

<div class="table-responsive" style="margin-bottom:28px;">
    <table>
        <thead>
            <tr>
                <th>Course Code</th>
                <th>Course Name</th>
                <th>Department</th>
                <th>Duration</th>
                <th>Semesters</th>
                <th>Fees (&#8377;)</th>
                <th>Enrolled</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($courses && $courses->num_rows > 0): ?>
                <?php while ($c = $courses->fetch_assoc()): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($c["display_code"]); ?></strong></td>
                        <td><?php echo htmlspecialchars($c["display_name"]); ?></td>
                        <td><span class="badge badge-info"><?php echo htmlspecialchars($c["department"]); ?></span></td>
                        <td><?php echo (int)($c["duration_years"] ?? 3); ?> Years</td>
                        <td><?php echo (int)($c["semester_count"] ?? 6); ?> Semesters</td>
                        <td><strong>&#8377;<?php echo number_format((float)($c["fees"] ?? 0), 2); ?></strong></td>
                        <td><span class="badge badge-secondary"><?php echo (int)$c["enrolled_count"]; ?> students</span></td>
                        <td>
                            <a href="edit_course.php?id=<?php echo (int)$c["id"]; ?>" class="btn btn-sm">Edit</a>
                            <a href="courses.php?action=delete&id=<?php echo (int)$c["id"]; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this course?')">Delete</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr><td colspan="8" style="text-align:center;color:#64748b;">No academic courses configured yet.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="panel" id="courseForm">
    <h3>+ Add Academic Course</h3>
    <form method="POST">
        <div class="form-grid">
            <div class="form-group">
                <label>Course Code *</label>
                <input type="text" name="course_code" placeholder="e.g. MCA, BCA, MBA" required>
            </div>
            <div class="form-group">
                <label>Course Name *</label>
                <input type="text" name="course_name" placeholder="e.g. Master of Computer Applications" required>
            </div>
            <div class="form-group">
                <label>Offering Department *</label>
                <select name="department" required>
                    <option value="">-- Select Department --</option>
                    <?php foreach ($depts as $d): ?>
                        <option value="<?php echo htmlspecialchars($d); ?>"><?php echo htmlspecialchars($d); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-grid">
            <div class="form-group">
                <label>Duration (Years)</label>
                <input type="number" name="duration_years" value="2" min="1">
            </div>
            <div class="form-group">
                <label>Total Semesters</label>
                <input type="number" name="semester_count" value="4" min="1">
            </div>
            <div class="form-group">
                <label>Fee per Semester / Year (&#8377;)</label>
                <input type="number" step="0.01" name="fees" placeholder="e.g. 45000">
            </div>
        </div>
        <button type="submit" name="add_course" class="btn btn-success">Save Academic Course</button>
    </form>
</div>

<?php include "footer.php"; ?>

<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$action = $_GET["action"] ?? "";
$selected_exam_id = intval($_GET["exam_id"] ?? 0);
$err = "";

// Delete Exam
if ($action === "delete") {
    $delId = intval($_GET["id"] ?? 0);
    if ($delId > 0) {
        $stmt = $conn->prepare("DELETE FROM exams WHERE id = ?");
        $stmt->bind_param("i", $delId);
        $stmt->execute();
        $conn->query("DELETE FROM exam_marks WHERE exam_id = {$delId}");
        header("Location: exams.php?deleted=1");
        exit;
    }
}

// Add New Exam
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_exam"])) {
    $name = trim($_POST["exam_name"] ?? "");
    $course = trim($_POST["course"] ?? "");
    $sem = trim($_POST["semester"] ?? "");
    $subject = trim($_POST["subject"] ?? "");
    $date = trim($_POST["exam_date"] ?? "");
    $start = trim($_POST["start_time"] ?? "10:00 AM");
    $end = trim($_POST["end_time"] ?? "01:00 PM");
    $room = trim($_POST["room_no"] ?? "Main Hall");
    $max = intval($_POST["max_marks"] ?? 100);

    if (empty($name) || empty($course) || empty($subject) || empty($date)) {
        $err = "Exam Name, Course, Subject, and Date are required.";
    } else {
        $stmt = $conn->prepare("INSERT INTO exams (exam_name, course, semester, subject, exam_date, start_time, end_time, room_no, max_marks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssssssi", $name, $course, $sem, $subject, $date, $start, $end, $room, $max);
        if ($stmt->execute()) {
            header("Location: exams.php?success=1");
            exit;
        } else {
            $err = "Error scheduling exam: " . $conn->error;
        }
    }
}

// Save Student Marks
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["save_marks"])) {
    $exam_id = intval($_POST["exam_id"] ?? 0);
    $marks = $_POST["marks"] ?? [];
    $remarks = $_POST["remarks"] ?? [];

    if ($exam_id > 0 && !empty($marks)) {
        foreach ($marks as $stu_id => $score) {
            $stu_id = intval($stu_id);
            $score = floatval($score);
            $rem = trim($remarks[$stu_id] ?? "");

            $chk = $conn->prepare("SELECT id FROM exam_marks WHERE exam_id = ? AND student_id = ?");
            $chk->bind_param("ii", $exam_id, $stu_id);
            $chk->execute();
            $existing = $chk->get_result()->fetch_assoc();

            if ($existing) {
                $upd = $conn->prepare("UPDATE exam_marks SET marks_obtained = ?, remarks = ? WHERE id = ?");
                $upd->bind_param("dsi", $score, $rem, $existing["id"]);
                $upd->execute();
            } else {
                $ins = $conn->prepare("INSERT INTO exam_marks (exam_id, student_id, marks_obtained, remarks) VALUES (?, ?, ?, ?)");
                $ins->bind_param("iids", $exam_id, $stu_id, $score, $rem);
                $ins->execute();
            }
        }
        header("Location: exams.php?exam_id={$exam_id}&marks_saved=1");
        exit;
    }
}

// Fetch Courses for dropdown
$courses_res = $conn->query("SELECT DISTINCT course_code FROM courses ORDER BY course_code ASC");
$courses = [];
if ($courses_res) {
    while ($c = $courses_res->fetch_assoc()) {
        $courses[] = $c["course_code"];
    }
}
if (empty($courses)) {
    $courses = ["MCA", "BCA", "BSc", "MSc", "BCom"];
}

// Fetch all exams
$exams = $conn->query("SELECT * FROM exams ORDER BY exam_date ASC, id DESC");

// If an exam is selected, fetch enrolled students & their marks
$selected_exam = null;
$exam_students = [];
if ($selected_exam_id > 0) {
    $e_stmt = $conn->prepare("SELECT * FROM exams WHERE id = ?");
    $e_stmt->bind_param("i", $selected_exam_id);
    $e_stmt->execute();
    $selected_exam = $e_stmt->get_result()->fetch_assoc();

    if ($selected_exam) {
        $st_stmt = $conn->prepare("
            SELECT s.*, m.marks_obtained, m.remarks 
            FROM students s 
            LEFT JOIN exam_marks m ON (m.student_id = s.id AND m.exam_id = ?)
            WHERE s.course = ?
            ORDER BY s.name ASC
        ");
        $st_stmt->bind_param("is", $selected_exam["id"], $selected_exam["course"]);
        $st_stmt->execute();
        $exam_students = $st_stmt->get_result();
    }
}

$page_title = "Examination Management";
$active_page = "exams";
include "header.php";
?>

<div class="page-header">
    <div>
        <h1>Examination Management</h1>
        <p style="color:#64748b;">Schedule university and internal exams, record student marks, and view grades.</p>
    </div>
    <div>
        <a href="#examForm" class="btn btn-success">+ Schedule New Exam</a>
    </div>
</div>

<?php if (isset($_GET["success"])): ?>
    <div class="alert-success">Examination scheduled successfully!</div>
<?php elseif (isset($_GET["deleted"])): ?>
    <div class="alert-success">Exam schedule deleted.</div>
<?php elseif (isset($_GET["marks_saved"])): ?>
    <div class="alert-success">Student examination marks saved successfully!</div>
<?php elseif ($err): ?>
    <div class="alert-danger"><?php echo htmlspecialchars($err); ?></div>
<?php endif; ?>

<!-- Scheduled Exams Table -->
<div class="panel">
    <h3>📅 Scheduled Examinations</h3>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Exam Name</th>
                    <th>Course &amp; Sem</th>
                    <th>Subject</th>
                    <th>Date &amp; Time</th>
                    <th>Room</th>
                    <th>Max Marks</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($exams && $exams->num_rows > 0): ?>
                <?php while ($ex = $exams->fetch_assoc()): ?>
                    <tr style="<?php echo ($selected_exam_id === (int)$ex["id"]) ? 'background:#e0f2fe;' : ''; ?>">
                        <td><strong><?php echo htmlspecialchars($ex["exam_name"]); ?></strong></td>
                        <td><span class="badge badge-info"><?php echo htmlspecialchars($ex["course"] . " " . $ex["semester"]); ?></span></td>
                        <td><?php echo htmlspecialchars($ex["subject"]); ?></td>
                        <td>
                            <strong><?php echo htmlspecialchars($ex["exam_date"]); ?></strong><br>
                            <small style="color:#64748b;"><?php echo htmlspecialchars($ex["start_time"] . " - " . $ex["end_time"]); ?></small>
                        </td>
                        <td><?php echo htmlspecialchars($ex["room_no"] ?: '—'); ?></td>
                        <td><strong><?php echo (int)$ex["max_marks"]; ?></strong></td>
                        <td>
                            <a href="exams.php?exam_id=<?php echo (int)$ex["id"]; ?>#marksSection" class="btn btn-sm btn-success">Enter Marks</a>
                            <a href="exams.php?action=delete&id=<?php echo (int)$ex["id"]; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this exam?')">Delete</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7" style="text-align:center; padding:30px; color:#64748b;">No examinations scheduled yet.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Enter / View Student Marks Section -->
<?php if ($selected_exam): ?>
<div id="marksSection" class="panel" style="border: 2px solid #1976d2;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px; flex-wrap:wrap; gap:10px;">
        <div>
            <h3>📝 Record Marks: <?php echo htmlspecialchars($selected_exam["exam_name"]); ?> (<?php echo htmlspecialchars($selected_exam["subject"]); ?>)</h3>
            <p style="color:#64748b; font-size:13.5px;">Course: <strong><?php echo htmlspecialchars($selected_exam["course"]); ?></strong> | Maximum Marks: <strong><?php echo (int)$selected_exam["max_marks"]; ?></strong></p>
        </div>
        <button type="button" onclick="window.print()" class="btn btn-sm btn-secondary">🖨️ Print Grade Sheet</button>
    </div>

    <?php if ($exam_students && $exam_students->num_rows > 0): ?>
        <form method="POST">
            <input type="hidden" name="save_marks" value="1">
            <input type="hidden" name="exam_id" value="<?php echo (int)$selected_exam["id"]; ?>">

            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Student Name</th>
                            <th>Roll Number</th>
                            <th>Marks Obtained (Out of <?php echo (int)$selected_exam["max_marks"]; ?>)</th>
                            <th>Percentage / Result</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php while ($st = $exam_students->fetch_assoc()): 
                        $score = $st["marks_obtained"] !== null ? (float)$st["marks_obtained"] : "";
                        $pct = ($score !== "" && $selected_exam["max_marks"] > 0) ? round(($score / $selected_exam["max_marks"]) * 100, 1) : null;
                    ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($st["name"]); ?></strong></td>
                            <td><?php echo htmlspecialchars($st["roll_no"] ?? '—'); ?></td>
                            <td style="width:160px;">
                                <input type="number" step="0.5" min="0" max="<?php echo (int)$selected_exam["max_marks"]; ?>" name="marks[<?php echo (int)$st["id"]; ?>]" value="<?php echo $score !== '' ? $score : ''; ?>" placeholder="Score" required style="padding:7px 10px; width:120px;">
                            </td>
                            <td>
                                <?php if ($pct !== null): ?>
                                    <strong><?php echo $pct; ?>%</strong> 
                                    <?php if ($pct >= 40): ?>
                                        <span class="badge badge-success">Pass</span>
                                    <?php else: ?>
                                        <span class="badge badge-danger">Fail</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span style="color:#94a3b8;">Pending</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <input type="text" name="remarks[<?php echo (int)$st["id"]; ?>]" value="<?php echo htmlspecialchars($st["remarks"] ?? ''); ?>" placeholder="Optional note" style="padding:6px 10px; font-size:13px;">
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <div style="margin-top:16px;">
                <button type="submit" class="btn btn-success">Save Examination Marks</button>
            </div>
        </form>
    <?php else: ?>
        <p style="color:#64748b;">No students found enrolled in <?php echo htmlspecialchars($selected_exam["course"]); ?>.</p>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Schedule Exam Form -->
<div id="examForm" class="panel">
    <h3>+ Schedule Examination</h3>
    <form method="POST">
        <input type="hidden" name="add_exam" value="1">

        <div class="form-grid">
            <div class="form-group">
                <label>Exam Title *</label>
                <input type="text" name="exam_name" placeholder="e.g. Mid-Term Exam 2026 or Final Semester Exam" required>
            </div>
            <div class="form-group">
                <label>Course *</label>
                <select name="course" required>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Semester</label>
                <select name="semester">
                    <option>Semester 1</option>
                    <option>Semester 2</option>
                    <option>Semester 3</option>
                    <option>Semester 4</option>
                    <option>Semester 5</option>
                    <option>Semester 6</option>
                </select>
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label>Subject *</label>
                <input type="text" name="subject" placeholder="e.g. Web Technology & PHP" required>
            </div>
            <div class="form-group">
                <label>Date of Exam *</label>
                <input type="date" name="exam_date" value="<?php echo date("Y-m-d", strtotime("+7 days")); ?>" required>
            </div>
            <div class="form-group">
                <label>Exam Timing</label>
                <div style="display:flex; gap:8px;">
                    <input type="text" name="start_time" value="10:00 AM" placeholder="Start" style="flex:1;">
                    <input type="text" name="end_time" value="01:00 PM" placeholder="End" style="flex:1;">
                </div>
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label>Exam Hall / Room</label>
                <input type="text" name="room_no" placeholder="e.g. Hall A, Hall B">
            </div>
            <div class="form-group">
                <label>Maximum Marks</label>
                <input type="number" name="max_marks" value="100" min="10" max="500">
            </div>
        </div>

        <div style="margin-top:16px;">
            <button type="submit" class="btn btn-success">Schedule Examination</button>
        </div>
    </form>
</div>

<?php include "footer.php"; ?>

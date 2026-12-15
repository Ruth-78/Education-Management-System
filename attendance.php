<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$action = $_GET["action"] ?? "";
$selected_course = trim($_GET["course"] ?? "MCA");
$selected_date = trim($_GET["date"] ?? date("Y-m-d"));
$err = "";

// Delete attendance record
if ($action === "delete") {
    $delId = intval($_GET["id"] ?? 0);
    if ($delId > 0) {
        $stmt = $conn->prepare("DELETE FROM attendance WHERE id = ?");
        $stmt->bind_param("i", $delId);
        $stmt->execute();
        header("Location: attendance.php?deleted=1");
        exit;
    }
}

// Save daily class notes (for absent students)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["save_class_note"])) {
    $note_course = trim($_POST["note_course"] ?? $selected_course);
    $note_date = trim($_POST["note_date"] ?? $selected_date);
    $note_sub_code = trim($_POST["note_subject_code"] ?? "");
    $note_sub_name = trim($_POST["note_subject_name"] ?? "");
    $note_topic = trim($_POST["note_topic_title"] ?? "");
    $note_covered = trim($_POST["note_topics_covered"] ?? "");
    $note_hw = trim($_POST["note_homework"] ?? "");
    $note_url = trim($_POST["note_resource_url"] ?? "");
    $note_faculty = trim($_POST["note_faculty_name"] ?? ($_SESSION["admin"] ?? "Admin"));

    if ($note_course === "" || $note_sub_name === "" || $note_topic === "" || $note_covered === "") {
        $err = "Please enter Course, Subject Name, Topic Title, and Topics Covered to save class notes.";
    } elseif ($note_url !== "" && !filter_var($note_url, FILTER_VALIDATE_URL)) {
        $err = "Study resource URL must be a valid http:// or https:// URL.";
    } else {
        $nStmt = $conn->prepare("INSERT INTO daily_class_notes (course, subject_code, subject_name, class_date, topic_title, topics_covered, homework_or_action, resource_url, faculty_name, posted_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($nStmt) {
            $postedBy = $_SESSION["admin"] ?? "Admin";
            $nStmt->bind_param("ssssssssss", $note_course, $note_sub_code, $note_sub_name, $note_date, $note_topic, $note_covered, $note_hw, $note_url, $note_faculty, $postedBy);
            $nStmt->execute();
            $nStmt->close();
            header("Location: attendance.php?course=" . urlencode($note_course) . "&date=" . urlencode($note_date) . "&note_saved=1");
            exit;
        }
    }
}

// Save bulk attendance
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["save_attendance"])) {
    $post_date = trim($_POST["attendance_date"] ?? date("Y-m-d"));
    $post_course = trim($_POST["course"] ?? "");
    $statuses = $_POST["status"] ?? []; // [student_id => 'Present'/'Absent'/'Late']
    $remarks = $_POST["remarks"] ?? [];

    $validStatuses = ["Present", "Absent", "Late"];
    $invalidStatus = false;
    foreach ($statuses as $statusValue) {
        if (!in_array($statusValue, $validStatuses, true)) {
            $invalidStatus = true;
            break;
        }
    }

    if ($invalidStatus) {
        $err = "Invalid attendance status submitted. Please select Present, Absent, or Late.";
    } elseif (!empty($post_course) && !empty($statuses)) {
        foreach ($statuses as $stu_id => $st) {
            $stu_id = intval($stu_id);
            $rem = trim($remarks[$stu_id] ?? "");
            // Check if record exists for this date and student
            $chk = $conn->prepare("SELECT id FROM attendance WHERE student_id = ? AND attendance_date = ?");
            $chk->bind_param("is", $stu_id, $post_date);
            $chk->execute();
            $existing = $chk->get_result()->fetch_assoc();

            if ($existing) {
                $upd = $conn->prepare("UPDATE attendance SET status = ?, remarks = ?, course = ? WHERE id = ?");
                $upd->bind_param("sssi", $st, $rem, $post_course, $existing["id"]);
                $upd->execute();
            } else {
                $ins = $conn->prepare("INSERT INTO attendance (student_id, course, attendance_date, status, remarks) VALUES (?, ?, ?, ?, ?)");
                $ins->bind_param("issss", $stu_id, $post_course, $post_date, $st, $rem);
                $ins->execute();
            }
        }
        header("Location: attendance.php?course=" . urlencode($post_course) . "&date=" . urlencode($post_date) . "&saved=1");
        exit;
    } else {
        $err = "No student attendance was marked. Select a status for at least one student; unselected students will remain unmarked.";
    }
}

// Fetch Courses
$course_res = $conn->query("SELECT DISTINCT course_code FROM courses ORDER BY course_code ASC");
$courses = [];
if ($course_res) {
    while ($c = $course_res->fetch_assoc()) {
        $courses[] = $c["course_code"];
    }
}
if (empty($courses)) {
    $courses = ["MCA", "BCA", "BSc", "MSc", "BCom"];
}

// Fetch students for Mark Attendance section
$students_stmt = $conn->prepare("SELECT * FROM students WHERE course = ? ORDER BY name ASC");
$students_stmt->bind_param("s", $selected_course);
$students_stmt->execute();
$students_for_marking = $students_stmt->get_result();

// Preload existing attendance for the selected date and course
$existing_attendance = [];
$att_chk = $conn->prepare("SELECT student_id, status, remarks FROM attendance WHERE course = ? AND attendance_date = ?");
$att_chk->bind_param("ss", $selected_course, $selected_date);
$att_chk->execute();
$att_res = $att_chk->get_result();
while ($ar = $att_res->fetch_assoc()) {
    $existing_attendance[$ar["student_id"]] = $ar;
}

// Fetch recent attendance logs
$filter_log_course = trim($_GET["log_course"] ?? "");
$filter_log_date = trim($_GET["log_date"] ?? "");

$log_sql = "
    SELECT a.*, s.name AS student_name, s.roll_no 
    FROM attendance a 
    JOIN students s ON s.id = a.student_id 
    WHERE 1=1
";
$log_params = [];
$log_types = "";
if ($filter_log_course !== "") {
    $log_sql .= " AND a.course = ?";
    $log_params[] = $filter_log_course;
    $log_types .= "s";
}
if ($filter_log_date !== "") {
    $log_sql .= " AND a.attendance_date = ?";
    $log_params[] = $filter_log_date;
    $log_types .= "s";
}
$log_sql .= " ORDER BY a.attendance_date DESC, a.id DESC LIMIT 50";

$log_stmt = $conn->prepare($log_sql);
if (!empty($log_params)) {
    $log_stmt->bind_param($log_types, ...$log_params);
}
$log_stmt->execute();
$attendance_logs = $log_stmt->get_result();

// Overall stats
$total_att = $conn->query("SELECT COUNT(*) AS total FROM attendance")->fetch_assoc()["total"] ?? 0;
$present_att = $conn->query("SELECT COUNT(*) AS present FROM attendance WHERE status='Present'")->fetch_assoc()["present"] ?? 0;
$present_pct = $total_att > 0 ? round(($present_att / $total_att) * 100, 1) : 0;

// Fetch Daily Class Notes for selected course & date, plus map of all posted notes
$selected_day_notes = [];
$notes_by_course_date = [];
$notesRes = $conn->query("SELECT * FROM daily_class_notes ORDER BY class_date DESC, id DESC LIMIT 100");
if ($notesRes) {
    while ($nr = $notesRes->fetch_assoc()) {
        $k = strtoupper(trim($nr["course"])) . "|" . $nr["class_date"];
        $notes_by_course_date[$k][] = $nr;
        if (strcasecmp($nr["course"], $selected_course) === 0 && $nr["class_date"] === $selected_date) {
            $selected_day_notes[] = $nr;
        }
    }
}

$page_title = "Attendance Management";
$active_page = "attendance";
include "header.php";
?>

<div class="page-header">
    <div>
        <h1>Attendance Management</h1>
        <p style="color:#64748b;">Daily attendance tracking, batch entry, and historical student presence logs.</p>
    </div>
</div>

<?php if (isset($_GET["saved"])): ?>
    <div class="alert-success">Attendance saved successfully for <?php echo htmlspecialchars($selected_date); ?>!</div>
<?php elseif (isset($_GET["note_saved"])): ?>
    <div class="alert-success">Daily class notes saved for <?php echo htmlspecialchars($selected_course); ?> on <?php echo htmlspecialchars($selected_date); ?> — absent students can access them directly!</div>
<?php elseif (isset($_GET["deleted"])): ?>
    <div class="alert-success">Attendance log entry deleted.</div>
<?php elseif ($err): ?>
    <div class="alert-danger"><?php echo htmlspecialchars($err); ?></div>
<?php endif; ?>

<div class="dashboard-grid">
    <div class="dashboard-card">
        <h3>Total Records</h3>
        <h1><?php echo $total_att; ?></h1>
    </div>
    <div class="dashboard-card success-card">
        <h3>Total Present</h3>
        <h1><?php echo $present_att; ?></h1>
    </div>
    <div class="dashboard-card purple-card">
        <h3>Attendance Rate</h3>
        <h1><?php echo (int)$total_att > 0 ? $present_pct . "%" : "—"; ?></h1>
    </div>
</div>

<!-- Section 1: Mark Attendance -->
<div class="panel">
    <h3>📋 Mark Daily Attendance</h3>
    <p style="color:#64748b; font-size:14px; margin-bottom:15px;">Select course and date to record attendance for enrolled students.</p>
    
    <form method="GET" class="filter-bar" style="margin-bottom:20px;">
        <div style="display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
            <label style="font-size:13.5px; font-weight:600;">Course:</label>
            <select name="course" onchange="this.form.submit()" style="width:160px;">
                <?php foreach ($courses as $c): ?>
                    <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $selected_course === $c ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($c); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label style="font-size:13.5px; font-weight:600;">Date:</label>
            <input type="date" name="date" value="<?php echo htmlspecialchars($selected_date); ?>" onchange="this.form.submit()" style="width:180px;">

            <button type="submit" class="btn btn-sm">Load Class</button>
        </div>
    </form>

    <?php if ($students_for_marking && $students_for_marking->num_rows > 0): ?>
        <form method="POST">
            <input type="hidden" name="save_attendance" value="1">
            <input type="hidden" name="course" value="<?php echo htmlspecialchars($selected_course); ?>">
            <input type="hidden" name="attendance_date" value="<?php echo htmlspecialchars($selected_date); ?>">

            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Student Name</th>
                            <th>Status (Select to Record)</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php while ($s = $students_for_marking->fetch_assoc()): 
                        $cur_status = $existing_attendance[$s["id"]]["status"] ?? "";
                        $cur_rem = $existing_attendance[$s["id"]]["remarks"] ?? "";
                    ?>
                        <tr>
                            <td>#<?php echo (int)$s["id"]; ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars($s["name"]); ?></strong><br>
                                <small style="color:#64748b;"><?php echo htmlspecialchars($s["roll_no"] ?? $s["email"]); ?></small>
                            </td>
                            <td>
                                <div class="attendance-status-options">
                                    <label>
                                        <input type="radio" name="status[<?php echo (int)$s["id"]; ?>]" value="Present" <?php echo $cur_status === 'Present' ? 'checked' : ''; ?>>
                                        <span class="badge badge-success">Present</span>
                                    </label>
                                    <label>
                                        <input type="radio" name="status[<?php echo (int)$s["id"]; ?>]" value="Absent" <?php echo $cur_status === 'Absent' ? 'checked' : ''; ?>>
                                        <span class="badge badge-danger">Absent</span>
                                    </label>
                                    <label>
                                        <input type="radio" name="status[<?php echo (int)$s["id"]; ?>]" value="Late" <?php echo $cur_status === 'Late' ? 'checked' : ''; ?>>
                                        <span class="badge badge-warning">Late</span>
                                    </label>
                                </div>
                                <?php if ($cur_status === ""): ?>
                                    <small style="display:block;color:#64748b;margin-top:4px;">Not marked</small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <input type="text" name="remarks[<?php echo (int)$s["id"]; ?>]" value="<?php echo htmlspecialchars($cur_rem); ?>" placeholder="Optional notes" style="padding:6px 10px; font-size:13px; max-width:250px;">
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <div style="margin-top:16px;">
                <p style="font-size:13px;color:#64748b;margin-bottom:8px;">No students are pre-marked Present. Select a status for each student you are recording; unselected students remain unmarked and are not counted in attendance or streaks.</p>
                <button type="submit" class="btn btn-success">Save Attendance for <?php echo htmlspecialchars($selected_date); ?></button>
            </div>
        </form>
    <?php else: ?>
        <p style="padding:20px; background:#f8fafc; border-radius:6px; color:#64748b;">No students found enrolled in <strong><?php echo htmlspecialchars($selected_course); ?></strong>. Please enroll students in this course first.</p>
    <?php endif; ?>
</div>

<!-- Section 1b: Log Daily Class Notes for Absent Students -->
<div class="panel">
    <h3>📚 Class Notes &amp; Topics Covered — <?php echo htmlspecialchars($selected_course); ?> (<?php echo htmlspecialchars($selected_date); ?>)</h3>
    <p style="color:#64748b; font-size:14px; margin-bottom:14px;">
        Record what was taught or covered in class on this date so any student marked <strong>Absent</strong> can directly access the notes and catch up without asking classmates.
    </p>
    <form method="POST">
        <input type="hidden" name="save_class_note" value="1">
        <input type="hidden" name="note_course" value="<?php echo htmlspecialchars($selected_course); ?>">
        <input type="hidden" name="note_date" value="<?php echo htmlspecialchars($selected_date); ?>">

        <div class="form-grid">
            <div class="form-group">
                <label>Subject Code (Optional)</label>
                <input type="text" name="note_subject_code" placeholder="e.g. MCA201">
            </div>
            <div class="form-group">
                <label>Subject Name *</label>
                <input type="text" name="note_subject_name" placeholder="e.g. Advanced Database Management Systems" required>
            </div>
            <div class="form-group">
                <label>Faculty Name</label>
                <input type="text" name="note_faculty_name" placeholder="e.g. Dr. S. Ramesh">
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label>Topic Taught / Lecture Title *</label>
                <input type="text" name="note_topic_title" placeholder="e.g. B+ Tree Indexing &amp; Query Optimization" required>
            </div>
            <div class="form-group">
                <label>Slides / Reference URL (Optional)</label>
                <input type="url" name="note_resource_url" placeholder="https://...">
            </div>
        </div>

        <div class="form-group">
            <label>What Was Covered in Class (Notes Summary) *</label>
            <textarea name="note_topics_covered" rows="3" placeholder="Summarize concepts, formulas, examples, and chapters covered during this session..." required></textarea>
        </div>

        <div class="form-group">
            <label>Homework / Follow-Up Task (Optional)</label>
            <input type="text" name="note_homework" placeholder="e.g. Complete Lab Sheet #4 before next class">
        </div>

        <button type="submit" class="btn">Save Class Notes for <?php echo htmlspecialchars($selected_course); ?> (<?php echo htmlspecialchars($selected_date); ?>)</button>
    </form>

    <?php if (!empty($selected_day_notes)): ?>
        <div style="margin-top:18px; padding-top:14px; border-top:1px solid var(--border);">
            <h4 style="margin-bottom:10px;">Posted Notes for <?php echo htmlspecialchars($selected_course); ?> on <?php echo htmlspecialchars($selected_date); ?></h4>
            <?php foreach ($selected_day_notes as $sdn): ?>
                <div class="absent-note-card general-note" style="margin-bottom:10px;">
                    <strong><?php echo htmlspecialchars(($sdn["subject_code"] ? $sdn["subject_code"] . " - " : "") . $sdn["subject_name"]); ?>:</strong>
                    <?php echo htmlspecialchars($sdn["topic_title"]); ?>
                    <div class="note-coverage-box"><?php echo nl2br(htmlspecialchars($sdn["topics_covered"])); ?></div>
                    <?php if (!empty($sdn["homework_or_action"])): ?>
                        <div class="note-homework-box"><strong>Homework:</strong> <?php echo htmlspecialchars($sdn["homework_or_action"]); ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Section 2: Attendance Records & Logs -->
<div class="panel">
    <h3>📜 Attendance Records &amp; Logs</h3>
    <form method="GET" class="filter-bar" style="margin-bottom:15px;">
        <select name="log_course" onchange="this.form.submit()" style="width:160px;">
            <option value="">All Courses</option>
            <?php foreach ($courses as $c): ?>
                <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $filter_log_course === $c ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($c); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <input type="date" name="log_date" value="<?php echo htmlspecialchars($filter_log_date); ?>" onchange="this.form.submit()" style="width:180px;">
        <button type="submit" class="btn btn-sm">Filter</button>
        <?php if ($filter_log_course || $filter_log_date): ?>
            <a href="attendance.php" class="btn btn-sm btn-secondary">Reset</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Student Name</th>
                    <th>Course</th>
                    <th>Status</th>
                    <th>Class Notes</th>
                    <th>Remarks</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($attendance_logs && $attendance_logs->num_rows > 0): ?>
                <?php while ($l = $attendance_logs->fetch_assoc()):
                    $noteKey = strtoupper(trim($l["course"])) . "|" . $l["attendance_date"];
                    $dayNoteCount = count($notes_by_course_date[$noteKey] ?? []);
                ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($l["attendance_date"]); ?></strong></td>
                        <td><?php echo htmlspecialchars($l["student_name"]); ?></td>
                        <td><span class="badge badge-info"><?php echo htmlspecialchars($l["course"]); ?></span></td>
                        <td>
                            <?php if ($l["status"] === 'Present'): ?>
                                <span class="badge badge-success">Present</span>
                            <?php elseif ($l["status"] === 'Absent'): ?>
                                <span class="badge badge-danger">Absent</span>
                            <?php else: ?>
                                <span class="badge badge-warning">Late</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($dayNoteCount > 0): ?>
                                <span class="badge badge-success">📚 <?php echo $dayNoteCount; ?> Note(s)</span>
                            <?php else: ?>
                                <span class="badge badge-secondary">None</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($l["remarks"] ?: '—'); ?></td>
                        <td>
                            <a href="attendance.php?action=delete&id=<?php echo (int)$l["id"]; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this record?')">Delete</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7" style="text-align:center; padding:25px; color:#64748b;">No attendance logs found.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include "footer.php"; ?>

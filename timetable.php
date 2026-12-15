<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$action = $_GET["action"] ?? "";
$err = "";

// Delete Timetable Slot
if ($action === "delete") {
    $delId = intval($_GET["id"] ?? 0);
    if ($delId > 0) {
        $stmt = $conn->prepare("DELETE FROM timetable WHERE id = ?");
        $stmt->bind_param("i", $delId);
        $stmt->execute();
        header("Location: timetable.php?deleted=1");
        exit;
    }
}

// Add Timetable Slot
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_slot"])) {
    $course = trim($_POST["course"] ?? "");
    $semester = trim($_POST["semester"] ?? "");
    $day = trim($_POST["day_of_week"] ?? "");
    $time = trim($_POST["time_slot"] ?? "");
    $subject = trim($_POST["subject"] ?? "");
    $faculty = trim($_POST["faculty_name"] ?? "");
    $room = trim($_POST["room_no"] ?? "");

    if (empty($course) || empty($day) || empty($time) || empty($subject)) {
        $err = "Course, Day, Time Slot, and Subject are required.";
    } else {
        $stmt = $conn->prepare("INSERT INTO timetable (course, semester, day_of_week, time_slot, subject, faculty_name, room_no) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssss", $course, $semester, $day, $time, $subject, $faculty, $room);
        if ($stmt->execute()) {
            header("Location: timetable.php?success=1&course=" . urlencode($course));
            exit;
        } else {
            $err = "Error adding schedule: " . $conn->error;
        }
    }
}

// Fetch Courses and Faculty for dropdowns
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

$faculty_res = $conn->query("SELECT name FROM faculty ORDER BY name ASC");
$faculty_list = [];
if ($faculty_res) {
    while ($f = $faculty_res->fetch_assoc()) {
        $faculty_list[] = $f["name"];
    }
}

// Filter timetable
$filter_course = trim($_GET["course"] ?? "MCA");
$filter_day = trim($_GET["day"] ?? "");

$sql = "SELECT * FROM timetable WHERE 1=1";
$params = [];
$types = "";

if ($filter_course !== "") {
    $sql .= " AND course = ?";
    $params[] = $filter_course;
    $types .= "s";
}
if ($filter_day !== "") {
    $sql .= " AND day_of_week = ?";
    $params[] = $filter_day;
    $types .= "s";
}

$sql .= " ORDER BY FIELD(day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'), time_slot ASC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$schedule = $stmt->get_result();

$days = ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"];
$semesters = ["Semester 1", "Semester 2", "Semester 3", "Semester 4", "Semester 5", "Semester 6"];

$page_title = "Timetable Management";
$active_page = "timetable";
include "header.php";
?>

<div class="page-header">
    <div>
        <h1>Timetable Management</h1>
        <p style="color:#64748b;">Organize class schedules, classroom allocations, and faculty lecture timings.</p>
    </div>
    <div>
        <a href="#scheduleForm" class="btn btn-success">+ Add Class Slot</a>
    </div>
</div>

<?php if (isset($_GET["success"])): ?>
    <div class="alert-success">Timetable slot added successfully!</div>
<?php elseif (isset($_GET["deleted"])): ?>
    <div class="alert-success">Schedule slot removed.</div>
<?php elseif ($err): ?>
    <div class="alert-danger"><?php echo htmlspecialchars($err); ?></div>
<?php endif; ?>

<!-- Filter -->
<form method="GET" class="filter-bar">
    <label style="font-size:13.5px; font-weight:600;">Course:</label>
    <select name="course" onchange="this.form.submit()" style="width:180px;">
        <option value="">All Courses</option>
        <?php foreach ($courses as $c): ?>
            <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $filter_course === $c ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($c); ?>
            </option>
        <?php endforeach; ?>
    </select>

    <label style="font-size:13.5px; font-weight:600;">Day:</label>
    <select name="day" onchange="this.form.submit()" style="width:160px;">
        <option value="">All Days</option>
        <?php foreach ($days as $d): ?>
            <option value="<?php echo htmlspecialchars($d); ?>" <?php echo $filter_day === $d ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($d); ?>
            </option>
        <?php endforeach; ?>
    </select>

    <button type="submit" class="btn btn-sm">Filter</button>
</form>

<div class="table-responsive" style="margin-bottom:30px;">
    <table>
        <thead>
            <tr>
                <th>Day</th>
                <th>Time Slot</th>
                <th>Course &amp; Semester</th>
                <th>Subject</th>
                <th>Faculty</th>
                <th>Room / Lab</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($schedule && $schedule->num_rows > 0): ?>
            <?php while ($row = $schedule->fetch_assoc()): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($row["day_of_week"]); ?></strong></td>
                    <td><span class="badge badge-info"><?php echo htmlspecialchars($row["time_slot"]); ?></span></td>
                    <td><?php echo htmlspecialchars($row["course"] . " - " . $row["semester"]); ?></td>
                    <td><strong><?php echo htmlspecialchars($row["subject"]); ?></strong></td>
                    <td><?php echo htmlspecialchars($row["faculty_name"]); ?></td>
                    <td><span class="badge badge-secondary"><?php echo htmlspecialchars($row["room_no"]); ?></span></td>
                    <td>
                        <a href="timetable.php?action=delete&id=<?php echo (int)$row["id"]; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this schedule slot?')">Delete</a>
                    </td>
                </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr>
                <td colspan="7" style="text-align:center; padding:30px; color:#64748b;">No schedule entries found for the selected filter.</td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Add Timetable Slot Form -->
<div id="scheduleForm" class="panel">
    <h3>+ Add Class Schedule Slot</h3>
    <form method="POST">
        <input type="hidden" name="add_slot" value="1">

        <div class="form-grid">
            <div class="form-group">
                <label>Course *</label>
                <select name="course" required>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Semester *</label>
                <select name="semester" required>
                    <?php foreach ($semesters as $sem): ?>
                        <option value="<?php echo htmlspecialchars($sem); ?>"><?php echo htmlspecialchars($sem); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Day of Week *</label>
                <select name="day_of_week" required>
                    <?php foreach ($days as $day): ?>
                        <option value="<?php echo htmlspecialchars($day); ?>"><?php echo htmlspecialchars($day); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label>Time Slot *</label>
                <select name="time_slot" required>
                    <option>09:00 AM - 10:00 AM</option>
                    <option>10:00 AM - 11:00 AM</option>
                    <option>11:15 AM - 12:15 PM</option>
                    <option>01:00 PM - 02:00 PM</option>
                    <option>02:00 PM - 03:00 PM</option>
                    <option>03:00 PM - 04:00 PM</option>
                </select>
            </div>
            <div class="form-group">
                <label>Subject Name *</label>
                <input type="text" name="subject" placeholder="e.g. Advanced Database Systems" required>
            </div>
            <div class="form-group">
                <label>Faculty In-charge</label>
                <select name="faculty_name">
                    <option value="Staff">-- Select Faculty --</option>
                    <?php foreach ($faculty_list as $f): ?>
                        <option value="<?php echo htmlspecialchars($f); ?>"><?php echo htmlspecialchars($f); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label>Room / Lab Number</label>
                <input type="text" name="room_no" placeholder="e.g. Room 204 or Lab-3" required>
            </div>
        </div>

        <div style="margin-top:16px;">
            <button type="submit" class="btn btn-success">Save Schedule Slot</button>
        </div>
    </form>
</div>

<?php include "footer.php"; ?>

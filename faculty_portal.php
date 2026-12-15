<?php
session_start();
include "db.php";

// Strictly block Admins and non-faculty users from viewing student leave requests
if (isset($_SESSION["admin"]) && ($_SESSION["user_role"] ?? "") !== "faculty") {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Access Restricted - EduManage</title>
        <link rel="stylesheet" href="style.css?v=20261125">
    </head>
    <body class="auth-page">
        <main class="auth-card">
            <a class="auth-brand" href="index.php"><span class="auth-brand-mark">E</span> EduManage</a>
            <p class="eyebrow" style="color:#dc2626;">ACCESS RESTRICTED</p>
            <h1>Teachers Only</h1>
            <p class="auth-description">Student leave applications are private to department teachers and are not visible to Administrators.</p>
            <a href="dashboard.php" class="btn auth-submit">Return to Admin Dashboard</a>
        </main>
    </body>
    </html>
    <?php
    exit;
}

if (($_SESSION["user_role"] ?? "") !== "faculty" || empty($_SESSION["faculty_department"])) {
    header("Location: student_login.php");
    exit;
}

$teacherName = $_SESSION["faculty_name"] ?? $_SESSION["user_name"] ?? "Faculty";
$teacherDept = $_SESSION["faculty_department"];
$msg = "";
$err = "";
$activeTab = trim($_POST["active_tab"] ?? $_GET["tab"] ?? "ftab-workload");
$validTabs = ["ftab-workload", "ftab-leaves", "ftab-notes", "ftab-assignments", "ftab-materials", "ftab-internal-marks", "ftab-dept", "ftab-students", "ftab-timetable"];
if (!in_array($activeTab, $validTabs, true)) {
    $activeTab = "ftab-leaves";
}

// Handle Approve / Reject strictly scoped to the teacher's own department
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["decision"], $_POST["leave_id"])) {
    $leaveId = intval($_POST["leave_id"]);
    $decision = $_POST["decision"] === "Approve" ? "Approved" : ($_POST["decision"] === "Reject" ? "Rejected" : "");

    if ($leaveId > 0 && $decision !== "" && $conn instanceof mysqli && !$conn->connect_error) {
        $upd = $conn->prepare("UPDATE student_leaves SET status = ?, reviewed_by = ? WHERE id = ? AND department = ?");
        if ($upd) {
            $upd->bind_param("ssis", $decision, $teacherName, $leaveId, $teacherDept);
            $upd->execute();
            if ($upd->affected_rows > 0) {
                $nUpd = $conn->prepare("UPDATE leave_notifications SET is_read = 1 WHERE leave_id = ? AND department = ?");
                if ($nUpd) {
                    $nUpd->bind_param("is", $leaveId, $teacherDept);
                    $nUpd->execute();
                    $nUpd->close();
                }
                $msg = "Leave application #{$leaveId} marked as {$decision}.";
            } else {
                $err = "Unable to update this leave request (department mismatch or unchanged).";
            }
            $upd->close();
        }
    }
}

// Handle posting or deleting Daily Class Notes (for absent students to catch up)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_class_note"])) {
    $activeTab = "ftab-notes";
    $noteCourse = trim($_POST["note_course"] ?? "");
    $noteSubjCode = trim($_POST["note_subject_code"] ?? "");
    $noteSubjName = trim($_POST["note_subject_name"] ?? "");
    $noteDate = trim($_POST["note_class_date"] ?? date("Y-m-d"));
    $noteTopic = trim($_POST["note_topic_title"] ?? "");
    $noteCovered = trim($_POST["note_topics_covered"] ?? "");
    $noteHw = trim($_POST["note_homework"] ?? "");
    $noteUrl = trim($_POST["note_resource_url"] ?? "");

    if ($noteCourse === "" || $noteSubjName === "" || $noteTopic === "" || $noteCovered === "") {
        $err = "Please fill in Course, Subject Name, Topic Title, and Topics Covered.";
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $noteDate)) {
        $err = "Please enter a valid class date.";
    } elseif ($noteUrl !== "" && !filter_var($noteUrl, FILTER_VALIDATE_URL)) {
        $err = "Resource URL must be a valid link starting with http:// or https://.";
    } elseif ($conn instanceof mysqli && !$conn->connect_error) {
        $nStmt = $conn->prepare("INSERT INTO daily_class_notes (course, subject_code, subject_name, class_date, topic_title, topics_covered, homework_or_action, resource_url, faculty_name, posted_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($nStmt) {
            $nStmt->bind_param("ssssssssss", $noteCourse, $noteSubjCode, $noteSubjName, $noteDate, $noteTopic, $noteCovered, $noteHw, $noteUrl, $teacherName, $teacherName);
            if ($nStmt->execute()) {
                $msg = "Published class notes for {$noteCourse} ({$noteSubjName}) on {$noteDate}. Absent students can now access them directly!";
            } else {
                $err = "Could not save class notes: " . $nStmt->error;
            }
            $nStmt->close();
        } else {
            $err = "Database error preparing class notes statement: " . $conn->error;
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_class_note"])) {
    $activeTab = "ftab-notes";
    $noteId = intval($_POST["delete_class_note"]);
    if ($noteId > 0 && $conn instanceof mysqli && !$conn->connect_error) {
        $dStmt = $conn->prepare("DELETE FROM daily_class_notes WHERE id = ?");
        if ($dStmt) {
            $dStmt->bind_param("i", $noteId);
            if ($dStmt->execute() && $dStmt->affected_rows > 0) {
                $cDel = $conn->prepare("DELETE FROM student_note_catchups WHERE note_id = ?");
                if ($cDel) {
                    $cDel->bind_param("i", $noteId);
                    $cDel->execute();
                    $cDel->close();
                }
                $msg = "Class note #{$noteId} removed.";
            }
            $dStmt->close();
        }
    }
}

// Handle Assignments (Create, Delete, Review Submission)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_assignment"])) {
    $activeTab = "ftab-assignments";
    $asgCourse = trim($_POST["asg_course"] ?? "");
    $asgSubjCode = trim($_POST["asg_subject_code"] ?? "");
    $asgSubjName = trim($_POST["asg_subject_name"] ?? "");
    $asgTitle = trim($_POST["asg_title"] ?? "");
    $asgDesc = trim($_POST["asg_description"] ?? "");
    $asgDue = trim($_POST["asg_due_date"] ?? "");
    $asgMax = max(1, min(100, intval($_POST["asg_max_marks"] ?? 20)));
    $asgUrl = trim($_POST["asg_resource_url"] ?? "");
    $asgDueVal = preg_match('/^\d{4}-\d{2}-\d{2}$/', $asgDue) ? $asgDue : null;

    if ($asgCourse === "" || $asgSubjName === "" || $asgTitle === "" || $asgDesc === "") {
        $err = "Course, Subject Name, Assignment Title, and Instructions are required.";
    } elseif ($asgUrl !== "" && !filter_var($asgUrl, FILTER_VALIDATE_URL)) {
        $err = "Assignment reference URL must start with http:// or https://.";
    } elseif ($conn instanceof mysqli && !$conn->connect_error) {
        $stmt = $conn->prepare("INSERT INTO assignments (course, department, subject_code, subject_name, title, description, due_date, max_marks, resource_url, faculty_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("sssssssiss", $asgCourse, $teacherDept, $asgSubjCode, $asgSubjName, $asgTitle, $asgDesc, $asgDueVal, $asgMax, $asgUrl, $teacherName);
            if ($stmt->execute()) {
                $msg = "Published assignment '{$asgTitle}' for {$asgCourse}!";
            } else {
                $err = "Could not create assignment: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $err = "Database error preparing assignment insert: " . $conn->error;
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_assignment"])) {
    $activeTab = "ftab-assignments";
    $asgId = intval($_POST["delete_assignment"]);
    if ($asgId > 0 && $conn instanceof mysqli && !$conn->connect_error) {
        $sDel = $conn->prepare("DELETE FROM assignment_submissions WHERE assignment_id = ?");
        if ($sDel) {
            $sDel->bind_param("i", $asgId);
            $sDel->execute();
            $sDel->close();
        }
        $aDel = $conn->prepare("DELETE FROM assignments WHERE id = ?");
        if ($aDel) {
            $aDel->bind_param("i", $asgId);
            $aDel->execute();
            $aDel->close();
        }
        $msg = "Assignment #{$asgId} deleted.";
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["review_submission"])) {
    $activeTab = "ftab-assignments";
    $subId = intval($_POST["submission_id"] ?? 0);
    $awarded = $_POST["marks_awarded"] !== "" ? floatval($_POST["marks_awarded"]) : null;
    if ($subId > 0 && $conn instanceof mysqli && !$conn->connect_error) {
        $rStmt = $conn->prepare("UPDATE assignment_submissions SET marks_awarded = ?, status = 'Reviewed' WHERE id = ?");
        if ($rStmt) {
            $rStmt->bind_param("di", $awarded, $subId);
            $rStmt->execute();
            $rStmt->close();
            $msg = "Submission #{$subId} reviewed and graded.";
        }
    }
}

// Handle Course Materials (Upload / Delete)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_course_material"])) {
    $activeTab = "ftab-materials";
    $matCourse = trim($_POST["mat_course"] ?? "");
    $matSubjCode = trim($_POST["mat_subject_code"] ?? "");
    $matSubjName = trim($_POST["mat_subject_name"] ?? "");
    $matType = trim($_POST["mat_type"] ?? "Lecture Slides");
    $matTitle = trim($_POST["mat_title"] ?? "");
    $matDesc = trim($_POST["mat_description"] ?? "");
    $matUrl = trim($_POST["mat_resource_url"] ?? "");

    if ($matCourse === "" || $matSubjName === "" || $matTitle === "") {
        $err = "Course, Subject Name, and Material Title are required.";
    } elseif ($matUrl !== "" && !filter_var($matUrl, FILTER_VALIDATE_URL)) {
        $err = "Material URL must start with http:// or https://.";
    } elseif ($conn instanceof mysqli && !$conn->connect_error) {
        $mStmt = $conn->prepare("INSERT INTO course_materials (course, department, subject_code, subject_name, material_type, title, description, resource_url, faculty_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($mStmt) {
            $mStmt->bind_param("sssssssss", $matCourse, $teacherDept, $matSubjCode, $matSubjName, $matType, $matTitle, $matDesc, $matUrl, $teacherName);
            if ($mStmt->execute()) {
                $msg = "Course material '{$matTitle}' published for {$matCourse}!";
            } else {
                $err = "Could not publish course material: " . $mStmt->error;
            }
            $mStmt->close();
        } else {
            $err = "Database error preparing course material insert: " . $conn->error;
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_course_material"])) {
    $activeTab = "ftab-materials";
    $matId = intval($_POST["delete_course_material"]);
    if ($matId > 0 && $conn instanceof mysqli && !$conn->connect_error) {
        $mDel = $conn->prepare("DELETE FROM course_materials WHERE id = ?");
        if ($mDel) {
            $mDel->bind_param("i", $matId);
            $mDel->execute();
            $mDel->close();
            $msg = "Course material #{$matId} removed.";
        }
    }
}

// Handle Internal Marks (Update existing row or Insert new subject mark)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["save_internal_marks"])) {
    $activeTab = "ftab-internal-marks";
    $markId = intval($_POST["mark_id"] ?? 0);
    $ia1 = max(0, min(25, floatval($_POST["ia1_marks"] ?? 0)));
    $ia2 = max(0, min(25, floatval($_POST["ia2_marks"] ?? 0)));
    $asgM = max(0, min(20, floatval($_POST["assignment_marks"] ?? 0)));
    $modM = max(0, min(30, floatval($_POST["model_marks"] ?? 0)));
    $finM = max(0, min(100, floatval($_POST["final_marks"] ?? 0)));
    $rem = trim($_POST["remarks"] ?? "");

    $internalTotal = round($ia1 + $ia2 + $asgM + $modM, 2);
    $overallTotal = $finM > 0 ? round(($internalTotal * 0.4) + ($finM * 0.6), 2) : $internalTotal;
    $gInfo = computeUniversityGrade($overallTotal);

    if ($markId > 0 && $conn instanceof mysqli && !$conn->connect_error) {
        $uStmt = $conn->prepare("UPDATE subject_marks SET ia1_marks = ?, ia2_marks = ?, assignment_marks = ?, model_marks = ?, final_marks = ?, total_obtained = ?, grade = ?, grade_point = ?, result = ?, remarks = ?, faculty_name = ? WHERE id = ?");
        if ($uStmt) {
            $uStmt->bind_param("ddddddsisssi", $ia1, $ia2, $asgM, $modM, $finM, $overallTotal, $gInfo["grade"], $gInfo["points"], $gInfo["result"], $rem, $teacherName, $markId);
            if ($uStmt->execute()) {
                $msg = "Internal marks updated (Internal: {$internalTotal}/100, Overall: {$overallTotal}%, Grade: {$gInfo['grade']}).";
            } else {
                $err = "Could not update internal marks: " . $uStmt->error;
            }
            $uStmt->close();
        } else {
            $err = "Database error preparing internal marks update: " . $conn->error;
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_internal_marks"])) {
    $activeTab = "ftab-internal-marks";
    $stuId = intval($_POST["student_id"] ?? 0);
    $subCode = strtoupper(trim($_POST["subject_code"] ?? ""));
    $subName = trim($_POST["subject_name"] ?? "");
    $credits = max(1, min(6, intval($_POST["credits"] ?? 4)));
    $ia1 = max(0, min(25, floatval($_POST["ia1_marks"] ?? 0)));
    $ia2 = max(0, min(25, floatval($_POST["ia2_marks"] ?? 0)));
    $asgM = max(0, min(20, floatval($_POST["assignment_marks"] ?? 0)));
    $modM = max(0, min(30, floatval($_POST["model_marks"] ?? 0)));
    $finM = max(0, min(100, floatval($_POST["final_marks"] ?? 0)));
    $rem = trim($_POST["remarks"] ?? "Internal assessment recorded");

    if ($stuId <= 0 || $subCode === "" || $subName === "") {
        $err = "Student, Subject Code, and Subject Name are required to add internal marks.";
    } elseif ($conn instanceof mysqli && !$conn->connect_error) {
        $sCourse = "MCA";
        $scStmt = $conn->prepare("SELECT course FROM students WHERE id = ? LIMIT 1");
        if ($scStmt) {
            $scStmt->bind_param("i", $stuId);
            $scStmt->execute();
            $scRow = $scStmt->get_result()->fetch_assoc();
            $scStmt->close();
            if ($scRow && !empty($scRow["course"])) {
                $sCourse = $scRow["course"];
            }
        }
        $semester = ($sCourse === "MCA") ? "Semester 2" : "Semester 4";
        $internalTotal = round($ia1 + $ia2 + $asgM + $modM, 2);
        $overallTotal = $finM > 0 ? round(($internalTotal * 0.4) + ($finM * 0.6), 2) : $internalTotal;
        $gInfo = computeUniversityGrade($overallTotal);

        $iStmt = $conn->prepare("INSERT INTO subject_marks (student_id, course, semester, subject_code, subject_name, faculty_name, credits, ia1_marks, ia2_marks, assignment_marks, model_marks, final_marks, total_obtained, grade, grade_point, result, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($iStmt) {
            $iStmt->bind_param("isssssiddddddsiss", $stuId, $sCourse, $semester, $subCode, $subName, $teacherName, $credits, $ia1, $ia2, $asgM, $modM, $finM, $overallTotal, $gInfo["grade"], $gInfo["points"], $gInfo["result"], $rem);
            if ($iStmt->execute()) {
                $msg = "Added internal marks for {$subCode} - {$subName} (Internal: {$internalTotal}/100, Grade: {$gInfo['grade']}).";
            } else {
                $err = "Could not add internal marks record: " . $iStmt->error;
            }
            $iStmt->close();
        } else {
            $err = "Database error preparing internal marks insert: " . $conn->error;
        }
    }
}

$filterStatus = trim($_GET["status"] ?? "");
$onlyMine = isset($_GET["mine"]) && $_GET["mine"] === "1";

$leaves = [];
$stats = ["total" => 0, "pending" => 0, "approved" => 0, "rejected" => 0];
$deptInfo = getDepartmentInfo($conn, $teacherDept);
$deptFaculty = getDepartmentFaculty($conn, $teacherDept);
$deptCourses = [];
$deptStudents = [];
$deptTimetable = [];

if ($conn instanceof mysqli && !$conn->connect_error) {
    $statStmt = $conn->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) AS approved,
            SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) AS rejected
        FROM student_leaves
        WHERE department = ?
    ");
    if ($statStmt) {
        $statStmt->bind_param("s", $teacherDept);
        $statStmt->execute();
        $sRow = $statStmt->get_result()->fetch_assoc();
        $statStmt->close();
        if ($sRow) {
            $stats["total"] = (int)($sRow["total"] ?? 0);
            $stats["pending"] = (int)($sRow["pending"] ?? 0);
            $stats["approved"] = (int)($sRow["approved"] ?? 0);
            $stats["rejected"] = (int)($sRow["rejected"] ?? 0);
        }
    }

    $sql = "
        SELECT sl.*, s.name AS student_name, s.roll_no, s.email AS student_email
        FROM student_leaves sl
        JOIN students s ON s.id = sl.student_id
        WHERE sl.department = ?
    ";
    $types = "s";
    $params = [$teacherDept];

    if (in_array($filterStatus, ["Pending", "Approved", "Rejected"], true)) {
        $sql .= " AND sl.status = ?";
        $types .= "s";
        $params[] = $filterStatus;
    }
    if ($onlyMine) {
        $sql .= " AND sl.faculty_name = ?";
        $types .= "s";
        $params[] = $teacherName;
    }

    $sql .= " ORDER BY FIELD(sl.status, 'Pending', 'Approved', 'Rejected'), sl.id DESC";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $leaves[] = $row;
        }
        $stmt->close();
    }

    // Courses offered by this department
    $cStmt = $conn->prepare("SELECT COALESCE(NULLIF(course_code,''), code) AS c_code, COALESCE(NULLIF(course_name,''), name) AS c_name, duration_years, semester_count FROM courses WHERE department = ? ORDER BY c_code ASC");
    if ($cStmt) {
        $cStmt->bind_param("s", $teacherDept);
        $cStmt->execute();
        $cRes = $cStmt->get_result();
        while ($cr = $cRes->fetch_assoc()) {
            $deptCourses[] = $cr;
        }
        $cStmt->close();
    }

    // Students belonging to this department (via course->department or resolved mapping)
    $allStuRes = $conn->query("SELECT id, roll_no, name, email, course, phone FROM students ORDER BY id DESC");
    if ($allStuRes) {
        while ($sr = $allStuRes->fetch_assoc()) {
            if (resolveDepartmentForCourse($conn, (string)$sr["course"]) === $teacherDept) {
                $deptStudents[] = $sr;
            }
        }
    }

    // Timetable classes taught by this teacher or for this department's courses
    $tRes = $conn->query("SELECT * FROM timetable ORDER BY FIELD(day_of_week, 'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'), time_slot ASC");
    if ($tRes) {
        $deptCourseCodes = array_map(fn($x) => strtoupper($x["c_code"]), $deptCourses);
        while ($tr = $tRes->fetch_assoc()) {
            $matchesTeacher = strcasecmp(trim($tr["faculty_name"] ?? ""), trim($teacherName)) === 0;
            $matchesCourse = in_array(strtoupper(trim($tr["course"] ?? "")), $deptCourseCodes, true);
            if ($matchesTeacher || $matchesCourse) {
                $deptTimetable[] = $tr;
            }
        }
    }
}

// Fetch Daily Class Notes for this department's courses (plus absent student counts per date/course)
$deptClassNotes = [];
$noteAbsentMap = [];
if ($conn instanceof mysqli && !$conn->connect_error) {
    $deptCourseCodes = array_map(fn($x) => strtoupper((string)$x["c_code"]), $deptCourses);
    $nRes = $conn->query("SELECT * FROM daily_class_notes ORDER BY class_date DESC, id DESC LIMIT 60");
    if ($nRes) {
        while ($nr = $nRes->fetch_assoc()) {
            $cCode = strtoupper(trim((string)$nr["course"]));
            $sameDept = empty($deptCourseCodes) || in_array($cCode, $deptCourseCodes, true) || resolveDepartmentForCourse($conn, $cCode) === $teacherDept;
            $sameTeacher = strcasecmp(trim((string)($nr["faculty_name"] ?? "")), trim($teacherName)) === 0;
            if ($sameDept || $sameTeacher) {
                $deptClassNotes[] = $nr;
            }
        }
    }

    $abRes = $conn->query("SELECT a.course, a.attendance_date, s.name AS student_name FROM attendance a JOIN students s ON s.id = a.student_id WHERE a.status = 'Absent' ORDER BY a.attendance_date DESC");
    if ($abRes) {
        while ($abr = $abRes->fetch_assoc()) {
            $key = strtoupper(trim($abr["course"])) . "|" . $abr["attendance_date"];
            $noteAbsentMap[$key][] = $abr["student_name"];
        }
    }
}
$allCourseOpts = getCourseOptions($conn);

// Fetch Department Assignments, Submissions, Course Materials, and Internal Marks
$deptAssignments = [];
$submissionsByAssignment = [];
$deptMaterials = [];
$deptInternalMarks = [];
$marksStudentFilter = intval($_GET["marks_student_id"] ?? 0);

if ($conn instanceof mysqli && !$conn->connect_error) {
    $deptCourseCodes = array_map(fn($x) => strtoupper((string)$x["c_code"]), $deptCourses);
    $deptStudentIds = array_map(fn($x) => (int)$x["id"], $deptStudents);

    $asgRes = $conn->query("SELECT * FROM assignments ORDER BY id DESC LIMIT 60");
    if ($asgRes) {
        while ($ar = $asgRes->fetch_assoc()) {
            $cCode = strtoupper(trim((string)$ar["course"]));
            if (empty($deptCourseCodes) || in_array($cCode, $deptCourseCodes, true) || ($ar["department"] ?? "") === $teacherDept || resolveDepartmentForCourse($conn, $cCode) === $teacherDept) {
                $deptAssignments[] = $ar;
            }
        }
    }

    $subRes = $conn->query("SELECT * FROM assignment_submissions ORDER BY submitted_at DESC");
    if ($subRes) {
        while ($sr = $subRes->fetch_assoc()) {
            $submissionsByAssignment[(int)$sr["assignment_id"]][] = $sr;
        }
    }

    $matRes = $conn->query("SELECT * FROM course_materials ORDER BY id DESC LIMIT 80");
    if ($matRes) {
        while ($mr = $matRes->fetch_assoc()) {
            $cCode = strtoupper(trim((string)$mr["course"]));
            if (empty($deptCourseCodes) || in_array($cCode, $deptCourseCodes, true) || ($mr["department"] ?? "") === $teacherDept || resolveDepartmentForCourse($conn, $cCode) === $teacherDept) {
                $deptMaterials[] = $mr;
            }
        }
    }

    $mkRes = $conn->query("SELECT sm.*, s.name AS student_name, s.roll_no FROM subject_marks sm JOIN students s ON s.id = sm.student_id ORDER BY s.name ASC, sm.subject_code ASC");
    if ($mkRes) {
        while ($mkr = $mkRes->fetch_assoc()) {
            if (in_array((int)$mkr["student_id"], $deptStudentIds, true)) {
                if ($marksStudentFilter === 0 || (int)$mkr["student_id"] === $marksStudentFilter) {
                    $deptInternalMarks[] = $mkr;
                }
            }
        }
    }
}

// Fetch initial department leave notifications for this teacher
$notifications = [];
$unreadNotifCount = 0;
$latestNotifId = 0;
if ($conn instanceof mysqli && !$conn->connect_error) {
    $ncStmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM leave_notifications WHERE department = ? AND is_read = 0");
    if ($ncStmt) {
        $ncStmt->bind_param("s", $teacherDept);
        $ncStmt->execute();
        $unreadNotifCount = (int)($ncStmt->get_result()->fetch_assoc()["cnt"] ?? 0);
        $ncStmt->close();
    }
    $nlStmt = $conn->prepare("SELECT * FROM leave_notifications WHERE department = ? ORDER BY id DESC LIMIT 15");
    if ($nlStmt) {
        $nlStmt->bind_param("s", $teacherDept);
        $nlStmt->execute();
        $nRes = $nlStmt->get_result();
        while ($nr = $nRes->fetch_assoc()) {
            if ((int)$nr["id"] > $latestNotifId) {
                $latestNotifId = (int)$nr["id"];
            }
            $notifications[] = $nr;
        }
        $nlStmt->close();
    }
}

$isHod = ($deptInfo && strcasecmp(trim($deptInfo["hod_name"] ?? ""), trim($teacherName)) === 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Department Faculty Portal - EduManage</title>
    <link rel="stylesheet" href="style.css?v=20261128">
    <script src="script.js?v=20261127" defer></script>
</head>
<body class="student-portal">
    <header class="portal-topbar">
        <div class="portal-brand-area">
            <a class="auth-brand" href="index.php" style="margin-bottom:0;"><span class="auth-brand-mark">E</span> EduManage</a>
            <span class="portal-badge">FACULTY &amp; DEPARTMENT PORTAL</span>
        </div>
        <div class="portal-controls">
            <div class="notif-wrapper">
                <button type="button" class="notif-bell-btn" onclick="toggleNotifDropdown()">
                    🔔 Alerts
                    <span id="notifBadge" class="notif-count-badge" style="<?php echo $unreadNotifCount > 0 ? '' : 'display:none;'; ?>"><?php echo $unreadNotifCount; ?></span>
                </button>
                <div id="notifDropdown" class="notif-dropdown">
                    <div class="notif-dropdown-header">
                        <span>Department Leave Alerts</span>
                        <button type="button" onclick="markAllNotificationsRead()" style="background:transparent;border:0;color:#2563eb;font-size:12px;font-weight:600;cursor:pointer;">Mark all read</button>
                    </div>
                    <div id="notifList" class="notif-list">
                        <?php if (empty($notifications)): ?>
                            <div class="notif-item" style="color:#64748b;text-align:center;">No leave notifications yet.</div>
                        <?php else: ?>
                            <?php foreach ($notifications as $nf): ?>
                                <div class="notif-item <?php echo (int)$nf["is_read"] === 0 ? "unread" : ""; ?>">
                                    <strong><?php echo htmlspecialchars($nf["student_name"]); ?></strong>
                                    <?php if (!empty($nf["course"])): ?>
                                        <span class="badge badge-info" style="font-size:10px;"><?php echo htmlspecialchars($nf["course"]); ?></span>
                                    <?php endif; ?>
                                    <div style="margin-top:3px;color:#334155;"><?php echo htmlspecialchars($nf["message"]); ?></div>
                                    <small style="color:#64748b;"><?php echo htmlspecialchars(date("M d, h:i A", strtotime($nf["created_at"]))); ?></small>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <span style="font-size:13.5px;">
                👩‍🏫 <strong><?php echo htmlspecialchars($teacherName); ?></strong>
                <?php if ($isHod): ?><span class="badge badge-warning">HOD</span><?php endif; ?>
                &bull; <span class="badge badge-info"><?php echo htmlspecialchars($teacherDept); ?></span>
            </span>
            <a href="index.php" class="btn btn-sm btn-secondary">Home</a>
            <button type="button" id="themeToggle" class="theme-btn">🌙 Dark Mode</button>
            <a href="logout.php" class="btn btn-sm btn-danger">Sign Out</a>
        </div>
    </header>

    <main class="portal-main">
        <section class="student-hero-banner" style="margin-bottom:20px;">
            <div class="hero-content-flex">
                <div>
                    <p class="eyebrow">DEPARTMENT ACADEMIC &amp; LEAVE WORKSPACE</p>
                    <h1 style="margin-bottom:6px;"><?php echo htmlspecialchars($teacherDept); ?></h1>
                    <p style="color:#dbeafe;font-size:14px;">
                        <?php if ($deptInfo): ?>
                            Code: <strong><?php echo htmlspecialchars($deptInfo["dept_code"]); ?></strong> &bull;
                            HOD: <strong><?php echo htmlspecialchars($deptInfo["hod_name"]); ?></strong> &bull;
                        <?php endif; ?>
                        Leave requests here are visible strictly to <strong><?php echo htmlspecialchars($teacherDept); ?></strong> faculty (hidden from Admins and other departments).
                    </p>
                </div>
            </div>
        </section>

        <?php if ($unreadNotifCount > 0): ?>
            <div class="info-box" id="unreadBanner" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
                <span>🔔 <strong><?php echo $unreadNotifCount; ?> new leave notification(s)</strong> from students in <strong><?php echo htmlspecialchars($teacherDept); ?></strong>.</span>
                <button type="button" class="btn btn-sm" onclick="markAllNotificationsRead()">Mark All Read</button>
            </div>
        <?php endif; ?>
        <?php if ($msg): ?><div class="alert-success"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
        <?php if ($err): ?><div class="alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

        <div class="dashboard-grid">
            <div class="dashboard-card">
                <h3>Department Leaves</h3>
                <h1><?php echo $stats["total"]; ?></h1>
            </div>
            <div class="dashboard-card warning-card">
                <h3>Pending Review</h3>
                <h1><?php echo $stats["pending"]; ?></h1>
            </div>
            <div class="dashboard-card success-card">
                <h3>Department Faculty</h3>
                <h1><?php echo count($deptFaculty); ?></h1>
            </div>
            <div class="dashboard-card purple-card">
                <h3>Department Students</h3>
                <h1><?php echo count($deptStudents); ?></h1>
            </div>
        </div>

        <nav class="portal-tabs-nav">
            <button type="button" class="tab-trigger <?php echo $activeTab === 'ftab-workload' ? 'active' : ''; ?>" onclick="switchFacultyTab('ftab-workload', this)">⚡ Daily Workload</button>
            <button type="button" class="tab-trigger <?php echo $activeTab === 'ftab-leaves' ? 'active' : ''; ?>" onclick="switchFacultyTab('ftab-leaves', this)">📋 Leave &amp; OD Requests <span class="tab-badge"><?php echo $stats["pending"]; ?></span></button>
            <button type="button" class="tab-trigger <?php echo $activeTab === 'ftab-notes' ? 'active' : ''; ?>" onclick="switchFacultyTab('ftab-notes', this)">📝 Class Notes (Absent Catch-Up) <span class="tab-badge"><?php echo count($deptClassNotes); ?></span></button>
            <button type="button" class="tab-trigger <?php echo $activeTab === 'ftab-assignments' ? 'active' : ''; ?>" onclick="switchFacultyTab('ftab-assignments', this)">📂 Assignments <span class="tab-badge"><?php echo count($deptAssignments); ?></span></button>
            <button type="button" class="tab-trigger <?php echo $activeTab === 'ftab-materials' ? 'active' : ''; ?>" onclick="switchFacultyTab('ftab-materials', this)">📖 Course Materials <span class="tab-badge"><?php echo count($deptMaterials); ?></span></button>
            <button type="button" class="tab-trigger <?php echo $activeTab === 'ftab-internal-marks' ? 'active' : ''; ?>" onclick="switchFacultyTab('ftab-internal-marks', this)">📊 Internal Marks <span class="tab-badge"><?php echo count($deptInternalMarks); ?></span></button>
            <button type="button" class="tab-trigger <?php echo $activeTab === 'ftab-dept' ? 'active' : ''; ?>" onclick="switchFacultyTab('ftab-dept', this)">🏛️ Department &amp; Faculty <span class="tab-badge"><?php echo count($deptFaculty); ?></span></button>
            <button type="button" class="tab-trigger <?php echo $activeTab === 'ftab-students' ? 'active' : ''; ?>" onclick="switchFacultyTab('ftab-students', this)">👨‍🎓 Department Students <span class="tab-badge"><?php echo count($deptStudents); ?></span></button>
            <button type="button" class="tab-trigger <?php echo $activeTab === 'ftab-timetable' ? 'active' : ''; ?>" onclick="switchFacultyTab('ftab-timetable', this)">🗓️ Class Timetable <span class="tab-badge"><?php echo count($deptTimetable); ?></span></button>
        </nav>

        <!-- TAB: DAILY WORKLOAD -->
        <section id="ftab-workload" class="portal-tab-content <?php echo $activeTab === 'ftab-workload' ? 'active' : ''; ?>">
            <div class="dashboard-grid" style="grid-template-columns:repeat(auto-fit,minmax(160px,1fr));">
                <div class="dashboard-card warning-card">
                    <h3>Leaves to Review</h3>
                    <h1><?php echo $stats["pending"]; ?></h1>
                </div>
                <div class="dashboard-card purple-card">
                    <h3>Assignments Published</h3>
                    <h1><?php echo count($deptAssignments); ?></h1>
                </div>
                <div class="dashboard-card success-card">
                    <h3>Class Notes Posted</h3>
                    <h1><?php echo count($deptClassNotes); ?></h1>
                </div>
                <div class="dashboard-card">
                    <h3>Department Students</h3>
                    <h1><?php echo count($deptStudents); ?></h1>
                </div>
            </div>

            <div class="dashboard-content-grid">
                <div class="panel">
                    <p class="eyebrow" style="color:#2563eb;">TODAY'S TEACHING ROUTE</p>
                    <h3>Department Timetable</h3>
                    <?php if (empty($deptTimetable)): ?>
                        <p style="color:#64748b;">No timetable entries are assigned for the department yet.</p>
                        <button type="button" class="btn btn-sm" onclick="switchFacultyTab('ftab-timetable', document.querySelector('[onclick*=ftab-timetable]'))">Open Timetable</button>
                    <?php else: ?>
                        <div style="display:grid;gap:8px;">
                            <?php foreach (array_slice($deptTimetable, 0, 8) as $slot): ?>
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:9px 11px;border:1px solid var(--border);border-radius:8px;background:var(--surface-alt);">
                                    <div>
                                        <strong><?php echo htmlspecialchars($slot["subject"] ?? $slot["subject_name"] ?? "Class"); ?></strong>
                                        <p style="font-size:12.5px;color:#64748b;margin-top:2px;"><?php echo htmlspecialchars($slot["course"]); ?> &bull; <?php echo htmlspecialchars($slot["room"] ?? "Room TBA"); ?></p>
                                    </div>
                                    <span class="badge badge-info"><?php echo htmlspecialchars($slot["day_name"] ?? $slot["day_or_date"] ?? "Scheduled"); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <p class="eyebrow" style="color:#2563eb;">NEXT BEST ACTIONS</p>
                    <h3>Workload Checklist</h3>
                    <div class="dashboard-action-list">
                        <?php if ($stats["pending"] > 0): ?>
                            <button type="button" class="btn btn-sm" onclick="switchFacultyTab('ftab-leaves', document.querySelector('[onclick*=ftab-leaves]'))">Review <?php echo $stats["pending"]; ?> pending leave(s)</button>
                        <?php endif; ?>
                        <button type="button" class="btn btn-sm btn-secondary" onclick="switchFacultyTab('ftab-notes', document.querySelector('[onclick*=ftab-notes]'))">Publish Today's Class Notes</button>
                        <button type="button" class="btn btn-sm btn-secondary" onclick="switchFacultyTab('ftab-assignments', document.querySelector('[onclick*=ftab-assignments]'))">Create or Review Assignments</button>
                        <button type="button" class="btn btn-sm btn-secondary" onclick="switchFacultyTab('ftab-internal-marks', document.querySelector('[onclick*=ftab-internal-marks]'))">Update Internal Marks</button>
                        <button type="button" class="btn btn-sm btn-secondary" onclick="switchFacultyTab('ftab-students', document.querySelector('[onclick*=ftab-students]'))">View Department Students</button>
                    </div>
                </div>
            </div>
        </section>

        <!-- TAB 1: DEPARTMENT LEAVES -->
        <section id="ftab-leaves" class="portal-tab-content <?php echo $activeTab === 'ftab-leaves' ? 'active' : ''; ?>">
            <form method="GET" class="filter-bar">
                <select name="status" onchange="this.form.submit()" style="width:180px;">
                    <option value="">All Statuses</option>
                    <option value="Pending" <?php echo $filterStatus === "Pending" ? "selected" : ""; ?>>Pending</option>
                    <option value="Approved" <?php echo $filterStatus === "Approved" ? "selected" : ""; ?>>Approved</option>
                    <option value="Rejected" <?php echo $filterStatus === "Rejected" ? "selected" : ""; ?>>Rejected</option>
                </select>
                <label style="display:inline-flex;align-items:center;gap:6px;font-size:13.5px;font-weight:600;cursor:pointer;">
                    <input type="checkbox" name="mine" value="1" <?php echo $onlyMine ? "checked" : ""; ?> onchange="this.form.submit()" style="width:auto;">
                    Only directed to me (<?php echo htmlspecialchars($teacherName); ?>)
                </label>
                <a href="faculty_portal.php" class="btn btn-sm btn-secondary">Reset</a>
            </form>

            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Course &amp; Dept</th>
                            <th>Leave Type</th>
                            <th>Subject &amp; Faculty</th>
                            <th>Dates</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($leaves)): ?>
                            <tr><td colspan="8" style="text-align:center;color:#64748b;padding:28px;">No leave applications found for <?php echo htmlspecialchars($teacherDept); ?>.</td></tr>
                        <?php else: ?>
                            <?php foreach ($leaves as $l):
                                $st = $l["status"] ?? "Pending";
                                $badgeCls = $st === "Approved" ? "badge-success" : ($st === "Rejected" ? "badge-danger" : "badge-warning");
                            ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($l["student_name"]); ?></strong>
                                        <?php if (!empty($l["roll_no"])): ?>
                                            <br><small style="color:#64748b;"><?php echo htmlspecialchars($l["roll_no"]); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-info"><?php echo htmlspecialchars($l["course"] ?: "-"); ?></span>
                                        <br><small style="color:#64748b;"><?php echo htmlspecialchars($l["department"]); ?></small>
                                    </td>
                                    <td><strong><?php echo htmlspecialchars($l["leave_type"]); ?></strong></td>
                                    <td>
                                        <?php echo htmlspecialchars($l["subject_name"]); ?>
                                        <?php if (!empty($l["faculty_name"])): ?>
                                            <br><small style="color:#2563eb;">Faculty: <?php echo htmlspecialchars($l["faculty_name"]); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($l["from_date"]); ?><br><small style="color:#64748b;">to <?php echo htmlspecialchars($l["to_date"]); ?></small></td>
                                    <td style="max-width:240px;"><?php echo htmlspecialchars($l["reason"]); ?></td>
                                    <td>
                                        <span class="badge <?php echo $badgeCls; ?>"><?php echo htmlspecialchars($st); ?></span>
                                        <?php if (!empty($l["reviewed_by"])): ?>
                                            <br><small style="color:#64748b;">By <?php echo htmlspecialchars($l["reviewed_by"]); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <form method="POST" style="display:flex;gap:6px;flex-wrap:wrap;">
                                            <input type="hidden" name="leave_id" value="<?php echo (int)$l["id"]; ?>">
                                            <button type="submit" name="decision" value="Approve" class="btn btn-sm btn-success">Approve</button>
                                            <button type="submit" name="decision" value="Reject" class="btn btn-sm btn-danger">Reject</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- TAB 2: DEPARTMENT & FELLOW FACULTY -->
        <section id="ftab-dept" class="portal-tab-content">
            <div class="dashboard-content-grid">
                <div class="panel">
                    <h3>🏛️ Department Details</h3>
                    <?php if ($deptInfo): ?>
                        <p><strong>Code:</strong> <?php echo htmlspecialchars($deptInfo["dept_code"]); ?></p>
                        <p><strong>Name:</strong> <?php echo htmlspecialchars($deptInfo["dept_name"]); ?></p>
                        <p><strong>Head of Department (HOD):</strong> <?php echo htmlspecialchars($deptInfo["hod_name"]); ?></p>
                        <p><strong>Email:</strong> <?php echo htmlspecialchars($deptInfo["contact_email"] ?: "—"); ?></p>
                        <p><strong>Phone:</strong> <?php echo htmlspecialchars($deptInfo["phone"] ?: "—"); ?></p>
                    <?php else: ?>
                        <p style="color:#64748b;">Department profile: <?php echo htmlspecialchars($teacherDept); ?></p>
                    <?php endif; ?>

                    <h4 style="margin-top:16px;margin-bottom:8px;">📚 Courses Under This Department</h4>
                    <?php if (empty($deptCourses)): ?>
                        <p style="color:#64748b;">No courses assigned yet.</p>
                    <?php else: ?>
                        <?php foreach ($deptCourses as $dc): ?>
                            <div style="padding:8px 10px;background:#f8fafc;border-radius:8px;margin-bottom:6px;">
                                <strong><?php echo htmlspecialchars($dc["c_code"]); ?></strong> &mdash; <?php echo htmlspecialchars($dc["c_name"]); ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <h3>👨‍🏫 Teachers in <?php echo htmlspecialchars($teacherDept); ?></h3>
                    <?php if (empty($deptFaculty)): ?>
                        <p style="color:#64748b;">No other faculty members listed in this department.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table>
                                <thead><tr><th>ID</th><th>Name</th><th>Designation</th><th>Email</th></tr></thead>
                                <tbody>
                                    <?php foreach ($deptFaculty as $df): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($df["faculty_id"]); ?></strong></td>
                                            <td><?php echo htmlspecialchars($df["name"]); ?></td>
                                            <td><span class="badge badge-info"><?php echo htmlspecialchars($df["designation"]); ?></span></td>
                                            <td><?php echo htmlspecialchars($df["email"]); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- TAB 3: DEPARTMENT STUDENTS -->
        <section id="ftab-students" class="portal-tab-content">
            <div class="panel">
                <h3>👨‍🎓 Students Enrolled in <?php echo htmlspecialchars($teacherDept); ?></h3>
                <div class="table-responsive">
                    <table>
                        <thead><tr><th>Roll No</th><th>Name</th><th>Course</th><th>Email</th><th>Phone</th></tr></thead>
                        <tbody>
                            <?php if (empty($deptStudents)): ?>
                                <tr><td colspan="5" style="text-align:center;color:#64748b;">No students enrolled in this department's courses yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($deptStudents as $ds): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($ds["roll_no"] ?: ("#" . $ds["id"])); ?></strong></td>
                                        <td><?php echo htmlspecialchars($ds["name"]); ?></td>
                                        <td><span class="badge badge-info"><?php echo htmlspecialchars($ds["course"]); ?></span></td>
                                        <td><?php echo htmlspecialchars($ds["email"]); ?></td>
                                        <td><?php echo htmlspecialchars($ds["phone"] ?: "—"); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- TAB 4: TIMETABLE -->
        <section id="ftab-timetable" class="portal-tab-content">
            <div class="panel">
                <h3>🗓️ Department &amp; Faculty Class Schedule</h3>
                <div class="table-responsive">
                    <table>
                        <thead><tr><th>Day</th><th>Time</th><th>Course &amp; Sem</th><th>Subject</th><th>Faculty</th><th>Room</th></tr></thead>
                        <tbody>
                            <?php if (empty($deptTimetable)): ?>
                                <tr><td colspan="6" style="text-align:center;color:#64748b;">No timetable slots scheduled for your department yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($deptTimetable as $tt): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($tt["day_of_week"]); ?></strong></td>
                                        <td><span class="badge badge-info"><?php echo htmlspecialchars($tt["time_slot"]); ?></span></td>
                                        <td><?php echo htmlspecialchars($tt["course"] . " - " . $tt["semester"]); ?></td>
                                        <td><strong><?php echo htmlspecialchars($tt["subject"]); ?></strong></td>
                                        <td><?php echo htmlspecialchars($tt["faculty_name"] ?: "—"); ?></td>
                                        <td><?php echo htmlspecialchars($tt["room_no"] ?: "—"); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- TAB 5: DAILY CLASS NOTES FOR ABSENT STUDENTS -->
        <section id="ftab-notes" class="portal-tab-content <?php echo $activeTab === 'ftab-notes' ? 'active' : ''; ?>">
            <div class="dashboard-content-grid">
                <div class="panel">
                    <h3>📝 Post Daily Class Notes &amp; Topics Covered</h3>
                    <p style="color:#64748b;font-size:13px;margin-bottom:14px;">
                        Share what was taught in class today so any absent student can access the exact day's notes directly without asking classmates.
                    </p>
                    <form method="POST">
                        <input type="hidden" name="add_class_note" value="1">
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="note_course">Course *</label>
                                <select id="note_course" name="note_course" required>
                                    <?php
                                    $noteCourses = !empty($deptCourses) ? $deptCourses : array_map(fn($c) => ["c_code" => $c["code"], "c_name" => $c["name"]], $allCourseOpts);
                                    foreach ($noteCourses as $nc):
                                    ?>
                                        <option value="<?php echo htmlspecialchars($nc["c_code"]); ?>">
                                            <?php echo htmlspecialchars($nc["c_code"] . " - " . $nc["c_name"]); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="note_class_date">Class Date *</label>
                                <input type="date" id="note_class_date" name="note_class_date" value="<?php echo date("Y-m-d"); ?>" required>
                            </div>
                        </div>

                        <div class="form-grid">
                            <div class="form-group">
                                <label for="note_subject_code">Subject Code</label>
                                <input type="text" id="note_subject_code" name="note_subject_code" placeholder="e.g. MCA201">
                            </div>
                            <div class="form-group">
                                <label for="note_subject_name">Subject Name *</label>
                                <input type="text" id="note_subject_name" name="note_subject_name" placeholder="e.g. Advanced DBMS" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="note_topic_title">Topic Taught / Lecture Title *</label>
                            <input type="text" id="note_topic_title" name="note_topic_title" placeholder="e.g. B+ Tree Indexing &amp; Query Optimization" required>
                        </div>

                        <div class="form-group">
                            <label for="note_topics_covered">Detailed Class Notes / What Was Covered *</label>
                            <textarea id="note_topics_covered" name="note_topics_covered" rows="4" placeholder="Summarize key concepts, formulas, code examples, and textbook pages covered..." required></textarea>
                        </div>

                        <div class="form-group">
                            <label for="note_homework">Homework / Catch-Up Action (Optional)</label>
                            <input type="text" id="note_homework" name="note_homework" placeholder="e.g. Complete Lab Sheet #4 before Friday">
                        </div>

                        <div class="form-group">
                            <label for="note_resource_url">Slides / Notes Link (Optional)</label>
                            <input type="url" id="note_resource_url" name="note_resource_url" placeholder="https://drive.google.com/...">
                        </div>

                        <button type="submit" class="btn">Publish Class Notes for Students</button>
                    </form>
                </div>

                <div class="panel">
                    <h3>📚 Published Class Notes (<?php echo count($deptClassNotes); ?>)</h3>
                    <?php if (empty($deptClassNotes)): ?>
                        <p style="color:#64748b;">No daily class notes published for <?php echo htmlspecialchars($teacherDept); ?> yet.</p>
                    <?php else: ?>
                        <?php foreach ($deptClassNotes as $dcn):
                            $absKey = strtoupper(trim($dcn["course"])) . "|" . $dcn["class_date"];
                            $absNames = $noteAbsentMap[$absKey] ?? [];
                        ?>
                            <div class="absent-note-card general-note">
                                <div class="note-meta-bar">
                                    <div>
                                        <span class="badge badge-info"><?php echo htmlspecialchars($dcn["course"]); ?></span>
                                        <?php if (!empty($dcn["subject_code"])): ?>
                                            <span class="subject-code-pill"><?php echo htmlspecialchars($dcn["subject_code"]); ?></span>
                                        <?php endif; ?>
                                        <span class="badge badge-secondary"><?php echo htmlspecialchars(date("M d, Y", strtotime($dcn["class_date"]))); ?></span>
                                    </div>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this class note?');">
                                        <input type="hidden" name="delete_class_note" value="<?php echo (int)$dcn["id"]; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                    </form>
                                </div>
                                <h4 style="margin:0 0 4px 0;color:#0f172a;"><?php echo htmlspecialchars($dcn["subject_name"]); ?> — <?php echo htmlspecialchars($dcn["topic_title"]); ?></h4>
                                <div class="note-coverage-box"><?php echo nl2br(htmlspecialchars($dcn["topics_covered"])); ?></div>
                                <?php if (!empty($dcn["homework_or_action"])): ?>
                                    <div class="note-homework-box"><strong>Action / Homework:</strong> <?php echo htmlspecialchars($dcn["homework_or_action"]); ?></div>
                                <?php endif; ?>
                                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-top:8px;font-size:12px;color:#64748b;">
                                    <span>👨‍🏫 <?php echo htmlspecialchars($dcn["faculty_name"] ?: $dcn["posted_by"]); ?></span>
                                    <?php if (!empty($absNames)): ?>
                                        <span class="badge badge-danger" title="<?php echo htmlspecialchars(implode(', ', $absNames)); ?>">
                                            <?php echo count($absNames); ?> Absent Student(s): <?php echo htmlspecialchars(implode(", ", array_slice($absNames, 0, 3))); ?><?php echo count($absNames) > 3 ? "..." : ""; ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-success">Available to all <?php echo htmlspecialchars($dcn["course"]); ?> students</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- TAB 6: ASSIGNMENTS -->
        <section id="ftab-assignments" class="portal-tab-content <?php echo $activeTab === 'ftab-assignments' ? 'active' : ''; ?>">
            <div class="dashboard-content-grid">
                <div class="panel">
                    <h3>📂 Create Course Assignment</h3>
                    <p style="color:#64748b;font-size:13px;margin-bottom:14px;">
                        Publish assignments for <?php echo htmlspecialchars($teacherDept); ?> courses. Students see them in their portal and can submit work directly.
                    </p>
                    <form method="POST">
                        <input type="hidden" name="add_assignment" value="1">
                        <input type="hidden" name="active_tab" value="ftab-assignments">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Course *</label>
                                <select name="asg_course" required>
                                    <?php
                                    $deptTabCourses = !empty($deptCourses) ? $deptCourses : array_map(fn($c) => ["c_code" => $c["code"], "c_name" => $c["name"]], $allCourseOpts);
                                    foreach ($deptTabCourses as $tc):
                                    ?>
                                        <option value="<?php echo htmlspecialchars($tc["c_code"]); ?>"><?php echo htmlspecialchars($tc["c_code"] . " - " . $tc["c_name"]); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Due Date</label>
                                <input type="date" name="asg_due_date" value="<?php echo date("Y-m-d", strtotime("+7 days")); ?>">
                            </div>
                        </div>
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Subject Code</label>
                                <input type="text" name="asg_subject_code" placeholder="e.g. MCA201">
                            </div>
                            <div class="form-group">
                                <label>Subject Name *</label>
                                <input type="text" name="asg_subject_name" placeholder="e.g. Advanced DBMS" required>
                            </div>
                        </div>
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Assignment Title *</label>
                                <input type="text" name="asg_title" placeholder="e.g. Query Indexing Report" required>
                            </div>
                            <div class="form-group">
                                <label>Max Marks</label>
                                <input type="number" name="asg_max_marks" min="1" max="100" value="20">
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Instructions / Problem Statement *</label>
                            <textarea name="asg_description" rows="3" placeholder="Describe assignment deliverables and evaluation criteria..." required></textarea>
                        </div>
                        <div class="form-group">
                            <label>Reference / Rubric Link (Optional)</label>
                            <input type="url" name="asg_resource_url" placeholder="https://...">
                        </div>
                        <button type="submit" class="btn">Publish Assignment</button>
                    </form>
                </div>

                <div class="panel">
                    <h3>📋 Published Department Assignments (<?php echo count($deptAssignments); ?>)</h3>
                    <?php if (empty($deptAssignments)): ?>
                        <p style="color:#64748b;">No assignments published for <?php echo htmlspecialchars($teacherDept); ?> yet.</p>
                    <?php else: ?>
                        <?php foreach ($deptAssignments as $asg):
                            $aid = (int)$asg["id"];
                            $subs = $submissionsByAssignment[$aid] ?? [];
                        ?>
                            <div class="absent-note-card general-note">
                                <div class="note-meta-bar">
                                    <div>
                                        <span class="badge badge-info"><?php echo htmlspecialchars($asg["course"]); ?></span>
                                        <?php if (!empty($asg["subject_code"])): ?>
                                            <span class="subject-code-pill"><?php echo htmlspecialchars($asg["subject_code"]); ?></span>
                                        <?php endif; ?>
                                        <span class="badge badge-secondary">Max <?php echo (int)($asg["max_marks"] ?? 20); ?> marks</span>
                                    </div>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this assignment and its submissions?');">
                                        <input type="hidden" name="delete_assignment" value="<?php echo $aid; ?>">
                                        <input type="hidden" name="active_tab" value="ftab-assignments">
                                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                    </form>
                                </div>
                                <h4 style="margin:4px 0;color:#0f172a;"><?php echo htmlspecialchars(($asg["subject_name"] ?? "General") . " — " . $asg["title"]); ?></h4>
                                <div class="note-coverage-box"><?php echo nl2br(htmlspecialchars($asg["description"])); ?></div>
                                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;font-size:12px;color:#64748b;">
                                    <span>📅 Due: <strong><?php echo htmlspecialchars($asg["due_date"] ?: "Open"); ?></strong> &bull; 👨‍🏫 <?php echo htmlspecialchars($asg["faculty_name"] ?: $teacherName); ?></span>
                                    <span class="badge badge-success"><?php echo count($subs); ?> Submission(s)</span>
                                </div>

                                <?php if (!empty($subs)): ?>
                                    <div style="margin-top:10px;padding-top:10px;border-top:1px dashed #cbd5e1;">
                                        <strong style="font-size:12px;color:#1e3a8a;">Student Submissions:</strong>
                                        <?php foreach ($subs as $sub): ?>
                                            <div style="margin-top:6px;padding:8px;background:#f8fafc;border-radius:8px;font-size:12.5px;">
                                                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
                                                    <strong><?php echo htmlspecialchars($sub["student_name"]); ?></strong>
                                                    <span class="badge <?php echo $sub["status"] === "Reviewed" ? "badge-success" : "badge-warning"; ?>">
                                                        <?php echo htmlspecialchars($sub["status"]); ?><?php echo $sub["marks_awarded"] !== null ? " (" . $sub["marks_awarded"] . "/" . $asg["max_marks"] . ")" : ""; ?>
                                                    </span>
                                                </div>
                                                <?php if (!empty($sub["submission_note"])): ?>
                                                    <div style="margin:4px 0;color:#334155;"><?php echo htmlspecialchars($sub["submission_note"]); ?></div>
                                                <?php endif; ?>
                                                <?php if (!empty($sub["submission_link"])): ?>
                                                    <a href="<?php echo htmlspecialchars($sub["submission_link"]); ?>" target="_blank" rel="noopener noreferrer">🔗 View Submission Link</a>
                                                <?php endif; ?>
                                                <form method="POST" style="display:flex;gap:6px;align-items:center;margin-top:6px;">
                                                    <input type="hidden" name="review_submission" value="1">
                                                    <input type="hidden" name="active_tab" value="ftab-assignments">
                                                    <input type="hidden" name="submission_id" value="<?php echo (int)$sub["id"]; ?>">
                                                    <input type="number" step="0.5" min="0" max="<?php echo (int)$asg["max_marks"]; ?>" name="marks_awarded" value="<?php echo htmlspecialchars((string)($sub["marks_awarded"] ?? "")); ?>" placeholder="Marks" style="width:90px;padding:4px 8px;font-size:12px;">
                                                    <button type="submit" class="btn btn-sm btn-success">Save Grade</button>
                                                </form>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- TAB 7: COURSE MATERIALS -->
        <section id="ftab-materials" class="portal-tab-content <?php echo $activeTab === 'ftab-materials' ? 'active' : ''; ?>">
            <div class="dashboard-content-grid">
                <div class="panel">
                    <h3>📖 Upload / Share Course Material</h3>
                    <p style="color:#64748b;font-size:13px;margin-bottom:14px;">
                        Share lecture slides, lab manuals, syllabi, and question banks with students in <?php echo htmlspecialchars($teacherDept); ?>.
                    </p>
                    <form method="POST">
                        <input type="hidden" name="add_course_material" value="1">
                        <input type="hidden" name="active_tab" value="ftab-materials">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Course *</label>
                                <select name="mat_course" required>
                                    <?php foreach ($deptTabCourses as $tc): ?>
                                        <option value="<?php echo htmlspecialchars($tc["c_code"]); ?>"><?php echo htmlspecialchars($tc["c_code"] . " - " . $tc["c_name"]); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Material Type *</label>
                                <select name="mat_type" required>
                                    <option value="Lecture Slides">Lecture Slides</option>
                                    <option value="Lab Manual">Lab Manual</option>
                                    <option value="Syllabus">Syllabus</option>
                                    <option value="Question Bank">Question Bank</option>
                                    <option value="Reference Notes">Reference Notes</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Subject Code</label>
                                <input type="text" name="mat_subject_code" placeholder="e.g. MCA202">
                            </div>
                            <div class="form-group">
                                <label>Subject Name *</label>
                                <input type="text" name="mat_subject_name" placeholder="e.g. Full-Stack Web Development &amp; PHP" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Material Title *</label>
                            <input type="text" name="mat_title" placeholder="e.g. Unit 4: REST APIs &amp; Security Slides" required>
                        </div>
                        <div class="form-group">
                            <label>Summary / Description</label>
                            <textarea name="mat_description" rows="3" placeholder="Brief summary of chapters, topics, or lab exercises included..."></textarea>
                        </div>
                        <div class="form-group">
                            <label>Material File / Drive / Reference URL</label>
                            <input type="url" name="mat_resource_url" placeholder="https://...">
                        </div>
                        <button type="submit" class="btn">Publish Course Material</button>
                    </form>
                </div>

                <div class="panel">
                    <h3>📚 Course Materials Repository (<?php echo count($deptMaterials); ?>)</h3>
                    <?php if (empty($deptMaterials)): ?>
                        <p style="color:#64748b;">No course materials published yet for <?php echo htmlspecialchars($teacherDept); ?>.</p>
                    <?php else: ?>
                        <?php foreach ($deptMaterials as $mat): ?>
                            <div class="absent-note-card general-note">
                                <div class="note-meta-bar">
                                    <div>
                                        <span class="badge badge-info"><?php echo htmlspecialchars($mat["course"]); ?></span>
                                        <span class="badge badge-warning"><?php echo htmlspecialchars($mat["material_type"]); ?></span>
                                        <?php if (!empty($mat["subject_code"])): ?>
                                            <span class="subject-code-pill"><?php echo htmlspecialchars($mat["subject_code"]); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this course material?');">
                                        <input type="hidden" name="delete_course_material" value="<?php echo (int)$mat["id"]; ?>">
                                        <input type="hidden" name="active_tab" value="ftab-materials">
                                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                    </form>
                                </div>
                                <h4 style="margin:4px 0;color:#0f172a;"><?php echo htmlspecialchars($mat["subject_name"]); ?> — <?php echo htmlspecialchars($mat["title"]); ?></h4>
                                <?php if (!empty($mat["description"])): ?>
                                    <div class="note-coverage-box"><?php echo nl2br(htmlspecialchars($mat["description"])); ?></div>
                                <?php endif; ?>
                                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;font-size:12px;color:#64748b;">
                                    <span>👨‍🏫 <?php echo htmlspecialchars($mat["faculty_name"] ?: $teacherName); ?></span>
                                    <?php if (!empty($mat["resource_url"])): ?>
                                        <a href="<?php echo htmlspecialchars($mat["resource_url"]); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-secondary">🔗 Open Material</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- TAB 8: INTERNAL MARKS MANAGEMENT -->
        <section id="ftab-internal-marks" class="portal-tab-content <?php echo $activeTab === 'ftab-internal-marks' ? 'active' : ''; ?>">
            <div class="panel">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow">CONTINUOUS INTERNAL ASSESSMENT (CIA)</p>
                        <h3 style="margin:0;">📊 Department Internal Marks Entry (<?php echo htmlspecialchars($teacherDept); ?>)</h3>
                    </div>
                    <form method="GET" style="display:flex;gap:8px;align-items:center;margin:0;">
                        <input type="hidden" name="tab" value="ftab-internal-marks">
                        <select name="marks_student_id" onchange="this.form.submit()" style="width:auto;min-width:220px;">
                            <option value="0">All Department Students</option>
                            <?php foreach ($deptStudents as $ds): ?>
                                <option value="<?php echo (int)$ds["id"]; ?>" <?php echo $marksStudentFilter === (int)$ds["id"] ? "selected" : ""; ?>>
                                    <?php echo htmlspecialchars(($ds["roll_no"] ?: "#" . $ds["id"]) . " - " . $ds["name"] . " (" . $ds["course"] . ")"); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($marksStudentFilter > 0): ?>
                            <a href="faculty_portal.php?tab=ftab-internal-marks" class="btn btn-sm btn-secondary">Reset</a>
                        <?php endif; ?>
                    </form>
                </div>

                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Subject</th>
                                <th>IA-1 (25)</th>
                                <th>IA-2 (25)</th>
                                <th>Assgt (20)</th>
                                <th>Model (30)</th>
                                <th>End-Sem (100)</th>
                                <th>Internal / Grade</th>
                                <th>Remarks</th>
                                <th>Save</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($deptInternalMarks)): ?>
                                <tr><td colspan="10" style="text-align:center;color:#64748b;padding:24px;">No internal marks records found for this filter. Add a new entry below.</td></tr>
                            <?php else: ?>
                                <?php foreach ($deptInternalMarks as $mk):
                                    $intTot = round((float)$mk["ia1_marks"] + (float)$mk["ia2_marks"] + (float)$mk["assignment_marks"] + (float)$mk["model_marks"], 1);
                                ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($mk["student_name"]); ?></strong><br>
                                            <small style="color:#64748b;"><?php echo htmlspecialchars($mk["roll_no"] ?: $mk["course"]); ?></small>
                                        </td>
                                        <td>
                                            <strong style="color:#1e3a8a;"><?php echo htmlspecialchars($mk["subject_code"]); ?></strong><br>
                                            <small style="color:#475569;"><?php echo htmlspecialchars($mk["subject_name"]); ?></small>
                                        </td>
                                        <td><input form="markForm-<?php echo (int)$mk["id"]; ?>" type="number" step="0.5" min="0" max="25" name="ia1_marks" value="<?php echo (float)$mk["ia1_marks"]; ?>" style="width:68px;padding:5px 6px;"></td>
                                        <td><input form="markForm-<?php echo (int)$mk["id"]; ?>" type="number" step="0.5" min="0" max="25" name="ia2_marks" value="<?php echo (float)$mk["ia2_marks"]; ?>" style="width:68px;padding:5px 6px;"></td>
                                        <td><input form="markForm-<?php echo (int)$mk["id"]; ?>" type="number" step="0.5" min="0" max="20" name="assignment_marks" value="<?php echo (float)$mk["assignment_marks"]; ?>" style="width:68px;padding:5px 6px;"></td>
                                        <td><input form="markForm-<?php echo (int)$mk["id"]; ?>" type="number" step="0.5" min="0" max="30" name="model_marks" value="<?php echo (float)$mk["model_marks"]; ?>" style="width:68px;padding:5px 6px;"></td>
                                        <td><input form="markForm-<?php echo (int)$mk["id"]; ?>" type="number" step="0.5" min="0" max="100" name="final_marks" value="<?php echo (float)$mk["final_marks"]; ?>" style="width:74px;padding:5px 6px;"></td>
                                        <td>
                                            <strong><?php echo $intTot; ?>/100</strong><br>
                                            <span class="badge <?php echo $mk["grade"] === "RA" ? "badge-danger" : "badge-success"; ?>">
                                                <?php echo htmlspecialchars($mk["grade"]); ?> (<?php echo (float)$mk["total_obtained"]; ?>%)
                                            </span>
                                        </td>
                                        <td><input form="markForm-<?php echo (int)$mk["id"]; ?>" type="text" name="remarks" value="<?php echo htmlspecialchars($mk["remarks"] ?? ""); ?>" style="min-width:130px;padding:5px 8px;font-size:12px;"></td>
                                        <td>
                                            <form id="markForm-<?php echo (int)$mk["id"]; ?>" method="POST" style="margin:0;">
                                                <input type="hidden" name="save_internal_marks" value="1">
                                                <input type="hidden" name="active_tab" value="ftab-internal-marks">
                                                <input type="hidden" name="mark_id" value="<?php echo (int)$mk["id"]; ?>">
                                                <button type="submit" class="btn btn-sm btn-success">Save</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="panel">
                <h3>➕ Add Internal Marks Entry for a Student</h3>
                <form method="POST">
                    <input type="hidden" name="add_internal_marks" value="1">
                    <input type="hidden" name="active_tab" value="ftab-internal-marks">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Student *</label>
                            <select name="student_id" required>
                                <option value="">-- Select Department Student --</option>
                                <?php foreach ($deptStudents as $ds): ?>
                                    <option value="<?php echo (int)$ds["id"]; ?>">
                                        <?php echo htmlspecialchars(($ds["roll_no"] ?: "#" . $ds["id"]) . " - " . $ds["name"] . " (" . $ds["course"] . ")"); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Subject Code *</label>
                            <input type="text" name="subject_code" placeholder="e.g. MCA208" required>
                        </div>
                        <div class="form-group">
                            <label>Subject Name *</label>
                            <input type="text" name="subject_name" placeholder="e.g. Deep Learning &amp; NLP" required>
                        </div>
                        <div class="form-group">
                            <label>Credits</label>
                            <input type="number" name="credits" min="1" max="6" value="4">
                        </div>
                    </div>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>IA-1 (Max 25)</label>
                            <input type="number" step="0.5" min="0" max="25" name="ia1_marks" value="20" required>
                        </div>
                        <div class="form-group">
                            <label>IA-2 (Max 25)</label>
                            <input type="number" step="0.5" min="0" max="25" name="ia2_marks" value="21" required>
                        </div>
                        <div class="form-group">
                            <label>Assignment (Max 20)</label>
                            <input type="number" step="0.5" min="0" max="20" name="assignment_marks" value="18" required>
                        </div>
                        <div class="form-group">
                            <label>Model Exam (Max 30)</label>
                            <input type="number" step="0.5" min="0" max="30" name="model_marks" value="26" required>
                        </div>
                        <div class="form-group">
                            <label>End-Sem (Optional /100)</label>
                            <input type="number" step="0.5" min="0" max="100" name="final_marks" value="0">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Faculty Remarks</label>
                        <input type="text" name="remarks" placeholder="e.g. Consistent performance in internals">
                    </div>
                    <button type="submit" class="btn">Add Internal Marks</button>
                </form>
            </div>
        </section>
    </main>

    <script>
    let lastSeenNotifId = <?php echo (int)$latestNotifId; ?>;

    function switchFacultyTab(tabId, btn) {
        document.querySelectorAll(".portal-tab-content").forEach((el) => el.classList.remove("active"));
        document.querySelectorAll(".tab-trigger").forEach((el) => el.classList.remove("active"));
        const target = document.getElementById(tabId);
        if (target) target.classList.add("active");
        if (btn) btn.classList.add("active");
    }

    document.addEventListener("DOMContentLoaded", () => {
        const activeTab = <?php echo json_encode($activeTab); ?>;
        if (activeTab && document.getElementById(activeTab)) {
            const btn = document.querySelector(`.tab-trigger[onclick*="'${activeTab}'"]`);
            switchFacultyTab(activeTab, btn);
        }
    });

    function toggleNotifDropdown() {
        const dd = document.getElementById("notifDropdown");
        if (dd) dd.classList.toggle("open");
    }

    document.addEventListener("click", (e) => {
        const wrap = document.querySelector(".notif-wrapper");
        const dd = document.getElementById("notifDropdown");
        if (wrap && dd && !wrap.contains(e.target)) {
            dd.classList.remove("open");
        }
    });

    function showNotifToast(text) {
        const toast = document.createElement("div");
        toast.className = "notif-toast";
        toast.textContent = "🔔 " + text;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 5500);
    }

    async function markAllNotificationsRead() {
        try {
            const res = await fetch("api.php?action=mark_notifications_read");
            const data = await res.json();
            if (data.success) {
                const badge = document.getElementById("notifBadge");
                if (badge) {
                    badge.textContent = "0";
                    badge.style.display = "none";
                }
                const banner = document.getElementById("unreadBanner");
                if (banner) banner.remove();
                document.querySelectorAll(".notif-item.unread").forEach((el) => el.classList.remove("unread"));
            }
        } catch (err) {}
    }

    async function pollTeacherNotifications() {
        try {
            const res = await fetch("api.php?action=teacher_notifications");
            if (!res.ok) return;
            const data = await res.json();
            if (!data.success) return;

            const badge = document.getElementById("notifBadge");
            if (badge) {
                badge.textContent = data.unread_count;
                badge.style.display = data.unread_count > 0 ? "inline-block" : "none";
            }

            const list = document.getElementById("notifList");
            if (list && Array.isArray(data.notifications)) {
                if (data.notifications.length === 0) {
                    list.innerHTML = '<div class="notif-item" style="color:#64748b;text-align:center;">No leave notifications yet.</div>';
                } else {
                    list.innerHTML = data.notifications.map((nf) => `
                        <div class="notif-item ${Number(nf.is_read) === 0 ? "unread" : ""}">
                            <strong>${escapeHtml(nf.student_name)}</strong>
                            ${nf.course ? `<span class="badge badge-info" style="font-size:10px;">${escapeHtml(nf.course)}</span>` : ""}
                            <div style="margin-top:3px;color:#334155;">${escapeHtml(nf.message)}</div>
                            <small style="color:#64748b;">${escapeHtml(nf.created_at)}</small>
                        </div>
                    `).join("");

                    const newest = data.notifications[0];
                    if (newest && Number(newest.id) > lastSeenNotifId) {
                        lastSeenNotifId = Number(newest.id);
                        showNotifToast(newest.message);
                    }
                }
            }
        } catch (err) {}
    }

    setInterval(pollTeacherNotifications, 8000);
    </script>
</body>
</html>

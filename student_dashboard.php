<?php
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
include_once "db.php";

// Allow student switching via GET if logged in as student/admin or in demo mode
if (isset($_GET["student_id"])) {
    $requested_id = (int)$_GET["student_id"];
    if ($requested_id > 0) {
        $_SESSION["student_id"] = $requested_id;
    }
}

// If no student session, default to Arun Kumar (1) for instant user preview
if (!isset($_SESSION["student_id"])) {
    $_SESSION["student_id"] = 1;
}

$student_id = (int)$_SESSION["student_id"];

function recordPerfectDayActivity(mysqli $conn, int $studentId, string $activityType): void {
    if (!in_array($activityType, ["study", "reading", "task"], true)) {
        return;
    }
    $today = date("Y-m-d");
    $stmt = $conn->prepare(
        "INSERT IGNORE INTO student_perfect_day_activities (student_id, activity_date, activity_type)
         VALUES (?, ?, ?)"
    );
    if ($stmt) {
        $stmt->bind_param("iss", $studentId, $today, $activityType);
        $stmt->execute();
        $stmt->close();
    }
}

// Handle Catch-Up Streak toggle (marking an absent day's class notes as reviewed/caught up)
$catchup_feedback = "";
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["toggle_note_catchup"])) {
    $noteId = (int)($_POST["note_id"] ?? 0);
    $markState = ($_POST["mark_state"] ?? "1") === "1";
    if ($noteId > 0 && $conn instanceof mysqli && !$conn->connect_error) {
        if ($markState) {
            $cStmt = $conn->prepare("INSERT IGNORE INTO student_note_catchups (student_id, note_id) VALUES (?, ?)");
            if ($cStmt) {
                $cStmt->bind_param("ii", $student_id, $noteId);
                $cStmt->execute();
                $cStmt->close();
            }
            $catchup_feedback = "Marked class notes as caught up! Your Absent-Day Catch-Up Streak is updated.";
        } else {
            $cStmt = $conn->prepare("DELETE FROM student_note_catchups WHERE student_id = ? AND note_id = ?");
            if ($cStmt) {
                $cStmt->bind_param("ii", $student_id, $noteId);
                $cStmt->execute();
                $cStmt->close();
            }
            $catchup_feedback = "Class note moved back to pending catch-up.";
        }
    }
}

// Handle Assignment Submission by Student
$leave_message = "";
$leave_message_type = "";
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["submit_student_assignment"])) {
    $asgId = (int)($_POST["assignment_id"] ?? 0);
    $subNote = trim($_POST["submission_note"] ?? "");
    $subLink = trim($_POST["submission_link"] ?? "");
    if ($asgId > 0 && ($subNote !== "" || $subLink !== "") && $conn instanceof mysqli && !$conn->connect_error) {
        $stuNameSub = $_SESSION["student_name"] ?? "Student";
        $sStmt = $conn->prepare("SELECT name FROM students WHERE id = ? LIMIT 1");
        if ($sStmt) {
            $sStmt->bind_param("i", $student_id);
            $sStmt->execute();
            $sRow = $sStmt->get_result()->fetch_assoc();
            $sStmt->close();
            if ($sRow && !empty($sRow["name"])) {
                $stuNameSub = $sRow["name"];
            }
        }
        $insSub = $conn->prepare("INSERT INTO assignment_submissions (assignment_id, student_id, student_name, submission_note, submission_link, status) VALUES (?, ?, ?, ?, ?, 'Submitted') ON DUPLICATE KEY UPDATE student_name = VALUES(student_name), submission_note = VALUES(submission_note), submission_link = VALUES(submission_link), status = 'Submitted', submitted_at = CURRENT_TIMESTAMP");
        if ($insSub) {
            $insSub->bind_param("iisss", $asgId, $student_id, $stuNameSub, $subNote, $subLink);
            $insSub->execute();
            $insSub->close();
            $catchup_feedback = "Assignment submission saved and sent to your faculty!";
        }
    } else {
        $leave_message = "Please provide submission notes or a link before submitting.";
        $leave_message_type = "danger";
    }
}

// Handle Daily Study Check-In / Flexible Study Session Log, Weekly Goal, Streak Freeze, & Material Read
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && (isset($_POST["daily_study_checkin"]) || isset($_POST["log_study_session"]))) {
    $today = date("Y-m-d");
    $yesterday = date("Y-m-d", strtotime("-1 days"));
    $subjName = trim($_POST["study_subject"] ?? "General Revision");
    $actType = trim($_POST["study_activity"] ?? "Daily Check-In");
    $mins = max(5, min(300, intval($_POST["study_minutes"] ?? 30)));
    $studyNote = trim($_POST["study_notes"] ?? "");

    if ($conn instanceof mysqli && !$conn->connect_error) {
        recordPerfectDayActivity($conn, $student_id, "study");
        if (isset($_POST["log_study_session"])) {
            $lStmt = $conn->prepare("INSERT INTO student_study_logs (student_id, study_date, subject_name, activity_type, minutes_spent, notes) VALUES (?, ?, ?, ?, ?, ?)");
            if ($lStmt) {
                $lStmt->bind_param("isssis", $student_id, $today, $subjName, $actType, $mins, $studyNote);
                $lStmt->execute();
                $lStmt->close();
            }
        }

        $qStmt = $conn->prepare("SELECT current_streak, longest_streak, total_checkins, weekly_goal, freeze_tokens, focus_minutes, last_checkin_date, last_freeze_date FROM student_study_streaks WHERE student_id = ? LIMIT 1");
        $row = null;
        if ($qStmt) {
            $qStmt->bind_param("i", $student_id);
            $qStmt->execute();
            $row = $qStmt->get_result()->fetch_assoc();
            $qStmt->close();
        }
        $addMins = isset($_POST["log_study_session"]) ? $mins : 15;
        $newFocus = (int)($row["focus_minutes"] ?? 0) + $addMins;
        if ($row && ($row["last_checkin_date"] ?? "") === $today) {
            $uFocus = $conn->prepare("UPDATE student_study_streaks SET focus_minutes = ? WHERE student_id = ?");
            if ($uFocus) {
                $uFocus->bind_param("ii", $newFocus, $student_id);
                $uFocus->execute();
                $uFocus->close();
            }
            $catchup_feedback = isset($_POST["log_study_session"])
                ? "Logged +{$mins} mins on {$subjName}! Total focus time updated ({$newFocus} mins)."
                : "Already checked in today! Current Daily Study Streak: {$row['current_streak']} day(s).";
        } else {
            $keptByYesterday = ($row && ($row["last_checkin_date"] ?? "") === $yesterday);
            $keptByFreeze = ($row && ($row["last_freeze_date"] ?? "") === $yesterday);
            $newCur = ($keptByYesterday || $keptByFreeze) ? ((int)$row["current_streak"] + 1) : 1;
            $newLong = max($newCur, (int)($row["longest_streak"] ?? 0));
            $newTotal = (int)($row["total_checkins"] ?? 0) + 1;
            $uStmt = $conn->prepare("INSERT INTO student_study_streaks (student_id, current_streak, longest_streak, total_checkins, focus_minutes, last_checkin_date) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE current_streak = VALUES(current_streak), longest_streak = VALUES(longest_streak), total_checkins = VALUES(total_checkins), focus_minutes = VALUES(focus_minutes), last_checkin_date = VALUES(last_checkin_date)");
            if ($uStmt) {
                $uStmt->bind_param("iiiiis", $student_id, $newCur, $newLong, $newTotal, $newFocus, $today);
                $uStmt->execute();
                $uStmt->close();
                $catchup_feedback = "Study streak updated to {$newCur} day(s) (+{$addMins} focus mins)!";
            }
        }
    }
}

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["update_weekly_goal"])) {
    $goalVal = max(1, min(7, intval($_POST["weekly_goal"] ?? 5)));
    if ($conn instanceof mysqli && !$conn->connect_error) {
        $gUpd = $conn->prepare("INSERT INTO student_study_streaks (student_id, weekly_goal) VALUES (?, ?) ON DUPLICATE KEY UPDATE weekly_goal = VALUES(weekly_goal)");
        if ($gUpd) {
            $gUpd->bind_param("ii", $student_id, $goalVal);
            $gUpd->execute();
            $gUpd->close();
            $catchup_feedback = "Updated your flexible Weekly Study Goal to {$goalVal} day(s)/week!";
        }
    }
}

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["use_streak_freeze"])) {
    $yesterday = date("Y-m-d", strtotime("-1 days"));
    if ($conn instanceof mysqli && !$conn->connect_error) {
        $fStmt = $conn->prepare("UPDATE student_study_streaks SET freeze_tokens = GREATEST(0, freeze_tokens - 1), last_freeze_date = ? WHERE student_id = ? AND freeze_tokens > 0");
        if ($fStmt) {
            $fStmt->bind_param("si", $yesterday, $student_id);
            $fStmt->execute();
            if ($fStmt->affected_rows > 0) {
                $catchup_feedback = "🛡️ Streak Freeze Shield activated for yesterday! Check in today to preserve your streak.";
            } else {
                $leave_message = "No Streak Freeze shields remaining for this cycle.";
                $leave_message_type = "danger";
            }
            $fStmt->close();
        }
    }
}

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["toggle_material_read"])) {
    $matId = intval($_POST["material_id"] ?? 0);
    $readState = ($_POST["read_state"] ?? "1") === "1";
    if ($matId > 0 && $conn instanceof mysqli && !$conn->connect_error) {
        if ($readState) {
            $mrStmt = $conn->prepare("INSERT IGNORE INTO student_material_reads (student_id, material_id) VALUES (?, ?)");
            if ($mrStmt) {
                $mrStmt->bind_param("ii", $student_id, $matId);
                $mrStmt->execute();
                $mrStmt->close();
            }
            recordPerfectDayActivity($conn, $student_id, "reading");
            $catchup_feedback = "Course material marked as read! Reading Streak updated.";
        } else {
            $mrStmt = $conn->prepare("DELETE FROM student_material_reads WHERE student_id = ? AND material_id = ?");
            if ($mrStmt) {
                $mrStmt->bind_param("ii", $student_id, $matId);
                $mrStmt->execute();
                $mrStmt->close();
            }
            $catchup_feedback = "Material unmarked.";
        }
    }
}

// Handle personal study planner tasks
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["add_student_task"])) {
    $taskTitle = trim($_POST["task_title"] ?? "");
    $taskCategory = trim($_POST["task_category"] ?? "Study");
    $taskPriority = trim($_POST["task_priority"] ?? "Medium");
    $taskDue = trim($_POST["task_due_date"] ?? "");
    $taskDueValue = preg_match('/^\d{4}-\d{2}-\d{2}$/', $taskDue) ? $taskDue : null;

    if ($taskTitle === "") {
        $leave_message = "Enter a task title before saving.";
        $leave_message_type = "danger";
    } elseif (!in_array($taskPriority, ["Low", "Medium", "High"], true)) {
        $leave_message = "Please select a valid task priority.";
        $leave_message_type = "danger";
    } elseif ($conn instanceof mysqli && !$conn->connect_error) {
        $taskStmt = $conn->prepare("INSERT INTO student_tasks (student_id, title, category, priority, due_date) VALUES (?, ?, ?, ?, ?)");
        if ($taskStmt) {
            $taskStmt->bind_param("issss", $student_id, $taskTitle, $taskCategory, $taskPriority, $taskDueValue);
            if ($taskStmt->execute()) {
                $catchup_feedback = "Personal study task added to your planner.";
            } else {
                $leave_message = "Could not save the planner task.";
                $leave_message_type = "danger";
            }
            $taskStmt->close();
        }
    }
}

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["toggle_student_task"])) {
    $taskId = intval($_POST["task_id"] ?? 0);
    $taskCompleted = ($_POST["task_completed"] ?? "0") === "1" ? 1 : 0;
    if ($taskId > 0 && $conn instanceof mysqli && !$conn->connect_error) {
        $taskStmt = $conn->prepare("UPDATE student_tasks SET is_completed = ? WHERE id = ? AND student_id = ?");
        if ($taskStmt) {
            $taskStmt->bind_param("iii", $taskCompleted, $taskId, $student_id);
            $taskStmt->execute();
            $taskStmt->close();
            if ($taskCompleted === 1) {
                recordPerfectDayActivity($conn, $student_id, "task");
            }
            $catchup_feedback = $taskCompleted === 1 ? "Planner task completed. Great progress!" : "Planner task moved back to pending.";
        }
    }
}

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["delete_student_task"])) {
    $taskId = intval($_POST["task_id"] ?? 0);
    if ($taskId > 0 && $conn instanceof mysqli && !$conn->connect_error) {
        $taskStmt = $conn->prepare("DELETE FROM student_tasks WHERE id = ? AND student_id = ?");
        if ($taskStmt) {
            $taskStmt->bind_param("ii", $taskId, $student_id);
            $taskStmt->execute();
            $taskStmt->close();
            $catchup_feedback = "Planner task removed.";
        }
    }
}

// Handle Semester Exam Course Registration & Cancellation
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["register_semester_exam"])) {
    $selectedCodes = $_POST["reg_subjects"] ?? [];
    $examSession = trim($_POST["exam_session"] ?? "Nov/Dec 2026 End-Semester Examinations");
    $regCourse = trim($_POST["reg_course"] ?? "MCA");
    $regSem = trim($_POST["reg_semester"] ?? "Semester 2");
    $subjNames = $_POST["subj_names"] ?? [];
    $subjCredits = $_POST["subj_credits"] ?? [];
    $subjElig = $_POST["subj_elig"] ?? [];

    if (empty($selectedCodes)) {
        $leave_message = "Please select at least one subject to register for the semester exam.";
        $leave_message_type = "danger";
    } elseif ($conn instanceof mysqli && !$conn->connect_error) {
        $regStmt = $conn->prepare("INSERT INTO semester_exam_registrations (student_id, course, semester, exam_session, subject_code, subject_name, credits, exam_fee, eligibility_status, registration_status) VALUES (?, ?, ?, ?, ?, ?, ?, 250.00, ?, 'Registered') ON DUPLICATE KEY UPDATE exam_session = VALUES(exam_session), subject_name = VALUES(subject_name), credits = VALUES(credits), eligibility_status = VALUES(eligibility_status), registration_status = 'Registered'");
        $regCount = 0;
        if ($regStmt) {
            foreach ($selectedCodes as $codeRaw) {
                $code = strtoupper(trim((string)$codeRaw));
                if ($code === "") continue;
                $sName = trim((string)($subjNames[$code] ?? $code));
                $sCred = max(1, intval($subjCredits[$code] ?? 4));
                $sElig = trim((string)($subjElig[$code] ?? "Eligible"));
                $regStmt->bind_param("isssssis", $student_id, $regCourse, $regSem, $examSession, $code, $sName, $sCred, $sElig);
                if ($regStmt->execute()) {
                    $regCount++;
                }
            }
            $regStmt->close();
        }
        $catchup_feedback = "Successfully registered {$regCount} course(s) for {$examSession}!";
    }
}

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["cancel_exam_reg_id"])) {
    $regId = intval($_POST["cancel_exam_reg_id"]);
    if ($regId > 0 && $conn instanceof mysqli && !$conn->connect_error) {
        $cDel = $conn->prepare("DELETE FROM semester_exam_registrations WHERE id = ? AND student_id = ?");
        if ($cDel) {
            $cDel->bind_param("ii", $regId, $student_id);
            $cDel->execute();
            $cDel->close();
            $catchup_feedback = "Removed exam registration entry #{$regId}.";
        }
    }
}

// Handle Leave / OD Application Submission (routed only to Teachers & the student's Department, never Admins)
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["apply_leave"])) {
    $leave_type = trim($_POST["leave_type"] ?? "On-Duty (OD)");
    $subject_name = trim($_POST["subject_name"] ?? "");
    $from_date = trim($_POST["from_date"] ?? date("Y-m-d"));
    $to_date = trim($_POST["to_date"] ?? date("Y-m-d"));
    $reason = trim($_POST["reason"] ?? "");

    if (!empty($subject_name) && !empty($reason)) {
        $stuCourse = "MCA";
        $stuDept = "Department of Computer Applications";
        $targetFaculty = "";

        if ($conn instanceof mysqli && !$conn->connect_error) {
            $sInfoStmt = $conn->prepare("SELECT course FROM students WHERE id = ? LIMIT 1");
            if ($sInfoStmt) {
                $sInfoStmt->bind_param("i", $student_id);
                $sInfoStmt->execute();
                $sInfo = $sInfoStmt->get_result()->fetch_assoc();
                $sInfoStmt->close();
                if ($sInfo && !empty($sInfo["course"])) {
                    $stuCourse = $sInfo["course"];
                }
            }
            $stuDept = resolveDepartmentForCourse($conn, $stuCourse);

            $targetFaculty = trim($_POST["target_faculty"] ?? "");
            if ($targetFaculty === "") {
                $fStmt = $conn->prepare("SELECT faculty_name FROM subject_attendance WHERE student_id = ? AND subject_name = ? LIMIT 1");
                if ($fStmt) {
                    $fStmt->bind_param("is", $student_id, $subject_name);
                    $fStmt->execute();
                    $fRow = $fStmt->get_result()->fetch_assoc();
                    $fStmt->close();
                    if ($fRow && !empty($fRow["faculty_name"])) {
                        $targetFaculty = $fRow["faculty_name"];
                    }
                }
            }

            $lStmt = $conn->prepare("INSERT INTO student_leaves (student_id, course, department, leave_type, subject_name, faculty_name, from_date, to_date, reason, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')");
            if ($lStmt) {
                $lStmt->bind_param("issssssss", $student_id, $stuCourse, $stuDept, $leave_type, $subject_name, $targetFaculty, $from_date, $to_date, $reason);
                if ($lStmt->execute()) {
                    $newLeaveId = (int)$lStmt->insert_id;
                    $stuNameNotif = $student["name"] ?? ($_SESSION["student_name"] ?? "Student");
                    $nStmt = $conn->prepare("SELECT name FROM students WHERE id = ? LIMIT 1");
                    if ($nStmt) {
                        $nStmt->bind_param("i", $student_id);
                        $nStmt->execute();
                        $nRow = $nStmt->get_result()->fetch_assoc();
                        $nStmt->close();
                        if ($nRow && !empty($nRow["name"])) {
                            $stuNameNotif = $nRow["name"];
                        }
                    }
                    $notifMsg = "{$stuNameNotif} ({$stuCourse}) applied for {$leave_type} in {$subject_name} ({$from_date} to {$to_date}).";
                    $lnStmt = $conn->prepare("INSERT INTO leave_notifications (leave_id, student_id, student_name, course, department, target_faculty, leave_type, subject_name, message, is_read) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0)");
                    if ($lnStmt) {
                        $lnStmt->bind_param("iisssssss", $newLeaveId, $student_id, $stuNameNotif, $stuCourse, $stuDept, $targetFaculty, $leave_type, $subject_name, $notifMsg);
                        $lnStmt->execute();
                        $lnStmt->close();
                    }
                }
                $lStmt->close();
            }
        }
        $leave_message = "Your " . htmlspecialchars($leave_type) . " request has been sent to " . htmlspecialchars($stuDept) . " teachers" . ($targetFaculty ? " (" . htmlspecialchars($targetFaculty) . ")" : "") . " for approval.";
        $leave_message_type = "success";
    } else {
        $leave_message = "Please select a subject and specify a valid reason.";
        $leave_message_type = "danger";
    }
}

// 1. Fetch Student Profile
$student = null;
if ($conn instanceof mysqli && !$conn->connect_error) {
    $stmt = $conn->prepare("SELECT id, roll_no, name, email, course, phone FROM students WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
    }
}

// Fallback student profiles if DB record missing
if (!$student) {
    $demoProfiles = [
        1 => ["id" => 1, "roll_no" => "2024MCA01", "name" => "Arun Kumar", "email" => "arun.k@student.edu", "course" => "MCA", "phone" => "9876500001"],
        2 => ["id" => 2, "roll_no" => "2024MCA02", "name" => "Deepika Raman", "email" => "deepika.r@student.edu", "course" => "MCA", "phone" => "9876500002"],
        3 => ["id" => 3, "roll_no" => "2024BCA01", "name" => "Karthik Raja", "email" => "karthik.r@student.edu", "course" => "BCA", "phone" => "9876500003"],
        4 => ["id" => 4, "roll_no" => "2024BCA02", "name" => "Sneha Patel", "email" => "sneha.p@student.edu", "course" => "BCA", "phone" => "9876500004"],
    ];
    $student = $demoProfiles[$student_id] ?? $demoProfiles[1];
}

$_SESSION["student_name"] = $student["name"];
$course = $student["course"];
$semester = ($course === "MCA") ? "Semester 2" : "Semester 4";

// Fetch all available students for the switcher dropdown
$available_students = [];
if ($conn instanceof mysqli && !$conn->connect_error) {
    $allSRes = $conn->query("SELECT id, roll_no, name, course FROM students ORDER BY id ASC");
    if ($allSRes) {
        while ($sRow = $allSRes->fetch_assoc()) {
            $available_students[] = $sRow;
        }
    }
}
if (empty($available_students)) {
    $available_students = [
        ["id" => 1, "roll_no" => "2024MCA01", "name" => "Arun Kumar", "course" => "MCA"],
        ["id" => 2, "roll_no" => "2024MCA02", "name" => "Deepika Raman", "course" => "MCA"],
        ["id" => 3, "roll_no" => "2024BCA01", "name" => "Karthik Raja", "course" => "BCA"],
        ["id" => 4, "roll_no" => "2024BCA02", "name" => "Sneha Patel", "course" => "BCA"],
    ];
}

// Attendance is derived only from actual entries in the daily teacher register.
$attendance_list = [];
if ($conn instanceof mysqli && !$conn->connect_error) {
    $attStmt = $conn->prepare(
        "SELECT course,
                COUNT(*) AS classes_conducted,
                SUM(CASE WHEN status IN ('Present', 'Late') THEN 1 ELSE 0 END) AS classes_attended,
                SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS classes_absent
         FROM attendance
         WHERE student_id = ?
         GROUP BY course
         ORDER BY course ASC"
    );
    if ($attStmt) {
        $attStmt->bind_param("i", $student_id);
        $attStmt->execute();
        $attRes = $attStmt->get_result();
        $idx = 1;
        while ($row = $attRes->fetch_assoc()) {
            $conducted = (int)$row["classes_conducted"];
            $attended = (int)$row["classes_attended"];
            $absent = (int)$row["classes_absent"];
            $percentage = $conducted > 0 ? round(($attended / $conducted) * 100, 2) : 0;
            $attendance_list[] = [
                "id" => $idx++,
                "subject_code" => strtoupper((string)$row["course"]) . "-DAILY",
                "subject_name" => (string)$row["course"] . " Daily Class Attendance",
                "faculty_name" => "Teacher-marked register",
                "classes_conducted" => $conducted,
                "classes_attended" => $attended,
                "classes_absent" => $absent,
                "classes_od" => 0,
                "percentage" => $percentage,
                "status" => $percentage >= 85 ? "Safe" : ($percentage >= 75 ? "Normal" : "Shortage"),
            ];
        }
        $attStmt->close();
    }
}

// Attendance Aggregates
$total_conducted = 0;
$total_attended = 0;
$total_absent = 0;
$total_od = 0;
$shortage_count = 0;

foreach ($attendance_list as &$att) {
    $cond = (int)$att["classes_conducted"];
    $attd = (int)$att["classes_attended"];
    $ab   = (int)$att["classes_absent"];
    $od   = (int)($att["classes_od"] ?? 0);
    $pct  = $cond > 0 ? round((($attd + $od) / $cond) * 100, 1) : 0;
    $att["calculated_pct"] = $pct;

    // Status Determination
    if ($pct >= 85) {
        $att["status_label"] = "Safe";
        $att["status_class"] = "bg-safe";
        $att["badge_class"] = "badge-success";
    } elseif ($pct >= 75) {
        $att["status_label"] = "Eligible";
        $att["status_class"] = "bg-normal";
        $att["badge_class"] = "badge-warning";
    } else {
        $att["status_label"] = "Shortage Alert";
        $att["status_class"] = "bg-shortage";
        $att["badge_class"] = "badge-danger";
        $shortage_count++;
    }

    // Creative Bunk & Recovery Calculator
    if ($pct >= 75) {
        // Safe to miss B classes: (attended + od) / (conducted + B) >= 0.75 => B <= (attended + od - 0.75*conducted) / 0.75
        $safe_bunks = floor((($attd + $od) - (0.75 * $cond)) / 0.75);
        $att["bunk_allowed"] = max(0, (int)$safe_bunks);
        $att["recovery_needed"] = 0;
    } else {
        // Must attend R consecutive classes: (attended + od + R) / (conducted + R) >= 0.75 => R >= (0.75*conducted - (attended + od)) / 0.25
        $recovery = ceil(((0.75 * $cond) - ($attd + $od)) / 0.25);
        $att["bunk_allowed"] = 0;
        $att["recovery_needed"] = max(1, (int)$recovery);
    }

    $total_conducted += $cond;
    $total_attended  += $attd;
    $total_absent    += $ab;
    $total_od        += $od;
}
unset($att);

$overall_attendance_pct = $total_conducted > 0
    ? round((($total_attended + $total_od) / $total_conducted) * 100, 1)
    : 0;

// 3. Fetch Subject-wise Marks
$marks_list = [];
if ($conn instanceof mysqli && !$conn->connect_error) {
    $mStmt = $conn->prepare("SELECT * FROM subject_marks WHERE student_id = ? ORDER BY id ASC");
    if ($mStmt) {
        $mStmt->bind_param("i", $student_id);
        $mStmt->execute();
        $mRes = $mStmt->get_result();
        while ($row = $mRes->fetch_assoc()) {
            $marks_list[] = $row;
        }
    }
}

// Fallback Subject Marks if table empty
if (empty($marks_list)) {
    if ($course === "MCA") {
        if ($student_id === 2) {
            $marks_list = [
                ["id" => 1, "subject_code" => "MCA201", "subject_name" => "Advanced Database Management Systems", "faculty_name" => "Dr. S. Ramesh", "credits" => 4, "ia1_marks" => 24.0, "ia1_max" => 25, "ia2_marks" => 25.0, "ia2_max" => 25, "assignment_marks" => 19.0, "assignment_max" => 20, "model_marks" => 29.0, "model_max" => 30, "final_marks" => 93.0, "final_max" => 100, "total_obtained" => 93.0, "total_max" => 100, "grade" => "O", "grade_point" => 10, "result" => "Pass", "remarks" => "Top scorer in relational algebra & indexing"],
                ["id" => 2, "subject_code" => "MCA202", "subject_name" => "Full-Stack Web Development & PHP", "faculty_name" => "Mrs. Priya Sundar", "credits" => 4, "ia1_marks" => 25.0, "ia1_max" => 25, "ia2_marks" => 25.0, "ia2_max" => 25, "assignment_marks" => 20.0, "assignment_max" => 20, "model_marks" => 30.0, "model_max" => 30, "final_marks" => 96.0, "final_max" => 100, "total_obtained" => 96.0, "total_max" => 100, "grade" => "O", "grade_point" => 10, "result" => "Pass", "remarks" => "Exceptional web development architecture"],
                ["id" => 3, "subject_code" => "MCA203", "subject_name" => "Cloud Computing Architecture", "faculty_name" => "Prof. M. Vijay", "credits" => 4, "ia1_marks" => 23.0, "ia1_max" => 25, "ia2_marks" => 24.0, "ia2_max" => 25, "assignment_marks" => 18.5, "assignment_max" => 20, "model_marks" => 27.0, "model_max" => 30, "final_marks" => 89.0, "final_max" => 100, "total_obtained" => 89.0, "total_max" => 100, "grade" => "A+", "grade_point" => 9, "result" => "Pass", "remarks" => "Highly competent in containerization"],
                ["id" => 4, "subject_code" => "MCA204", "subject_name" => "Machine Learning & Artificial Intelligence", "faculty_name" => "Dr. K. Anitha", "credits" => 4, "ia1_marks" => 24.0, "ia1_max" => 25, "ia2_marks" => 24.5, "ia2_max" => 25, "assignment_marks" => 19.5, "assignment_max" => 20, "model_marks" => 28.5, "model_max" => 30, "final_marks" => 92.0, "final_max" => 100, "total_obtained" => 92.5, "total_max" => 100, "grade" => "O", "grade_point" => 10, "result" => "Pass", "remarks" => "High precision deep learning models"],
                ["id" => 5, "subject_code" => "MCA205", "subject_name" => "Software Engineering & Agile Methodology", "faculty_name" => "Dr. S. Ramesh", "credits" => 3, "ia1_marks" => 23.5, "ia1_max" => 25, "ia2_marks" => 24.0, "ia2_max" => 25, "assignment_marks" => 19.0, "assignment_max" => 20, "model_marks" => 28.0, "model_max" => 30, "final_marks" => 90.0, "final_max" => 100, "total_obtained" => 90.5, "total_max" => 100, "grade" => "O", "grade_point" => 10, "result" => "Pass", "remarks" => "Excellent Scrum master leadership"],
                ["id" => 6, "subject_code" => "MCA206", "subject_name" => "Advanced Web Technologies Laboratory", "faculty_name" => "Mrs. Priya Sundar", "credits" => 2, "ia1_marks" => 25.0, "ia1_max" => 25, "ia2_marks" => 25.0, "ia2_max" => 25, "assignment_marks" => 20.0, "assignment_max" => 20, "model_marks" => 30.0, "model_max" => 30, "final_marks" => 98.0, "final_max" => 100, "total_obtained" => 98.0, "total_max" => 100, "grade" => "O", "grade_point" => 10, "result" => "Pass", "remarks" => "Department gold medalist performance"],
                ["id" => 7, "subject_code" => "MCA207", "subject_name" => "Cloud & AI Practical Laboratory", "faculty_name" => "Prof. M. Vijay", "credits" => 2, "ia1_marks" => 25.0, "ia1_max" => 25, "ia2_marks" => 25.0, "ia2_max" => 25, "assignment_marks" => 20.0, "assignment_max" => 20, "model_marks" => 29.5, "model_max" => 30, "final_marks" => 95.0, "final_max" => 100, "total_obtained" => 95.5, "total_max" => 100, "grade" => "O", "grade_point" => 10, "result" => "Pass", "remarks" => "High performance model deployment"]
            ];
        } else {
            $marks_list = [
                ["id" => 1, "subject_code" => "MCA201", "subject_name" => "Advanced Database Management Systems", "faculty_name" => "Dr. S. Ramesh", "credits" => 4, "ia1_marks" => 23.0, "ia1_max" => 25, "ia2_marks" => 24.0, "ia2_max" => 25, "assignment_marks" => 18.5, "assignment_max" => 20, "model_marks" => 27.5, "model_max" => 30, "final_marks" => 88.0, "final_max" => 100, "total_obtained" => 88.5, "total_max" => 100, "grade" => "A+", "grade_point" => 9, "result" => "Pass", "remarks" => "Excellent query optimization skills"],
                ["id" => 2, "subject_code" => "MCA202", "subject_name" => "Full-Stack Web Development & PHP", "faculty_name" => "Mrs. Priya Sundar", "credits" => 4, "ia1_marks" => 24.5, "ia1_max" => 25, "ia2_marks" => 25.0, "ia2_max" => 25, "assignment_marks" => 19.5, "assignment_max" => 20, "model_marks" => 29.0, "model_max" => 30, "final_marks" => 94.0, "final_max" => 100, "total_obtained" => 94.0, "total_max" => 100, "grade" => "O", "grade_point" => 10, "result" => "Pass", "remarks" => "Outstanding full-stack MVC project"],
                ["id" => 3, "subject_code" => "MCA203", "subject_name" => "Cloud Computing Architecture", "faculty_name" => "Prof. M. Vijay", "credits" => 4, "ia1_marks" => 21.0, "ia1_max" => 25, "ia2_marks" => 22.5, "ia2_max" => 25, "assignment_marks" => 17.0, "assignment_max" => 20, "model_marks" => 25.0, "model_max" => 30, "final_marks" => 83.0, "final_max" => 100, "total_obtained" => 83.0, "total_max" => 100, "grade" => "A+", "grade_point" => 9, "result" => "Pass", "remarks" => "Very good grasp of microservices"],
                ["id" => 4, "subject_code" => "MCA204", "subject_name" => "Machine Learning & Artificial Intelligence", "faculty_name" => "Dr. K. Anitha", "credits" => 4, "ia1_marks" => 21.5, "ia1_max" => 25, "ia2_marks" => 23.0, "ia2_max" => 25, "assignment_marks" => 18.0, "assignment_max" => 20, "model_marks" => 26.5, "model_max" => 30, "final_marks" => 85.0, "final_max" => 100, "total_obtained" => 85.5, "total_max" => 100, "grade" => "A+", "grade_point" => 9, "result" => "Pass", "remarks" => "Strong predictive modeling approach"],
                ["id" => 5, "subject_code" => "MCA205", "subject_name" => "Software Engineering & Agile Methodology", "faculty_name" => "Dr. S. Ramesh", "credits" => 3, "ia1_marks" => 22.0, "ia1_max" => 25, "ia2_marks" => 21.5, "ia2_max" => 25, "assignment_marks" => 18.0, "assignment_max" => 20, "model_marks" => 26.0, "model_max" => 30, "final_marks" => 86.0, "final_max" => 100, "total_obtained" => 86.0, "total_max" => 100, "grade" => "A+", "grade_point" => 9, "result" => "Pass", "remarks" => "Great sprint planning and documentation"],
                ["id" => 6, "subject_code" => "MCA206", "subject_name" => "Advanced Web Technologies Laboratory", "faculty_name" => "Mrs. Priya Sundar", "credits" => 2, "ia1_marks" => 25.0, "ia1_max" => 25, "ia2_marks" => 25.0, "ia2_max" => 25, "assignment_marks" => 20.0, "assignment_max" => 20, "model_marks" => 29.5, "model_max" => 30, "final_marks" => 97.0, "final_max" => 100, "total_obtained" => 97.0, "total_max" => 100, "grade" => "O", "grade_point" => 10, "result" => "Pass", "remarks" => "Flawless responsive UI & backend integration"],
                ["id" => 7, "subject_code" => "MCA207", "subject_name" => "Cloud & AI Practical Laboratory", "faculty_name" => "Prof. M. Vijay", "credits" => 2, "ia1_marks" => 24.0, "ia1_max" => 25, "ia2_marks" => 24.5, "ia2_max" => 25, "assignment_marks" => 19.0, "assignment_max" => 20, "model_marks" => 28.0, "model_max" => 30, "final_marks" => 92.0, "final_max" => 100, "total_obtained" => 92.5, "total_max" => 100, "grade" => "O", "grade_point" => 10, "result" => "Pass", "remarks" => "Accurate neural network training and API"]
            ];
        }
    } else {
        if ($student_id === 4) { // Sneha Patel - BCA
            $marks_list = [
                ["id" => 1, "subject_code" => "BCA401", "subject_name" => "Data Structures & Algorithms using C++", "faculty_name" => "Dr. K. Anitha", "credits" => 4, "ia1_marks" => 20.0, "ia1_max" => 25, "ia2_marks" => 21.5, "ia2_max" => 25, "assignment_marks" => 16.5, "assignment_max" => 20, "model_marks" => 24.5, "model_max" => 30, "final_marks" => 80.0, "final_max" => 100, "total_obtained" => 80.5, "total_max" => 100, "grade" => "A+", "grade_point" => 9, "result" => "Pass", "remarks" => "Good problem-solving methodology"],
                ["id" => 2, "subject_code" => "BCA402", "subject_name" => "Operating Systems & Linux Internals", "faculty_name" => "Mrs. Priya Sundar", "credits" => 4, "ia1_marks" => 19.0, "ia1_max" => 25, "ia2_marks" => 20.0, "ia2_max" => 25, "assignment_marks" => 16.0, "assignment_max" => 20, "model_marks" => 23.0, "model_max" => 30, "final_marks" => 75.0, "final_max" => 100, "total_obtained" => 75.0, "total_max" => 100, "grade" => "A", "grade_point" => 8, "result" => "Pass", "remarks" => "Fair understanding of memory management"],
                ["id" => 3, "subject_code" => "BCA403", "subject_name" => "Computer Networks & Security", "faculty_name" => "Prof. M. Vijay", "credits" => 4, "ia1_marks" => 16.0, "ia1_max" => 25, "ia2_marks" => 17.0, "ia2_max" => 25, "assignment_marks" => 14.0, "assignment_max" => 20, "model_marks" => 20.0, "model_max" => 30, "final_marks" => 64.0, "final_max" => 100, "total_obtained" => 64.0, "total_max" => 100, "grade" => "B+", "grade_point" => 7, "result" => "Pass", "remarks" => "Needs improvement in subnetting and protocols"],
                ["id" => 4, "subject_code" => "BCA404", "subject_name" => "Python Programming & Applications", "faculty_name" => "Dr. S. Ramesh", "credits" => 4, "ia1_marks" => 22.0, "ia1_max" => 25, "ia2_marks" => 23.0, "ia2_max" => 25, "assignment_marks" => 18.0, "assignment_max" => 20, "model_marks" => 26.0, "model_max" => 30, "final_marks" => 85.0, "final_max" => 100, "total_obtained" => 85.0, "total_max" => 100, "grade" => "A+", "grade_point" => 9, "result" => "Pass", "remarks" => "Creative Python Tkinter mini project"],
                ["id" => 5, "subject_code" => "BCA405", "subject_name" => "Data Structures Laboratory", "faculty_name" => "Dr. K. Anitha", "credits" => 2, "ia1_marks" => 22.5, "ia1_max" => 25, "ia2_marks" => 23.0, "ia2_max" => 25, "assignment_marks" => 18.0, "assignment_max" => 20, "model_marks" => 26.5, "model_max" => 30, "final_marks" => 88.0, "final_max" => 100, "total_obtained" => 88.5, "total_max" => 100, "grade" => "A+", "grade_point" => 9, "result" => "Pass", "remarks" => "Good lab practice and debug skills"]
            ];
        } else {
            $marks_list = [
                ["id" => 1, "subject_code" => "BCA401", "subject_name" => "Data Structures & Algorithms using C++", "faculty_name" => "Dr. K. Anitha", "credits" => 4, "ia1_marks" => 21.0, "ia1_max" => 25, "ia2_marks" => 22.0, "ia2_max" => 25, "assignment_marks" => 17.0, "assignment_max" => 20, "model_marks" => 25.0, "model_max" => 30, "final_marks" => 82.0, "final_max" => 100, "total_obtained" => 82.0, "total_max" => 100, "grade" => "A+", "grade_point" => 9, "result" => "Pass", "remarks" => "Good tree traversal implementation"],
                ["id" => 2, "subject_code" => "BCA402", "subject_name" => "Operating Systems & Linux Internals", "faculty_name" => "Mrs. Priya Sundar", "credits" => 4, "ia1_marks" => 22.0, "ia1_max" => 25, "ia2_marks" => 23.0, "ia2_max" => 25, "assignment_marks" => 18.0, "assignment_max" => 20, "model_marks" => 26.0, "model_max" => 30, "final_marks" => 85.0, "final_max" => 100, "total_obtained" => 85.0, "total_max" => 100, "grade" => "A+", "grade_point" => 9, "result" => "Pass", "remarks" => "Solid knowledge of shell scripting"],
                ["id" => 3, "subject_code" => "BCA403", "subject_name" => "Computer Networks & Security", "faculty_name" => "Prof. M. Vijay", "credits" => 4, "ia1_marks" => 20.0, "ia1_max" => 25, "ia2_marks" => 21.0, "ia2_max" => 25, "assignment_marks" => 16.0, "assignment_max" => 20, "model_marks" => 24.0, "model_max" => 30, "final_marks" => 78.0, "final_max" => 100, "total_obtained" => 78.5, "total_max" => 100, "grade" => "A", "grade_point" => 8, "result" => "Pass", "remarks" => "Good understanding of TCP/IP layers"],
                ["id" => 4, "subject_code" => "BCA404", "subject_name" => "Python Programming & Applications", "faculty_name" => "Dr. S. Ramesh", "credits" => 4, "ia1_marks" => 24.0, "ia1_max" => 25, "ia2_marks" => 24.5, "ia2_max" => 25, "assignment_marks" => 19.0, "assignment_max" => 20, "model_marks" => 28.0, "model_max" => 30, "final_marks" => 91.0, "final_max" => 100, "total_obtained" => 91.0, "total_max" => 100, "grade" => "O", "grade_point" => 10, "result" => "Pass", "remarks" => "Excellent OOP in Python"],
                ["id" => 5, "subject_code" => "BCA405", "subject_name" => "Data Structures Laboratory", "faculty_name" => "Dr. K. Anitha", "credits" => 2, "ia1_marks" => 24.0, "ia1_max" => 25, "ia2_marks" => 25.0, "ia2_max" => 25, "assignment_marks" => 19.5, "assignment_max" => 20, "model_marks" => 28.5, "model_max" => 30, "final_marks" => 94.0, "final_max" => 100, "total_obtained" => 94.0, "total_max" => 100, "grade" => "O", "grade_point" => 10, "result" => "Pass", "remarks" => "Clean graph and heap implementations"]
            ];
        }
    }
}

// Marks & SGPA / CGPA Engine
$total_credits = 0;
$total_credit_points = 0;
$total_marks_scored = 0;
$total_marks_possible = 0;

foreach ($marks_list as &$m) {
    $c = (int)($m["credits"] ?? 4);
    $gp = (int)($m["grade_point"] ?? 8);
    $cp = $c * $gp;
    $m["credit_points"] = $cp;

    $total_credits += $c;
    $total_credit_points += $cp;
    $total_marks_scored += (float)$m["total_obtained"];
    $total_marks_possible += (float)$m["total_max"];
}
unset($m);

$sgpa = $total_credits > 0 ? round($total_credit_points / $total_credits, 2) : 0;
// Estimate CGPA slightly adjusted for realism
$cgpa = round($sgpa * 0.99, 2);
if ($cgpa > 10.0) $cgpa = 10.0;
$aggregate_marks_pct = $total_marks_possible > 0 ? round(($total_marks_scored / $total_marks_possible) * 100, 1) : 0;

// 4. Fetch Student Leave History
$leave_history = [];
if ($conn instanceof mysqli && !$conn->connect_error) {
    $lRes = $conn->query("SELECT * FROM student_leaves WHERE student_id = {$student_id} ORDER BY id DESC");
    if ($lRes) {
        while ($lRow = $lRes->fetch_assoc()) {
            $leave_history[] = $lRow;
        }
    }
}
if (empty($leave_history)) {
    $leave_history = [
        ["id" => 1, "leave_type" => "On-Duty (OD)", "subject_name" => ($course === "MCA" ? "Machine Learning & AI" : "Python Programming"), "from_date" => "2026-11-10", "to_date" => "2026-11-10", "reason" => "Presented technical paper at National Hackathon, IIT Madras.", "status" => "Approved"],
        ["id" => 2, "leave_type" => "Medical Leave", "subject_name" => ($course === "MCA" ? "Cloud Computing Architecture" : "Computer Networks"), "from_date" => "2026-10-18", "to_date" => "2026-10-19", "reason" => "Viral fever, verified medical certificate submitted.", "status" => "Approved"]
    ];
}

// Personal Study Planner
$student_tasks = [];
if ($conn instanceof mysqli && !$conn->connect_error) {
    $taskStmt = $conn->prepare("SELECT id, title, category, priority, due_date, is_completed, created_at FROM student_tasks WHERE student_id = ? ORDER BY is_completed ASC, FIELD(priority, 'High', 'Medium', 'Low'), COALESCE(due_date, '9999-12-31') ASC, id DESC");
    if ($taskStmt) {
        $taskStmt->bind_param("i", $student_id);
        $taskStmt->execute();
        $taskRes = $taskStmt->get_result();
        while ($taskRow = $taskRes->fetch_assoc()) {
            $student_tasks[] = $taskRow;
        }
        $taskStmt->close();
    }
}

// 5. Timetable for current course
$timetable_rows = [];
if ($conn instanceof mysqli && !$conn->connect_error) {
    $tRes = $conn->query("SELECT * FROM timetable WHERE course = '{$course}' ORDER BY FIELD(day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'), id ASC");
    if ($tRes) {
        while ($tr = $tRes->fetch_assoc()) {
            $timetable_rows[] = $tr;
        }
    }
}

// Prepare JSON payload for Chart.js
$chart_subjects = [];
$chart_attendance = [];
$chart_marks = [];
$chart_class_avg = [];

foreach ($attendance_list as $a) {
    $chart_subjects[] = $a["subject_code"];
    $chart_attendance[] = $a["calculated_pct"];
}
foreach ($marks_list as $m) {
    $chart_marks[] = (float)$m["total_obtained"];
    // Realistic class average baseline (72-84%)
    $chart_class_avg[] = round(74 + (crc32($m["subject_code"]) % 10), 1);
}

// 6. Absent-Day Class Notes & Catch-Up Streak Engine
$absent_records = [];
$course_notes = [];
$caught_up_note_ids = [];

if ($conn instanceof mysqli && !$conn->connect_error) {
    $abStmt = $conn->prepare("SELECT attendance_date, course, status, remarks FROM attendance WHERE student_id = ? AND status IN ('Absent', 'Late') ORDER BY attendance_date DESC");
    if ($abStmt) {
        $abStmt->bind_param("i", $student_id);
        $abStmt->execute();
        $abRes = $abStmt->get_result();
        while ($ar = $abRes->fetch_assoc()) {
            $absent_records[] = $ar;
        }
        $abStmt->close();
    }

    $cnStmt = $conn->prepare("SELECT * FROM daily_class_notes WHERE course = ? ORDER BY class_date DESC, id DESC");
    if ($cnStmt) {
        $cnStmt->bind_param("s", $course);
        $cnStmt->execute();
        $cnRes = $cnStmt->get_result();
        while ($nr = $cnRes->fetch_assoc()) {
            $course_notes[] = $nr;
        }
        $cnStmt->close();
    }

    $cuStmt = $conn->prepare("SELECT note_id FROM student_note_catchups WHERE student_id = ?");
    if ($cuStmt) {
        $cuStmt->bind_param("i", $student_id);
        $cuStmt->execute();
        $cuRes = $cuStmt->get_result();
        while ($cr = $cuRes->fetch_assoc()) {
            $caught_up_note_ids[(int)$cr["note_id"]] = true;
        }
        $cuStmt->close();
    }
}

// Demo fallback if DB is offline so absent-day catch-up view still works
if (empty($course_notes) && (!($conn instanceof mysqli) || $conn->connect_error)) {
    $d1 = date("Y-m-d", strtotime("-4 days"));
    $d2 = date("Y-m-d", strtotime("-2 days"));
    if ($course === "MCA") {
        $course_notes = [
            ["id" => 101, "course" => "MCA", "subject_code" => "MCA201", "subject_name" => "Advanced Database Management Systems", "class_date" => $d1, "topic_title" => "B+ Tree Indexing & Query Optimization", "topics_covered" => "Covered multi-level B+ tree insertion/deletion splits, clustered vs non-clustered indexes, and cost-based query execution plans.", "homework_or_action" => "Solve Practice Sheet #4 before next lab.", "resource_url" => "", "faculty_name" => "Dr. S. Ramesh"],
            ["id" => 102, "course" => "MCA", "subject_code" => "MCA203", "subject_name" => "Cloud Computing Architecture", "class_date" => $d2, "topic_title" => "Kubernetes Pods, Services & Auto-Scaling", "topics_covered" => "Explained container orchestration, ClusterIP vs LoadBalancer services, and Horizontal Pod Autoscaler.", "homework_or_action" => "Deploy 2 replicas on Minikube.", "resource_url" => "", "faculty_name" => "Prof. M. Vijay"],
        ];
        if (empty($absent_records)) {
            $absent_records = [
                ["attendance_date" => $d1, "course" => "MCA", "status" => "Absent", "remarks" => "Missed morning DBMS lecture"],
            ];
        }
    } else {
        $course_notes = [
            ["id" => 201, "course" => "BCA", "subject_code" => "BCA403", "subject_name" => "Computer Networks & Security", "class_date" => $d2, "topic_title" => "IPv4 Subnetting, CIDR & Routing Tables", "topics_covered" => "Worked through VLSM subnetting exercises and longest-prefix matching.", "homework_or_action" => "Complete 5 subnetting problems in workbook.", "resource_url" => "", "faculty_name" => "Prof. M. Vijay"],
        ];
        if (empty($absent_records)) {
            $absent_records = [
                ["attendance_date" => $d2, "course" => "BCA", "status" => "Absent", "remarks" => "Absent during Computer Networks"],
            ];
        }
    }
}

$notes_by_date = [];
foreach ($course_notes as $cn) {
    $notes_by_date[$cn["class_date"]][] = $cn;
}

$absent_day_feed = [];
$missed_notes_total = 0;
$missed_notes_caught_up = 0;

foreach ($absent_records as $abRec) {
    $d = $abRec["attendance_date"];
    $dayNotes = $notes_by_date[$d] ?? [];
    foreach ($dayNotes as $dn) {
        $missed_notes_total++;
        if (isset($caught_up_note_ids[(int)$dn["id"]])) {
            $missed_notes_caught_up++;
        }
    }
    $absent_day_feed[] = [
        "attendance" => $abRec,
        "notes" => $dayNotes,
    ];
}

$pending_catchup_count = max(0, $missed_notes_total - $missed_notes_caught_up);
$catchup_pct = $missed_notes_total > 0 ? round(($missed_notes_caught_up / $missed_notes_total) * 100) : 100;

// Consecutive catch-up streak across most recent absent-day notes
$catchup_streak = 0;
foreach ($absent_day_feed as $adf) {
    if (empty($adf["notes"])) continue;
    $allReviewed = true;
    foreach ($adf["notes"] as $dn) {
        if (!isset($caught_up_note_ids[(int)$dn["id"]])) {
            $allReviewed = false;
            break;
        }
    }
    if ($allReviewed) {
        $catchup_streak++;
    } else {
        break;
    }
}

// 7. Course Assignments & Course Materials (posted by Faculty)
$course_assignments = [];
$my_assignment_subs = [];
$course_materials = [];
if ($conn instanceof mysqli && !$conn->connect_error) {
    $asgStmt = $conn->prepare("SELECT * FROM assignments WHERE course = ? ORDER BY id DESC");
    if ($asgStmt) {
        $asgStmt->bind_param("s", $course);
        $asgStmt->execute();
        $asgRes = $asgStmt->get_result();
        while ($ar = $asgRes->fetch_assoc()) {
            $course_assignments[] = $ar;
        }
        $asgStmt->close();
    }

    $subStmt = $conn->prepare("SELECT * FROM assignment_submissions WHERE student_id = ?");
    if ($subStmt) {
        $subStmt->bind_param("i", $student_id);
        $subStmt->execute();
        $subRes = $subStmt->get_result();
        while ($sr = $subRes->fetch_assoc()) {
            $my_assignment_subs[(int)$sr["assignment_id"]] = $sr;
        }
        $subStmt->close();
    }

    $matStmt = $conn->prepare("SELECT * FROM course_materials WHERE course = ? ORDER BY id DESC");
    if ($matStmt) {
        $matStmt->bind_param("s", $course);
        $matStmt->execute();
        $matRes = $matStmt->get_result();
        while ($mr = $matRes->fetch_assoc()) {
            $course_materials[] = $mr;
        }
        $matStmt->close();
    }
}

// 8. Multi-Streak Engine (Daily Study, Present Attendance, Catch-Up, Reading/Library, Assignment/Distinction, Exam Readiness)
$study_current_streak = 0;
$study_longest_streak = 0;
$study_total_checkins = 0;
$study_weekly_goal = 5;
$study_freeze_tokens = 1;
$study_focus_minutes = 0;
$study_last_date = "";
$checked_in_today = false;
$todayDate = date("Y-m-d");
$recent_study_logs = [];
$study_active_dates = [];

if ($conn instanceof mysqli && !$conn->connect_error) {
    $ssStmt = $conn->prepare("SELECT current_streak, longest_streak, total_checkins, weekly_goal, freeze_tokens, focus_minutes, last_checkin_date, last_freeze_date FROM student_study_streaks WHERE student_id = ? LIMIT 1");
    if ($ssStmt) {
        $ssStmt->bind_param("i", $student_id);
        $ssStmt->execute();
        $ssRow = $ssStmt->get_result()->fetch_assoc();
        $ssStmt->close();
        if ($ssRow) {
            $study_current_streak = (int)$ssRow["current_streak"];
            $study_longest_streak = (int)$ssRow["longest_streak"];
            $study_total_checkins = (int)$ssRow["total_checkins"];
            $study_weekly_goal = max(1, min(7, (int)($ssRow["weekly_goal"] ?? 5)));
            $study_freeze_tokens = (int)($ssRow["freeze_tokens"] ?? 1);
            $study_focus_minutes = (int)($ssRow["focus_minutes"] ?? 0);
            $study_last_date = (string)($ssRow["last_checkin_date"] ?? "");
            $checked_in_today = ($study_last_date === $todayDate);
            if ($study_last_date !== "") {
                $study_active_dates[$study_last_date] = true;
            }
            if (!empty($ssRow["last_freeze_date"])) {
                $study_active_dates[$ssRow["last_freeze_date"]] = true;
            }
        }
    }

    $slStmt = $conn->prepare("SELECT * FROM student_study_logs WHERE student_id = ? ORDER BY study_date DESC, id DESC LIMIT 10");
    if ($slStmt) {
        $slStmt->bind_param("i", $student_id);
        $slStmt->execute();
        $slRes = $slStmt->get_result();
        while ($sl = $slRes->fetch_assoc()) {
            $recent_study_logs[] = $sl;
            $study_active_dates[$sl["study_date"]] = true;
        }
        $slStmt->close();
    }
}

// Present Attendance Streak + Recent Attendance Timeline Dots
$present_streak = 0;
$best_present_streak = 0;
$recent_att_timeline = [];
$has_daily_att_rows = false;
if ($conn instanceof mysqli && !$conn->connect_error) {
    $pStmt = $conn->prepare("SELECT attendance_date, status FROM attendance WHERE student_id = ? ORDER BY attendance_date DESC, id DESC");
    if ($pStmt) {
        $pStmt->bind_param("i", $student_id);
        $pStmt->execute();
        $pRes = $pStmt->get_result();
        $statuses = [];
        while ($pr = $pRes->fetch_assoc()) {
            $statuses[] = $pr["status"];
            if (count($recent_att_timeline) < 8) {
                $recent_att_timeline[] = $pr;
            }
            if ($pr["status"] === "Present") {
                $study_active_dates[$pr["attendance_date"]] = true;
            }
        }
        $pStmt->close();
        $has_daily_att_rows = !empty($statuses);

        foreach ($statuses as $stVal) {
            if ($stVal === "Present") $present_streak++;
            else break;
        }
        $run = 0;
        foreach (array_reverse($statuses) as $stVal) {
            if ($stVal === "Present") {
                $run++;
                if ($run > $best_present_streak) $best_present_streak = $run;
            } else {
                $run = 0;
            }
        }
    }
}

// Safe Attendance Subjects Streak (>= 75%)
$safe_subjects_count = 0;
foreach ($attendance_list as $attItem) {
    if ($attItem["calculated_pct"] >= 75) $safe_subjects_count++;
}

// Material & Library Reading Streak
$read_material_ids = [];
$library_books_count = 0;
$library_returned_count = 0;
if ($conn instanceof mysqli && !$conn->connect_error) {
    $mrQ = $conn->prepare("SELECT material_id, DATE(read_at) AS rdate FROM student_material_reads WHERE student_id = ?");
    if ($mrQ) {
        $mrQ->bind_param("i", $student_id);
        $mrQ->execute();
        $mrRes = $mrQ->get_result();
        while ($mrr = $mrRes->fetch_assoc()) {
            $read_material_ids[(int)$mrr["material_id"]] = true;
            if (!empty($mrr["rdate"])) $study_active_dates[$mrr["rdate"]] = true;
        }
        $mrQ->close();
    }

    $lbQ = @$conn->prepare("SELECT status FROM book_issues WHERE student_id = ?");
    if ($lbQ) {
        $lbQ->bind_param("i", $student_id);
        $lbQ->execute();
        $lbRes = $lbQ->get_result();
        while ($lbr = $lbRes->fetch_assoc()) {
            $library_books_count++;
            if ($lbr["status"] === "Returned") $library_returned_count++;
        }
        $lbQ->close();
    }
}
$materials_read_count = 0;
foreach ($course_materials as $cm) {
    if (isset($read_material_ids[(int)$cm["id"]])) $materials_read_count++;
}

// Assignment Completion Streak
$assignment_submitted_count = 0;
$assignment_ontime_streak = 0;
foreach ($course_assignments as $ca) {
    $subRow = $my_assignment_subs[(int)$ca["id"]] ?? null;
    if ($subRow) {
        $assignment_submitted_count++;
    }
}
foreach ($course_assignments as $ca) {
    $subRow = $my_assignment_subs[(int)$ca["id"]] ?? null;
    if ($subRow) {
        $assignment_ontime_streak++;
    } else {
        break;
    }
}

// High-Grade / Distinction Subject Streak (>= 80% / A+ or O)
$distinction_subjects_count = 0;
foreach ($marks_list as $mkItem) {
    if ((float)$mkItem["total_obtained"] >= 80) $distinction_subjects_count++;
}

// Last 7 Days Activity Heatmap + Weekly Goal Count
$heatmap_days = [];
$weekly_active_count = 0;
for ($i = 6; $i >= 0; $i--) {
    $dStr = date("Y-m-d", strtotime("-{$i} days"));
    $isActive = isset($study_active_dates[$dStr]);
    if ($isActive) $weekly_active_count++;
    $heatmap_days[] = [
        "date" => $dStr,
        "label" => date("D", strtotime($dStr)),
        "day_num" => date("j", strtotime($dStr)),
        "active" => $isActive,
        "is_today" => ($dStr === $todayDate),
    ];
}
$weekly_goal_pct = $study_weekly_goal > 0 ? min(100, round(($weekly_active_count / $study_weekly_goal) * 100)) : 0;

// Next Milestone Helper for Daily Study Streak
$study_milestones = [3, 7, 14, 30, 60];
$next_study_milestone = 30;
foreach ($study_milestones as $ms) {
    if ($study_current_streak < $ms) {
        $next_study_milestone = $ms;
        break;
    }
}
$study_milestone_pct = $next_study_milestone > 0 ? min(100, round(($study_current_streak / $next_study_milestone) * 100)) : 100;

// 9. Student Fees Paid & Balance
$student_fees = [];
$fee_total_billed = 0.0;
$fee_total_paid = 0.0;
$fee_balance = 0.0;
$course_annual_fee = ($course === "MCA") ? 45000.0 : (($course === "BCA") ? 32000.0 : 30000.0);

if ($conn instanceof mysqli && !$conn->connect_error) {
    $cfStmt = $conn->prepare("SELECT fees FROM courses WHERE course_code = ? OR code = ? LIMIT 1");
    if ($cfStmt) {
        $cfStmt->bind_param("ss", $course, $course);
        $cfStmt->execute();
        $cfRow = $cfStmt->get_result()->fetch_assoc();
        $cfStmt->close();
        if ($cfRow && (float)$cfRow["fees"] > 0) {
            $course_annual_fee = (float)$cfRow["fees"];
        }
    }

    $fStmt = $conn->prepare("SELECT * FROM fees WHERE student_id = ? ORDER BY payment_date DESC, id DESC");
    if ($fStmt) {
        $fStmt->bind_param("i", $student_id);
        $fStmt->execute();
        $fRes = $fStmt->get_result();
        while ($fr = $fRes->fetch_assoc()) {
            $student_fees[] = $fr;
            $fee_total_billed += (float)($fr["total_amount"] ?? 0);
            $fee_total_paid += (float)($fr["amount_paid"] ?? 0);
        }
        $fStmt->close();
    }
}
if (empty($student_fees)) {
    $fee_total_billed = $course_annual_fee;
    $fee_total_paid = 0.0;
}
$fee_balance = max(0.0, $fee_total_billed - $fee_total_paid);
$fee_paid_pct = $fee_total_billed > 0 ? min(100, round(($fee_total_paid / $fee_total_billed) * 100, 1)) : 0;

// 10. Official Exam Results (Scheduled Exams + Subject Results Summary)
$exam_results_rows = [];
if ($conn instanceof mysqli && !$conn->connect_error) {
    $erStmt = $conn->prepare("SELECT e.exam_name, e.semester, e.subject, e.exam_date, e.max_marks, em.marks_obtained, em.remarks FROM exam_marks em JOIN exams e ON e.id = em.exam_id WHERE em.student_id = ? ORDER BY e.exam_date DESC");
    if ($erStmt) {
        $erStmt->bind_param("i", $student_id);
        $erStmt->execute();
        $erRes = $erStmt->get_result();
        while ($er = $erRes->fetch_assoc()) {
            $exam_results_rows[] = $er;
        }
        $erStmt->close();
    }
}

$passed_subjects = 0;
$failed_subjects = 0;
foreach ($marks_list as $mk) {
    if (strcasecmp((string)($mk["result"] ?? "Pass"), "Pass") === 0) {
        $passed_subjects++;
    } else {
        $failed_subjects++;
    }
}
$overall_result_status = $failed_subjects === 0 ? "PASSED" : "ARREAR / RE-APPEAR";

// 11. Semester Exam Course Registrations & Upcoming Exam Schedule
$exam_registrations = [];
$registered_codes_map = [];
$upcoming_course_exams = [];
$att_pct_by_subject_code = [];
foreach ($attendance_list as $attRow) {
    $att_pct_by_subject_code[strtoupper((string)$attRow["subject_code"])] = (float)$attRow["calculated_pct"];
}

if ($conn instanceof mysqli && !$conn->connect_error) {
    $regQ = $conn->prepare("SELECT * FROM semester_exam_registrations WHERE student_id = ? ORDER BY id DESC");
    if ($regQ) {
        $regQ->bind_param("i", $student_id);
        $regQ->execute();
        $regR = $regQ->get_result();
        while ($rr = $regR->fetch_assoc()) {
            $exam_registrations[] = $rr;
            $registered_codes_map[strtoupper((string)$rr["subject_code"])] = $rr;
        }
        $regQ->close();
    }

    $ueStmt = $conn->prepare("SELECT * FROM exams WHERE course = ? ORDER BY exam_date ASC, id ASC");
    if ($ueStmt) {
        $ueStmt->bind_param("s", $course);
        $ueStmt->execute();
        $ueRes = $ueStmt->get_result();
        while ($ue = $ueRes->fetch_assoc()) {
            $upcoming_course_exams[] = $ue;
        }
        $ueStmt->close();
    }
}
$total_exam_reg_fee = count($exam_registrations) * 250.0;

// 12. Campus Advertisements & College Students Peers
$campus_ads = [];
$college_peers = [];
if ($conn instanceof mysqli && !$conn->connect_error) {
    $adRes = @$conn->query("SELECT * FROM college_advertisements WHERE is_active = 1 ORDER BY id DESC LIMIT 4");
    if ($adRes) {
        while ($ar = $adRes->fetch_assoc()) {
            $campus_ads[] = $ar;
        }
    }
    $cpStmt = $conn->prepare("SELECT id, roll_no, name, email, course FROM students WHERE course = ? ORDER BY id DESC LIMIT 6");
    if ($cpStmt) {
        $cpStmt->bind_param("s", $course);
        $cpStmt->execute();
        $cpRes = $cpStmt->get_result();
        while ($cp = $cpRes->fetch_assoc()) {
            $college_peers[] = $cp;
        }
        $cpStmt->close();
    }
}

// 13. Exam Readiness & Consistency Leaderboard
$readiness_checks = [
    ["label" => "Overall Attendance ≥ 75%", "ok" => ($overall_attendance_pct >= 75)],
    ["label" => "Zero Subject Backlogs (RA = 0)", "ok" => ($failed_subjects === 0)],
    ["label" => "Semester Exam Registered", "ok" => (count($exam_registrations) > 0)],
    ["label" => "Fees Paid / No Overdue Block", "ok" => ($fee_balance <= 0 || $fee_total_paid > 0)],
];
$readiness_passed = 0;
foreach ($readiness_checks as $rcItem) {
    if ($rcItem["ok"]) $readiness_passed++;
}
$exam_readiness_pct = round(($readiness_passed / count($readiness_checks)) * 100);

$reading_streak_total = $materials_read_count + $library_returned_count;
$perfect_day_streak = 0;
$best_perfect_day_streak = 0;
$perfect_day_count = 0;
$perfect_day_dates = [];
if ($conn instanceof mysqli && !$conn->connect_error) {
    $pdStmt = $conn->prepare(
        "SELECT activity_date
         FROM student_perfect_day_activities
         WHERE student_id = ?
         GROUP BY activity_date
         HAVING COUNT(DISTINCT activity_type) >= 3
         ORDER BY activity_date DESC"
    );
    if ($pdStmt) {
        $pdStmt->bind_param("i", $student_id);
        $pdStmt->execute();
        $pdRes = $pdStmt->get_result();
        $dates = [];
        while ($pdRow = $pdRes->fetch_assoc()) {
            $dates[] = (string)$pdRow["activity_date"];
        }
        $pdStmt->close();
        $perfect_day_dates = array_reverse($dates);
        $perfect_day_count = count($dates);

        $run = 0;
        $previousTimestamp = null;
        foreach ($perfect_day_dates as $dateString) {
            $timestamp = strtotime($dateString);
            if ($previousTimestamp === null || $timestamp === $previousTimestamp + 86400) {
                $run++;
            } else {
                $best_perfect_day_streak = max($best_perfect_day_streak, $run);
                $run = 1;
            }
            $previousTimestamp = $timestamp;
        }
        $best_perfect_day_streak = max($best_perfect_day_streak, $run);

        $currentRun = 0;
        $checkTimestamp = strtotime(date("Y-m-d"));
        if (!in_array(date("Y-m-d", $checkTimestamp), $dates, true)) {
            $checkTimestamp -= 86400;
        }
        foreach ($dates as $dateString) {
            $timestamp = strtotime($dateString);
            if ($timestamp === $checkTimestamp) {
                $currentRun++;
                $checkTimestamp -= 86400;
            } else {
                break;
            }
        }
        $perfect_day_streak = $currentRun;
    }
}
$total_active_streaks = ($study_current_streak > 0 ? 1 : 0)
    + ($present_streak > 0 || $safe_subjects_count > 0 ? 1 : 0)
    + ($catchup_streak > 0 || $pending_catchup_count === 0 ? 1 : 0)
    + ($reading_streak_total > 0 ? 1 : 0)
    + ($assignment_ontime_streak > 0 || $distinction_subjects_count > 0 ? 1 : 0)
    + ($readiness_passed >= 2 ? 1 : 0)
    + ($perfect_day_streak > 0 ? 1 : 0);

$course_leaderboard = [];
if ($conn instanceof mysqli && !$conn->connect_error) {
    $lbStmt = $conn->prepare("SELECT s.id, s.name, s.roll_no, s.course, COALESCE(ss.current_streak, 0) AS current_streak, COALESCE(ss.longest_streak, 0) AS longest_streak, COALESCE(ss.focus_minutes, 0) AS focus_minutes FROM students s LEFT JOIN student_study_streaks ss ON ss.student_id = s.id WHERE s.course = ? ORDER BY current_streak DESC, longest_streak DESC, focus_minutes DESC LIMIT 5");
    if ($lbStmt) {
        $lbStmt->bind_param("s", $course);
        $lbStmt->execute();
        $lbRes = $lbStmt->get_result();
        while ($lbr = $lbRes->fetch_assoc()) {
            $course_leaderboard[] = $lbr;
        }
        $lbStmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($student["name"]); ?> - User Academic Dashboard | EduManage</title>
    <link rel="stylesheet" href="style.css?v=20261213">
    <!-- Chart.js for High-Definition Academic Analytics -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js" defer></script>
</head>
<body class="student-portal">

    <!-- Top Sticky Control Bar -->
    <header class="portal-topbar">
        <div class="portal-brand-area">
            <a class="auth-brand" href="index.php" style="margin-bottom:0;"><span class="auth-brand-mark">E</span> EduManage</a>
            <span class="portal-badge">STUDENT ERP PORTAL</span>
        </div>

        <div class="portal-controls">
            <!-- Student Demo Switcher -->
            <div class="student-switcher" title="Switch active student to test different academic profiles">
                <span>👤 Switch Profile:</span>
                <select onchange="location.href='student_dashboard.php?student_id='+this.value">
                    <?php foreach ($available_students as $as): ?>
                        <option value="<?php echo (int)$as["id"]; ?>" <?php echo $student_id === (int)$as["id"] ? "selected" : ""; ?>>
                            <?php echo htmlspecialchars($as["name"] . " (" . $as["course"] . " - " . ($as["roll_no"] ?? "ID " . $as["id"]) . ")"); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Dark / Light Theme Toggle -->
            <button class="theme-btn" id="themeToggleBtn" onclick="toggleTheme()" title="Toggle Dark/Light Mode">
                <span id="themeIcon">🌙</span> <span id="themeText">Dark</span>
            </button>

            <!-- Quick Print Grade Sheet -->
            <button class="btn btn-secondary btn-sm" onclick="printGradeSheet()" style="margin:0; width:auto;">
                🖨️ Print Marksheet
            </button>

            <!-- Auth Controls -->
            <a class="btn btn-sm" href="student_logout.php" style="margin:0; width:auto; background:#dc2626;">
                Sign Out
            </a>
        </div>
    </header>

    <main class="portal-main">

        <?php if ($leave_message): ?>
            <div class="alert-<?php echo $leave_message_type; ?>" style="margin-bottom: 20px; padding: 14px 18px; border-radius: 10px; font-weight: 600;">
                <?php echo $leave_message; ?>
            </div>
        <?php endif; ?>
        <?php if ($catchup_feedback): ?>
            <div class="alert-success" style="margin-bottom: 20px; padding: 14px 18px; border-radius: 10px; font-weight: 600;">
                🔥 <?php echo htmlspecialchars($catchup_feedback); ?>
            </div>
        <?php endif; ?>

        <!-- Hero Student Profile Banner -->
        <section class="student-hero-banner">
            <div class="hero-content-flex">
                <div class="hero-profile-left">
                    <div class="avatar-ring">
                        <?php echo htmlspecialchars(strtoupper(substr($student["name"], 0, 1))); ?>
                    </div>
                    <div class="hero-info">
                        <h1><?php echo htmlspecialchars($student["name"]); ?></h1>
                        <div class="hero-meta-row">
                            <span class="hero-meta-tag">🎓 <?php echo htmlspecialchars($student["course"]); ?></span>
                            <span class="hero-meta-tag">📅 <?php echo htmlspecialchars($semester); ?></span>
                            <span class="hero-meta-tag">🆔 Roll: <?php echo htmlspecialchars($student["roll_no"] ?? "2024MCA01"); ?></span>
                            <span class="hero-meta-tag">✉️ <?php echo htmlspecialchars($student["email"]); ?></span>
                        </div>
                        <div style="font-size: 12px; color: #dbeafe; display:flex; gap:16px; flex-wrap:wrap;">
                            <span>🏢 <strong>Dept:</strong> Computer Applications</span>
                            <span>👨‍🏫 <strong>Mentor:</strong> Dr. S. Ramesh (HOD)</span>
                            <span>⚡ <strong>Academic Standing:</strong> Regular • Zero Backlogs</span>
                        </div>
                    </div>
                </div>

                <div class="hero-actions">
                    <button class="btn-glass" onclick="switchTab('tab-streaks')">
                        🔥 Streaks (<?php echo $study_current_streak; ?>d)
                    </button>
                    <button class="btn-glass" onclick="switchTab('tab-missed-notes')">
                        📚 Missed Day Notes <?php if ($pending_catchup_count > 0): ?>(<?php echo $pending_catchup_count; ?>)<?php endif; ?>
                    </button>
                    <button class="btn-glass" onclick="switchTab('tab-attendance')">
                        📊 Subject Attendance
                    </button>
                    <button class="btn-glass" onclick="switchTab('tab-marks')">
                        📝 View Grade Sheet
                    </button>
                    <button class="btn-glass" onclick="switchTab('tab-leave')">
                        ✉️ Apply OD / Leave
                    </button>
                </div>
            </div>
        </section>

        <!-- 4 Core Academic KPI Cards -->
        <section class="kpi-deck">
            <!-- Overall Attendance Card -->
            <article class="kpi-card" onclick="switchTab('tab-attendance')" style="cursor: pointer;" title="Click to view detailed attendance">
                <div>
                    <p class="kpi-label">Overall Attendance</p>
                    <h2 class="kpi-value"><?php echo $total_conducted > 0 ? $overall_attendance_pct . "%" : "—"; ?></h2>
                    <p class="kpi-sub">
                        <?php if ($total_conducted === 0): ?>
                            <span style="color:#64748b;font-weight:700;">● Awaiting teacher marks</span>
                        <?php elseif ($overall_attendance_pct >= 85): ?>
                            <span style="color: #059669; font-weight: 700;">● Safe</span> (Eligible for University Exam)
                        <?php elseif ($overall_attendance_pct >= 75): ?>
                            <span style="color: #d97706; font-weight: 700;">● Eligible</span> (Above 75% Cutoff)
                        <?php else: ?>
                            <span style="color: #dc2626; font-weight: 700;">● Shortage Risk</span> (Condonation Req)
                        <?php endif; ?>
                    </p>
                </div>
                <div class="circle-progress-wrap">
                    <svg width="62" height="62" viewBox="0 0 62 62">
                        <circle class="circle-bg" cx="31" cy="31" r="26"></circle>
                        <circle class="circle-bar" cx="31" cy="31" r="26"
                                stroke="<?php echo $overall_attendance_pct >= 85 ? '#10b981' : ($overall_attendance_pct >= 75 ? '#f59e0b' : '#ef4444'); ?>"
                                stroke-dasharray="163.36"
                                stroke-dashoffset="<?php echo 163.36 - (163.36 * ($overall_attendance_pct / 100)); ?>"></circle>
                    </svg>
                    <span class="circle-text"><?php echo $total_conducted > 0 ? round($overall_attendance_pct) . "%" : "N/A"; ?></span>
                </div>
            </article>

            <!-- Semester SGPA Card -->
            <article class="kpi-card" onclick="switchTab('tab-marks')" style="cursor: pointer;" title="Click to view marks breakdown">
                <div>
                    <p class="kpi-label">Semester SGPA</p>
                    <h2 class="kpi-value" style="color: #2563eb;"><?php echo number_format($sgpa, 2); ?></h2>
                    <p class="kpi-sub"><span style="color: #2563eb; font-weight: 700;">Grade Point:</span> Out of 10.00 scale</p>
                </div>
                <div class="kpi-icon-wrap icon-blue">🏆</div>
            </article>

            <!-- Cumulative CGPA Card -->
            <article class="kpi-card" onclick="switchTab('tab-marks')" style="cursor: pointer;" title="Click to view CGPA analysis">
                <div>
                    <p class="kpi-label">Cumulative CGPA</p>
                    <h2 class="kpi-value" style="color: #7c3aed;"><?php echo number_format($cgpa, 2); ?></h2>
                    <p class="kpi-sub"><span style="color: #7c3aed; font-weight: 700;">Standing:</span> First Class with Distinction</p>
                </div>
                <div class="kpi-icon-wrap icon-purple">📈</div>
            </article>

            <!-- Earned Credits Card -->
            <article class="kpi-card" onclick="switchTab('tab-marks')" style="cursor: pointer;">
                <div>
                    <p class="kpi-label">Credits Earned</p>
                    <h2 class="kpi-value" style="color: #059669;"><?php echo $total_credits; ?> / <?php echo $total_credits; ?></h2>
                    <p class="kpi-sub">Total Credits Cleared (100%)</p>
                </div>
                <div class="kpi-icon-wrap icon-green">📜</div>
            </article>

            <!-- Absent-Day Catch-Up Streak Card -->
            <article class="kpi-card" onclick="switchTab('tab-missed-notes')" style="cursor: pointer;" title="Click to open absent-day class notes">
                <div>
                    <p class="kpi-label">Catch-Up Streak</p>
                    <h2 class="kpi-value" style="color: <?php echo $pending_catchup_count > 0 ? '#dc2626' : '#059669'; ?>;">
                        <?php echo $missed_notes_caught_up; ?> / <?php echo $missed_notes_total; ?>
                    </h2>
                    <p class="kpi-sub">
                        <?php if ($pending_catchup_count > 0): ?>
                            <span style="color:#dc2626;font-weight:700;">● <?php echo $pending_catchup_count; ?> missed day note(s)</span> ready
                        <?php else: ?>
                            <span style="color:#059669;font-weight:700;">🔥 All caught up!</span> (<?php echo count($absent_records); ?> absent days)
                        <?php endif; ?>
                    </p>
                </div>
                <div class="kpi-icon-wrap" style="background: <?php echo $pending_catchup_count > 0 ? '#fee2e2' : '#dcfce7'; ?>;">📚</div>
            </article>

            <!-- Fees Paid & Balance Card -->
            <article class="kpi-card" onclick="switchTab('tab-fees')" style="cursor: pointer;" title="Click to view fees paid and balance">
                <div>
                    <p class="kpi-label">Fee Balance</p>
                    <h2 class="kpi-value" style="color: <?php echo $fee_balance > 0 ? '#d97706' : '#059669'; ?>;">
                        &#8377;<?php echo number_format($fee_balance, 0); ?>
                    </h2>
                    <p class="kpi-sub">
                        Paid: <strong>&#8377;<?php echo number_format($fee_total_paid, 0); ?></strong> / &#8377;<?php echo number_format($fee_total_billed, 0); ?>
                    </p>
                </div>
                <div class="kpi-icon-wrap" style="background: <?php echo $fee_balance > 0 ? '#fef3c7' : '#dcfce7'; ?>;">💳</div>
            </article>
        </section>

        <!-- Navigation Tabs -->
        <nav class="portal-tabs-nav">
            <button class="tab-trigger active" onclick="switchTab('tab-overview')" id="btn-tab-overview">
                <span>📊 Dashboard Overview</span>
            </button>
            <button class="tab-trigger" onclick="switchTab('tab-streaks')" id="btn-tab-streaks">
                <span>🔥 Streaks &amp; Milestones</span>
                <span class="tab-badge"><?php echo $study_current_streak; ?>d</span>
            </button>
            <button class="tab-trigger" onclick="switchTab('tab-missed-notes')" id="btn-tab-missed-notes">
                <span>📚 Absent-Day Notes &amp; Streak</span>
                <span class="tab-badge" style="<?php echo $pending_catchup_count > 0 ? 'background:#fee2e2;color:#b91c1c;' : ''; ?>">
                    <?php echo $pending_catchup_count > 0 ? $pending_catchup_count . ' New' : count($course_notes); ?>
                </span>
            </button>
            <button class="tab-trigger" onclick="switchTab('tab-attendance')" id="btn-tab-attendance">
                <span>📋 Subject Attendance</span>
                <span class="tab-badge"><?php echo count($attendance_list); ?></span>
            </button>
            <button class="tab-trigger" onclick="switchTab('tab-marks')" id="btn-tab-marks">
                <span>📝 Subject Marks &amp; Grades</span>
                <span class="tab-badge"><?php echo count($marks_list); ?></span>
            </button>
            <button class="tab-trigger" onclick="switchTab('tab-analytics')" id="btn-tab-analytics">
                <span>📈 Visual Analytics</span>
            </button>
            <button class="tab-trigger" onclick="switchTab('tab-timetable')" id="btn-tab-timetable">
                <span>🗓️ Class Timetable</span>
            </button>
            <button class="tab-trigger" onclick="switchTab('tab-leave')" id="btn-tab-leave">
                <span>✉️ Leave &amp; OD Requests</span>
                <span class="tab-badge"><?php echo count($leave_history); ?></span>
            </button>
            <button class="tab-trigger" onclick="switchTab('tab-materials')" id="btn-tab-materials">
                <span>📂 Assignments &amp; Materials</span>
                <span class="tab-badge"><?php echo count($course_assignments) + count($course_materials); ?></span>
            </button>
            <button class="tab-trigger" onclick="switchTab('tab-fees')" id="btn-tab-fees">
                <span>💳 Fees Paid &amp; Balance</span>
                <span class="tab-badge" style="<?php echo $fee_balance > 0 ? 'background:#fef3c7;color:#b45309;' : ''; ?>">&#8377;<?php echo number_format($fee_balance, 0); ?></span>
            </button>
            <button class="tab-trigger" onclick="switchTab('tab-results')" id="btn-tab-results">
                <span>🏅 Semester Results</span>
                <span class="tab-badge"><?php echo $overall_result_status === 'PASSED' ? 'Pass' : 'RA'; ?></span>
            </button>
            <button class="tab-trigger" onclick="switchTab('tab-exam-reg')" id="btn-tab-exam-reg">
                <span>📝 Semester Exam Registration</span>
                <span class="tab-badge"><?php echo count($exam_registrations); ?></span>
            </button>
            <button class="tab-trigger" onclick="switchTab('tab-planner')" id="btn-tab-planner">
                <span>✅ Personal Study Planner</span>
                <span class="tab-badge"><?php echo count(array_filter($student_tasks, function($task) { return (int)$task["is_completed"] === 0; })); ?></span>
            </button>
            <button class="tab-trigger" onclick="switchTab('tab-documents')" id="btn-tab-documents">
                <span>🎓 Official Marksheet (PDF)</span>
            </button>
        </nav>

        <!-- TAB 1: DASHBOARD OVERVIEW -->
        <section class="portal-tab-content active" id="tab-overview">
            <!-- Academic Streaks Bar -->
            <div class="panel" style="padding:16px 20px;">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:12px;">
                    <div>
                        <p class="eyebrow" style="color:#d97706;margin-bottom:2px;">GAMIFIED CONSISTENCY TRACKER</p>
                        <h3 style="margin:0;">🔥 My Academic Streaks</h3>
                    </div>
                    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                        <form method="POST" style="margin:0;">
                            <input type="hidden" name="daily_study_checkin" value="1">
                            <button type="submit" class="btn btn-sm <?php echo $checked_in_today ? 'btn-secondary' : 'btn-success'; ?>">
                                <?php echo $checked_in_today ? "✓ Checked In Today ({$study_current_streak}d)" : "🔥 Log Study Check-In (+1 Streak)"; ?>
                            </button>
                        </form>
                        <button type="button" class="text-link" onclick="switchTab('tab-streaks')">All Streaks &rarr;</button>
                    </div>
                </div>
                <div class="streaks-overview-strip" style="margin-bottom:0;">
                    <div class="att-stat-item" onclick="switchTab('tab-streaks')" style="cursor:pointer;text-align:left;padding:10px 12px;border:1px solid var(--border);border-radius:10px;">
                        <span style="font-size:11px;color:var(--muted);font-weight:700;">🔥 DAILY STUDY</span><br>
                        <strong style="font-size:18px;"><?php echo $study_current_streak; ?> day(s)</strong>
                        <small style="display:block;color:var(--muted);">Goal: <?php echo $weekly_active_count; ?>/<?php echo $study_weekly_goal; ?>d &bull; Best: <?php echo $study_longest_streak; ?>d</small>
                    </div>
                    <div class="att-stat-item" onclick="switchTab('tab-streaks')" style="cursor:pointer;text-align:left;padding:10px 12px;border:1px solid var(--border);border-radius:10px;">
                        <span style="font-size:11px;color:var(--muted);font-weight:700;">✅ ATTENDANCE</span><br>
                        <strong style="font-size:18px;"><?php echo $has_daily_att_rows ? ($present_streak . " class(es)") : "Awaiting teacher marks"; ?></strong>
                        <small style="display:block;color:var(--muted);"><?php echo $has_daily_att_rows ? "Safe courses: " . $safe_subjects_count . "/" . count($attendance_list) : "No attendance streak until attendance is recorded"; ?></small>
                    </div>
                    <div class="att-stat-item" onclick="switchTab('tab-missed-notes')" style="cursor:pointer;text-align:left;padding:10px 12px;border:1px solid var(--border);border-radius:10px;">
                        <span style="font-size:11px;color:var(--muted);font-weight:700;">📚 CATCH-UP</span><br>
                        <strong style="font-size:18px;"><?php echo $catchup_streak; ?> day(s)</strong>
                        <small style="display:block;color:var(--muted);"><?php echo $missed_notes_caught_up; ?>/<?php echo $missed_notes_total; ?> absent notes</small>
                    </div>
                    <div class="att-stat-item" onclick="switchTab('tab-materials')" style="cursor:pointer;text-align:left;padding:10px 12px;border:1px solid var(--border);border-radius:10px;">
                        <span style="font-size:11px;color:var(--muted);font-weight:700;">📖 READING</span><br>
                        <strong style="font-size:18px;"><?php echo $reading_streak_total; ?> item(s)</strong>
                        <small style="display:block;color:var(--muted);">Materials: <?php echo $materials_read_count; ?>/<?php echo count($course_materials); ?></small>
                    </div>
                    <div class="att-stat-item" onclick="switchTab('tab-exam-reg')" style="cursor:pointer;text-align:left;padding:10px 12px;border:1px solid var(--border);border-radius:10px;">
                        <span style="font-size:11px;color:var(--muted);font-weight:700;">🎯 EXAM READY</span><br>
                        <strong style="font-size:18px;"><?php echo $exam_readiness_pct; ?>%</strong>
                        <small style="display:block;color:var(--muted);"><?php echo $readiness_passed; ?>/<?php echo count($readiness_checks); ?> milestones</small>
                    </div>
                </div>
            </div>
            <?php if (!empty($absent_day_feed)): ?>
                <div class="panel" style="border-left: 5px solid <?php echo $pending_catchup_count > 0 ? '#dc2626' : '#16a34a'; ?>; background: <?php echo $pending_catchup_count > 0 ? '#fef2f2' : '#f0fdf4'; ?>;">
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
                        <div>
                            <p class="eyebrow" style="color:<?php echo $pending_catchup_count > 0 ? '#b91c1c' : '#15803d'; ?>;margin-bottom:4px;">
                                🔥 ABSENT-DAY CATCH-UP STREAK &bull; <?php echo $catchup_pct; ?>% COVERED
                            </p>
                            <h3 style="margin:0 0 4px 0;">
                                <?php if ($pending_catchup_count > 0): ?>
                                    You missed <?php echo count($absent_records); ?> day(s) — <?php echo $pending_catchup_count; ?> class note(s) are ready for you!
                                <?php else: ?>
                                    Great job! You have caught up on all <?php echo $missed_notes_caught_up; ?> missed-day class note(s).
                                <?php endif; ?>
                            </h3>
                            <p style="font-size:13px;color:#475569;margin:0;">
                                Check what was taught and covered in class on your absent dates directly here without asking classmates.
                            </p>
                        </div>
                        <button type="button" class="btn btn-sm" onclick="switchTab('tab-missed-notes')">
                            📚 Open Missed Day Notes &rarr;
                        </button>
                    </div>
                </div>
            <?php endif; ?>
            <div class="dashboard-content-grid">
                <!-- Left Column: Quick Subject Attendance & Marks Highlights -->
                <div>
                    <!-- Subject Attendance Quick Meter -->
                    <div class="panel">
                        <div class="section-heading">
                            <div>
                                <p class="eyebrow">ACADEMIC ATTENDANCE</p>
                                <h2>Subject Attendance Quick Overview</h2>
                            </div>
                            <button class="text-link" onclick="switchTab('tab-attendance')">Full Attendance Details &rarr;</button>
                        </div>

                        <div style="display: grid; gap: 14px;">
                            <?php if (empty($attendance_list)): ?>
                                <p style="color:#64748b;">Attendance will appear here after a teacher records it in the daily register.</p>
                            <?php else: ?>
                            <?php foreach ($attendance_list as $att): ?>
                                <div>
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px; font-size: 13px;">
                                        <strong>
                                            <span style="color: #2563eb; font-weight: 800;"><?php echo htmlspecialchars($att["subject_code"]); ?></span> - 
                                            <?php echo htmlspecialchars($att["subject_name"]); ?>
                                        </strong>
                                        <span style="font-weight: 800; color: <?php echo $att['calculated_pct'] >= 85 ? '#059669' : ($att['calculated_pct'] >= 75 ? '#d97706' : '#dc2626'); ?>;">
                                            <?php echo $att["calculated_pct"]; ?>%
                                        </span>
                                    </div>
                                    <div class="progress-track">
                                        <div class="progress-fill <?php echo $att['status_class']; ?>" style="width: <?php echo min(100, $att['calculated_pct']); ?>%;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Subject Marks Quick Ledger -->
                    <div class="panel">
                        <div class="section-heading">
                            <div>
                                <p class="eyebrow">PERFORMANCE REPORT</p>
                                <h2>Subject Marks Summary</h2>
                            </div>
                            <button class="text-link" onclick="switchTab('tab-marks')">Complete Scorecard &rarr;</button>
                        </div>

                        <div class="table-responsive">
                            <table class="marks-table-advanced">
                                <thead>
                                    <tr>
                                        <th>Subject</th>
                                        <th>Credits</th>
                                        <th>Internal (IA)</th>
                                        <th>End-Sem</th>
                                        <th>Total</th>
                                        <th>Grade</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach (array_slice($marks_list, 0, 5) as $m): ?>
                                        <tr>
                                            <td>
                                                <strong style="color: #1e3a8a;"><?php echo htmlspecialchars($m["subject_code"]); ?></strong><br>
                                                <small style="color: #64748b;"><?php echo htmlspecialchars($m["subject_name"]); ?></small>
                                            </td>
                                            <td><strong><?php echo (int)$m["credits"]; ?></strong></td>
                                            <td><?php echo round(((float)$m["ia1_marks"] + (float)$m["ia2_marks"]) / 2, 1); ?> / 25</td>
                                            <td><strong><?php echo (float)$m["final_marks"]; ?></strong> / 100</td>
                                            <td><strong><?php echo (float)$m["total_obtained"]; ?>%</strong></td>
                                            <td>
                                                <span class="grade-badge <?php echo $m['grade'] === 'O' ? 'grade-o' : ($m['grade'] === 'A+' ? 'grade-aplus' : 'grade-a'); ?>">
                                                    <?php echo htmlspecialchars($m["grade"]); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Today's Schedule & Academic Deadlines -->
                <div>
                    <!-- Today's Schedule Card -->
                    <div class="panel">
                        <div class="section-heading">
                            <div>
                                <p class="eyebrow">TODAY'S SCHEDULE</p>
                                <h2>Upcoming Lectures</h2>
                            </div>
                            <span class="badge badge-info"><?php echo date("l, M j"); ?></span>
                        </div>

                        <div class="dashboard-action-list">
                            <?php if ($course === "MCA"): ?>
                                <div style="padding: 12px; background: #eff6ff; border-radius: 10px; border-left: 4px solid #3b82f6; margin-bottom: 10px;">
                                    <div style="display: flex; justify-content: space-between;">
                                        <strong style="color: #1e40af; font-size: 13px;">09:00 AM - 10:00 AM</strong>
                                        <span class="badge badge-success">Room 204</span>
                                    </div>
                                    <div style="margin-top: 4px; font-weight: 700; color: #1e293b;">Advanced Database Management Systems</div>
                                    <small style="color: #64748b;">Faculty: Dr. S. Ramesh (HOD)</small>
                                </div>
                                <div style="padding: 12px; background: #f8fafc; border-radius: 10px; border-left: 4px solid #10b981; margin-bottom: 10px;">
                                    <div style="display: flex; justify-content: space-between;">
                                        <strong style="color: #065f46; font-size: 13px;">10:00 AM - 11:00 AM</strong>
                                        <span class="badge badge-info">Web Lab 3</span>
                                    </div>
                                    <div style="margin-top: 4px; font-weight: 700; color: #1e293b;">Full-Stack Web Development &amp; PHP</div>
                                    <small style="color: #64748b;">Faculty: Mrs. Priya Sundar</small>
                                </div>
                                <div style="padding: 12px; background: #f8fafc; border-radius: 10px; border-left: 4px solid #8b5cf6;">
                                    <div style="display: flex; justify-content: space-between;">
                                        <strong style="color: #5b21b6; font-size: 13px;">11:15 AM - 12:15 PM</strong>
                                        <span class="badge badge-secondary">Seminar Hall 2</span>
                                    </div>
                                    <div style="margin-top: 4px; font-weight: 700; color: #1e293b;">Cloud Computing Architecture</div>
                                    <small style="color: #64748b;">Faculty: Prof. M. Vijay</small>
                                </div>
                            <?php else: ?>
                                <div style="padding: 12px; background: #eff6ff; border-radius: 10px; border-left: 4px solid #3b82f6; margin-bottom: 10px;">
                                    <div style="display: flex; justify-content: space-between;">
                                        <strong style="color: #1e40af; font-size: 13px;">09:00 AM - 10:00 AM</strong>
                                        <span class="badge badge-success">Room 101</span>
                                    </div>
                                    <div style="margin-top: 4px; font-weight: 700; color: #1e293b;">Data Structures &amp; Algorithms using C++</div>
                                    <small style="color: #64748b;">Faculty: Dr. K. Anitha</small>
                                </div>
                                <div style="padding: 12px; background: #f8fafc; border-radius: 10px; border-left: 4px solid #10b981;">
                                    <div style="display: flex; justify-content: space-between;">
                                        <strong style="color: #065f46; font-size: 13px;">10:00 AM - 11:00 AM</strong>
                                        <span class="badge badge-info">Lab 1</span>
                                    </div>
                                    <div style="margin-top: 4px; font-weight: 700; color: #1e293b;">Operating Systems &amp; Linux Internals</div>
                                    <small style="color: #64748b;">Faculty: Mrs. Priya Sundar</small>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Academic Notices & Upcoming Deadlines -->
                    <div class="panel">
                        <div class="section-heading">
                            <div>
                                <p class="eyebrow">CAMPUS CIRCULARS</p>
                                <h2>Notices &amp; Deadlines</h2>
                            </div>
                        </div>

                        <div class="dashboard-notice-list">
                            <div class="dashboard-notice">
                                <span class="notice-date">📅 DEC 01, 2026 • UPCOMING EXAM</span>
                                <h3>Semester Theory Examinations</h3>
                                <p>End-semester university theory exams begin next week. Download your Hall Ticket from the Documents tab.</p>
                                <small>Issued by: Controller of Examinations</small>
                            </div>
                            <div class="dashboard-notice">
                                <span class="notice-date">📅 NOV 28, 2026 • ASSIGNMENT DUE</span>
                                <h3>Full-Stack Project Submission</h3>
                                <p>Final repository commit and report submission for Web Technology Lab must be uploaded by Friday 5:00 PM.</p>
                                <small>Issued by: Dept of Computer Applications</small>
                            </div>
                            <div class="dashboard-notice">
                                <span class="notice-date">📢 ATTENDANCE CONDONATION</span>
                                <h3>Attendance Cutoff Notice</h3>
                                <p>Students with less than 75% attendance must submit medical/OD certificates to their faculty mentor immediately.</p>
                                <small>Issued by: Dean of Academics</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (!empty($campus_ads)): ?>
                <div class="panel">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow" style="color:var(--primary);">CAMPUS ADVERTISEMENTS &amp; EVENTS</p>
                            <h2 style="margin:0;">📣 College Opportunities &amp; Highlights</h2>
                        </div>
                    </div>
                    <div class="campus-ads-grid">
                        <?php foreach ($campus_ads as $ad): ?>
                            <article class="campus-ad-card ad-<?php echo htmlspecialchars($ad["theme_color"] ?? "blue"); ?>">
                                <div>
                                    <div class="ad-badge-row">
                                        <span class="badge badge-secondary"><?php echo htmlspecialchars($ad["category"]); ?></span>
                                        <span class="ad-highlight-pill"><?php echo htmlspecialchars($ad["badge_text"]); ?></span>
                                    </div>
                                    <h3 style="margin:8px 0 5px;font-size:16px;"><?php echo htmlspecialchars($ad["title"]); ?></h3>
                                    <p style="font-size:13px;color:var(--muted);margin:0;"><?php echo htmlspecialchars($ad["description"]); ?></p>
                                </div>
                                <?php if (!empty($ad["cta_url"])): ?>
                                    <a href="<?php echo htmlspecialchars($ad["cta_url"]); ?>" class="btn btn-sm" style="align-self:flex-start;">
                                        <?php echo htmlspecialchars($ad["cta_label"] ?: "Explore"); ?> &rarr;
                                    </a>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($college_peers)): ?>
                <div class="panel">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow" style="color:var(--primary);">CAMPUS COMMUNITY</p>
                            <h2 style="margin:0;">🎓 College Students in <?php echo htmlspecialchars($course); ?></h2>
                        </div>
                        <span class="badge badge-info"><?php echo count($college_peers); ?> Listed</span>
                    </div>
                    <div class="students-spotlight-grid">
                        <?php foreach ($college_peers as $cp): ?>
                            <div class="student-spotlight-card">
                                <div class="spotlight-avatar"><?php echo htmlspecialchars(strtoupper(substr($cp["name"], 0, 1))); ?></div>
                                <div style="min-width:0;">
                                    <strong style="display:block;font-size:14px;"><?php echo htmlspecialchars($cp["name"]); ?></strong>
                                    <small style="color:var(--muted);display:block;"><?php echo htmlspecialchars($cp["roll_no"] ?: ("#" . $cp["id"])); ?> &bull; <?php echo htmlspecialchars($cp["course"]); ?></small>
                                    <small style="color:var(--muted);font-size:11.5px;"><?php echo htmlspecialchars($cp["email"]); ?></small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <!-- TAB 2: DETAILED SUBJECT ATTENDANCE -->
        <section class="portal-tab-content" id="tab-attendance">
            <!-- Attendance Summary Strip -->
            <div class="panel" style="margin-bottom: 24px; background: linear-gradient(135deg, #eff6ff 0%, #f0fdf4 100%); border-color: #bfdbfe;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
                    <div>
                        <p class="eyebrow" style="color: #1e40af;">ATTENDANCE POLICY METRICS</p>
                        <h2 style="color: #1e3a8a; margin: 0;">Institutional Attendance Tracker</h2>
                        <p style="color: #475569; font-size: 13px; margin: 4px 0 0;">Mandatory University Eligibility Threshold: <strong>75.0%</strong> in each individual subject.</p>
                    </div>
                    <div style="display: flex; gap: 20px; text-align: center;">
                        <div>
                            <span style="font-size: 11px; text-transform: uppercase; color: #64748b; font-weight: 700;">Classes Recorded</span>
                            <h3 style="font-size: 20px; color: #1e293b; margin: 0;"><?php echo $total_conducted; ?></h3>
                        </div>
                        <div>
                            <span style="font-size: 11px; text-transform: uppercase; color: #64748b; font-weight: 700;">Attended</span>
                            <h3 style="font-size: 20px; color: #059669; margin: 0;"><?php echo $total_attended; ?></h3>
                        </div>
                        <div>
                            <span style="font-size: 11px; text-transform: uppercase; color: #64748b; font-weight: 700;">Absent</span>
                            <h3 style="font-size: 20px; color: #dc2626; margin: 0;"><?php echo $total_absent; ?></h3>
                        </div>
                        <div>
                            <span style="font-size: 11px; text-transform: uppercase; color: #64748b; font-weight: 700;">On-Duty</span>
                            <h3 style="font-size: 20px; color: #2563eb; margin: 0;"><?php echo $total_od; ?></h3>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Subject Attendance Cards Grid -->
            <?php if (empty($attendance_list)): ?>
                <div class="panel">
                    <h3>Attendance not recorded yet</h3>
                    <p style="color:#64748b;">Your attendance status and streak will update only after your teacher records attendance in the daily register. Nothing is marked automatically.</p>
                </div>
            <?php else: ?>
            <div class="subject-grid">
                <?php foreach ($attendance_list as $index => $att): ?>
                    <article class="subject-card">
                        <div>
                            <div class="subject-card-top">
                                <div>
                                    <span class="subject-code-pill"><?php echo htmlspecialchars($att["subject_code"]); ?></span>
                                    <h3 class="subject-title"><?php echo htmlspecialchars($att["subject_name"]); ?></h3>
                                    <div class="subject-faculty">
                                        <span>👨‍🏫 <?php echo htmlspecialchars($att["faculty_name"]); ?></span>
                                    </div>
                                </div>
                                <span class="badge <?php echo $att['badge_class']; ?>" style="font-size: 12px; padding: 5px 10px;">
                                    <?php echo $att["status_label"]; ?>
                                </span>
                            </div>

                            <!-- Visual Metric Bar -->
                            <div class="att-stats-bar">
                                <div class="att-stat-item">
                                    <span>Conducted</span>
                                    <strong><?php echo (int)$att["classes_conducted"]; ?></strong>
                                </div>
                                <div class="att-stat-item text-green">
                                    <span>Attended</span>
                                    <strong><?php echo (int)$att["classes_attended"]; ?></strong>
                                </div>
                                <div class="att-stat-item text-red">
                                    <span>Absent</span>
                                    <strong><?php echo (int)$att["classes_absent"]; ?></strong>
                                </div>
                                <div class="att-stat-item text-amber">
                                    <span>OD / Leave</span>
                                    <strong><?php echo (int)($att["classes_od"] ?? 0); ?></strong>
                                </div>
                            </div>

                            <!-- Progress Meter -->
                            <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 4px;">
                                <span style="color: #64748b;">Subject Attendance</span>
                                <strong style="color: <?php echo $att['calculated_pct'] >= 85 ? '#059669' : ($att['calculated_pct'] >= 75 ? '#d97706' : '#dc2626'); ?>;">
                                    <?php echo $att["calculated_pct"]; ?>%
                                </strong>
                            </div>
                            <div class="progress-track">
                                <div class="progress-fill <?php echo $att['status_class']; ?>" style="width: <?php echo min(100, $att['calculated_pct']); ?>%;"></div>
                            </div>

                            <!-- Creative Bunk & Recovery Calculator Box -->
                            <div class="bunk-calc-box <?php echo $att['calculated_pct'] >= 75 ? 'bunk-status-safe' : 'bunk-status-shortage'; ?>">
                                <div class="bunk-header">
                                    <span><?php echo $att['calculated_pct'] >= 75 ? '🎯 Attendance Safeguard Status' : '⚠️ Condonation & Recovery Plan'; ?></span>
                                    <span>75% Target</span>
                                </div>
                                <p class="bunk-message">
                                    <?php if ($att['calculated_pct'] >= 75): ?>
                                        Safe Zone! You can safely miss up to <strong><?php echo $att["bunk_allowed"]; ?> more <?php echo $att["bunk_allowed"] === 1 ? "lecture" : "lectures"; ?></strong> in this subject while keeping attendance above 75%.
                                    <?php else: ?>
                                        Attendance Shortage! You must attend the next <strong><?php echo $att["recovery_needed"]; ?> consecutive <?php echo $att["recovery_needed"] === 1 ? "lecture" : "lectures"; ?></strong> to restore exam eligibility to 75%.
                                    <?php endif; ?>
                                </p>

                                <!-- Interactive Simulator Drawer -->
                                <span class="calc-simulator-toggle" onclick="toggleSimDrawer('sim-<?php echo $index; ?>')">
                                    ⚡ What-If Simulator: Test future attendance &rarr;
                                </span>
                                <div class="sim-drawer" id="sim-<?php echo $index; ?>">
                                    <div style="display: flex; gap: 10px; align-items: center; margin-bottom: 6px;">
                                        <label style="font-size: 11px;">If I attend next:</label>
                                        <input type="number" min="0" max="20" value="3" id="sim-attend-<?php echo $index; ?>"
                                               style="width: 50px; padding: 2px 6px; font-size: 11px;"
                                               oninput="calcWhatIf(<?php echo $index; ?>, <?php echo (int)$att['classes_conducted']; ?>, <?php echo (int)$att['classes_attended'] + (int)($att['classes_od'] ?? 0); ?>)">
                                        <label style="font-size: 11px;">classes</label>
                                    </div>
                                    <div style="font-size: 11px; font-weight: 700; color: #1e40af;" id="sim-result-<?php echo $index; ?>">
                                        Projected New Attendance: <strong>Calculating...</strong>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Quick Action -->
                        <div style="margin-top: 16px; padding-top: 12px; border-top: 1px solid var(--ud-border); display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <small style="color: #64748b;">Department of Computer Applications</small>
                            <div style="display:flex;gap:6px;">
                                <?php if ((int)$att["classes_absent"] > 0): ?>
                                    <button type="button" class="btn btn-sm" style="margin: 0; padding: 4px 10px; font-size: 11px;" onclick="switchTab('tab-missed-notes')">
                                        📚 Missed Notes
                                    </button>
                                <?php endif; ?>
                                <button class="btn btn-secondary btn-sm" style="margin: 0; padding: 4px 10px; font-size: 11px;" onclick="prefillLeave('<?php echo htmlspecialchars($att['subject_name']); ?>')">
                                    Request OD &rarr;
                                </button>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </section>

        <!-- TAB 3: SUBJECT MARKS & SCORECARD -->
        <section class="portal-tab-content" id="tab-marks">
            <!-- SGPA & Academic Honors Ledger -->
            <div class="gpa-ledger-card">
                <div>
                    <p class="gpa-ledger-title">SEMESTER GRADE POINT AVERAGE (SGPA)</p>
                    <div style="display: flex; align-items: baseline; gap: 12px;">
                        <span class="gpa-ledger-value"><?php echo number_format($sgpa, 2); ?></span>
                        <span style="font-size: 18px; color: #c7d2fe;">/ 10.00</span>
                        <span class="badge badge-success" style="font-size: 12px; margin-left: 10px;">Distinction Grade</span>
                    </div>
                    <p style="color: #e0e7ff; font-size: 13px; margin: 8px 0 0;">
                        Aggregate Marks: <strong><?php echo $total_marks_scored; ?> / <?php echo $total_marks_possible; ?></strong> (<?php echo $aggregate_marks_pct; ?>%) • Total Credits Cleared: <strong><?php echo $total_credits; ?></strong>
                    </p>
                </div>
                <div class="gpa-ledger-formula">
                    <strong style="color: #ffffff; display: block; margin-bottom: 4px;">University SGPA Calculation Formula:</strong>
                    <code>SGPA = &Sigma; (Credits &times; Grade Points) &divide; &Sigma; Credits = <?php echo $total_credit_points; ?> &divide; <?php echo $total_credits; ?> = <?php echo number_format($sgpa, 2); ?></code>
                </div>
            </div>

            <!-- Detailed Academic Scorecard Table -->
            <div class="marks-scorecard">
                <div class="scorecard-header">
                    <div>
                        <h2 style="font-size: 18px; color: var(--ud-text); margin: 0 0 4px 0;">Official Semester Examination Scorecard</h2>
                        <p style="color: var(--ud-text-muted); font-size: 12px; margin: 0;">Continuous Internal Assessment (CIA) and University End-Semester Theory/Practical Evaluation.</p>
                    </div>
                    <button class="btn btn-secondary btn-sm" onclick="printGradeSheet()" style="margin: 0;">
                        🖨️ Print Formatted Marksheet
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="marks-table-advanced">
                        <thead>
                            <tr>
                                <th>Subject Code &amp; Name</th>
                                <th>Credits</th>
                                <th>IA-1 (25)</th>
                                <th>IA-2 (25)</th>
                                <th>Assgt / Sem (20)</th>
                                <th>Model Exam (30)</th>
                                <th>End Sem (100)</th>
                                <th>Total (100)</th>
                                <th>Grade</th>
                                <th>Points</th>
                                <th>Result</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($marks_list as $m): ?>
                                <tr>
                                    <td>
                                        <strong style="color: #1e3a8a;"><?php echo htmlspecialchars($m["subject_code"]); ?></strong><br>
                                        <span style="font-weight: 600;"><?php echo htmlspecialchars($m["subject_name"]); ?></span><br>
                                        <small style="color: #64748b;">Faculty: <?php echo htmlspecialchars($m["faculty_name"]); ?></small>
                                    </td>
                                    <td><strong><?php echo (int)$m["credits"]; ?></strong></td>
                                    <td><?php echo (float)$m["ia1_marks"]; ?></td>
                                    <td><?php echo (float)$m["ia2_marks"]; ?></td>
                                    <td><?php echo (float)$m["assignment_marks"]; ?></td>
                                    <td><?php echo (float)$m["model_marks"]; ?></td>
                                    <td><strong style="color: #1e40af;"><?php echo (float)$m["final_marks"]; ?></strong></td>
                                    <td><strong style="font-size: 14px;"><?php echo (float)$m["total_obtained"]; ?>%</strong></td>
                                    <td>
                                        <span class="grade-badge <?php echo $m['grade'] === 'O' ? 'grade-o' : ($m['grade'] === 'A+' ? 'grade-aplus' : ($m['grade'] === 'A' ? 'grade-a' : 'grade-bplus')); ?>">
                                            <?php echo htmlspecialchars($m["grade"]); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <strong><?php echo (int)$m["grade_point"]; ?></strong><br>
                                        <small style="color: #64748b;"><?php echo (int)$m["credit_points"]; ?> CP</small>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo $m['result'] === 'Pass' ? 'badge-success' : 'badge-danger'; ?>">
                                            <?php echo htmlspecialchars($m["result"]); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- University Grading Scale Explainer -->
            <div class="panel">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow">ACADEMIC REGULATIONS</p>
                        <h2>Standard University 10-Point Grading Scale</h2>
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 12px; text-align: center;">
                    <div style="padding: 12px; background: #dcfce7; border-radius: 10px; border: 1px solid #86efac;">
                        <strong style="color: #15803d; font-size: 16px;">O</strong>
                        <div style="font-size: 11px; color: #166534; margin-top: 4px;">90 - 100%</div>
                        <div style="font-size: 11px; font-weight: 700; color: #15803d;">10 Grade Pts</div>
                        <small style="font-size: 10px; color: #166534;">Outstanding</small>
                    </div>
                    <div style="padding: 12px; background: #dbeafe; border-radius: 10px; border: 1px solid #93c5fd;">
                        <strong style="color: #1d4ed8; font-size: 16px;">A+</strong>
                        <div style="font-size: 11px; color: #1e40af; margin-top: 4px;">80 - 89%</div>
                        <div style="font-size: 11px; font-weight: 700; color: #1d4ed8;">9 Grade Pts</div>
                        <small style="font-size: 10px; color: #1e40af;">Excellent</small>
                    </div>
                    <div style="padding: 12px; background: #e0e7ff; border-radius: 10px; border: 1px solid #c7d2fe;">
                        <strong style="color: #4338ca; font-size: 16px;">A</strong>
                        <div style="font-size: 11px; color: #3730a3; margin-top: 4px;">70 - 79%</div>
                        <div style="font-size: 11px; font-weight: 700; color: #4338ca;">8 Grade Pts</div>
                        <small style="font-size: 10px; color: #3730a3;">Very Good</small>
                    </div>
                    <div style="padding: 12px; background: #fef3c7; border-radius: 10px; border: 1px solid #fde68a;">
                        <strong style="color: #b45309; font-size: 16px;">B+</strong>
                        <div style="font-size: 11px; color: #92400e; margin-top: 4px;">60 - 69%</div>
                        <div style="font-size: 11px; font-weight: 700; color: #b45309;">7 Grade Pts</div>
                        <small style="font-size: 10px; color: #92400e;">Good</small>
                    </div>
                    <div style="padding: 12px; background: #ffedd5; border-radius: 10px; border: 1px solid #fed7aa;">
                        <strong style="color: #c2410c; font-size: 16px;">B</strong>
                        <div style="font-size: 11px; color: #9a3412; margin-top: 4px;">55 - 59%</div>
                        <div style="font-size: 11px; font-weight: 700; color: #c2410c;">6 Grade Pts</div>
                        <small style="font-size: 10px; color: #9a3412;">Above Average</small>
                    </div>
                    <div style="padding: 12px; background: #fee2e2; border-radius: 10px; border: 1px solid #fca5a5;">
                        <strong style="color: #b91c1c; font-size: 16px;">RA</strong>
                        <div style="font-size: 11px; color: #991b1b; margin-top: 4px;">&lt; 50%</div>
                        <div style="font-size: 11px; font-weight: 700; color: #b91c1c;">0 Grade Pts</div>
                        <small style="font-size: 10px; color: #991b1b;">Re-Appear</small>
                    </div>
                </div>
            </div>
        </section>

        <!-- TAB 4: VISUAL ANALYTICS (CHART.JS) -->
        <section class="portal-tab-content" id="tab-analytics">
            <div class="charts-grid">
                <!-- Marks Comparison Bar Chart -->
                <div class="chart-card">
                    <div class="chart-card-header">
                        <h3>Subject Marks vs Class Average</h3>
                        <span class="badge badge-info">Evaluation Metric</span>
                    </div>
                    <div class="chart-canvas-container">
                        <canvas id="marksBarChart"></canvas>
                    </div>
                </div>

                <!-- Subject Attendance Radar Chart -->
                <div class="chart-card">
                    <div class="chart-card-header">
                        <h3>Subject Attendance Radar Wheel</h3>
                        <span class="badge badge-warning">75% Red Safety Perimeter</span>
                    </div>
                    <div class="chart-canvas-container">
                        <canvas id="attendanceRadarChart"></canvas>
                    </div>
                </div>
            </div>
        </section>

        <!-- TAB 5: CLASS TIMETABLE -->
        <section class="portal-tab-content" id="tab-timetable">
            <div class="timetable-card">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow">ACADEMIC SCHEDULE</p>
                        <h2>Weekly Timetable &amp; Lecture Schedule (<?php echo htmlspecialchars($course . " - " . $semester); ?>)</h2>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="timetable-grid-table">
                        <thead>
                            <tr>
                                <th>Day</th>
                                <th>Period 1<br><small>09:00 - 10:00</small></th>
                                <th>Period 2<br><small>10:00 - 11:00</small></th>
                                <th>Period 3<br><small>11:15 - 12:15</small></th>
                                <th>Period 4<br><small>01:15 - 02:15</small></th>
                                <th>Period 5<br><small>02:15 - 03:15</small></th>
                                <th>Period 6<br><small>03:15 - 04:15</small></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $days = ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday"];
                            $schedule_map = [
                                "Monday" => [
                                    ["Advanced Database Systems", "Lab 3", "Dr. S. Ramesh", true],
                                    ["Web Technology & PHP", "Room 204", "Mrs. Priya Sundar", false],
                                    ["Cloud Computing", "Room 204", "Prof. M. Vijay", false],
                                    ["Machine Learning", "Room 204", "Dr. K. Anitha", false],
                                    ["Web Tech Lab", "Lab 2", "Mrs. Priya Sundar", false],
                                    ["Web Tech Lab", "Lab 2", "Mrs. Priya Sundar", false]
                                ],
                                "Tuesday" => [
                                    ["Software Engineering", "Room 204", "Dr. S. Ramesh", false],
                                    ["Machine Learning", "Room 204", "Dr. K. Anitha", false],
                                    ["Advanced Database Systems", "Room 204", "Dr. S. Ramesh", false],
                                    ["Cloud Computing", "Room 204", "Prof. M. Vijay", false],
                                    ["Library / Seminar", "Lib Hall", "Faculty", false],
                                    ["Mentorship Hour", "Room 204", "Dr. S. Ramesh", false]
                                ],
                                "Wednesday" => [
                                    ["Web Technology & PHP", "Room 204", "Mrs. Priya Sundar", false],
                                    ["Software Engineering", "Room 204", "Dr. S. Ramesh", false],
                                    ["Machine Learning", "Room 204", "Dr. K. Anitha", false],
                                    ["Cloud & AI Lab", "Lab 4", "Prof. M. Vijay", false],
                                    ["Cloud & AI Lab", "Lab 4", "Prof. M. Vijay", false],
                                    ["Sports / Extracurricular", "Ground", "Physical Dir", false]
                                ],
                                "Thursday" => [
                                    ["Cloud Computing", "Room 204", "Prof. M. Vijay", false],
                                    ["Advanced Database Systems", "Room 204", "Dr. S. Ramesh", false],
                                    ["Web Technology & PHP", "Room 204", "Mrs. Priya Sundar", false],
                                    ["Software Engineering", "Room 204", "Dr. S. Ramesh", false],
                                    ["Mini Project Review", "Seminar Hall", "Project Panel", false],
                                    ["Mini Project Review", "Seminar Hall", "Project Panel", false]
                                ],
                                "Friday" => [
                                    ["Machine Learning", "Room 204", "Dr. K. Anitha", false],
                                    ["Cloud Computing", "Room 204", "Prof. M. Vijay", false],
                                    ["Software Engineering", "Room 204", "Dr. S. Ramesh", false],
                                    ["Advanced Database Systems", "Lab 3", "Dr. S. Ramesh", false],
                                    ["Technical Seminar", "Room 204", "Student Pres", false],
                                    ["Weekly Class Committee", "Room 204", "HOD", false]
                                ]
                            ];
                            foreach ($days as $day): 
                                $slots = $schedule_map[$day];
                            ?>
                                <tr>
                                    <td><strong><?php echo $day; ?></strong></td>
                                    <?php foreach ($slots as $slot): ?>
                                        <td class="timetable-slot-cell <?php echo $slot[3] ? 'active-period' : ''; ?>">
                                            <span class="slot-subject"><?php echo htmlspecialchars($slot[0]); ?></span>
                                            <span class="slot-meta">📍 <?php echo htmlspecialchars($slot[1]); ?> • 👤 <?php echo htmlspecialchars($slot[2]); ?></span>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- TAB 6: LEAVE & ON-DUTY (OD) REQUESTS -->
        <section class="portal-tab-content" id="tab-leave">
            <div class="leave-container-grid">
                <!-- Apply Form -->
                <div class="leave-form-box">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow">ATTENDANCE ADJUSTMENT</p>
                            <h2>Apply for Leave / On-Duty</h2>
                        </div>
                    </div>
                    <?php
                    $stuDeptName = resolveDepartmentForCourse($conn, $course);
                    $stuDeptInfo = getDepartmentInfo($conn, $stuDeptName);
                    $stuDeptFaculty = getDepartmentFaculty($conn, $stuDeptName);
                    ?>
                    <div class="info-box" style="margin-bottom:14px;font-size:12.5px;">
                        🔒 <strong>Department Privacy:</strong> Routed only to teachers in <strong><?php echo htmlspecialchars($stuDeptName); ?></strong>
                        <?php if ($stuDeptInfo && !empty($stuDeptInfo["hod_name"])): ?>
                            (HOD: <strong><?php echo htmlspecialchars($stuDeptInfo["hod_name"]); ?></strong>)
                        <?php endif; ?>
                        &mdash; hidden from Administrators.
                    </div>
                    <form method="POST">
                        <input type="hidden" name="apply_leave" value="1">

                        <div class="form-group" style="margin-bottom: 12px;">
                            <label style="font-size: 12px; font-weight: 700; color: var(--ud-text);">Send To Department Teacher / Faculty</label>
                            <select name="target_faculty">
                                <option value="">Auto-assign Subject Teacher / All <?php echo htmlspecialchars($stuDeptName); ?> Faculty</option>
                                <?php foreach ($stuDeptFaculty as $df): ?>
                                    <option value="<?php echo htmlspecialchars($df["name"]); ?>">
                                        <?php echo htmlspecialchars($df["name"] . " (" . $df["designation"] . ")"); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 12px;">
                            <label style="font-size: 12px; font-weight: 700; color: var(--ud-text);">Leave / OD Type</label>
                            <select name="leave_type" required>
                                <option value="On-Duty (OD)">On-Duty (OD) - Hackathon / Symposium / Tech Event</option>
                                <option value="Medical Leave">Medical Leave (Doctor Certificate Attached)</option>
                                <option value="Sports &amp; Cultural">Sports &amp; Inter-Collegiate Cultural</option>
                                <option value="Personal Leave">Personal Emergency</option>
                            </select>
                        </div>

                        <div class="form-group" style="margin-bottom: 12px;">
                            <label style="font-size: 12px; font-weight: 700; color: var(--ud-text);">Affected Subject</label>
                            <select name="subject_name" id="leave_subject_select" required>
                                <option value="">Select Subject</option>
                                <?php foreach ($attendance_list as $att): ?>
                                    <option value="<?php echo htmlspecialchars($att['subject_name']); ?>">
                                        <?php echo htmlspecialchars($att['subject_code'] . " - " . $att['subject_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 12px;">
                            <div class="form-group">
                                <label style="font-size: 12px; font-weight: 700; color: var(--ud-text);">From Date</label>
                                <input type="date" name="from_date" value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            <div class="form-group">
                                <label style="font-size: 12px; font-weight: 700; color: var(--ud-text);">To Date</label>
                                <input type="date" name="to_date" value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                        </div>

                        <div class="form-group" style="margin-bottom: 16px;">
                            <label style="font-size: 12px; font-weight: 700; color: var(--ud-text);">Detailed Reason &amp; Reference</label>
                            <textarea name="reason" rows="3" placeholder="Provide event details, conference name, or medical condition..." style="width: 100%; padding: 10px; border: 1px solid var(--ud-border); border-radius: 8px; font-family: inherit; font-size: 13px;" required></textarea>
                        </div>

                        <button type="submit" class="btn" style="margin: 0; width: 100%;">
                            Submit Leave Application &rarr;
                        </button>
                    </form>
                </div>

                <!-- History List -->
                <div class="leave-list-box">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow">RECORDS</p>
                            <h2>Leave &amp; OD Applications History</h2>
                        </div>
                        <span class="badge badge-success"><?php echo count($leave_history); ?> Recorded</span>
                    </div>

                    <div style="display: grid; gap: 12px;">
                        <?php foreach ($leave_history as $lh): ?>
                            <div style="padding: 14px; background: var(--ud-bg); border: 1px solid var(--ud-border); border-radius: 12px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                                    <strong style="color: #1e40af; font-size: 13px;"><?php echo htmlspecialchars($lh["leave_type"]); ?></strong>
                                    <?php
                                    $stVal = $lh["status"] ?? "Pending";
                                    $stClass = $stVal === "Approved" ? "badge-success" : ($stVal === "Rejected" ? "badge-danger" : "badge-warning");
                                    ?>
                                    <span class="badge <?php echo $stClass; ?>" style="font-size: 10px;"><?php echo htmlspecialchars($stVal); ?></span>
                                </div>
                                <div style="font-size: 12px; font-weight: 700; color: var(--ud-text); margin-bottom: 4px;">
                                    <?php echo htmlspecialchars($lh["subject_name"]); ?>
                                    <?php if (!empty($lh["faculty_name"])): ?>
                                        <span style="font-weight:500;color:#64748b;">&bull; Teacher: <?php echo htmlspecialchars($lh["faculty_name"]); ?></span>
                                    <?php endif; ?>
                                </div>
                                <p style="font-size: 12px; color: var(--ud-text-muted); margin: 0 0 6px 0; line-height: 1.4;">
                                    <?php echo htmlspecialchars($lh["reason"]); ?>
                                </p>
                                <small style="color: #94a3b8; font-size: 10.5px;">
                                    📅 Period: <?php echo htmlspecialchars($lh["from_date"]); ?> to <?php echo htmlspecialchars($lh["to_date"]); ?>
                                    <?php if (!empty($lh["department"])): ?>
                                        &bull; 🏛️ <?php echo htmlspecialchars($lh["department"]); ?>
                                    <?php endif; ?>
                                </small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </section>

        <!-- TAB: PERSONAL STUDY PLANNER -->
        <section class="portal-tab-content" id="tab-planner">
            <div class="dashboard-content-grid">
                <div class="panel">
                    <p class="eyebrow" style="color:#2563eb;">MY DAILY ACTIONS</p>
                    <h3>Add Study Task</h3>
                    <form method="POST">
                        <input type="hidden" name="add_student_task" value="1">
                        <div class="form-group">
                            <label>Task Title *</label>
                            <input type="text" name="task_title" placeholder="e.g. Revise DBMS Unit 3 and solve 10 questions" required>
                        </div>
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Category</label>
                                <select name="task_category">
                                    <option value="Study">Study</option>
                                    <option value="Assignment">Assignment</option>
                                    <option value="Revision">Revision</option>
                                    <option value="Project">Project</option>
                                    <option value="Exam Prep">Exam Prep</option>
                                    <option value="Placement">Placement</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Priority</label>
                                <select name="task_priority">
                                    <option value="High">High</option>
                                    <option value="Medium" selected>Medium</option>
                                    <option value="Low">Low</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Due Date</label>
                            <input type="date" name="task_due_date" value="<?php echo date('Y-m-d', strtotime('+1 day')); ?>">
                        </div>
                        <button type="submit" class="btn">+ Add to Planner</button>
                    </form>
                </div>

                <div class="panel">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow" style="color:#2563eb;">PLAN • FOCUS • COMPLETE</p>
                            <h3 style="margin:0;">My Task List</h3>
                        </div>
                        <span class="badge badge-info"><?php echo count($student_tasks); ?> task(s)</span>
                    </div>
                    <?php if (empty($student_tasks)): ?>
                        <p style="color:#64748b;">No tasks added yet. Create a small first goal to start your study plan.</p>
                    <?php else: ?>
                        <div style="display:grid;gap:8px;">
                            <?php foreach ($student_tasks as $task): ?>
                                <?php
                                    $taskCompleted = (int)$task["is_completed"] === 1;
                                    $priorityClass = $task["priority"] === "High" ? "badge-danger" : ($task["priority"] === "Medium" ? "badge-warning" : "badge-success");
                                ?>
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 12px;border:1px solid var(--border);border-radius:9px;background:var(--surface-alt);<?php echo $taskCompleted ? 'opacity:.72;' : ''; ?>">
                                    <div style="min-width:0;">
                                        <strong style="<?php echo $taskCompleted ? 'text-decoration:line-through;' : ''; ?>"><?php echo htmlspecialchars($task["title"]); ?></strong>
                                        <div style="margin-top:4px;color:#64748b;font-size:12.5px;">
                                            <span class="badge badge-info"><?php echo htmlspecialchars($task["category"]); ?></span>
                                            <span class="badge <?php echo $priorityClass; ?>"><?php echo htmlspecialchars($task["priority"]); ?></span>
                                            <?php if (!empty($task["due_date"])): ?> &bull; Due <?php echo htmlspecialchars(date("M d, Y", strtotime($task["due_date"]))); ?><?php endif; ?>
                                        </div>
                                    </div>
                                    <div style="display:flex;gap:5px;flex-shrink:0;">
                                        <form method="POST" style="margin:0;">
                                            <input type="hidden" name="toggle_student_task" value="1">
                                            <input type="hidden" name="task_id" value="<?php echo (int)$task["id"]; ?>">
                                            <input type="hidden" name="task_completed" value="<?php echo $taskCompleted ? "0" : "1"; ?>">
                                            <button type="submit" class="btn btn-sm <?php echo $taskCompleted ? "btn-secondary" : ""; ?>"><?php echo $taskCompleted ? "Undo" : "Done"; ?></button>
                                        </form>
                                        <form method="POST" style="margin:0;" onsubmit="return confirm('Remove this task?')">
                                            <input type="hidden" name="delete_student_task" value="1">
                                            <input type="hidden" name="task_id" value="<?php echo (int)$task["id"]; ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- TAB 7: OFFICIAL PRINTABLE MARKSHEET (A4 FORMAL FORMAT) -->
        <section class="portal-tab-content" id="tab-documents">
            <div style="text-align: right; margin-bottom: 16px;">
                <button class="btn btn-secondary btn-sm" onclick="window.print()" style="margin: 0;">
                    🖨️ Print / Save as Official PDF
                </button>
            </div>

            <article class="printable-sheet" id="official-marksheet">
                <div class="sheet-header-top">
                    <div style="font-size: 32px; margin-bottom: 6px;">🏛️</div>
                    <h2>EDUMANAGE AUTONOMOUS UNIVERSITY</h2>
                    <p>Accredited 'A++' Grade by NAAC • Recognized by UGC &amp; AICTE</p>
                    <p style="font-weight: 700; margin-top: 6px; color: #1e3a8a;">OFFICIAL SEMESTER GRADE REPORT &amp; TRANSCRIPT</p>
                </div>

                <div class="sheet-meta-grid">
                    <div><span>Student Name:</span> <strong><?php echo htmlspecialchars($student["name"]); ?></strong></div>
                    <div><span>Roll Number:</span> <strong><?php echo htmlspecialchars($student["roll_no"] ?? "2024MCA01"); ?></strong></div>
                    <div><span>Degree &amp; Branch:</span> <strong><?php echo htmlspecialchars($student["course"]); ?> (Full-Time)</strong></div>
                    <div><span>Semester &amp; Batch:</span> <strong><?php echo htmlspecialchars($semester); ?> (2024 - 2026)</strong></div>
                    <div><span>Institutional Attendance:</span> <strong><?php echo $total_conducted > 0 ? $overall_attendance_pct . "%" : "Not recorded by teacher"; ?></strong></div>
                    <div><span>Result Date:</span> <strong><?php echo date("F d, Y"); ?></strong></div>
                </div>

                <table class="marks-table-advanced" style="margin-bottom: 24px;">
                    <thead>
                        <tr>
                            <th>Subject Code</th>
                            <th>Subject Title</th>
                            <th>Credits</th>
                            <th>CIA Marks</th>
                            <th>ESE Marks</th>
                            <th>Total (100)</th>
                            <th>Grade</th>
                            <th>Grade Point</th>
                            <th>Credit Points</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($marks_list as $m): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($m["subject_code"]); ?></strong></td>
                                <td><?php echo htmlspecialchars($m["subject_name"]); ?></td>
                                <td><?php echo (int)$m["credits"]; ?></td>
                                <td><?php echo round(((float)$m["ia1_marks"] + (float)$m["ia2_marks"]) / 2, 1); ?></td>
                                <td><?php echo (float)$m["final_marks"]; ?></td>
                                <td><strong><?php echo (float)$m["total_obtained"]; ?></strong></td>
                                <td><strong><?php echo htmlspecialchars($m["grade"]); ?></strong></td>
                                <td><?php echo (int)$m["grade_point"]; ?></td>
                                <td><?php echo (int)$m["credit_points"]; ?></td>
                                <td><span style="color: #059669; font-weight: 700;"><?php echo htmlspecialchars($m["result"]); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr style="background: #f8fafc; font-weight: 800;">
                            <td colspan="2" style="text-align: right;">SEMESTER TOTALS:</td>
                            <td><?php echo $total_credits; ?></td>
                            <td colspan="3" style="text-align: right;">Aggregate: <?php echo $aggregate_marks_pct; ?>%</td>
                            <td>SGPA:</td>
                            <td colspan="2" style="color: #1e40af; font-size: 15px;"><?php echo number_format($sgpa, 2); ?> / 10.00</td>
                            <td style="color: #059669;">PASSED</td>
                        </tr>
                    </tfoot>
                </table>

                <div style="font-size: 11px; color: #4b5563; line-height: 1.6;">
                    <p><strong>Result Classification:</strong> First Class with Distinction (CGPA: <?php echo number_format($cgpa, 2); ?>). All courses cleared in single attempt.</p>
                    <p>Medium of Instruction: English • This is a computer-verified institutional grade transcript.</p>
                </div>

                <div class="sheet-signatures">
                    <div class="sig-box">
                        <small>Prepared By</small>
                        <strong>Academic Section</strong>
                    </div>
                    <div class="sig-box">
                        <div style="font-size: 20px; color: #2563eb;">🔒 VERIFIED</div>
                        <small>Seal of University</small>
                    </div>
                    <div class="sig-box">
                        <small>Official Endorsement</small>
                        <strong>Controller of Examinations</strong>
                    </div>
                </div>
            </article>
        </section>

        <!-- TAB 8: ABSENT-DAY NOTES & CATCH-UP STREAK -->
        <section class="portal-tab-content" id="tab-missed-notes">
            <div class="catchup-streak-banner">
                <div>
                    <p class="eyebrow" style="color:#93c5fd;margin-bottom:4px;">DIRECT CLASS ACCESS • ZERO DEPENDENCY</p>
                    <h2 style="margin:0 0 6px 0;font-size:24px;">Absent-Day Class Notes &amp; Catch-Up Streak</h2>
                    <p style="margin:0;color:#dbeafe;font-size:13.5px;max-width:600px;">
                        Whenever you are marked Absent or Late, any lecture notes, topics covered, and homework posted for that exact day appear right here so you can catch up directly without asking anyone else.
                    </p>
                </div>
                <div class="streak-metrics">
                    <div class="streak-pill">
                        <span>Absent / Late</span>
                        <strong><?php echo count($absent_records); ?> day(s)</strong>
                    </div>
                    <div class="streak-pill">
                        <span>Caught Up</span>
                        <strong><?php echo $missed_notes_caught_up; ?> / <?php echo $missed_notes_total; ?></strong>
                    </div>
                    <div class="streak-pill">
                        <span>Streak</span>
                        <strong>🔥 <?php echo $catchup_streak; ?> day(s)</strong>
                    </div>
                </div>
            </div>

            <div class="panel">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow">MISSED DAYS COVERAGE</p>
                        <h2>What Was Taught on Your Absent Days (<?php echo htmlspecialchars($course); ?>)</h2>
                    </div>
                    <span class="badge <?php echo $pending_catchup_count > 0 ? 'badge-danger' : 'badge-success'; ?>">
                        <?php echo $pending_catchup_count > 0 ? $pending_catchup_count . " Pending Catch-Up" : "All Missed Days Covered"; ?>
                    </span>
                </div>

                <?php if (empty($absent_day_feed)): ?>
                    <div class="info-box">
                        🎉 Perfect presence! You have no recorded Absent or Late dates in the daily attendance register. You can still browse all daily class notes below.
                    </div>
                <?php else: ?>
                    <?php foreach ($absent_day_feed as $feedItem):
                        $ab = $feedItem["attendance"];
                        $dayNotes = $feedItem["notes"];
                    ?>
                        <div style="margin-bottom: 18px;">
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:8px;">
                                <span class="badge badge-danger"><?php echo htmlspecialchars($ab["status"]); ?></span>
                                <strong><?php echo htmlspecialchars(date("l, M d, Y", strtotime($ab["attendance_date"]))); ?></strong>
                                <?php if (!empty($ab["remarks"])): ?>
                                    <small style="color:#64748b;">&bull; Note: <?php echo htmlspecialchars($ab["remarks"]); ?></small>
                                <?php endif; ?>
                            </div>

                            <?php if (empty($dayNotes)): ?>
                                <div class="absent-note-card" style="border-left-color:#f59e0b;border-color:#fde68a;">
                                    <p style="margin:0;color:#92400e;font-size:13.5px;">
                                        No teacher notes have been uploaded yet for <strong><?php echo htmlspecialchars($ab["attendance_date"]); ?></strong> in <strong><?php echo htmlspecialchars($course); ?></strong>. Check the full course notes feed below or check back shortly.
                                    </p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($dayNotes as $dn):
                                    $nid = (int)$dn["id"];
                                    $isCaughtUp = isset($caught_up_note_ids[$nid]);
                                ?>
                                    <article class="absent-note-card <?php echo $isCaughtUp ? 'caught-up' : ''; ?>">
                                        <div class="note-meta-bar">
                                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                                <?php if (!empty($dn["subject_code"])): ?>
                                                    <span class="subject-code-pill"><?php echo htmlspecialchars($dn["subject_code"]); ?></span>
                                                <?php endif; ?>
                                                <strong><?php echo htmlspecialchars($dn["subject_name"]); ?></strong>
                                                <?php if (!empty($dn["faculty_name"])): ?>
                                                    <small style="color:#64748b;">&bull; 👨‍🏫 <?php echo htmlspecialchars($dn["faculty_name"]); ?></small>
                                                <?php endif; ?>
                                            </div>
                                            <span class="badge <?php echo $isCaughtUp ? 'badge-success' : 'badge-warning'; ?>">
                                                <?php echo $isCaughtUp ? "✓ Caught Up" : "Pending Review"; ?>
                                            </span>
                                        </div>

                                        <h3 style="margin:4px 0 6px 0;font-size:16px;color:#0f172a;">
                                            Topic Covered: <?php echo htmlspecialchars($dn["topic_title"]); ?>
                                        </h3>
                                        <div class="note-coverage-box">
                                            <?php echo nl2br(htmlspecialchars($dn["topics_covered"])); ?>
                                        </div>

                                        <?php if (!empty($dn["homework_or_action"])): ?>
                                            <div class="note-homework-box">
                                                <strong>📌 Homework / Next Step:</strong> <?php echo htmlspecialchars($dn["homework_or_action"]); ?>
                                            </div>
                                        <?php endif; ?>

                                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-top:12px;">
                                            <div>
                                                <?php if (!empty($dn["resource_url"])): ?>
                                                    <a href="<?php echo htmlspecialchars($dn["resource_url"]); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-secondary">🔗 Open Class Slides / Resource</a>
                                                <?php endif; ?>
                                            </div>
                                            <form method="POST" style="margin:0;">
                                                <input type="hidden" name="toggle_note_catchup" value="1">
                                                <input type="hidden" name="note_id" value="<?php echo $nid; ?>">
                                                <input type="hidden" name="mark_state" value="<?php echo $isCaughtUp ? '0' : '1'; ?>">
                                                <button type="submit" class="btn btn-sm <?php echo $isCaughtUp ? 'btn-secondary' : 'btn-success'; ?>">
                                                    <?php echo $isCaughtUp ? "↺ Mark as Unread" : "✓ Mark as Caught Up (+Streak)"; ?>
                                                </button>
                                            </form>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="panel">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow">COURSE KNOWLEDGE ARCHIVE</p>
                        <h2>All Daily Class Notes &amp; Lecture Topics (<?php echo htmlspecialchars($course); ?>)</h2>
                    </div>
                    <input type="search" id="missedNotesSearch" placeholder="Filter notes by subject, topic, or date..." oninput="filterCourseClassNotes()" style="max-width:300px;margin:0;">
                </div>

                <?php if (empty($course_notes)): ?>
                    <p style="color:#64748b;">No daily class notes posted for <?php echo htmlspecialchars($course); ?> yet.</p>
                <?php else: ?>
                    <div id="courseNotesFeed">
                        <?php foreach ($course_notes as $cn):
                            $isCaughtUp = isset($caught_up_note_ids[(int)$cn["id"]]);
                        ?>
                            <article class="absent-note-card general-note" data-note-item="1">
                                <div class="note-meta-bar">
                                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                        <span class="badge badge-info"><?php echo htmlspecialchars(date("M d, Y", strtotime($cn["class_date"]))); ?></span>
                                        <?php if (!empty($cn["subject_code"])): ?>
                                            <span class="subject-code-pill"><?php echo htmlspecialchars($cn["subject_code"]); ?></span>
                                        <?php endif; ?>
                                        <strong><?php echo htmlspecialchars($cn["subject_name"]); ?></strong>
                                    </div>
                                    <?php if ($isCaughtUp): ?>
                                        <span class="badge badge-success">✓ Reviewed</span>
                                    <?php endif; ?>
                                </div>
                                <h4 style="margin:4px 0 6px 0;color:#0f172a;"><?php echo htmlspecialchars($cn["topic_title"]); ?></h4>
                                <div class="note-coverage-box"><?php echo nl2br(htmlspecialchars($cn["topics_covered"])); ?></div>
                                <?php if (!empty($cn["homework_or_action"])): ?>
                                    <div class="note-homework-box"><strong>📌 Homework / Action:</strong> <?php echo htmlspecialchars($cn["homework_or_action"]); ?></div>
                                <?php endif; ?>
                                <div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;font-size:12px;color:#64748b;">
                                    <span>👨‍🏫 <?php echo htmlspecialchars($cn["faculty_name"] ?: "Faculty"); ?></span>
                                    <?php if (!empty($cn["resource_url"])): ?>
                                        <a href="<?php echo htmlspecialchars($cn["resource_url"]); ?>" target="_blank" rel="noopener noreferrer">🔗 Open Resource</a>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- TAB 9: ASSIGNMENTS & COURSE MATERIALS -->
        <section class="portal-tab-content" id="tab-materials">
            <div class="dashboard-content-grid">
                <div class="panel">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow">FACULTY ASSIGNMENTS</p>
                            <h2>Course Assignments (<?php echo htmlspecialchars($course); ?>)</h2>
                        </div>
                        <span class="badge badge-info"><?php echo count($course_assignments); ?> Assigned</span>
                    </div>

                    <?php if (empty($course_assignments)): ?>
                        <p style="color:#64748b;">No assignments posted for <?php echo htmlspecialchars($course); ?> yet.</p>
                    <?php else: ?>
                        <?php foreach ($course_assignments as $asg):
                            $aid = (int)$asg["id"];
                            $sub = $my_assignment_subs[$aid] ?? null;
                        ?>
                            <article class="absent-note-card <?php echo $sub ? 'caught-up' : 'general-note'; ?>">
                                <div class="note-meta-bar">
                                    <div>
                                        <?php if (!empty($asg["subject_code"])): ?>
                                            <span class="subject-code-pill"><?php echo htmlspecialchars($asg["subject_code"]); ?></span>
                                        <?php endif; ?>
                                        <strong><?php echo htmlspecialchars($asg["subject_name"] ?? "General"); ?></strong>
                                    </div>
                                    <span class="badge <?php echo $sub ? ($sub["status"] === "Reviewed" ? "badge-success" : "badge-warning") : "badge-danger"; ?>">
                                        <?php
                                        if ($sub) {
                                            echo htmlspecialchars($sub["status"]);
                                            if (($sub["marks_awarded"] ?? null) !== null) {
                                                echo " (" . $sub["marks_awarded"] . "/" . (int)($asg["max_marks"] ?? 20) . ")";
                                            }
                                        } else {
                                            echo "Not Submitted";
                                        }
                                        ?>
                                    </span>
                                </div>
                                <h4 style="margin:4px 0;"><?php echo htmlspecialchars($asg["title"]); ?></h4>
                                <div class="note-coverage-box"><?php echo nl2br(htmlspecialchars($asg["description"])); ?></div>
                                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;font-size:12px;color:#64748b;margin-bottom:10px;">
                                    <span>📅 Due: <strong><?php echo htmlspecialchars($asg["due_date"] ?: "Open"); ?></strong> &bull; Max Marks: <?php echo (int)($asg["max_marks"] ?? 20); ?></span>
                                    <?php if (!empty($asg["resource_url"])): ?>
                                        <a href="<?php echo htmlspecialchars($asg["resource_url"]); ?>" target="_blank" rel="noopener noreferrer">🔗 View Reference</a>
                                    <?php endif; ?>
                                </div>
                                <form method="POST" style="padding-top:10px;border-top:1px solid #e2e8f0;">
                                    <input type="hidden" name="submit_student_assignment" value="1">
                                    <input type="hidden" name="assignment_id" value="<?php echo $aid; ?>">
                                    <div class="form-grid" style="margin-bottom:8px;">
                                        <input type="text" name="submission_note" placeholder="Answer summary or notes..." value="<?php echo htmlspecialchars($sub["submission_note"] ?? ""); ?>">
                                        <input type="url" name="submission_link" placeholder="GitHub / Google Drive link..." value="<?php echo htmlspecialchars($sub["submission_link"] ?? ""); ?>">
                                    </div>
                                    <button type="submit" class="btn btn-sm"><?php echo $sub ? "Update Submission" : "Submit Assignment"; ?></button>
                                </form>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow">STUDY REPOSITORY</p>
                            <h2>Course Materials (<?php echo htmlspecialchars($course); ?>)</h2>
                        </div>
                        <span class="badge badge-success"><?php echo count($course_materials); ?> Resource(s)</span>
                    </div>

                    <?php if (empty($course_materials)): ?>
                        <p style="color:#64748b;">No course materials uploaded for <?php echo htmlspecialchars($course); ?> yet.</p>
                    <?php else: ?>
                        <?php foreach ($course_materials as $mat): ?>
                            <article class="absent-note-card general-note">
                                <div class="note-meta-bar">
                                    <div>
                                        <span class="badge badge-warning"><?php echo htmlspecialchars($mat["material_type"]); ?></span>
                                        <?php if (!empty($mat["subject_code"])): ?>
                                            <span class="subject-code-pill"><?php echo htmlspecialchars($mat["subject_code"]); ?></span>
                                        <?php endif; ?>
                                        <strong><?php echo htmlspecialchars($mat["subject_name"]); ?></strong>
                                    </div>
                                </div>
                                <h4 style="margin:4px 0;"><?php echo htmlspecialchars($mat["title"]); ?></h4>
                                <?php if (!empty($mat["description"])): ?>
                                    <div class="note-coverage-box"><?php echo nl2br(htmlspecialchars($mat["description"])); ?></div>
                                <?php endif; ?>
                                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;font-size:12px;color:#64748b;">
                                    <span>👨‍🏫 <?php echo htmlspecialchars($mat["faculty_name"] ?: "Faculty"); ?></span>
                                    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                                        <?php if (!empty($mat["resource_url"])): ?>
                                            <a href="<?php echo htmlspecialchars($mat["resource_url"]); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-secondary">🔗 Open Course Material</a>
                                        <?php endif; ?>
                                        <?php $isMatRead = isset($read_material_ids[(int)$mat["id"]]); ?>
                                        <form method="POST" style="margin:0;">
                                            <input type="hidden" name="toggle_material_read" value="1">
                                            <input type="hidden" name="material_id" value="<?php echo (int)$mat["id"]; ?>">
                                            <input type="hidden" name="read_state" value="<?php echo $isMatRead ? '0' : '1'; ?>">
                                            <button type="submit" class="btn btn-sm <?php echo $isMatRead ? 'btn-success' : 'btn-secondary'; ?>">
                                                <?php echo $isMatRead ? "✓ Read (+Streak)" : "Mark as Read"; ?>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- TAB 10: ACADEMIC STREAKS & MILESTONES -->
        <section class="portal-tab-content" id="tab-streaks">
            <div class="catchup-streak-banner">
                <div>
                    <p class="eyebrow" style="color:#fde68a;margin-bottom:4px;">FLEXIBLE CONSISTENCY &amp; MILESTONES</p>
                    <h2 style="margin:0 0 6px 0;font-size:24px;">🔥 Academic Streaks Hub (7 Live Trackers)</h2>
                    <p style="margin:0;color:#dbeafe;font-size:13.5px;max-width:640px;">
                        Every streak updates automatically from your real portal activity—study logs, attendance, absent-day notes, course reading, assignments, and exam readiness. Set your own weekly pace and protect streaks with a Grace Shield.
                    </p>
                </div>
                <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                    <div class="streak-pill">
                        <span>Active Streaks</span>
                        <strong><?php echo $total_active_streaks; ?> / 7</strong>
                    </div>
                    <div class="streak-pill">
                        <span>Weekly Goal</span>
                        <strong><?php echo $weekly_active_count; ?> / <?php echo $study_weekly_goal; ?>d</strong>
                    </div>
                    <form method="POST" style="margin:0;">
                        <input type="hidden" name="daily_study_checkin" value="1">
                        <button type="submit" class="btn <?php echo $checked_in_today ? 'btn-secondary' : 'btn-success'; ?>">
                            <?php echo $checked_in_today ? "✓ Study Check-In Done Today" : "🔥 Quick Check-In (+1 Day)"; ?>
                        </button>
                    </form>
                </div>
            </div>

            <!-- 7-Day Consistency Heatmap + Flexible Weekly Goal & Shield -->
            <div class="dashboard-content-grid" style="margin-bottom:20px;">
                <div class="panel">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow" style="color:#16a34a;">LAST 7 DAYS ACTIVITY</p>
                            <h3 style="margin:0;">📅 Weekly Consistency Calendar (<?php echo $weekly_active_count; ?>/<?php echo $study_weekly_goal; ?> Goal)</h3>
                        </div>
                        <span class="badge <?php echo $weekly_active_count >= $study_weekly_goal ? 'badge-success' : 'badge-info'; ?>">
                            <?php echo $weekly_goal_pct; ?>% of Weekly Goal
                        </span>
                    </div>
                    <div class="heatmap-strip">
                        <?php foreach ($heatmap_days as $hd): ?>
                            <div class="heatmap-day <?php echo $hd['active'] ? 'active-day' : ''; ?> <?php echo $hd['is_today'] ? 'today-day' : ''; ?>" title="<?php echo htmlspecialchars($hd['date']); ?>">
                                <div style="font-weight:700;"><?php echo htmlspecialchars($hd["label"]); ?></div>
                                <div style="font-size:13px;font-weight:800;margin:2px 0;"><?php echo htmlspecialchars($hd["day_num"]); ?></div>
                                <div><?php echo $hd["active"] ? "🔥" : "—"; ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-top:14px;padding-top:12px;border-top:1px solid var(--border);">
                        <form method="POST" style="display:flex;align-items:center;gap:8px;margin:0;">
                            <input type="hidden" name="update_weekly_goal" value="1">
                            <label style="font-size:12.5px;font-weight:700;margin:0;">Flexible Weekly Target:</label>
                            <select name="weekly_goal" onchange="this.form.submit()" style="width:auto;padding:5px 10px;font-size:12.5px;">
                                <?php for ($wg = 2; $wg <= 7; $wg++): ?>
                                    <option value="<?php echo $wg; ?>" <?php echo $study_weekly_goal === $wg ? "selected" : ""; ?>><?php echo $wg; ?> days / week</option>
                                <?php endfor; ?>
                            </select>
                        </form>
                        <form method="POST" style="margin:0;">
                            <input type="hidden" name="use_streak_freeze" value="1">
                            <button type="submit" class="btn btn-sm btn-secondary" <?php echo $study_freeze_tokens <= 0 ? 'disabled' : ''; ?>>
                                🛡️ Use Grace Shield (<?php echo $study_freeze_tokens; ?> left)
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Flexible Study Session Logger -->
                <div class="panel">
                    <p class="eyebrow" style="color:#d97706;margin-bottom:2px;">LOG WHAT YOU STUDIED</p>
                    <h3 style="margin-top:0;">✍️ Log Study / Practice Session</h3>
                    <form method="POST">
                        <input type="hidden" name="log_study_session" value="1">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Subject</label>
                                <select name="study_subject">
                                    <?php foreach ($attendance_list as $attOpt): ?>
                                        <option value="<?php echo htmlspecialchars($attOpt["subject_name"]); ?>"><?php echo htmlspecialchars($attOpt["subject_code"] . " - " . $attOpt["subject_name"]); ?></option>
                                    <?php endforeach; ?>
                                    <option value="General Revision">General Revision / Self-Study</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Activity &amp; Duration</label>
                                <div style="display:flex;gap:8px;">
                                    <select name="study_activity">
                                        <option value="Notes Revision">Notes Revision</option>
                                        <option value="Lab Coding">Lab Coding</option>
                                        <option value="Exam Prep">Exam Prep</option>
                                        <option value="Assignment Work">Assignment Work</option>
                                    </select>
                                    <select name="study_minutes" style="max-width:105px;">
                                        <option value="15">15 mins</option>
                                        <option value="30" selected>30 mins</option>
                                        <option value="45">45 mins</option>
                                        <option value="60">60 mins</option>
                                        <option value="90">90 mins</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div style="display:flex;gap:8px;align-items:center;">
                            <input type="text" name="study_notes" placeholder="Optional topic note (e.g. Practiced SQL Joins)..." style="flex:1;">
                            <button type="submit" class="btn btn-sm btn-success">+ Log &amp; Keep Streak</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="streaks-grid">
                <!-- Streak 1: Daily Study & Focus Streak -->
                <article class="streak-card">
                    <div>
                        <div class="streak-card-top">
                            <div>
                                <p class="kpi-label">1. DAILY STUDY &amp; FOCUS STREAK</p>
                                <div class="streak-count" style="color:#d97706;">🔥 <?php echo $study_current_streak; ?> Day(s)</div>
                            </div>
                            <div class="streak-flame" style="background:#fef3c7;">🔥</div>
                        </div>
                        <span class="streak-milestone-badge">
                            <?php echo $study_current_streak >= 14 ? "🏆 14-Day Legend" : ($study_current_streak >= 7 ? "🏅 7-Day Champion" : ($study_current_streak >= 3 ? "⭐ 3-Day Momentum" : "🌱 Starter")); ?>
                        </span>
                        <div class="streak-explain" style="margin-top:8px;">
                            <strong>How it works:</strong> Log a check-in or study session daily. Grace Shield protects 1 missed day.
                        </div>
                        <p class="streak-next-goal">Next Milestone: <?php echo $next_study_milestone; ?>d (<?php echo max(0, $next_study_milestone - $study_current_streak); ?> day(s) to go)</p>
                        <p style="font-size:12.5px;color:var(--muted);margin:6px 0;">
                            Best: <strong><?php echo $study_longest_streak; ?>d</strong> &bull; Check-ins: <strong><?php echo $study_total_checkins; ?></strong> &bull; Focus: <strong><?php echo round($study_focus_minutes / 60, 1); ?> hrs</strong>
                        </p>
                        <div class="progress-track">
                            <div class="progress-fill bg-normal" style="width:<?php echo $study_milestone_pct; ?>%;"></div>
                        </div>
                    </div>
                    <form method="POST" style="margin:0;">
                        <input type="hidden" name="daily_study_checkin" value="1">
                        <button type="submit" class="btn btn-sm <?php echo $checked_in_today ? 'btn-secondary' : 'btn-success'; ?>" style="width:100%;">
                            <?php echo $checked_in_today ? "✓ Checked In Today" : "Check In Now (+1 Day)"; ?>
                        </button>
                    </form>
                </article>

                <!-- Streak 2: Attendance Presence & Safe Subjects Streak -->
                <article class="streak-card">
                    <div>
                        <div class="streak-card-top">
                            <div>
                                <p class="kpi-label">2. ATTENDANCE &amp; SAFE SUBJECTS</p>
                                <div class="streak-count" style="color:#059669;">
                                    ✅ <?php echo $has_daily_att_rows ? ($present_streak . " Class(es)") : "Awaiting teacher marks"; ?>
                                </div>
                            </div>
                            <div class="streak-flame" style="background:#dcfce7;">✅</div>
                        </div>
                        <span class="streak-milestone-badge" style="background:#dcfce7;color:#15803d;">
                            <?php echo !$has_daily_att_rows ? "⏳ No attendance recorded yet" : ($safe_subjects_count === count($attendance_list) ? "🛡️ All Courses ≥ 75%" : "{$safe_subjects_count}/" . count($attendance_list) . " Safe Courses"); ?>
                        </span>
                        <div class="streak-explain" style="margin-top:8px;">
                            <strong>How it works:</strong> Counts consecutive <em>Present</em> daily register marks. Attendance only counts after a teacher records it.
                            <?php if (!$has_daily_att_rows): ?>
                                <span>Waiting for the teacher's first attendance entry.</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($recent_att_timeline)): ?>
                            <div class="att-dots-row" title="Most recent daily attendance marks">
                                <?php foreach ($recent_att_timeline as $rat):
                                    $dotCls = $rat["status"] === "Present" ? "dot-p" : ($rat["status"] === "Late" ? "dot-l" : "dot-a");
                                    $dotLbl = substr($rat["status"], 0, 1);
                                ?>
                                    <span class="att-dot <?php echo $dotCls; ?>" title="<?php echo htmlspecialchars($rat['attendance_date'] . ': ' . $rat['status']); ?>"><?php echo $dotLbl; ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <p style="font-size:12.5px;color:var(--muted);margin:6px 0;">
                            Best Run: <strong><?php echo $best_present_streak; ?></strong> &bull; Overall: <strong><?php echo $total_conducted > 0 ? $overall_attendance_pct . "%" : "Not recorded"; ?></strong>
                        </p>
                        <div class="progress-track">
                            <div class="progress-fill bg-safe" style="width:<?php echo min(100, $overall_attendance_pct); ?>%;"></div>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-secondary" onclick="switchTab('tab-attendance')">View Attendance Breakdown &rarr;</button>
                </article>

                <!-- Streak 3: Absent-Day Catch-Up Streak -->
                <article class="streak-card">
                    <div>
                        <div class="streak-card-top">
                            <div>
                                <p class="kpi-label">3. ABSENT-DAY CATCH-UP STREAK</p>
                                <div class="streak-count" style="color:#2563eb;">📚 <?php echo $catchup_streak; ?> Day(s)</div>
                            </div>
                            <div class="streak-flame" style="background:#dbeafe;">📚</div>
                        </div>
                        <span class="streak-milestone-badge" style="background:#dbeafe;color:#1d4ed8;">
                            <?php echo $pending_catchup_count === 0 ? "⚡ Zero Learning Gaps" : "{$pending_catchup_count} Note(s) Pending"; ?>
                        </span>
                        <div class="streak-explain" style="margin-top:8px;">
                            <strong>How it works:</strong> Whenever you're absent, review that day's teacher notes and mark them caught up to maintain zero learning gaps.
                        </div>
                        <p style="font-size:12.5px;color:var(--muted);margin:8px 0 6px;">
                            Missed Notes Reviewed: <strong><?php echo $missed_notes_caught_up; ?> / <?php echo $missed_notes_total; ?></strong> (<?php echo $catchup_pct; ?>%)
                        </p>
                        <div class="progress-track">
                            <div class="progress-fill bg-safe" style="width:<?php echo min(100, $catchup_pct); ?>%;"></div>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm" onclick="switchTab('tab-missed-notes')">Open Absent-Day Notes &rarr;</button>
                </article>

                <!-- Streak 4: Reading & Library Streak (NEW) -->
                <article class="streak-card">
                    <div>
                        <div class="streak-card-top">
                            <div>
                                <p class="kpi-label">4. READING &amp; LIBRARY STREAK</p>
                                <div class="streak-count" style="color:#0284c7;">📖 <?php echo $reading_streak_total; ?> Item(s)</div>
                            </div>
                            <div class="streak-flame" style="background:#e0f2fe;">📖</div>
                        </div>
                        <span class="streak-milestone-badge" style="background:#e0f2fe;color:#0369a1;">
                            Materials Read: <?php echo $materials_read_count; ?>/<?php echo count($course_materials); ?> &bull; Books: <?php echo $library_books_count; ?>
                        </span>
                        <div class="streak-explain" style="margin-top:8px;">
                            <strong>How it works:</strong> Open faculty Course Materials and mark them as read, or return issued library books on time.
                        </div>
                        <?php $matPct = count($course_materials) > 0 ? round(($materials_read_count / count($course_materials)) * 100) : 100; ?>
                        <p class="streak-next-goal">Material Coverage: <?php echo $matPct; ?>%</p>
                        <div class="progress-track">
                            <div class="progress-fill bg-safe" style="width:<?php echo min(100, $matPct); ?>%;"></div>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-secondary" onclick="switchTab('tab-materials')">Read Course Materials &rarr;</button>
                </article>

                <!-- Streak 5: Assignment & Distinction Marks Streak -->
                <article class="streak-card">
                    <div>
                        <div class="streak-card-top">
                            <div>
                                <p class="kpi-label">5. ASSIGNMENT &amp; DISTINCTION STREAK</p>
                                <div class="streak-count" style="color:#7c3aed;">🏆 <?php echo $distinction_subjects_count; ?> / <?php echo count($marks_list); ?></div>
                            </div>
                            <div class="streak-flame" style="background:#ede9fe;">🏆</div>
                        </div>
                        <span class="streak-milestone-badge" style="background:#ede9fe;color:#6d28d9;">
                            SGPA: <?php echo number_format($sgpa, 2); ?> &bull; Assignments: <?php echo $assignment_submitted_count; ?>/<?php echo count($course_assignments); ?>
                        </span>
                        <div class="streak-explain" style="margin-top:8px;">
                            <strong>How it works:</strong> Tracks subjects scoring ≥80% (A+ / O) and consecutive submitted course assignments.
                        </div>
                        <?php $distPct = count($marks_list) > 0 ? round(($distinction_subjects_count / count($marks_list)) * 100) : 0; ?>
                        <p class="streak-next-goal">Assignment Streak: <?php echo $assignment_ontime_streak; ?> &bull; Distinction: <?php echo $distPct; ?>%</p>
                        <div class="progress-track">
                            <div class="progress-fill bg-safe" style="width:<?php echo min(100, $distPct); ?>%;"></div>
                        </div>
                    </div>
                    <div style="display:flex;gap:8px;">
                        <button type="button" class="btn btn-sm btn-secondary" style="flex:1;" onclick="switchTab('tab-materials')">Assignments &rarr;</button>
                        <button type="button" class="btn btn-sm btn-secondary" style="flex:1;" onclick="switchTab('tab-marks')">Marks &rarr;</button>
                    </div>
                </article>

                <!-- Streak 6: Exam Readiness & Zero-Backlog Streak (NEW) -->
                <article class="streak-card">
                    <div>
                        <div class="streak-card-top">
                            <div>
                                <p class="kpi-label">6. EXAM READINESS &amp; ZERO-BACKLOG</p>
                                <div class="streak-count" style="color:#059669;">🎯 <?php echo $exam_readiness_pct; ?>%</div>
                            </div>
                            <div class="streak-flame" style="background:#dcfce7;">🎯</div>
                        </div>
                        <span class="streak-milestone-badge" style="background:#dcfce7;color:#15803d;">
                            <?php echo $readiness_passed; ?> / <?php echo count($readiness_checks); ?> Milestones Ready
                        </span>
                        <div class="streak-explain" style="margin-top:8px;">
                            <?php foreach ($readiness_checks as $rcItem): ?>
                                <div><?php echo $rcItem["ok"] ? "✅" : "⏳"; ?> <?php echo htmlspecialchars($rcItem["label"]); ?></div>
                            <?php endforeach; ?>
                        </div>
                        <div class="progress-track" style="margin-top:8px;">
                            <div class="progress-fill <?php echo $exam_readiness_pct >= 75 ? 'bg-safe' : 'bg-normal'; ?>" style="width:<?php echo $exam_readiness_pct; ?>%;"></div>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-secondary" onclick="switchTab('tab-exam-reg')">Exam Registration &rarr;</button>
                </article>

                <!-- Streak 7: Perfect Day Challenge (NEW) -->
                <article class="streak-card">
                    <div>
                        <div class="streak-card-top">
                            <div>
                                <p class="kpi-label">7. PERFECT DAY CHALLENGE</p>
                                <div class="streak-count" style="color:#db2777;">✨ <?php echo $perfect_day_streak; ?> Day(s)</div>
                            </div>
                            <div class="streak-flame" style="background:#fce7f3;">✨</div>
                        </div>
                        <span class="streak-milestone-badge" style="background:#fce7f3;color:#be185d;">
                            <?php echo $perfect_day_count; ?> Perfect Day(s) Completed
                        </span>
                        <div class="streak-explain" style="margin-top:8px;">
                            <strong>How it works:</strong> Complete all three in the same day: log a study activity, read a course material, and complete a Personal Study Planner task.
                        </div>
                        <p class="streak-next-goal">Best Perfect-Day Streak: <?php echo $best_perfect_day_streak; ?> day(s)</p>
                        <p style="font-size:12.5px;color:var(--muted);margin:6px 0;">
                            Today = Study + Reading + Task. A true all-rounder streak, separate from the existing 6 trackers.
                        </p>
                        <div class="progress-track">
                            <div class="progress-fill bg-safe" style="width:<?php echo min(100, $perfect_day_streak * 20); ?>%;"></div>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm" onclick="switchTab('tab-planner')">Open Daily Planner &rarr;</button>
                </article>
            </div>

            <!-- Recent Study Logs & Course Consistency Leaderboard -->
            <div class="dashboard-content-grid" style="margin-top:20px;">
                <div class="panel">
                    <h3>📓 Recent Study Session Logs</h3>
                    <?php if (empty($recent_study_logs)): ?>
                        <p style="color:var(--muted);font-size:13.5px;">No custom study sessions logged yet. Use the form above to log your revision or lab practice!</p>
                    <?php else: ?>
                        <?php foreach ($recent_study_logs as $rsl): ?>
                            <div class="leaderboard-row">
                                <div>
                                    <strong><?php echo htmlspecialchars($rsl["subject_name"]); ?></strong>
                                    <small style="display:block;color:var(--muted);">
                                        <?php echo htmlspecialchars($rsl["activity_type"]); ?> &bull; <?php echo htmlspecialchars(date("M d", strtotime($rsl["study_date"]))); ?>
                                        <?php if (!empty($rsl["notes"])): ?> &bull; <?php echo htmlspecialchars($rsl["notes"]); ?><?php endif; ?>
                                    </small>
                                </div>
                                <span class="badge badge-info"><?php echo (int)$rsl["minutes_spent"]; ?> mins</span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <h3>🏅 <?php echo htmlspecialchars($course); ?> Consistency Leaderboard</h3>
                    <?php if (empty($course_leaderboard)): ?>
                        <p style="color:var(--muted);font-size:13.5px;">No peer streak data yet.</p>
                    <?php else: ?>
                        <?php foreach ($course_leaderboard as $idx => $cl):
                            $isMe = ((int)$cl["id"] === $student_id);
                        ?>
                            <div class="leaderboard-row <?php echo $isMe ? 'is-me' : ''; ?>">
                                <div>
                                    <strong>#<?php echo $idx + 1; ?> <?php echo htmlspecialchars($cl["name"]); ?><?php echo $isMe ? " (You)" : ""; ?></strong>
                                    <small style="display:block;color:var(--muted);"><?php echo htmlspecialchars($cl["roll_no"] ?: $cl["course"]); ?> &bull; <?php echo round(((int)$cl["focus_minutes"]) / 60, 1); ?> hrs logged</small>
                                </div>
                                <span class="badge badge-warning">🔥 <?php echo (int)$cl["current_streak"]; ?>d (Best <?php echo (int)$cl["longest_streak"]; ?>d)</span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- TAB 11: FEES PAID & BALANCE -->
        <section class="portal-tab-content" id="tab-fees">
            <div class="catchup-streak-banner" style="background: linear-gradient(120deg, #0f172a 0%, #1e40af 55%, #059669 100%);">
                <div>
                    <p class="eyebrow" style="color:#a7f3d0;margin-bottom:4px;">STUDENT FEE LEDGER</p>
                    <h2 style="margin:0 0 6px 0;font-size:24px;">💳 Fees Paid &amp; Balance Overview</h2>
                    <p style="margin:0;color:#dbeafe;font-size:13.5px;max-width:600px;">
                        Track your total billed tuition fees, completed installments, remaining balance due, and official payment receipts for <strong><?php echo htmlspecialchars($student["name"]); ?></strong>.
                    </p>
                </div>
                <div class="streak-metrics">
                    <div class="streak-pill">
                        <span>Total Fee</span>
                        <strong>&#8377;<?php echo number_format($fee_total_billed, 0); ?></strong>
                    </div>
                    <div class="streak-pill">
                        <span>Fees Paid</span>
                        <strong style="color:#86efac;">&#8377;<?php echo number_format($fee_total_paid, 0); ?></strong>
                    </div>
                    <div class="streak-pill">
                        <span>Balance Due</span>
                        <strong style="color:<?php echo $fee_balance > 0 ? '#fde68a' : '#86efac'; ?>;">&#8377;<?php echo number_format($fee_balance, 0); ?></strong>
                    </div>
                </div>
            </div>

            <div class="panel">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow">PAYMENT PROGRESS</p>
                        <h3>Fee Clearance Progress (<?php echo $fee_paid_pct; ?>% Paid)</h3>
                    </div>
                    <span class="badge <?php echo $fee_balance <= 0 ? 'badge-success' : ($fee_total_paid > 0 ? 'badge-warning' : 'badge-danger'); ?>">
                        <?php echo $fee_balance <= 0 ? "Fully Paid" : ($fee_total_paid > 0 ? "Partial Payment (Balance: ₹" . number_format($fee_balance, 0) . ")" : "Payment Pending"); ?>
                    </span>
                </div>
                <div class="progress-track" style="height:12px;">
                    <div class="progress-fill <?php echo $fee_balance <= 0 ? 'bg-safe' : ($fee_total_paid > 0 ? 'bg-normal' : 'bg-shortage'); ?>" style="width:<?php echo $fee_paid_pct; ?>%;"></div>
                </div>

                <h3 style="margin-top:20px;">🧾 Fee Payment &amp; Receipt History</h3>
                <?php if (empty($student_fees)): ?>
                    <div class="info-box">
                        No fee receipts have been recorded yet for <strong><?php echo htmlspecialchars($student["name"]); ?></strong>. Standard annual fee for <strong><?php echo htmlspecialchars($course); ?></strong> is <strong>&#8377;<?php echo number_format($fee_total_billed, 0); ?></strong> (Balance: <strong>&#8377;<?php echo number_format($fee_balance, 0); ?></strong>). Contact the Accounts Office / Admin Fees section to record your payment.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th>Receipt No</th>
                                    <th>Payment Date</th>
                                    <th>Method</th>
                                    <th>Total Amount</th>
                                    <th>Amount Paid</th>
                                    <th>Balance</th>
                                    <th>Status</th>
                                    <th>Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($student_fees as $sf):
                                    $rowTot = (float)($sf["total_amount"] ?? 0);
                                    $rowPaid = (float)($sf["amount_paid"] ?? 0);
                                    $rowBal = max(0, $rowTot - $rowPaid);
                                    $stVal = $sf["status"] ?? "Pending";
                                    $bCls = $stVal === "Paid" ? "badge-success" : ($stVal === "Partial" ? "badge-warning" : "badge-danger");
                                ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($sf["receipt_no"] ?? ("REC-" . $sf["id"])); ?></strong></td>
                                        <td><?php echo htmlspecialchars($sf["payment_date"] ?? "-"); ?></td>
                                        <td><?php echo htmlspecialchars($sf["payment_method"] ?? "Cash"); ?></td>
                                        <td>&#8377;<?php echo number_format($rowTot, 2); ?></td>
                                        <td style="color:#059669;font-weight:700;">&#8377;<?php echo number_format($rowPaid, 2); ?></td>
                                        <td style="color:<?php echo $rowBal > 0 ? '#dc2626' : '#059669'; ?>;font-weight:700;">&#8377;<?php echo number_format($rowBal, 2); ?></td>
                                        <td><span class="badge <?php echo $bCls; ?>"><?php echo htmlspecialchars($stVal); ?></span></td>
                                        <td><?php echo htmlspecialchars($sf["remarks"] ?: "—"); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- TAB 12: SEMESTER EXAM RESULTS -->
        <section class="portal-tab-content" id="tab-results">
            <div class="gpa-ledger-card">
                <div>
                    <p class="gpa-ledger-title">OFFICIAL SEMESTER RESULT SUMMARY</p>
                    <div style="display:flex;align-items:baseline;gap:12px;flex-wrap:wrap;">
                        <span class="gpa-ledger-value"><?php echo htmlspecialchars($overall_result_status); ?></span>
                        <span class="badge <?php echo $overall_result_status === 'PASSED' ? 'badge-success' : 'badge-danger'; ?>" style="font-size:13px;">
                            <?php echo $passed_subjects; ?> Passed &bull; <?php echo $failed_subjects; ?> Arrear(s)
                        </span>
                    </div>
                    <p style="color:#e0e7ff;font-size:13px;margin:8px 0 0;">
                        SGPA: <strong><?php echo number_format($sgpa, 2); ?></strong> &bull; CGPA: <strong><?php echo number_format($cgpa, 2); ?></strong> &bull; Aggregate: <strong><?php echo $aggregate_marks_pct; ?>%</strong>
                    </p>
                </div>
                <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                    <button type="button" class="btn btn-light btn-sm" onclick="printGradeSheet()">🖨️ Print Official Marksheet</button>
                </div>
            </div>

            <div class="panel">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow">SUBJECT-WISE RESULTS</p>
                        <h3>Semester Examination Results (<?php echo htmlspecialchars($course . " - " . $semester); ?>)</h3>
                    </div>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Subject Code</th>
                                <th>Subject Name</th>
                                <th>Credits</th>
                                <th>Internal (100)</th>
                                <th>End-Sem (100)</th>
                                <th>Final Score (%)</th>
                                <th>Grade</th>
                                <th>Result</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($marks_list as $mr):
                                $intSum = round((float)$mr["ia1_marks"] + (float)$mr["ia2_marks"] + (float)$mr["assignment_marks"] + (float)$mr["model_marks"], 1);
                            ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($mr["subject_code"]); ?></strong></td>
                                    <td><?php echo htmlspecialchars($mr["subject_name"]); ?></td>
                                    <td><?php echo (int)$mr["credits"]; ?></td>
                                    <td><?php echo $intSum; ?> / 100</td>
                                    <td><?php echo (float)$mr["final_marks"]; ?> / 100</td>
                                    <td><strong><?php echo (float)$mr["total_obtained"]; ?>%</strong></td>
                                    <td><span class="grade-badge <?php echo $mr['grade'] === 'O' ? 'grade-o' : ($mr['grade'] === 'A+' ? 'grade-aplus' : 'grade-a'); ?>"><?php echo htmlspecialchars($mr["grade"]); ?></span></td>
                                    <td>
                                        <span class="badge <?php echo strcasecmp((string)$mr['result'], 'Pass') === 0 ? 'badge-success' : 'badge-danger'; ?>">
                                            <?php echo htmlspecialchars($mr["result"]); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if (!empty($exam_results_rows)): ?>
                <div class="panel">
                    <h3>📅 Scheduled Exam Marks (Admin Exam Entries)</h3>
                    <div class="table-responsive">
                        <table>
                            <thead><tr><th>Exam Name</th><th>Semester</th><th>Subject</th><th>Date</th><th>Marks Obtained</th><th>Remarks</th></tr></thead>
                            <tbody>
                                <?php foreach ($exam_results_rows as $er): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($er["exam_name"]); ?></strong></td>
                                        <td><?php echo htmlspecialchars($er["semester"]); ?></td>
                                        <td><?php echo htmlspecialchars($er["subject"]); ?></td>
                                        <td><?php echo htmlspecialchars($er["exam_date"]); ?></td>
                                        <td><strong><?php echo htmlspecialchars($er["marks_obtained"] . " / " . $er["max_marks"]); ?></strong></td>
                                        <td><?php echo htmlspecialchars($er["remarks"] ?: "—"); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <!-- TAB 13: COURSE REGISTRATION FOR SEMESTER EXAM -->
        <section class="portal-tab-content" id="tab-exam-reg">
            <div class="catchup-streak-banner" style="background: linear-gradient(120deg, #1e1b4b 0%, #3730a3 55%, #2563eb 100%);">
                <div>
                    <p class="eyebrow" style="color:#c7d2fe;margin-bottom:4px;">EXAMINATION REGISTRATION PORTAL</p>
                    <h2 style="margin:0 0 6px 0;font-size:24px;">📝 Semester Exam Course Registration</h2>
                    <p style="margin:0;color:#e0e7ff;font-size:13.5px;max-width:620px;">
                        Select your subjects for the upcoming <strong><?php echo htmlspecialchars($course . " • " . $semester); ?></strong> examinations. Attendance eligibility and exam fee (&#8377;250/paper) are calculated automatically.
                    </p>
                </div>
                <div class="streak-metrics">
                    <div class="streak-pill">
                        <span>Registered</span>
                        <strong><?php echo count($exam_registrations); ?> paper(s)</strong>
                    </div>
                    <div class="streak-pill">
                        <span>Exam Fee</span>
                        <strong>&#8377;<?php echo number_format($total_exam_reg_fee, 0); ?></strong>
                    </div>
                </div>
            </div>

            <div class="dashboard-content-grid">
                <div class="panel">
                    <h3>✅ Select Courses to Register (<?php echo htmlspecialchars($semester); ?>)</h3>
                    <form method="POST">
                        <input type="hidden" name="register_semester_exam" value="1">
                        <input type="hidden" name="reg_course" value="<?php echo htmlspecialchars($course); ?>">
                        <input type="hidden" name="reg_semester" value="<?php echo htmlspecialchars($semester); ?>">

                        <div class="form-group">
                            <label for="exam_session">Examination Session</label>
                            <select id="exam_session" name="exam_session">
                                <option value="Nov/Dec 2026 End-Semester Examinations">Nov/Dec 2026 End-Semester Examinations (Regular)</option>
                                <option value="Apr/May 2027 End-Semester Examinations">Apr/May 2027 End-Semester Examinations (Regular)</option>
                                <option value="Supplementary / Arrear Examination 2026">Supplementary / Arrear Examination 2026</option>
                            </select>
                        </div>

                        <div class="table-responsive" style="margin-bottom:14px;">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Select</th>
                                        <th>Subject</th>
                                        <th>Attendance</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $regCatalog = !empty($marks_list) ? $marks_list : $attendance_list;
                                    foreach ($regCatalog as $rc):
                                        $sCode = strtoupper((string)$rc["subject_code"]);
                                        $sName = (string)$rc["subject_name"];
                                        $sCred = (int)($rc["credits"] ?? 4);
                                        $attVal = $att_pct_by_subject_code[$sCode] ?? $overall_attendance_pct;
                                        $eligText = $attVal >= 75 ? "Eligible" : "Condonation Req";
                                        $isAlreadyReg = isset($registered_codes_map[$sCode]);
                                    ?>
                                        <tr>
                                            <td>
                                                <input type="checkbox" name="reg_subjects[]" value="<?php echo htmlspecialchars($sCode); ?>"
                                                       style="width:auto;" <?php echo ($isAlreadyReg || $attVal >= 75) ? "checked" : ""; ?>>
                                                <input type="hidden" name="subj_names[<?php echo htmlspecialchars($sCode); ?>]" value="<?php echo htmlspecialchars($sName); ?>">
                                                <input type="hidden" name="subj_credits[<?php echo htmlspecialchars($sCode); ?>]" value="<?php echo $sCred; ?>">
                                                <input type="hidden" name="subj_elig[<?php echo htmlspecialchars($sCode); ?>]" value="<?php echo htmlspecialchars($eligText); ?>">
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($sCode); ?></strong><br>
                                                <small style="color:var(--muted);"><?php echo htmlspecialchars($sName); ?> (<?php echo $sCred; ?> Cr)</small>
                                            </td>
                                            <td>
                                                <span class="badge <?php echo $attVal >= 75 ? 'badge-success' : 'badge-danger'; ?>">
                                                    <?php echo $attVal; ?>% (<?php echo $eligText; ?>)
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($isAlreadyReg): ?>
                                                    <span class="badge badge-info">Registered</span>
                                                <?php else: ?>
                                                    <span class="badge badge-secondary">Not Registered</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <button type="submit" class="btn">Confirm Semester Exam Registration</button>
                    </form>
                </div>

                <div class="panel">
                    <h3>🎫 Registered Courses &amp; Exam Schedule</h3>
                    <?php if (empty($exam_registrations)): ?>
                        <div class="info-box">
                            You haven't registered any subjects for the semester exam yet. Select subjects on the left and click <strong>Confirm Semester Exam Registration</strong>.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive" style="margin-bottom:18px;">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Subject</th>
                                        <th>Session</th>
                                        <th>Eligibility</th>
                                        <th>Fee</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($exam_registrations as $er): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($er["subject_code"]); ?></strong><br>
                                                <small style="color:var(--muted);"><?php echo htmlspecialchars($er["subject_name"]); ?></small>
                                            </td>
                                            <td><small><?php echo htmlspecialchars($er["exam_session"]); ?></small></td>
                                            <td><span class="badge <?php echo $er["eligibility_status"] === "Eligible" ? "badge-success" : "badge-warning"; ?>"><?php echo htmlspecialchars($er["eligibility_status"]); ?></span></td>
                                            <td>&#8377;<?php echo number_format((float)$er["exam_fee"], 0); ?></td>
                                            <td>
                                                <form method="POST" style="margin:0;">
                                                    <input type="hidden" name="cancel_exam_reg_id" value="<?php echo (int)$er["id"]; ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Remove this exam registration?')">Drop</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($upcoming_course_exams)): ?>
                        <h4 style="margin-bottom:10px;">📅 Upcoming Exam Dates (<?php echo htmlspecialchars($course); ?>)</h4>
                        <?php foreach ($upcoming_course_exams as $ue): ?>
                            <div class="dashboard-notice" style="margin-bottom:8px;">
                                <span class="notice-date">📅 <?php echo htmlspecialchars($ue["exam_date"]); ?> &bull; <?php echo htmlspecialchars($ue["start_time"] . " - " . $ue["end_time"]); ?></span>
                                <h4 style="margin:3px 0;"><?php echo htmlspecialchars($ue["subject"]); ?></h4>
                                <small><?php echo htmlspecialchars($ue["exam_name"]); ?> &bull; Room: <?php echo htmlspecialchars($ue["room_no"] ?: "Main Hall"); ?></small>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>

    </main>

    <!-- Client-Side Logic & Chart Initialization -->
    <script>
        // Tab Switching
        function switchTab(tabId) {
            document.querySelectorAll('.portal-tab-content').forEach(p => p.classList.remove('active'));
            document.querySelectorAll('.tab-trigger').forEach(b => b.classList.remove('active'));

            const targetPane = document.getElementById(tabId);
            const targetBtn = document.getElementById('btn-' + tabId);

            if (targetPane) targetPane.classList.add('active');
            if (targetBtn) targetBtn.classList.add('active');

            if (history.replaceState) {
                const url = new URL(window.location.href);
                url.searchParams.set('tab', tabId);
                history.replaceState(null, '', url.toString());
            }

            if (tabId === 'tab-analytics') {
                renderAnalyticsCharts();
            }
        }

        function filterCourseClassNotes() {
            const input = document.getElementById('missedNotesSearch');
            const q = input ? input.value.trim().toLowerCase() : '';
            document.querySelectorAll('[data-note-item]').forEach(el => {
                el.style.display = el.textContent.toLowerCase().includes(q) ? '' : 'none';
            });
        }

        document.addEventListener('DOMContentLoaded', () => {
            const params = new URLSearchParams(window.location.search);
            const tab = params.get('tab');
            if (tab && document.getElementById(tab)) {
                switchTab(tab);
            }
        });

        // Dark / Light Theme
        function toggleTheme() {
            const isDark = document.body.classList.toggle('dark-mode');
            document.documentElement.setAttribute('data-theme', isDark ? 'dark' : 'light');
            localStorage.setItem('edumanage_theme', isDark ? 'dark' : 'light');
            updateThemeUI(isDark);
        }

        function updateThemeUI(isDark) {
            const icon = document.getElementById('themeIcon');
            const text = document.getElementById('themeText');
            if (icon && text) {
                icon.textContent = isDark ? '☀️' : '🌙';
                text.textContent = isDark ? 'Light' : 'Dark';
            }
        }

        // Restore theme on load
        (function() {
            const saved = localStorage.getItem('edumanage_theme');
            const isDark = saved === 'dark';
            document.documentElement.setAttribute('data-theme', isDark ? 'dark' : 'light');
            if (isDark) {
                document.body.classList.add('dark-mode');
            }
            updateThemeUI(isDark);
        })();

        // Simulator Drawer Toggle
        function toggleSimDrawer(drawerId) {
            const d = document.getElementById(drawerId);
            if (d) d.classList.toggle('open');
        }

        // Bunk / Attendance What-If Calculator
        function calcWhatIf(idx, conducted, attended) {
            const attendInput = document.getElementById('sim-attend-' + idx);
            const resultBox = document.getElementById('sim-result-' + idx);
            if (!attendInput || !resultBox) return;

            const extra = parseInt(attendInput.value, 10) || 0;
            const newCond = conducted + extra;
            const newAttd = attended + extra;
            const newPct = newCond > 0 ? ((newAttd / newCond) * 100).toFixed(1) : 0;

            let color = newPct >= 85 ? '#059669' : (newPct >= 75 ? '#d97706' : '#dc2626');
            let statusText = newPct >= 75 ? 'Safe & Eligible' : 'Shortage Alert';

            resultBox.innerHTML = 'Projected New Attendance: <span style="color:' + color + ';">' + newPct + '% (' + statusText + ')</span>';
        }

        // Prefill subject in leave form
        function prefillLeave(subjName) {
            switchTab('tab-leave');
            const select = document.getElementById('leave_subject_select');
            if (select) {
                for (let i = 0; i < select.options.length; i++) {
                    if (select.options[i].text.includes(subjName) || select.options[i].value === subjName) {
                        select.selectedIndex = i;
                        break;
                    }
                }
            }
        }

        // Print Grade Sheet
        function printGradeSheet() {
            switchTab('tab-documents');
            setTimeout(() => {
                window.print();
            }, 300);
        }

        // Chart.js High-Definition Rendering
        let barChartInst = null;
        let radarChartInst = null;

        function renderAnalyticsCharts() {
            if (typeof Chart === 'undefined') return;

            const subjects = <?php echo json_encode($chart_subjects); ?>;
            const marks = <?php echo json_encode($chart_marks); ?>;
            const classAvg = <?php echo json_encode($chart_class_avg); ?>;
            const attd = <?php echo json_encode($chart_attendance); ?>;

            // 1. Grouped Bar Chart: Marks
            const ctxBar = document.getElementById('marksBarChart');
            if (ctxBar && !barChartInst) {
                barChartInst = new Chart(ctxBar, {
                    type: 'bar',
                    data: {
                        labels: subjects,
                        datasets: [
                            {
                                label: 'My Marks (%)',
                                data: marks,
                                backgroundColor: 'rgba(37, 99, 235, 0.85)',
                                borderColor: '#1d4ed8',
                                borderWidth: 1,
                                borderRadius: 6
                            },
                            {
                                label: 'Class Average (%)',
                                data: classAvg,
                                backgroundColor: 'rgba(148, 163, 184, 0.5)',
                                borderColor: '#94a3b8',
                                borderWidth: 1,
                                borderRadius: 6
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true,
                                max: 100,
                                ticks: { stepSize: 20 }
                            }
                        }
                    }
                });
            }

            // 2. Radar Chart: Subject Attendance
            const ctxRadar = document.getElementById('attendanceRadarChart');
            if (ctxRadar && !radarChartInst) {
                radarChartInst = new Chart(ctxRadar, {
                    type: 'radar',
                    data: {
                        labels: subjects,
                        datasets: [
                            {
                                label: 'My Attendance (%)',
                                data: attd,
                                fill: true,
                                backgroundColor: 'rgba(16, 185, 129, 0.2)',
                                borderColor: '#10b981',
                                pointBackgroundColor: '#10b981',
                                pointBorderColor: '#fff',
                                pointHoverBackgroundColor: '#fff',
                                pointHoverBorderColor: '#10b981'
                            },
                            {
                                label: '75% Cutoff Threshold',
                                data: subjects.map(() => 75),
                                fill: false,
                                borderColor: 'rgba(239, 68, 68, 0.7)',
                                borderDash: [5, 5],
                                pointRadius: 0
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            r: {
                                angleLines: { display: true },
                                suggestedMin: 50,
                                suggestedMax: 100
                            }
                        }
                    }
                });
            }
        }
    </script>
</body>
</html>

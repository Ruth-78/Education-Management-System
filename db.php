<?php
// db.php - Database connection with robust error handling, init_db integration, and schema migration

mysqli_report(MYSQLI_REPORT_OFF);

$conn = null;
$db_error = "";
try {
    $conn = @new mysqli("localhost", "root", "", "education_db", 3306);
    if (!$conn || $conn->connect_error) {
        $err1 = $conn ? $conn->connect_error : "Connection failed";
        $conn2 = @new mysqli("127.0.0.1", "root", "", "education_db", 3306);
        if ($conn2 && !$conn2->connect_error) {
            $conn = $conn2;
        } else {
            $db_error = $err1;
        }
    }
    if ($conn && $conn->connect_error) {
        $tempConn = @new mysqli("localhost", "root", "");
        if (!$tempConn || $tempConn->connect_error) {
            $tempConn = @new mysqli("127.0.0.1", "root", "");
        }
        if ($tempConn && !$tempConn->connect_error) {
            $tempConn->query("CREATE DATABASE IF NOT EXISTS `education_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $tempConn->close();
            $conn = @new mysqli("localhost", "root", "", "education_db", 3306);
            $db_error = ($conn && $conn->connect_error) ? $conn->connect_error : "";
        }
    }

    if ($conn instanceof mysqli && !$conn->connect_error) {
        $conn->set_charset("utf8mb4");
        $db_error = "";
        if (file_exists(__DIR__ . "/init_db.php")) {
            include_once __DIR__ . "/init_db.php";
        }
        ensureAuthAndDynamicSchema($conn);
    } else {
        $conn = false;
    }
} catch (Throwable $e) {
    $db_error = $e->getMessage();
    $conn = false;
}

/**
 * Ensure user signup, password reset columns (admin & users), and notices/courses compatibility exist.
 */
function ensureAuthAndDynamicSchema(mysqli $conn): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    // 1. Admin table recovery columns
    $conn->query("CREATE TABLE IF NOT EXISTS `admin` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `username` VARCHAR(50) UNIQUE NOT NULL,
        `email` VARCHAR(100) UNIQUE NULL,
        `full_name` VARCHAR(100) NOT NULL DEFAULT 'Administrator',
        `password` VARCHAR(255) NOT NULL,
        `reset_token` VARCHAR(255) NULL,
        `reset_expires` DATETIME NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $adminCols = [];
    if ($res = $conn->query("SHOW COLUMNS FROM `admin`")) {
        while ($r = $res->fetch_assoc()) {
            $adminCols[$r["Field"]] = true;
        }
    }
    if (!isset($adminCols["email"])) {
        $conn->query("ALTER TABLE `admin` ADD COLUMN `email` VARCHAR(100) NULL AFTER `username`");
    }
    if (!isset($adminCols["full_name"])) {
        $conn->query("ALTER TABLE `admin` ADD COLUMN `full_name` VARCHAR(100) NOT NULL DEFAULT 'Administrator' AFTER `email`");
    }
    if (!isset($adminCols["reset_token"])) {
        $conn->query("ALTER TABLE `admin` ADD COLUMN `reset_token` VARCHAR(255) NULL AFTER `password`");
    }
    if (!isset($adminCols["reset_expires"])) {
        $conn->query("ALTER TABLE `admin` ADD COLUMN `reset_expires` DATETIME NULL AFTER `reset_token`");
    }

    // 2. Users table for User Signup & Login
    $conn->query("CREATE TABLE IF NOT EXISTS `users` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `full_name` VARCHAR(100) NOT NULL,
        `username` VARCHAR(50) UNIQUE NOT NULL,
        `email` VARCHAR(100) UNIQUE NOT NULL,
        `phone` VARCHAR(20) NULL,
        `role` ENUM('student', 'faculty', 'user') NOT NULL DEFAULT 'student',
        `course` VARCHAR(50) NULL,
        `department` VARCHAR(100) NULL,
        `password` VARCHAR(255) NOT NULL,
        `reset_token` VARCHAR(255) NULL,
        `reset_expires` DATETIME NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $userCols = [];
    if ($res = $conn->query("SHOW COLUMNS FROM `users`")) {
        while ($r = $res->fetch_assoc()) {
            $userCols[$r["Field"]] = true;
        }
    }
    if (!isset($userCols["department"])) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `department` VARCHAR(100) NULL AFTER `course`");
    }

    // 2b. Student leaves department & teacher scoping columns
    $leaveCols = [];
    if ($res = $conn->query("SHOW COLUMNS FROM `student_leaves`")) {
        while ($r = $res->fetch_assoc()) {
            $leaveCols[$r["Field"]] = true;
        }
    }
    if (!empty($leaveCols)) {
        if (!isset($leaveCols["course"])) {
            $conn->query("ALTER TABLE `student_leaves` ADD COLUMN `course` VARCHAR(50) NULL AFTER `student_id`");
        }
        if (!isset($leaveCols["department"])) {
            $conn->query("ALTER TABLE `student_leaves` ADD COLUMN `department` VARCHAR(100) NULL AFTER `course`");
        }
        if (!isset($leaveCols["faculty_name"])) {
            $conn->query("ALTER TABLE `student_leaves` ADD COLUMN `faculty_name` VARCHAR(100) NULL AFTER `subject_name`");
        }
        if (!isset($leaveCols["reviewed_by"])) {
            $conn->query("ALTER TABLE `student_leaves` ADD COLUMN `reviewed_by` VARCHAR(100) NULL AFTER `status`");
        }
        // Backfill missing course/department on existing student_leaves rows
        $conn->query("UPDATE `student_leaves` sl JOIN `students` s ON s.id = sl.student_id SET sl.course = s.course WHERE sl.course IS NULL OR sl.course = ''");
        $conn->query("UPDATE `student_leaves` sl LEFT JOIN `courses` c ON (c.course_code = sl.course OR c.code = sl.course) SET sl.department = COALESCE(NULLIF(c.department, ''), CASE WHEN sl.course IN ('MCA','BCA') THEN 'Department of Computer Applications' WHEN sl.course LIKE '%CS%' OR sl.course = 'BSc' THEN 'Department of Computer Science' WHEN sl.course LIKE '%IT%' OR sl.course = 'MSc' THEN 'Department of Information Technology' WHEN sl.course LIKE '%COM%' THEN 'Department of Commerce' ELSE 'General' END) WHERE sl.department IS NULL OR sl.department = ''");
    }

    // 2c. Department-scoped teacher notifications for student leave applications
    $conn->query("CREATE TABLE IF NOT EXISTS `leave_notifications` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `leave_id` INT NOT NULL,
        `student_id` INT NOT NULL,
        `student_name` VARCHAR(100) NOT NULL,
        `course` VARCHAR(50) NULL,
        `department` VARCHAR(100) NOT NULL,
        `target_faculty` VARCHAR(100) NULL,
        `leave_type` VARCHAR(50) NOT NULL,
        `subject_name` VARCHAR(100) NOT NULL,
        `message` VARCHAR(255) NOT NULL,
        `is_read` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 2e. Daily class notes / topics covered (for absent students to access directly)
    $conn->query("CREATE TABLE IF NOT EXISTS `daily_class_notes` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `course` VARCHAR(50) NOT NULL,
        `subject_code` VARCHAR(30) NULL,
        `subject_name` VARCHAR(120) NOT NULL,
        `class_date` DATE NOT NULL,
        `topic_title` VARCHAR(180) NOT NULL,
        `topics_covered` TEXT NOT NULL,
        `homework_or_action` TEXT NULL,
        `resource_url` VARCHAR(255) NULL,
        `faculty_name` VARCHAR(100) NULL,
        `posted_by` VARCHAR(80) NOT NULL DEFAULT 'Faculty',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 2f. Student catch-up tracker for absent-day notes streak
    $conn->query("CREATE TABLE IF NOT EXISTS `student_note_catchups` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `student_id` INT NOT NULL,
        `note_id` INT NOT NULL,
        `reviewed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uniq_student_note` (`student_id`, `note_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Seed sample daily class notes & matching attendance if empty
    $notesChk = @$conn->query("SELECT COUNT(*) AS cnt FROM `daily_class_notes`");
    if ($notesChk && (int)($notesChk->fetch_assoc()["cnt"] ?? 0) === 0) {
        $d1 = date("Y-m-d", strtotime("-4 days"));
        $d2 = date("Y-m-d", strtotime("-2 days"));
        $d3 = date("Y-m-d", strtotime("-1 days"));
        $today = date("Y-m-d");

        $seedNotes = [
            ["MCA", "MCA201", "Advanced Database Management Systems", $d1, "B+ Tree Indexing & Query Optimization", "Covered multi-level B+ tree insertion/deletion splits, clustered vs non-clustered indexes, and cost-based query execution plans using EXPLAIN.", "Solve Practice Sheet #4 (Indexing & Join Costing) before next lab.", "https://dev.mysql.com/doc/refman/8.0/en/optimization-indexes.html", "Dr. S. Ramesh", "Dr. S. Ramesh"],
            ["MCA", "MCA203", "Cloud Computing Architecture", $d2, "Kubernetes Pods, Services & Auto-Scaling", "Explained container orchestration architecture, ClusterIP vs LoadBalancer services, Horizontal Pod Autoscaler (HPA), and YAML deployment manifests.", "Review sample deployment.yaml and deploy 2 replicas on Minikube.", "https://kubernetes.io/docs/concepts/workloads/pods/", "Prof. M. Vijay", "Prof. M. Vijay"],
            ["MCA", "MCA204", "Machine Learning & Artificial Intelligence", $d3, "Gradient Descent & Regularization (L1/L2)", "Derived batch vs stochastic gradient descent, bias-variance tradeoff, Ridge (L2) and Lasso (L1) regularization penalties on linear regression.", "Run regularization notebook on housing dataset and note RMSE changes.", "", "Dr. K. Anitha", "Dr. K. Anitha"],
            ["MCA", "MCA202", "Full-Stack Web Development & PHP", $today, "Prepared Statements, CSRF & Form Validation", "Implemented server-side and client-side form validation patterns, parameterized mysqli prepared statements, and session security.", "Add field-level validation to your project module.", "", "Mrs. Priya Sundar", "Mrs. Priya Sundar"],
            ["BCA", "BCA403", "Computer Networks & Security", $d2, "IPv4 Subnetting, CIDR & Routing Tables", "Worked through VLSM subnetting exercises, CIDR notation (/24 to /28), default gateways, and longest-prefix matching in routers.", "Complete the 5 subnetting problems in Unit 3 workbook.", "", "Prof. M. Vijay", "Prof. M. Vijay"],
            ["BCA", "BCA401", "Data Structures & Algorithms using C++", $d1, "AVL Trees & Rotations (LL, RR, LR, RL)", "Demonstrated height-balanced BST properties, balance factor calculation, and step-by-step single/double rotations after node insertion.", "Implement insert() with RR and LR rotations in C++.", "", "Dr. K. Anitha", "Dr. K. Anitha"],
            ["BCA", "BCA402", "Operating Systems & Linux Internals", $d3, "CPU Scheduling & Deadlock Avoidance", "Compared Round Robin, SJF, and Priority scheduling turnaround times, followed by Banker's Algorithm safety sequence walkthrough.", "Trace Banker's Algorithm for 5 processes in lab manual.", "", "Mrs. Priya Sundar", "Mrs. Priya Sundar"],
        ];

        $nIns = $conn->prepare("INSERT INTO `daily_class_notes` (course, subject_code, subject_name, class_date, topic_title, topics_covered, homework_or_action, resource_url, faculty_name, posted_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($nIns) {
            foreach ($seedNotes as $sn) {
                $nIns->bind_param("ssssssssss", $sn[0], $sn[1], $sn[2], $sn[3], $sn[4], $sn[5], $sn[6], $sn[7], $sn[8], $sn[9]);
                $nIns->execute();
            }
            $nIns->close();
        }

        // Seed sample attendance rows only if attendance table is currently empty
        $attEmptyChk = @$conn->query("SELECT COUNT(*) AS cnt FROM `attendance`");
        if ($attEmptyChk && (int)($attEmptyChk->fetch_assoc()["cnt"] ?? 0) === 0) {
            $seedAtt = [
                [1, "MCA", $d1, "Absent", "Missed morning DBMS lecture"],
                [1, "MCA", $d2, "Present", ""],
                [1, "MCA", $d3, "Absent", "Attended hackathon prep"],
                [1, "MCA", $today, "Present", ""],
                [2, "MCA", $d1, "Present", ""],
                [2, "MCA", $d2, "Absent", "Medical leave"],
                [2, "MCA", $d3, "Present", ""],
                [3, "BCA", $d1, "Absent", "Family function"],
                [3, "BCA", $d2, "Present", ""],
                [4, "BCA", $d2, "Absent", "Absent during Computer Networks"],
                [4, "BCA", $d3, "Absent", "Missed OS lecture"],
            ];
            $aIns = $conn->prepare("INSERT INTO `attendance` (student_id, course, attendance_date, status, remarks) VALUES (?, ?, ?, ?, ?)");
            if ($aIns) {
                foreach ($seedAtt as $sa) {
                    $aIns->bind_param("issss", $sa[0], $sa[1], $sa[2], $sa[3], $sa[4]);
                    $aIns->execute();
                }
                $aIns->close();
            }
        }
    }

    // 2g. Faculty Assignments, Submissions & Course Materials
    $conn->query("CREATE TABLE IF NOT EXISTS `assignments` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `course` VARCHAR(50) NOT NULL,
        `department` VARCHAR(100) NULL,
        `subject_code` VARCHAR(30) NULL,
        `subject_name` VARCHAR(120) NOT NULL DEFAULT 'General',
        `title` VARCHAR(160) NOT NULL,
        `description` TEXT NOT NULL,
        `due_date` DATE NULL,
        `max_marks` INT NOT NULL DEFAULT 20,
        `resource_url` VARCHAR(255) NULL,
        `faculty_name` VARCHAR(100) NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $asgCols = [];
    if ($res = @$conn->query("SHOW COLUMNS FROM `assignments`")) {
        while ($r = $res->fetch_assoc()) {
            $asgCols[$r["Field"]] = true;
        }
    }
    if (!isset($asgCols["department"])) {
        $conn->query("ALTER TABLE `assignments` ADD COLUMN `department` VARCHAR(100) NULL AFTER `course`");
    }
    if (!isset($asgCols["subject_code"])) {
        $conn->query("ALTER TABLE `assignments` ADD COLUMN `subject_code` VARCHAR(30) NULL AFTER `department`");
    }
    if (!isset($asgCols["subject_name"])) {
        $conn->query("ALTER TABLE `assignments` ADD COLUMN `subject_name` VARCHAR(120) NOT NULL DEFAULT 'General' AFTER `subject_code`");
    }
    if (!isset($asgCols["max_marks"])) {
        $conn->query("ALTER TABLE `assignments` ADD COLUMN `max_marks` INT NOT NULL DEFAULT 20 AFTER `due_date`");
    }
    if (!isset($asgCols["faculty_name"])) {
        $conn->query("ALTER TABLE `assignments` ADD COLUMN `faculty_name` VARCHAR(100) NULL AFTER `resource_url`");
    }
    if (isset($asgCols["created_by"])) {
        $conn->query("ALTER TABLE `assignments` MODIFY COLUMN `created_by` VARCHAR(50) NULL DEFAULT 'Faculty'");
    }

    $conn->query("CREATE TABLE IF NOT EXISTS `assignment_submissions` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `assignment_id` INT NOT NULL,
        `student_id` INT NOT NULL DEFAULT 0,
        `student_name` VARCHAR(100) NOT NULL,
        `submission_note` TEXT NULL,
        `submission_link` VARCHAR(255) NULL,
        `marks_awarded` DECIMAL(5,2) NULL,
        `status` ENUM('Submitted', 'Reviewed') NOT NULL DEFAULT 'Submitted',
        `submitted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uniq_assignment_student` (`assignment_id`, `student_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $subCols = [];
    if ($res = @$conn->query("SHOW COLUMNS FROM `assignment_submissions`")) {
        while ($r = $res->fetch_assoc()) {
            $subCols[$r["Field"]] = true;
        }
    }
    if (!isset($subCols["student_id"])) {
        $conn->query("ALTER TABLE `assignment_submissions` ADD COLUMN `student_id` INT NOT NULL DEFAULT 0 AFTER `assignment_id`");
        if (isset($subCols["user_id"])) {
            $conn->query("UPDATE `assignment_submissions` SET `student_id` = `user_id` WHERE `student_id` = 0");
        }
    }
    if (!isset($subCols["marks_awarded"])) {
        $conn->query("ALTER TABLE `assignment_submissions` ADD COLUMN `marks_awarded` DECIMAL(5,2) NULL AFTER `submission_link`");
    }
    if (isset($subCols["user_id"])) {
        $conn->query("ALTER TABLE `assignment_submissions` MODIFY COLUMN `user_id` INT NULL DEFAULT NULL");
    }
    $subIdx = @$conn->query("SHOW INDEX FROM `assignment_submissions` WHERE Key_name = 'uniq_assignment_student'");
    if ($subIdx && $subIdx->num_rows === 0) {
        @$conn->query("ALTER TABLE `assignment_submissions` ADD UNIQUE KEY `uniq_assignment_student` (`assignment_id`, `student_id`)");
    }

    $conn->query("CREATE TABLE IF NOT EXISTS `course_materials` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `course` VARCHAR(50) NOT NULL,
        `department` VARCHAR(100) NULL,
        `subject_code` VARCHAR(30) NULL,
        `subject_name` VARCHAR(120) NOT NULL,
        `material_type` VARCHAR(50) NOT NULL DEFAULT 'Lecture Slides',
        `title` VARCHAR(160) NOT NULL,
        `description` TEXT NULL,
        `resource_url` VARCHAR(255) NULL,
        `faculty_name` VARCHAR(100) NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $matCols = [];
    if ($res = @$conn->query("SHOW COLUMNS FROM `course_materials`")) {
        while ($r = $res->fetch_assoc()) {
            $matCols[$r["Field"]] = true;
        }
    }
    if (!empty($matCols)) {
        if (!isset($matCols["department"])) $conn->query("ALTER TABLE `course_materials` ADD COLUMN `department` VARCHAR(100) NULL AFTER `course`");
        if (!isset($matCols["subject_code"])) $conn->query("ALTER TABLE `course_materials` ADD COLUMN `subject_code` VARCHAR(30) NULL AFTER `department`");
        if (!isset($matCols["subject_name"])) $conn->query("ALTER TABLE `course_materials` ADD COLUMN `subject_name` VARCHAR(120) NOT NULL DEFAULT 'General' AFTER `subject_code`");
        if (!isset($matCols["material_type"])) $conn->query("ALTER TABLE `course_materials` ADD COLUMN `material_type` VARCHAR(50) NOT NULL DEFAULT 'Lecture Slides' AFTER `subject_name`");
        if (!isset($matCols["faculty_name"])) $conn->query("ALTER TABLE `course_materials` ADD COLUMN `faculty_name` VARCHAR(100) NULL AFTER `resource_url`");
    }

    $asgChk = @$conn->query("SELECT COUNT(*) AS cnt FROM `assignments`");
    if ($asgChk && (int)($asgChk->fetch_assoc()["cnt"] ?? 0) === 0) {
        $due1 = date("Y-m-d", strtotime("+5 days"));
        $due2 = date("Y-m-d", strtotime("+9 days"));
        $seedAsg = [
            ["MCA", "Department of Computer Applications", "MCA201", "Advanced Database Management Systems", "B+ Tree Indexing & Query Execution Plan Lab", "Create composite indexes on a 10,000-row orders table, capture EXPLAIN ANALYZE output before and after indexing, and submit a brief report.", $due1, 20, "", "Dr. S. Ramesh"],
            ["MCA", "Department of Computer Applications", "MCA202", "Full-Stack Web Development & PHP", "Secure Authentication & Validation Mini-Module", "Build a PHP + MySQL module with prepared statements, section-based validation, and role-scoped access control.", $due2, 20, "", "Mrs. Priya Sundar"],
            ["BCA", "Department of Computer Applications", "BCA401", "Data Structures & Algorithms using C++", "AVL Tree Rotations & Traversal Implementation", "Implement AVL tree insertion with LL, RR, LR, and RL balancing rotations and print pre-order/in-order traversals.", $due1, 20, "", "Dr. K. Anitha"],
        ];
        $aStmt = $conn->prepare("INSERT INTO `assignments` (course, department, subject_code, subject_name, title, description, due_date, max_marks, resource_url, faculty_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($aStmt) {
            foreach ($seedAsg as $sa) {
                $aStmt->bind_param("sssssssiss", $sa[0], $sa[1], $sa[2], $sa[3], $sa[4], $sa[5], $sa[6], $sa[7], $sa[8], $sa[9]);
                $aStmt->execute();
            }
            $aStmt->close();
        }
    }

    $matChk = @$conn->query("SELECT COUNT(*) AS cnt FROM `course_materials`");
    if ($matChk && (int)($matChk->fetch_assoc()["cnt"] ?? 0) === 0) {
        $seedMat = [
            ["MCA", "Department of Computer Applications", "MCA201", "Advanced Database Management Systems", "Lecture Slides", "Unit 3: Query Optimization & B+ Trees Deck", "Complete lecture slides covering cost estimation, join algorithms, and multi-level indexing.", "https://dev.mysql.com/doc/refman/8.0/en/optimization.html", "Dr. S. Ramesh"],
            ["MCA", "Department of Computer Applications", "MCA202", "Full-Stack Web Development & PHP", "Lab Manual", "PHP 8 & MySQLi Security Lab Manual", "Step-by-step lab exercises covering prepared statements, password_hash, and session handling.", "https://www.php.net/manual/en/mysqli.quickstart.prepared-statements.php", "Mrs. Priya Sundar"],
            ["BCA", "Department of Computer Applications", "BCA401", "Data Structures & Algorithms using C++", "Reference Notes", "Balanced Trees & Graph Algorithms Handbook", "Concise revision notes with complexity tables and dry-run examples.", "", "Dr. K. Anitha"],
        ];
        $mStmt = $conn->prepare("INSERT INTO `course_materials` (course, department, subject_code, subject_name, material_type, title, description, resource_url, faculty_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($mStmt) {
            foreach ($seedMat as $sm) {
                $mStmt->bind_param("sssssssss", $sm[0], $sm[1], $sm[2], $sm[3], $sm[4], $sm[5], $sm[6], $sm[7], $sm[8]);
                $mStmt->execute();
            }
            $mStmt->close();
        }
    }

    // 2h. Daily Student Study Streaks (flexible weekly goal, grace freeze shield, focus minutes)
    $conn->query("CREATE TABLE IF NOT EXISTS `student_study_streaks` (
        `student_id` INT PRIMARY KEY,
        `current_streak` INT NOT NULL DEFAULT 0,
        `longest_streak` INT NOT NULL DEFAULT 0,
        `total_checkins` INT NOT NULL DEFAULT 0,
        `weekly_goal` INT NOT NULL DEFAULT 5,
        `freeze_tokens` INT NOT NULL DEFAULT 1,
        `focus_minutes` INT NOT NULL DEFAULT 0,
        `last_checkin_date` DATE NULL,
        `last_freeze_date` DATE NULL,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $ssCols = [];
    if ($res = @$conn->query("SHOW COLUMNS FROM `student_study_streaks`")) {
        while ($r = $res->fetch_assoc()) {
            $ssCols[$r["Field"]] = true;
        }
    }
    if (!isset($ssCols["weekly_goal"])) $conn->query("ALTER TABLE `student_study_streaks` ADD COLUMN `weekly_goal` INT NOT NULL DEFAULT 5 AFTER `total_checkins`");
    if (!isset($ssCols["freeze_tokens"])) $conn->query("ALTER TABLE `student_study_streaks` ADD COLUMN `freeze_tokens` INT NOT NULL DEFAULT 1 AFTER `weekly_goal`");
    if (!isset($ssCols["focus_minutes"])) $conn->query("ALTER TABLE `student_study_streaks` ADD COLUMN `focus_minutes` INT NOT NULL DEFAULT 0 AFTER `freeze_tokens`");
    if (!isset($ssCols["last_freeze_date"])) $conn->query("ALTER TABLE `student_study_streaks` ADD COLUMN `last_freeze_date` DATE NULL AFTER `last_checkin_date`");

    $conn->query("CREATE TABLE IF NOT EXISTS `student_study_logs` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `student_id` INT NOT NULL,
        `study_date` DATE NOT NULL,
        `subject_name` VARCHAR(120) NOT NULL DEFAULT 'General Revision',
        `activity_type` VARCHAR(60) NOT NULL DEFAULT 'Notes Revision',
        `minutes_spent` INT NOT NULL DEFAULT 30,
        `notes` VARCHAR(255) NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS `student_tasks` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `student_id` INT NOT NULL,
        `title` VARCHAR(160) NOT NULL,
        `category` VARCHAR(60) NOT NULL DEFAULT 'Study',
        `priority` ENUM('Low','Medium','High') NOT NULL DEFAULT 'Medium',
        `due_date` DATE NULL,
        `is_completed` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX `idx_student_task_status` (`student_id`, `is_completed`, `due_date`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS `student_material_reads` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `student_id` INT NOT NULL,
        `material_id` INT NOT NULL,
        `read_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uniq_stu_mat` (`student_id`, `material_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 2i. Perfect-Day challenge: study + reading + planner/task completion in one day
    $conn->query("CREATE TABLE IF NOT EXISTS `student_perfect_day_activities` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `student_id` INT NOT NULL,
        `activity_date` DATE NOT NULL,
        `activity_type` ENUM('study','reading','task') NOT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uniq_perfect_day_activity` (`student_id`, `activity_date`, `activity_type`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $ssChk = @$conn->query("SELECT COUNT(*) AS cnt FROM `student_study_streaks`");
    if ($ssChk && (int)($ssChk->fetch_assoc()["cnt"] ?? 0) === 0) {
        $yesterday = date("Y-m-d", strtotime("-1 days"));
        $conn->query("INSERT IGNORE INTO `student_study_streaks` (`student_id`, `current_streak`, `longest_streak`, `total_checkins`, `weekly_goal`, `freeze_tokens`, `focus_minutes`, `last_checkin_date`) VALUES
            (1, 5, 12, 18, 5, 1, 540, '{$yesterday}'),
            (2, 9, 14, 24, 5, 1, 720, '{$yesterday}'),
            (3, 3, 7, 11, 5, 1, 330, '{$yesterday}'),
            (4, 2, 5, 8, 5, 1, 240, '{$yesterday}')");
    }

    $slChk = @$conn->query("SELECT COUNT(*) AS cnt FROM `student_study_logs`");
    if ($slChk && (int)($slChk->fetch_assoc()["cnt"] ?? 0) === 0) {
        $d1 = date("Y-m-d", strtotime("-2 days"));
        $d2 = date("Y-m-d", strtotime("-1 days"));
        $conn->query("INSERT INTO `student_study_logs` (`student_id`, `study_date`, `subject_name`, `activity_type`, `minutes_spent`, `notes`) VALUES
            (1, '{$d1}', 'Advanced Database Management Systems', 'Notes Revision', 45, 'Reviewed B+ tree splits and indexing'),
            (1, '{$d2}', 'Full-Stack Web Development & PHP', 'Lab Coding', 60, 'Built prepared statement validation module'),
            (2, '{$d1}', 'Machine Learning & Artificial Intelligence', 'Exam Prep', 50, 'Practiced gradient descent & regularization'),
            (2, '{$d2}', 'Cloud Computing Architecture', 'Notes Revision', 40, 'Kubernetes pods & HPA revision')");
    }

    // 2i. Semester Exam Course Registrations per student
    $conn->query("CREATE TABLE IF NOT EXISTS `semester_exam_registrations` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `student_id` INT NOT NULL,
        `course` VARCHAR(50) NOT NULL,
        `semester` VARCHAR(30) NOT NULL,
        `exam_session` VARCHAR(80) NOT NULL DEFAULT 'Nov/Dec 2026 End-Semester Examinations',
        `subject_code` VARCHAR(30) NOT NULL,
        `subject_name` VARCHAR(120) NOT NULL,
        `credits` INT NOT NULL DEFAULT 4,
        `exam_fee` DECIMAL(10,2) NOT NULL DEFAULT 250.00,
        `eligibility_status` VARCHAR(40) NOT NULL DEFAULT 'Eligible',
        `registration_status` ENUM('Registered', 'Hall Ticket Issued', 'Cancelled') NOT NULL DEFAULT 'Registered',
        `registered_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uniq_stu_sem_subj` (`student_id`, `semester`, `subject_code`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 2j. College Advertisements & Campus Highlights
    $conn->query("CREATE TABLE IF NOT EXISTS `college_advertisements` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `title` VARCHAR(160) NOT NULL,
        `category` VARCHAR(60) NOT NULL DEFAULT 'Admissions',
        `badge_text` VARCHAR(40) NOT NULL DEFAULT 'FEATURED',
        `description` TEXT NOT NULL,
        `cta_label` VARCHAR(60) NOT NULL DEFAULT 'Learn More',
        `cta_url` VARCHAR(255) NULL,
        `theme_color` ENUM('blue', 'green', 'purple', 'amber') NOT NULL DEFAULT 'blue',
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $adChk = @$conn->query("SELECT COUNT(*) AS cnt FROM `college_advertisements`");
    if ($adChk && (int)($adChk->fetch_assoc()["cnt"] ?? 0) === 0) {
        $seedAds = [
            ["Admissions Open 2026–27 (MCA & BCA)", "Admissions", "APPLY NOW", "NAAC 'A++' accredited computing & management programs with 100% lab-driven curriculum and industry mentorship.", "Apply / Sign Up", "signup.php", "blue"],
            ["Annual Campus Placement Drive 2026", "Placements", "95% PLACED", "Top software, cloud, and AI recruiters visiting campus this semester. Update your grades and exam registration early.", "Explore Placement Drive", "campus_opportunities.php?section=placements", "green"],
            ["National AI & Full-Stack Hackathon", "Tech Fest", "PRIZES ₹50K", "48-hour coding sprint hosted by Department of Computer Applications. Register teams and build real-world apps.", "Register for Hackathon", "campus_opportunities.php?section=techfest", "purple"],
            ["Merit & Need-Based Scholarships", "Scholarship", "UP TO 100%", "Students maintaining ≥ 85% attendance and ≥ 8.5 CGPA qualify for institutional merit fee waivers.", "Check Fee Balance", "student_dashboard.php?tab=tab-fees", "amber"],
        ];
        $adStmt = $conn->prepare("INSERT INTO `college_advertisements` (title, category, badge_text, description, cta_label, cta_url, theme_color) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if ($adStmt) {
            foreach ($seedAds as $ad) {
                $adStmt->bind_param("sssssss", $ad[0], $ad[1], $ad[2], $ad[3], $ad[4], $ad[5], $ad[6]);
                $adStmt->execute();
            }
            $adStmt->close();
        }
    } else {
        // Ensure default Placement Drive and Hackathon ads point to their respective dedicated sections
        @$conn->query("UPDATE `college_advertisements` SET `cta_label` = 'Explore Placement Drive', `cta_url` = 'campus_opportunities.php?section=placements' WHERE (`category` = 'Placements' OR `title` LIKE '%Placement Drive%') AND (`cta_url` = 'student_dashboard.php' OR `cta_url` IS NULL OR `cta_url` = '')");
        @$conn->query("UPDATE `college_advertisements` SET `cta_label` = 'Register for Hackathon', `cta_url` = 'campus_opportunities.php?section=techfest' WHERE (`category` = 'Tech Fest' OR `title` LIKE '%Hackathon%') AND (`cta_url` = 'student_dashboard.php?tab=tab-streaks' OR `cta_url` IS NULL OR `cta_url` = '')");
    }

    // 2k. Registrations for Campus Opportunities (Tech Fest / Hackathon & Placements)
    $conn->query("CREATE TABLE IF NOT EXISTS `campus_opportunity_registrations` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `student_id` INT NOT NULL,
        `opportunity_type` ENUM('techfest', 'placements') NOT NULL,
        `opportunity_name` VARCHAR(160) NOT NULL,
        `team_or_role` VARCHAR(120) NULL,
        `contact_phone` VARCHAR(25) NULL,
        `skills` VARCHAR(255) NULL,
        `preferred_location` VARCHAR(100) NULL,
        `portfolio_or_resume` VARCHAR(255) NULL,
        `notes` TEXT NULL,
        `status` ENUM('Registered', 'Applied', 'Shortlisted') NOT NULL DEFAULT 'Registered',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uniq_stu_opp` (`student_id`, `opportunity_type`, `opportunity_name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $oppExtraCols = [
        "contact_phone"      => "VARCHAR(25) NULL AFTER `team_or_role`",
        "skills"             => "VARCHAR(255) NULL AFTER `contact_phone`",
        "preferred_location" => "VARCHAR(100) NULL AFTER `skills`",
    ];
    foreach ($oppExtraCols as $cName => $cDef) {
        $chkOppCol = @$conn->query("SHOW COLUMNS FROM `campus_opportunity_registrations` LIKE '{$cName}'");
        if ($chkOppCol && $chkOppCol->num_rows === 0) {
            @$conn->query("ALTER TABLE `campus_opportunity_registrations` ADD COLUMN `{$cName}` {$cDef}");
        }
    }

    // 2d. Ensure every faculty record has a synced portal account in users (role = 'faculty')
    if ($fRes = @$conn->query("SELECT faculty_id, name, email, phone, department FROM faculty")) {
        $defHash = password_hash("faculty123", PASSWORD_DEFAULT);
        while ($fRow = $fRes->fetch_assoc()) {
            $fEmail = trim($fRow["email"] ?? "");
            if ($fEmail === "") continue;
            $fUser = strtolower(preg_replace('/[^A-Za-z0-9_]/', '_', trim($fRow["faculty_id"] ?: ("fac_" . $fEmail))));
            $fRole = "faculty";
            $chkU = $conn->prepare("SELECT id FROM users WHERE email = ? OR username = ? LIMIT 1");
            if ($chkU) {
                $chkU->bind_param("ss", $fEmail, $fUser);
                $chkU->execute();
                $existsU = $chkU->get_result()->num_rows > 0;
                $chkU->close();
                if (!$existsU) {
                    $insU = $conn->prepare("INSERT IGNORE INTO users (full_name, username, email, phone, role, department, password) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    if ($insU) {
                        $insU->bind_param("sssssss", $fRow["name"], $fUser, $fEmail, $fRow["phone"], $fRole, $fRow["department"], $defHash);
                        $insU->execute();
                        $insU->close();
                    }
                }
            }
        }
    }

    // 3. Notices table compatibility (category + audience)
    $noticeCols = [];
    if ($res = $conn->query("SHOW COLUMNS FROM `notices`")) {
        while ($r = $res->fetch_assoc()) {
            $noticeCols[$r["Field"]] = true;
        }
    }
    if (!empty($noticeCols)) {
        if (!isset($noticeCols["category"])) {
            $conn->query("ALTER TABLE `notices` ADD COLUMN `category` VARCHAR(50) NOT NULL DEFAULT 'General' AFTER `content`");
        }
        if (isset($noticeCols["audience"])) {
            $conn->query("ALTER TABLE `notices` MODIFY COLUMN `audience` VARCHAR(30) NOT NULL DEFAULT 'All'");
        }
    }

    // 4. Courses compatibility
    $courseCols = [];
    if ($res = $conn->query("SHOW COLUMNS FROM `courses`")) {
        while ($r = $res->fetch_assoc()) {
            $courseCols[$r["Field"]] = true;
        }
    }
    if (!empty($courseCols) && isset($courseCols["course_code"])) {
        if (!isset($courseCols["code"])) {
            $conn->query("ALTER TABLE `courses` ADD COLUMN `code` VARCHAR(20) NULL");
        }
        $conn->query("UPDATE `courses` SET `code` = `course_code` WHERE (`code` IS NULL OR `code` = '') AND `course_code` IS NOT NULL");
        if (!isset($courseCols["name"])) {
            $conn->query("ALTER TABLE `courses` ADD COLUMN `name` VARCHAR(100) NULL");
        }
        $conn->query("UPDATE `courses` SET `name` = `course_name` WHERE (`name` IS NULL OR `name` = '') AND `course_name` IS NOT NULL");
    }
}

function getCourseOptions($conn): array {
    $courses = [];
    if ($conn instanceof mysqli && !$conn->connect_error) {
        try {
            $res = @$conn->query("SELECT COALESCE(NULLIF(course_code, ''), code) AS code, COALESCE(NULLIF(course_name, ''), name) AS name, department FROM courses ORDER BY code ASC");
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    if (!empty($row["code"])) {
                        $courses[] = $row;
                    }
                }
            }
        } catch (Throwable $e) {
            $courses = [];
        }
    }
    if (empty($courses)) {
        foreach (["MCA", "BCA", "BSc", "MSc", "BCom"] as $c) {
            $courses[] = ["code" => $c, "name" => $c, "department" => "General"];
        }
    }
    return $courses;
}

function getDepartmentOptions($conn): array {
    $depts = [];
    if ($conn instanceof mysqli && !$conn->connect_error) {
        try {
            $res = @$conn->query("SELECT dept_code, dept_name FROM departments ORDER BY dept_name ASC");
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $depts[] = $row;
                }
            }
        } catch (Throwable $e) {
            $depts = [];
        }
    }
    if (empty($depts)) {
        $depts = [
            ["dept_code" => "MCA", "dept_name" => "Department of Computer Applications"],
            ["dept_code" => "CS", "dept_name" => "Department of Computer Science"],
            ["dept_code" => "IT", "dept_name" => "Department of Information Technology"],
            ["dept_code" => "COMM", "dept_name" => "Department of Commerce"],
        ];
    }
    return $depts;
}

function resolveDepartmentForCourse($conn, string $course): string {
    $course = trim($course);
    if ($course !== "" && $conn instanceof mysqli && !$conn->connect_error) {
        $stmt = $conn->prepare("SELECT department FROM courses WHERE course_code = ? OR code = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("ss", $course, $course);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row && !empty($row["department"])) {
                return $row["department"];
            }
        }
    }
    $upper = strtoupper($course);
    if (in_array($upper, ["MCA", "BCA"], true)) {
        return "Department of Computer Applications";
    }
    if (strpos($upper, "CS") !== false || $upper === "BSC") {
        return "Department of Computer Science";
    }
    if (strpos($upper, "IT") !== false || $upper === "MSC") {
        return "Department of Information Technology";
    }
    if (strpos($upper, "COM") !== false) {
        return "Department of Commerce";
    }
    return "General";
}

function syncFacultyPortalAccount($conn, string $facultyId, string $name, string $email, string $phone, string $department, string $plainPassword = "faculty123"): void {
    if (!($conn instanceof mysqli) || $conn->connect_error || trim($email) === "") {
        return;
    }
    $uname = strtolower(preg_replace('/[^A-Za-z0-9_]/', '_', trim($facultyId ?: $email)));
    $chk = $conn->prepare("SELECT id FROM users WHERE email = ? OR username = ? LIMIT 1");
    if ($chk) {
        $chk->bind_param("ss", $email, $uname);
        $chk->execute();
        $row = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($row) {
            $upd = $conn->prepare("UPDATE users SET full_name = ?, phone = ?, role = 'faculty', department = ? WHERE id = ?");
            if ($upd) {
                $upd->bind_param("sssi", $name, $phone, $department, $row["id"]);
                $upd->execute();
                $upd->close();
            }
        } else {
            $hash = password_hash($plainPassword !== "" ? $plainPassword : "faculty123", PASSWORD_DEFAULT);
            $role = "faculty";
            $ins = $conn->prepare("INSERT IGNORE INTO users (full_name, username, email, phone, role, department, password) VALUES (?, ?, ?, ?, ?, ?, ?)");
            if ($ins) {
                $ins->bind_param("sssssss", $name, $uname, $email, $phone, $role, $department, $hash);
                $ins->execute();
                $ins->close();
            }
        }
    }
}

function getDepartmentInfo($conn, string $department): ?array {
    if (!($conn instanceof mysqli) || $conn->connect_error || trim($department) === "") {
        return null;
    }
    $stmt = $conn->prepare("SELECT * FROM departments WHERE dept_name = ? OR dept_code = ? LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param("ss", $department, $department);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function getDepartmentFaculty($conn, string $department): array {
    $list = [];
    if (!($conn instanceof mysqli) || $conn->connect_error || trim($department) === "") {
        return $list;
    }
    $stmt = $conn->prepare("SELECT id, faculty_id, name, email, phone, designation, qualification, department FROM faculty WHERE department = ? ORDER BY name ASC");
    if ($stmt) {
        $stmt->bind_param("s", $department);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $list[] = $r;
        }
        $stmt->close();
    }
    return $list;
}

function computeUniversityGrade(float $score): array {
    if ($score >= 90) return ["grade" => "O",  "points" => 10, "result" => "Pass"];
    if ($score >= 80) return ["grade" => "A+", "points" => 9,  "result" => "Pass"];
    if ($score >= 70) return ["grade" => "A",  "points" => 8,  "result" => "Pass"];
    if ($score >= 60) return ["grade" => "B+", "points" => 7,  "result" => "Pass"];
    if ($score >= 55) return ["grade" => "B",  "points" => 6,  "result" => "Pass"];
    if ($score >= 50) return ["grade" => "C",  "points" => 5,  "result" => "Pass"];
    return ["grade" => "RA", "points" => 0, "result" => "Fail"];
}
?>

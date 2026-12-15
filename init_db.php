<?php
// init_db.php - Automatically ensures all required tables and sample seed data exist

if (!isset($conn) || !($conn instanceof mysqli)) {
    return;
}

// Fast check: if faculty table exists, schema is already initialized
$check = $conn->query("SHOW TABLES LIKE 'faculty'");
if ($check && $check->num_rows > 0) {
    $studentsTable = $conn->query("SHOW TABLES LIKE 'students'");
    if ($studentsTable && $studentsTable->num_rows > 0) {
        $rollNoColumn = $conn->query("SHOW COLUMNS FROM `students` LIKE 'roll_no'");
        if ($rollNoColumn && $rollNoColumn->num_rows === 0) {
            $conn->query("ALTER TABLE `students` ADD COLUMN `roll_no` VARCHAR(50) NULL AFTER `id`");
        }
    }
    $conn->query("CREATE TABLE IF NOT EXISTS `student_accounts` (
        `student_id` INT PRIMARY KEY,
        `password_hash` VARCHAR(255) NOT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS `subject_attendance` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `student_id` INT NOT NULL,
        `course` VARCHAR(50) NOT NULL,
        `semester` VARCHAR(20) NOT NULL DEFAULT 'Semester 2',
        `subject_code` VARCHAR(20) NOT NULL,
        `subject_name` VARCHAR(100) NOT NULL,
        `faculty_name` VARCHAR(100) DEFAULT '',
        `classes_conducted` INT DEFAULT 40,
        `classes_attended` INT DEFAULT 35,
        `classes_absent` INT DEFAULT 5,
        `classes_od` INT DEFAULT 0,
        `percentage` DECIMAL(5,2) DEFAULT 87.50,
        `status` ENUM('Safe', 'Normal', 'Shortage') DEFAULT 'Safe',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS `subject_marks` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `student_id` INT NOT NULL,
        `course` VARCHAR(50) NOT NULL,
        `semester` VARCHAR(20) NOT NULL DEFAULT 'Semester 2',
        `subject_code` VARCHAR(20) NOT NULL,
        `subject_name` VARCHAR(100) NOT NULL,
        `faculty_name` VARCHAR(100) DEFAULT '',
        `credits` INT DEFAULT 4,
        `ia1_marks` DECIMAL(5,2) DEFAULT 22,
        `ia1_max` DECIMAL(5,2) DEFAULT 25,
        `ia2_marks` DECIMAL(5,2) DEFAULT 23,
        `ia2_max` DECIMAL(5,2) DEFAULT 25,
        `assignment_marks` DECIMAL(5,2) DEFAULT 18,
        `assignment_max` DECIMAL(5,2) DEFAULT 20,
        `model_marks` DECIMAL(5,2) DEFAULT 27,
        `model_max` DECIMAL(5,2) DEFAULT 30,
        `final_marks` DECIMAL(5,2) DEFAULT 88,
        `final_max` DECIMAL(5,2) DEFAULT 100,
        `total_obtained` DECIMAL(5,2) DEFAULT 88,
        `total_max` DECIMAL(5,2) DEFAULT 100,
        `grade` VARCHAR(5) DEFAULT 'A+',
        `grade_point` INT DEFAULT 9,
        `result` ENUM('Pass', 'Fail', 'Absent') DEFAULT 'Pass',
        `remarks` VARCHAR(255) DEFAULT 'Good Performance',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS `student_leaves` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `student_id` INT NOT NULL,
        `leave_type` VARCHAR(50) NOT NULL,
        `subject_name` VARCHAR(100) NOT NULL,
        `from_date` DATE NOT NULL,
        `to_date` DATE NOT NULL,
        `reason` TEXT NOT NULL,
        `status` ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Approved',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    // Populate default student credentials
    $stuAccCheck = $conn->query("SELECT id FROM `students`");
    if ($stuAccCheck && $stuAccCheck->num_rows > 0) {
        $defHash = password_hash("student123", PASSWORD_DEFAULT);
        while ($stRow = $stuAccCheck->fetch_assoc()) {
            $sId = (int)$stRow["id"];
            $conn->query("INSERT IGNORE INTO `student_accounts` (`student_id`, `password_hash`) VALUES ({$sId}, '{$defHash}')");
        }
    }

    // Seed Subject Attendance if empty
    $subAttCheck = $conn->query("SELECT id FROM `subject_attendance` LIMIT 1");
    if ($subAttCheck && $subAttCheck->num_rows === 0) {
        // Student 1 (Arun Kumar - MCA)
        $conn->query("INSERT INTO `subject_attendance` (`student_id`, `course`, `semester`, `subject_code`, `subject_name`, `faculty_name`, `classes_conducted`, `classes_attended`, `classes_absent`, `classes_od`, `percentage`, `status`) VALUES
            (1, 'MCA', 'Semester 2', 'MCA201', 'Advanced Database Management Systems', 'Dr. S. Ramesh', 42, 38, 3, 1, 90.48, 'Safe'),
            (1, 'MCA', 'Semester 2', 'MCA202', 'Full-Stack Web Development & PHP', 'Mrs. Priya Sundar', 44, 41, 2, 1, 93.18, 'Safe'),
            (1, 'MCA', 'Semester 2', 'MCA203', 'Cloud Computing Architecture', 'Prof. M. Vijay', 40, 34, 5, 1, 85.00, 'Safe'),
            (1, 'MCA', 'Semester 2', 'MCA204', 'Machine Learning & Artificial Intelligence', 'Dr. K. Anitha', 38, 33, 5, 0, 86.84, 'Safe'),
            (1, 'MCA', 'Semester 2', 'MCA205', 'Software Engineering & Agile Methodology', 'Dr. S. Ramesh', 36, 31, 4, 1, 86.11, 'Safe'),
            (1, 'MCA', 'Semester 2', 'MCA206', 'Advanced Web Technologies Laboratory', 'Mrs. Priya Sundar', 30, 29, 1, 0, 96.67, 'Safe'),
            (1, 'MCA', 'Semester 2', 'MCA207', 'Cloud & AI Practical Laboratory', 'Prof. M. Vijay', 28, 27, 1, 0, 96.43, 'Safe'),
            -- Student 2 (Deepika Raman - MCA)
            (2, 'MCA', 'Semester 2', 'MCA201', 'Advanced Database Management Systems', 'Dr. S. Ramesh', 42, 40, 1, 1, 95.24, 'Safe'),
            (2, 'MCA', 'Semester 2', 'MCA202', 'Full-Stack Web Development & PHP', 'Mrs. Priya Sundar', 44, 42, 2, 0, 95.45, 'Safe'),
            (2, 'MCA', 'Semester 2', 'MCA203', 'Cloud Computing Architecture', 'Prof. M. Vijay', 40, 36, 4, 0, 90.00, 'Safe'),
            (2, 'MCA', 'Semester 2', 'MCA204', 'Machine Learning & Artificial Intelligence', 'Dr. K. Anitha', 38, 35, 3, 0, 92.11, 'Safe'),
            (2, 'MCA', 'Semester 2', 'MCA205', 'Software Engineering & Agile Methodology', 'Dr. S. Ramesh', 36, 34, 2, 0, 94.44, 'Safe'),
            (2, 'MCA', 'Semester 2', 'MCA206', 'Advanced Web Technologies Laboratory', 'Mrs. Priya Sundar', 30, 30, 0, 0, 100.00, 'Safe'),
            (2, 'MCA', 'Semester 2', 'MCA207', 'Cloud & AI Practical Laboratory', 'Prof. M. Vijay', 28, 28, 0, 0, 100.00, 'Safe'),
            -- Student 3 (Karthik Raja - BCA)
            (3, 'BCA', 'Semester 4', 'BCA401', 'Data Structures & Algorithms using C++', 'Dr. K. Anitha', 40, 35, 4, 1, 87.50, 'Safe'),
            (3, 'BCA', 'Semester 4', 'BCA402', 'Operating Systems & Linux Internals', 'Mrs. Priya Sundar', 38, 33, 4, 1, 86.84, 'Safe'),
            (3, 'BCA', 'Semester 4', 'BCA403', 'Computer Networks & Security', 'Prof. M. Vijay', 36, 30, 5, 1, 83.33, 'Normal'),
            (3, 'BCA', 'Semester 4', 'BCA404', 'Python Programming & Applications', 'Dr. S. Ramesh', 42, 39, 2, 1, 92.86, 'Safe'),
            (3, 'BCA', 'Semester 4', 'BCA405', 'Data Structures Laboratory', 'Dr. K. Anitha', 28, 27, 1, 0, 96.43, 'Safe'),
            -- Student 4 (Sneha Patel - BCA with 1 shortage subject for demo)
            (4, 'BCA', 'Semester 4', 'BCA401', 'Data Structures & Algorithms using C++', 'Dr. K. Anitha', 40, 33, 6, 1, 82.50, 'Normal'),
            (4, 'BCA', 'Semester 4', 'BCA402', 'Operating Systems & Linux Internals', 'Mrs. Priya Sundar', 38, 30, 7, 1, 78.95, 'Normal'),
            (4, 'BCA', 'Semester 4', 'BCA403', 'Computer Networks & Security', 'Prof. M. Vijay', 38, 26, 12, 0, 68.42, 'Shortage'),
            (4, 'BCA', 'Semester 4', 'BCA404', 'Python Programming & Applications', 'Dr. S. Ramesh', 42, 37, 4, 1, 88.10, 'Safe'),
            (4, 'BCA', 'Semester 4', 'BCA405', 'Data Structures Laboratory', 'Dr. K. Anitha', 28, 25, 3, 0, 89.29, 'Safe')");
    }

    // Seed Subject Marks if empty
    $subMarksCheck = $conn->query("SELECT id FROM `subject_marks` LIMIT 1");
    if ($subMarksCheck && $subMarksCheck->num_rows === 0) {
        // Student 1 (Arun Kumar - MCA)
        $conn->query("INSERT INTO `subject_marks` (`student_id`, `course`, `semester`, `subject_code`, `subject_name`, `faculty_name`, `credits`, `ia1_marks`, `ia1_max`, `ia2_marks`, `ia2_max`, `assignment_marks`, `assignment_max`, `model_marks`, `model_max`, `final_marks`, `final_max`, `total_obtained`, `total_max`, `grade`, `grade_point`, `result`, `remarks`) VALUES
            (1, 'MCA', 'Semester 2', 'MCA201', 'Advanced Database Management Systems', 'Dr. S. Ramesh', 4, 23.00, 25.00, 24.00, 25.00, 18.50, 20.00, 27.50, 30.00, 88.00, 100.00, 88.50, 100.00, 'A+', 9, 'Pass', 'Excellent query optimization skills'),
            (1, 'MCA', 'Semester 2', 'MCA202', 'Full-Stack Web Development & PHP', 'Mrs. Priya Sundar', 4, 24.50, 25.00, 25.00, 25.00, 19.50, 20.00, 29.00, 30.00, 94.00, 100.00, 94.00, 100.00, 'O', 10, 'Pass', 'Outstanding full-stack MVC project'),
            (1, 'MCA', 'Semester 2', 'MCA203', 'Cloud Computing Architecture', 'Prof. M. Vijay', 4, 21.00, 25.00, 22.50, 25.00, 17.00, 20.00, 25.00, 30.00, 83.00, 100.00, 83.00, 100.00, 'A+', 9, 'Pass', 'Very good grasp of microservices'),
            (1, 'MCA', 'Semester 2', 'MCA204', 'Machine Learning & Artificial Intelligence', 'Dr. K. Anitha', 4, 21.50, 25.00, 23.00, 25.00, 18.00, 20.00, 26.50, 30.00, 85.00, 100.00, 85.50, 100.00, 'A+', 9, 'Pass', 'Strong predictive modeling approach'),
            (1, 'MCA', 'Semester 2', 'MCA205', 'Software Engineering & Agile Methodology', 'Dr. S. Ramesh', 3, 22.00, 25.00, 21.50, 25.00, 18.00, 20.00, 26.00, 30.00, 86.00, 100.00, 86.00, 100.00, 'A+', 9, 'Pass', 'Great sprint planning and documentation'),
            (1, 'MCA', 'Semester 2', 'MCA206', 'Advanced Web Technologies Laboratory', 'Mrs. Priya Sundar', 2, 25.00, 25.00, 25.00, 25.00, 20.00, 20.00, 29.50, 30.00, 97.00, 100.00, 97.00, 100.00, 'O', 10, 'Pass', 'Flawless responsive UI & backend integration'),
            (1, 'MCA', 'Semester 2', 'MCA207', 'Cloud & AI Practical Laboratory', 'Prof. M. Vijay', 2, 24.00, 25.00, 24.50, 25.00, 19.00, 20.00, 28.00, 30.00, 92.00, 100.00, 92.50, 100.00, 'O', 10, 'Pass', 'Accurate neural network training and API'),
            -- Student 2 (Deepika Raman - MCA)
            (2, 'MCA', 'Semester 2', 'MCA201', 'Advanced Database Management Systems', 'Dr. S. Ramesh', 4, 24.00, 25.00, 25.00, 25.00, 19.00, 20.00, 29.00, 30.00, 93.00, 100.00, 93.00, 100.00, 'O', 10, 'Pass', 'Top scorer in relational algebra & indexing'),
            (2, 'MCA', 'Semester 2', 'MCA202', 'Full-Stack Web Development & PHP', 'Mrs. Priya Sundar', 4, 25.00, 25.00, 25.00, 25.00, 20.00, 20.00, 30.00, 30.00, 96.00, 100.00, 96.00, 100.00, 'O', 10, 'Pass', 'Exceptional web development architecture'),
            (2, 'MCA', 'Semester 2', 'MCA203', 'Cloud Computing Architecture', 'Prof. M. Vijay', 4, 23.00, 25.00, 24.00, 25.00, 18.50, 20.00, 27.00, 30.00, 89.00, 100.00, 89.00, 100.00, 'A+', 9, 'Pass', 'Highly competent in containerization'),
            (2, 'MCA', 'Semester 2', 'MCA204', 'Machine Learning & Artificial Intelligence', 'Dr. K. Anitha', 4, 24.00, 25.00, 24.50, 25.00, 19.50, 20.00, 28.50, 30.00, 92.00, 100.00, 92.50, 100.00, 'O', 10, 'Pass', 'High precision deep learning models'),
            (2, 'MCA', 'Semester 2', 'MCA205', 'Software Engineering & Agile Methodology', 'Dr. S. Ramesh', 3, 23.50, 25.00, 24.00, 25.00, 19.00, 20.00, 28.00, 30.00, 90.00, 100.00, 90.50, 100.00, 'O', 10, 'Pass', 'Excellent Scrum master leadership'),
            (2, 'MCA', 'Semester 2', 'MCA206', 'Advanced Web Technologies Laboratory', 'Mrs. Priya Sundar', 2, 25.00, 25.00, 25.00, 25.00, 20.00, 20.00, 30.00, 30.00, 98.00, 100.00, 98.00, 100.00, 'O', 10, 'Pass', 'Department gold medalist performance'),
            (2, 'MCA', 'Semester 2', 'MCA207', 'Cloud & AI Practical Laboratory', 'Prof. M. Vijay', 2, 25.00, 25.00, 25.00, 25.00, 20.00, 20.00, 29.50, 30.00, 95.00, 100.00, 95.50, 100.00, 'O', 10, 'Pass', 'High performance model deployment'),
            -- Student 3 (Karthik Raja - BCA)
            (3, 'BCA', 'Semester 4', 'BCA401', 'Data Structures & Algorithms using C++', 'Dr. K. Anitha', 4, 21.00, 25.00, 22.00, 25.00, 17.00, 20.00, 25.00, 30.00, 82.00, 100.00, 82.00, 100.00, 'A+', 9, 'Pass', 'Good tree traversal implementation'),
            (3, 'BCA', 'Semester 4', 'BCA402', 'Operating Systems & Linux Internals', 'Mrs. Priya Sundar', 4, 22.00, 25.00, 23.00, 25.00, 18.00, 20.00, 26.00, 30.00, 85.00, 100.00, 85.00, 100.00, 'A+', 9, 'Pass', 'Solid knowledge of shell scripting'),
            (3, 'BCA', 'Semester 4', 'BCA403', 'Computer Networks & Security', 'Prof. M. Vijay', 4, 20.00, 25.00, 21.00, 25.00, 16.00, 20.00, 24.00, 30.00, 78.00, 100.00, 78.50, 100.00, 'A', 8, 'Pass', 'Good understanding of TCP/IP layers'),
            (3, 'BCA', 'Semester 4', 'BCA404', 'Python Programming & Applications', 'Dr. S. Ramesh', 4, 24.00, 25.00, 24.50, 25.00, 19.00, 20.00, 28.00, 30.00, 91.00, 100.00, 91.00, 100.00, 'O', 10, 'Pass', 'Excellent OOP in Python'),
            (3, 'BCA', 'Semester 4', 'BCA405', 'Data Structures Laboratory', 'Dr. K. Anitha', 2, 24.00, 25.00, 25.00, 25.00, 19.50, 20.00, 28.50, 30.00, 94.00, 100.00, 94.00, 100.00, 'O', 10, 'Pass', 'Clean graph and heap implementations'),
            -- Student 4 (Sneha Patel - BCA)
            (4, 'BCA', 'Semester 4', 'BCA401', 'Data Structures & Algorithms using C++', 'Dr. K. Anitha', 4, 20.00, 25.00, 21.50, 25.00, 16.50, 20.00, 24.50, 30.00, 80.00, 100.00, 80.50, 100.00, 'A+', 9, 'Pass', 'Good problem-solving methodology'),
            (4, 'BCA', 'Semester 4', 'BCA402', 'Operating Systems & Linux Internals', 'Mrs. Priya Sundar', 4, 19.00, 25.00, 20.00, 25.00, 16.00, 20.00, 23.00, 30.00, 75.00, 100.00, 75.00, 100.00, 'A', 8, 'Pass', 'Fair understanding of memory management'),
            (4, 'BCA', 'Semester 4', 'BCA403', 'Computer Networks & Security', 'Prof. M. Vijay', 4, 16.00, 25.00, 17.00, 25.00, 14.00, 20.00, 20.00, 30.00, 64.00, 100.00, 64.00, 100.00, 'B+', 7, 'Pass', 'Needs improvement in subnetting and protocols'),
            (4, 'BCA', 'Semester 4', 'BCA404', 'Python Programming & Applications', 'Dr. S. Ramesh', 4, 22.00, 25.00, 23.00, 25.00, 18.00, 20.00, 26.00, 30.00, 85.00, 100.00, 85.00, 100.00, 'A+', 9, 'Pass', 'Creative Python Tkinter mini project'),
            (4, 'BCA', 'Semester 4', 'BCA405', 'Data Structures Laboratory', 'Dr. K. Anitha', 2, 22.50, 25.00, 23.00, 25.00, 18.00, 20.00, 26.50, 30.00, 88.00, 100.00, 88.50, 100.00, 'A+', 9, 'Pass', 'Good lab practice and debug skills')");
    }

    // Seed Student Leaves if empty
    $subLeaveCheck = $conn->query("SELECT id FROM `student_leaves` LIMIT 1");
    if ($subLeaveCheck && $subLeaveCheck->num_rows === 0) {
        $conn->query("INSERT INTO `student_leaves` (`student_id`, `leave_type`, `subject_name`, `from_date`, `to_date`, `reason`, `status`) VALUES
            (1, 'On-Duty (OD)', 'Machine Learning & Artificial Intelligence', '2026-11-10', '2026-11-10', 'Presented technical research paper at National AI Symposium, IIT Madras.', 'Approved'),
            (1, 'Medical Leave', 'Cloud Computing Architecture', '2026-10-18', '2026-10-19', 'Severe viral fever and migraine, doctor medical certificate submitted.', 'Approved'),
            (1, 'On-Duty (OD)', 'Advanced Database Management Systems', '2026-11-04', '2026-11-04', 'Represented university in Inter-Collegiate ACM Coding Championship.', 'Approved')");
    }

    $facultyColumnsResult = $conn->query("SHOW COLUMNS FROM `faculty`");
    $facultyColumns = [];
    while ($column = $facultyColumnsResult->fetch_assoc()) {
        $facultyColumns[$column["Field"]] = true;
    }
    if (!isset($facultyColumns["faculty_id"])) {
        $conn->query("ALTER TABLE `faculty` ADD COLUMN `faculty_id` VARCHAR(50) NULL");
        $conn->query("UPDATE `faculty` SET `faculty_id` = CONCAT('FAC-MIG-', `id`)");
        $conn->query("ALTER TABLE `faculty` MODIFY COLUMN `faculty_id` VARCHAR(50) NOT NULL");
        $conn->query("ALTER TABLE `faculty` ADD UNIQUE KEY `uq_faculty_faculty_id` (`faculty_id`)");
    }
    if (!isset($facultyColumns["designation"])) {
        $conn->query("ALTER TABLE `faculty` ADD COLUMN `designation` VARCHAR(50) NOT NULL DEFAULT 'Assistant Professor'");
    }
    if (!isset($facultyColumns["qualification"])) {
        $conn->query("ALTER TABLE `faculty` ADD COLUMN `qualification` VARCHAR(100) NULL");
    }
    if (!isset($facultyColumns["joining_date"])) {
        $conn->query("ALTER TABLE `faculty` ADD COLUMN `joining_date` DATE NULL");
    }
    if (!isset($facultyColumns["created_at"])) {
        $conn->query("ALTER TABLE `faculty` ADD COLUMN `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
    }

    $coursesTable = $conn->query("SHOW TABLES LIKE 'courses'");
    if ($coursesTable && $coursesTable->num_rows > 0) {
        $courseColumnsResult = $conn->query("SHOW COLUMNS FROM `courses`");
        $courseColumns = [];
        while ($column = $courseColumnsResult->fetch_assoc()) {
            $courseColumns[$column["Field"]] = true;
        }
        if (!isset($courseColumns["duration_years"])) {
            $conn->query("ALTER TABLE `courses` ADD COLUMN `duration_years` INT DEFAULT 3");
        }
        if (!isset($courseColumns["semester_count"])) {
            $conn->query("ALTER TABLE `courses` ADD COLUMN `semester_count` INT DEFAULT 6");
        }
        if (!isset($courseColumns["fees"])) {
            $conn->query("ALTER TABLE `courses` ADD COLUMN `fees` DECIMAL(10,2) DEFAULT 0.00");
        }
        if (!isset($courseColumns["created_at"])) {
            $conn->query("ALTER TABLE `courses` ADD COLUMN `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        }
    }

    $attendanceTable = $conn->query("SHOW TABLES LIKE 'attendance'");
    if ($attendanceTable && $attendanceTable->num_rows > 0) {
        $attendanceColumnsResult = $conn->query("SHOW COLUMNS FROM `attendance`");
        $attendanceColumns = [];
        while ($column = $attendanceColumnsResult->fetch_assoc()) {
            $attendanceColumns[$column["Field"]] = true;
        }
        if (!isset($attendanceColumns["course"])) {
            $conn->query("ALTER TABLE `attendance` ADD COLUMN `course` VARCHAR(50) NULL");
            if (isset($attendanceColumns["course_name"])) {
                $conn->query("UPDATE `attendance` SET `course` = `course_name`");
            }
            $conn->query("UPDATE `attendance` SET `course` = '' WHERE `course` IS NULL");
            $conn->query("ALTER TABLE `attendance` MODIFY COLUMN `course` VARCHAR(50) NOT NULL");
        }
        if (!isset($attendanceColumns["attendance_date"])) {
            $conn->query("ALTER TABLE `attendance` ADD COLUMN `attendance_date` DATE NULL");
            if (isset($attendanceColumns["att_date"])) {
                $conn->query("UPDATE `attendance` SET `attendance_date` = `att_date`");
            }
            $conn->query("UPDATE `attendance` SET `attendance_date` = COALESCE(`attendance_date`, CURDATE())");
            $conn->query("ALTER TABLE `attendance` MODIFY COLUMN `attendance_date` DATE NOT NULL");
        }
        if (!isset($attendanceColumns["remarks"])) {
            $conn->query("ALTER TABLE `attendance` ADD COLUMN `remarks` VARCHAR(255) NULL");
        }
        if (!isset($attendanceColumns["created_at"])) {
            $conn->query("ALTER TABLE `attendance` ADD COLUMN `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        }
    }

    $timetableTable = $conn->query("SHOW TABLES LIKE 'timetable'");
    if ($timetableTable && $timetableTable->num_rows > 0) {
        $timetableColumnsResult = $conn->query("SHOW COLUMNS FROM `timetable`");
        $timetableColumns = [];
        while ($column = $timetableColumnsResult->fetch_assoc()) {
            $timetableColumns[$column["Field"]] = true;
        }
        if (!isset($timetableColumns["course"])) {
            $conn->query("ALTER TABLE `timetable` ADD COLUMN `course` VARCHAR(100) NULL");
            if (isset($timetableColumns["course_name"])) {
                $conn->query("UPDATE `timetable` SET `course` = `course_name`");
            }
            $conn->query("UPDATE `timetable` SET `course` = '' WHERE `course` IS NULL");
            $conn->query("ALTER TABLE `timetable` MODIFY COLUMN `course` VARCHAR(100) NOT NULL");
        }
        if (!isset($timetableColumns["semester"])) {
            $conn->query("ALTER TABLE `timetable` ADD COLUMN `semester` VARCHAR(20) NOT NULL DEFAULT 'Semester 1'");
        }
        if (!isset($timetableColumns["day_of_week"])) {
            $conn->query("ALTER TABLE `timetable` ADD COLUMN `day_of_week` VARCHAR(20) NULL");
            if (isset($timetableColumns["day_name"])) {
                $conn->query("UPDATE `timetable` SET `day_of_week` = `day_name`");
            }
            $conn->query("UPDATE `timetable` SET `day_of_week` = '' WHERE `day_of_week` IS NULL");
            $conn->query("ALTER TABLE `timetable` MODIFY COLUMN `day_of_week` VARCHAR(20) NOT NULL");
        }
        if (!isset($timetableColumns["subject"])) {
            $conn->query("ALTER TABLE `timetable` ADD COLUMN `subject` VARCHAR(100) NOT NULL DEFAULT 'Not specified'");
        }
        if (!isset($timetableColumns["created_at"])) {
            $conn->query("ALTER TABLE `timetable` ADD COLUMN `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        }
    }

    $examsTable = $conn->query("SHOW TABLES LIKE 'exams'");
    if ($examsTable && $examsTable->num_rows > 0) {
        $examColumnsResult = $conn->query("SHOW COLUMNS FROM `exams`");
        $examColumns = [];
        while ($column = $examColumnsResult->fetch_assoc()) {
            $examColumns[$column["Field"]] = true;
        }
        if (!isset($examColumns["exam_name"])) {
            $conn->query("ALTER TABLE `exams` ADD COLUMN `exam_name` VARCHAR(100) NULL");
            if (isset($examColumns["exam_title"])) {
                $conn->query("UPDATE `exams` SET `exam_name` = `exam_title`");
            }
            $conn->query("UPDATE `exams` SET `exam_name` = 'Untitled Exam' WHERE `exam_name` IS NULL");
            $conn->query("ALTER TABLE `exams` MODIFY COLUMN `exam_name` VARCHAR(100) NOT NULL");
        }
        if (!isset($examColumns["course"])) {
            $conn->query("ALTER TABLE `exams` ADD COLUMN `course` VARCHAR(100) NULL");
            if (isset($examColumns["course_name"])) {
                $conn->query("UPDATE `exams` SET `course` = `course_name`");
            }
            $conn->query("UPDATE `exams` SET `course` = '' WHERE `course` IS NULL");
            $conn->query("ALTER TABLE `exams` MODIFY COLUMN `course` VARCHAR(100) NOT NULL");
        }
        if (!isset($examColumns["semester"])) {
            $conn->query("ALTER TABLE `exams` ADD COLUMN `semester` VARCHAR(20) NOT NULL DEFAULT 'Semester 1'");
        }
        if (!isset($examColumns["subject"])) {
            $conn->query("ALTER TABLE `exams` ADD COLUMN `subject` VARCHAR(100) NOT NULL DEFAULT 'Not specified'");
        }
        if (!isset($examColumns["start_time"])) {
            $conn->query("ALTER TABLE `exams` ADD COLUMN `start_time` VARCHAR(20) NOT NULL DEFAULT '10:00 AM'");
        }
        if (!isset($examColumns["end_time"])) {
            $conn->query("ALTER TABLE `exams` ADD COLUMN `end_time` VARCHAR(20) NOT NULL DEFAULT '01:00 PM'");
        }
        if (!isset($examColumns["room_no"])) {
            $conn->query("ALTER TABLE `exams` ADD COLUMN `room_no` VARCHAR(30) NULL");
        }
        if (!isset($examColumns["created_at"])) {
            $conn->query("ALTER TABLE `exams` ADD COLUMN `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        }
    }
    $conn->query("CREATE TABLE IF NOT EXISTS `exam_marks` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `exam_id` INT NOT NULL,
        `student_id` INT NOT NULL,
        `marks_obtained` DECIMAL(5,2) NOT NULL,
        `remarks` VARCHAR(100) NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $libraryTable = $conn->query("SHOW TABLES LIKE 'library_books'");
    if ($libraryTable && $libraryTable->num_rows > 0) {
        $libraryColumnsResult = $conn->query("SHOW COLUMNS FROM `library_books`");
        $libraryColumns = [];
        while ($column = $libraryColumnsResult->fetch_assoc()) {
            $libraryColumns[$column["Field"]] = true;
        }
        if (!isset($libraryColumns["book_title"])) {
            $conn->query("ALTER TABLE `library_books` ADD COLUMN `book_title` VARCHAR(200) NULL");
            if (isset($libraryColumns["title"])) {
                $conn->query("UPDATE `library_books` SET `book_title` = `title`");
            }
            $conn->query("UPDATE `library_books` SET `book_title` = 'Untitled Book' WHERE `book_title` IS NULL");
            $conn->query("ALTER TABLE `library_books` MODIFY COLUMN `book_title` VARCHAR(200) NOT NULL");
        }
        if (!isset($libraryColumns["category"])) {
            $conn->query("ALTER TABLE `library_books` ADD COLUMN `category` VARCHAR(50) DEFAULT 'General'");
        }
        if (!isset($libraryColumns["total_copies"])) {
            $conn->query("ALTER TABLE `library_books` ADD COLUMN `total_copies` INT DEFAULT 1");
            if (isset($libraryColumns["copies"])) {
                $conn->query("UPDATE `library_books` SET `total_copies` = `copies`");
            }
        }
        if (!isset($libraryColumns["available_copies"])) {
            $conn->query("ALTER TABLE `library_books` ADD COLUMN `available_copies` INT DEFAULT 1");
            if (isset($libraryColumns["copies"])) {
                $conn->query("UPDATE `library_books` SET `available_copies` = `copies`");
            }
        }
        if (!isset($libraryColumns["created_at"])) {
            $conn->query("ALTER TABLE `library_books` ADD COLUMN `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        }
    }

    $departmentsTable = $conn->query("SHOW TABLES LIKE 'departments'");
    if ($departmentsTable && $departmentsTable->num_rows > 0) {
        $departmentColumnsResult = $conn->query("SHOW COLUMNS FROM `departments`");
        $departmentColumns = [];
        while ($column = $departmentColumnsResult->fetch_assoc()) {
            $departmentColumns[$column["Field"]] = true;
        }
        if (!isset($departmentColumns["contact_email"])) {
            $conn->query("ALTER TABLE `departments` ADD COLUMN `contact_email` VARCHAR(100) NULL");
        }
        if (!isset($departmentColumns["phone"])) {
            $conn->query("ALTER TABLE `departments` ADD COLUMN `phone` VARCHAR(20) NULL");
        }

        $departmentCount = $conn->query("SELECT COUNT(*) AS total FROM `departments`");
        if ((int)$departmentCount->fetch_assoc()["total"] === 0) {
            $conn->query("INSERT INTO `departments` (`dept_code`, `dept_name`, `hod_name`, `contact_email`, `phone`) VALUES
                ('MCA', 'Department of Computer Applications', 'Dr. S. Ramesh', 'mca.hod@edumanage.edu', '9876543210'),
                ('CS', 'Department of Computer Science', 'Dr. K. Anitha', 'cs.hod@edumanage.edu', '9876543211'),
                ('IT', 'Department of Information Technology', 'Prof. M. Vijay', 'it.hod@edumanage.edu', '9876543212'),
                ('COMM', 'Department of Commerce', 'Dr. R. Meenakshi', 'comm.hod@edumanage.edu', '9876543213')");
        }
    }

    $feesTable = $conn->query("SHOW TABLES LIKE 'fees'");
    if ($feesTable && $feesTable->num_rows > 0) {
        $feeColumnsResult = $conn->query("SHOW COLUMNS FROM `fees`");
        $feeColumns = [];
        while ($column = $feeColumnsResult->fetch_assoc()) {
            $feeColumns[$column["Field"]] = true;
        }

        if (!isset($feeColumns["total_amount"])) {
            $conn->query("ALTER TABLE `fees` ADD COLUMN `total_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00");
            if (isset($feeColumns["amount"])) {
                $conn->query("UPDATE `fees` SET `total_amount` = `amount`");
            }
        }
        if (!isset($feeColumns["amount_paid"])) {
            $conn->query("ALTER TABLE `fees` ADD COLUMN `amount_paid` DECIMAL(10,2) NOT NULL DEFAULT 0.00");
            if (isset($feeColumns["amount"])) {
                $conn->query("UPDATE `fees` SET `amount_paid` = CASE WHEN `status` = 'Paid' THEN `amount` ELSE 0.00 END");
            }
        }
        if (!isset($feeColumns["receipt_no"])) {
            $conn->query("ALTER TABLE `fees` ADD COLUMN `receipt_no` VARCHAR(50) NULL");
            $conn->query("UPDATE `fees` SET `receipt_no` = CONCAT('REC-MIG-', `id`)");
            $conn->query("ALTER TABLE `fees` MODIFY COLUMN `receipt_no` VARCHAR(50) NOT NULL");
            $conn->query("ALTER TABLE `fees` ADD UNIQUE KEY `uq_fees_receipt_no` (`receipt_no`)");
        }
        if (!isset($feeColumns["payment_date"])) {
            $conn->query("ALTER TABLE `fees` ADD COLUMN `payment_date` DATE NULL");
            if (isset($feeColumns["paid_date"])) {
                $conn->query("UPDATE `fees` SET `payment_date` = `paid_date`");
            }
            $conn->query("UPDATE `fees` SET `payment_date` = COALESCE(`payment_date`, CURDATE())");
            $conn->query("ALTER TABLE `fees` MODIFY COLUMN `payment_date` DATE NOT NULL");
        }
        if (!isset($feeColumns["payment_method"])) {
            $conn->query("ALTER TABLE `fees` ADD COLUMN `payment_method` VARCHAR(50) DEFAULT 'Cash'");
        }
        if (!isset($feeColumns["remarks"])) {
            $conn->query("ALTER TABLE `fees` ADD COLUMN `remarks` VARCHAR(255) NULL");
        }
        if (!isset($feeColumns["created_at"])) {
            $conn->query("ALTER TABLE `fees` ADD COLUMN `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        }
        $conn->query("ALTER TABLE `fees` MODIFY COLUMN `status` ENUM('Paid', 'Partial', 'Pending') NOT NULL DEFAULT 'Pending'");
    }
    $conn->query("CREATE TABLE IF NOT EXISTS `book_issues` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `book_id` INT NOT NULL,
        `student_id` INT NOT NULL,
        `issue_date` DATE NOT NULL,
        `due_date` DATE NOT NULL,
        `return_date` DATE NULL,
        `status` ENUM('Issued', 'Returned', 'Overdue') DEFAULT 'Issued',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    $noticesTable = $conn->query("SHOW TABLES LIKE 'notices'");
    if ($noticesTable && $noticesTable->num_rows > 0) {
        $noticeColumnsResult = $conn->query("SHOW COLUMNS FROM `notices`");
        $noticeColumns = [];
        while ($column = $noticeColumnsResult->fetch_assoc()) {
            $noticeColumns[$column["Field"]] = true;
        }

        if (!isset($noticeColumns["content"])) {
            $conn->query("ALTER TABLE `notices` ADD COLUMN `content` TEXT NULL");
            if (isset($noticeColumns["message"])) {
                $conn->query("UPDATE `notices` SET `content` = `message`");
            }
            $conn->query("UPDATE `notices` SET `content` = COALESCE(`content`, '')");
            $conn->query("ALTER TABLE `notices` MODIFY COLUMN `content` TEXT NOT NULL");
        }
        if (!isset($noticeColumns["audience"])) {
            $conn->query("ALTER TABLE `notices` ADD COLUMN `audience` ENUM('All', 'Students', 'Faculty') DEFAULT 'All'");
        }
        if (!isset($noticeColumns["posted_by"])) {
            $conn->query("ALTER TABLE `notices` ADD COLUMN `posted_by` VARCHAR(100) DEFAULT 'Admin'");
        }
        if (!isset($noticeColumns["is_active"])) {
            $conn->query("ALTER TABLE `notices` ADD COLUMN `is_active` TINYINT(1) DEFAULT 1");
        }
        if (!isset($noticeColumns["date_posted"])) {
            $conn->query("ALTER TABLE `notices` ADD COLUMN `date_posted` DATE NULL");
            if (isset($noticeColumns["posted_on"])) {
                $conn->query("UPDATE `notices` SET `date_posted` = DATE(`posted_on`)");
            }
            $conn->query("UPDATE `notices` SET `date_posted` = COALESCE(`date_posted`, CURDATE())");
            $conn->query("ALTER TABLE `notices` MODIFY COLUMN `date_posted` DATE NOT NULL");
        }
    } else {
        $conn->query("CREATE TABLE `notices` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `title` VARCHAR(200) NOT NULL,
            `content` TEXT NOT NULL,
            `audience` ENUM('All', 'Students', 'Faculty') DEFAULT 'All',
            `posted_by` VARCHAR(100) DEFAULT 'Admin',
            `is_active` TINYINT(1) DEFAULT 1,
            `date_posted` DATE NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
    }
    return;
}

// 1. Admin Table
$conn->query("CREATE TABLE IF NOT EXISTS `admin` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) UNIQUE NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `email` VARCHAR(100) DEFAULT 'admin@edumanage.edu',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// 2. Departments Table
$conn->query("CREATE TABLE IF NOT EXISTS `departments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `dept_code` VARCHAR(20) UNIQUE NOT NULL,
    `dept_name` VARCHAR(100) NOT NULL,
    `hod_name` VARCHAR(100) NOT NULL,
    `contact_email` VARCHAR(100),
    `phone` VARCHAR(20),
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// 3. Courses Table
$conn->query("CREATE TABLE IF NOT EXISTS `courses` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `course_code` VARCHAR(20) UNIQUE NOT NULL,
    `course_name` VARCHAR(100) NOT NULL,
    `department` VARCHAR(100) NOT NULL,
    `duration_years` INT DEFAULT 3,
    `semester_count` INT DEFAULT 6,
    `fees` DECIMAL(10,2) DEFAULT 0.00,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// 4. Students Table
$conn->query("CREATE TABLE IF NOT EXISTS `students` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `roll_no` VARCHAR(50) UNIQUE,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL,
    `course` VARCHAR(50) NOT NULL,
    `phone` VARCHAR(20),
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");
$conn->query("CREATE TABLE IF NOT EXISTS `student_accounts` (
    `student_id` INT PRIMARY KEY,
    `password_hash` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// 5. Faculty Table
$conn->query("CREATE TABLE IF NOT EXISTS `faculty` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `faculty_id` VARCHAR(50) UNIQUE NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20),
    `department` VARCHAR(100) NOT NULL,
    `designation` VARCHAR(50) NOT NULL,
    `qualification` VARCHAR(100),
    `joining_date` DATE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// 6. Attendance Table
$conn->query("CREATE TABLE IF NOT EXISTS `attendance` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT NOT NULL,
    `course` VARCHAR(50) NOT NULL,
    `attendance_date` DATE NOT NULL,
    `status` ENUM('Present', 'Absent', 'Late') DEFAULT 'Present',
    `remarks` VARCHAR(255),
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// 7. Timetable Table
$conn->query("CREATE TABLE IF NOT EXISTS `timetable` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `course` VARCHAR(50) NOT NULL,
    `semester` VARCHAR(20) NOT NULL,
    `day_of_week` VARCHAR(20) NOT NULL,
    `time_slot` VARCHAR(50) NOT NULL,
    `subject` VARCHAR(100) NOT NULL,
    `faculty_name` VARCHAR(100) NOT NULL,
    `room_no` VARCHAR(30) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// 8. Exams Table
$conn->query("CREATE TABLE IF NOT EXISTS `exams` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `exam_name` VARCHAR(100) NOT NULL,
    `course` VARCHAR(50) NOT NULL,
    `semester` VARCHAR(20) NOT NULL,
    `subject` VARCHAR(100) NOT NULL,
    `exam_date` DATE NOT NULL,
    `start_time` VARCHAR(20) NOT NULL,
    `end_time` VARCHAR(20) NOT NULL,
    `room_no` VARCHAR(30),
    `max_marks` INT DEFAULT 100,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// 9. Exam Marks Table
$conn->query("CREATE TABLE IF NOT EXISTS `exam_marks` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `exam_id` INT NOT NULL,
    `student_id` INT NOT NULL,
    `marks_obtained` DECIMAL(5,2) NOT NULL,
    `remarks` VARCHAR(100),
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// 10. Fees Table
$conn->query("CREATE TABLE IF NOT EXISTS `fees` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `receipt_no` VARCHAR(50) UNIQUE NOT NULL,
    `student_id` INT NOT NULL,
    `total_amount` DECIMAL(10,2) NOT NULL,
    `amount_paid` DECIMAL(10,2) NOT NULL,
    `payment_date` DATE NOT NULL,
    `payment_method` VARCHAR(50) DEFAULT 'Cash',
    `status` ENUM('Paid', 'Partial', 'Pending') DEFAULT 'Paid',
    `remarks` VARCHAR(255),
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// 11. Library Books Table
$conn->query("CREATE TABLE IF NOT EXISTS `library_books` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `book_title` VARCHAR(200) NOT NULL,
    `author` VARCHAR(100) NOT NULL,
    `isbn` VARCHAR(50),
    `category` VARCHAR(50),
    `total_copies` INT DEFAULT 1,
    `available_copies` INT DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// 12. Book Issues Table
$conn->query("CREATE TABLE IF NOT EXISTS `book_issues` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `book_id` INT NOT NULL,
    `student_id` INT NOT NULL,
    `issue_date` DATE NOT NULL,
    `due_date` DATE NOT NULL,
    `return_date` DATE NULL,
    `status` ENUM('Issued', 'Returned', 'Overdue') DEFAULT 'Issued',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// 13. Notices Table
$conn->query("CREATE TABLE IF NOT EXISTS `notices` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(200) NOT NULL,
    `content` TEXT NOT NULL,
    `audience` ENUM('All', 'Students', 'Faculty') DEFAULT 'All',
    `posted_by` VARCHAR(100) DEFAULT 'Admin',
    `is_active` TINYINT(1) DEFAULT 1,
    `date_posted` DATE NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// Seed initial Admin if empty
$admCheck = $conn->query("SELECT id FROM `admin` LIMIT 1");
if ($admCheck && $admCheck->num_rows === 0) {
    $hashed = password_hash("admin123", PASSWORD_DEFAULT);
    $conn->query("INSERT INTO `admin` (`username`, `password`, `email`) VALUES ('admin', '{$hashed}', 'admin@edumanage.edu')");
}

// Seed sample Departments
$deptCheck = $conn->query("SELECT id FROM `departments` LIMIT 1");
if ($deptCheck && $deptCheck->num_rows === 0) {
    $conn->query("INSERT INTO `departments` (`dept_code`, `dept_name`, `hod_name`, `contact_email`, `phone`) VALUES
        ('MCA', 'Department of Computer Applications', 'Dr. S. Ramesh', 'mca.hod@edumanage.edu', '9876543210'),
        ('CS', 'Department of Computer Science', 'Dr. K. Anitha', 'cs.hod@edumanage.edu', '9876543211'),
        ('IT', 'Department of Information Technology', 'Prof. M. Vijay', 'it.hod@edumanage.edu', '9876543212'),
        ('COMM', 'Department of Commerce', 'Dr. R. Meenakshi', 'comm.hod@edumanage.edu', '9876543213')");
}

// Seed sample Courses
$courseCheck = $conn->query("SELECT id FROM `courses` LIMIT 1");
if ($courseCheck && $courseCheck->num_rows === 0) {
    $conn->query("INSERT INTO `courses` (`course_code`, `course_name`, `department`, `duration_years`, `semester_count`, `fees`) VALUES
        ('MCA', 'Master of Computer Applications', 'Department of Computer Applications', 2, 4, 45000.00),
        ('BCA', 'Bachelor of Computer Applications', 'Department of Computer Applications', 3, 6, 32000.00),
        ('BSC_CS', 'B.Sc Computer Science', 'Department of Computer Science', 3, 6, 28000.00),
        ('MSC_IT', 'M.Sc Information Technology', 'Department of Information Technology', 2, 4, 42000.00),
        ('BCOM', 'Bachelor of Commerce', 'Department of Commerce', 3, 6, 25000.00)");
}

// Seed sample Faculty
$facCheck = $conn->query("SELECT id FROM `faculty` LIMIT 1");
if ($facCheck && $facCheck->num_rows === 0) {
    $conn->query("INSERT INTO `faculty` (`faculty_id`, `name`, `email`, `phone`, `department`, `designation`, `qualification`, `joining_date`) VALUES
        ('FAC-001', 'Dr. S. Ramesh', 's.ramesh@edumanage.edu', '9840112233', 'Department of Computer Applications', 'Professor & HOD', 'Ph.D in CS, M.Phil', '2016-06-15'),
        ('FAC-002', 'Dr. K. Anitha', 'k.anitha@edumanage.edu', '9840223344', 'Department of Computer Science', 'Associate Professor', 'Ph.D in AI/ML', '2018-07-01'),
        ('FAC-003', 'Prof. M. Vijay', 'm.vijay@edumanage.edu', '9840334455', 'Department of Information Technology', 'Assistant Professor', 'M.Tech, B.E', '2020-01-10'),
        ('FAC-004', 'Dr. R. Meenakshi', 'r.meenakshi@edumanage.edu', '9840445566', 'Department of Commerce', 'Professor', 'Ph.D, M.Com', '2015-08-20'),
        ('FAC-005', 'Mrs. Priya Sundar', 'p.sundar@edumanage.edu', '9840556677', 'Department of Computer Applications', 'Assistant Professor', 'MCA, SET', '2021-09-01')");
}

// Seed sample Students if empty
$stuCheck = $conn->query("SELECT id FROM `students` LIMIT 1");
if ($stuCheck && $stuCheck->num_rows === 0) {
    $conn->query("INSERT INTO `students` (`roll_no`, `name`, `email`, `course`, `phone`) VALUES
        ('2024MCA01', 'Arun Kumar', 'arun.k@student.edu', 'MCA', '9876500001'),
        ('2024MCA02', 'Deepika Raman', 'deepika.r@student.edu', 'MCA', '9876500002'),
        ('2024BCA01', 'Karthik Raja', 'karthik.r@student.edu', 'BCA', '9876500003'),
        ('2024BCA02', 'Sneha Patel', 'sneha.p@student.edu', 'BCA', '9876500004'),
        ('2024BSC01', 'Vikram Singh', 'vikram.s@student.edu', 'BSc', '9876500005')");
}

// Seed sample Notices
$noticeCheck = $conn->query("SELECT id FROM `notices` LIMIT 1");
if ($noticeCheck && $noticeCheck->num_rows === 0) {
    $today = date("Y-m-d");
    $conn->query("INSERT INTO `notices` (`title`, `content`, `audience`, `posted_by`, `is_active`, `date_posted`) VALUES
        ('Mid-Semester Examinations Schedule', 'The mid-semester theory exams will commence from next Monday. Timetable is available in the Exam section.', 'All', 'Principal Office', 1, '{$today}'),
        ('MCA Project Review 1', 'First phase project review for 2nd Year MCA students will be held on Friday at Seminar Hall 2.', 'Students', 'MCA Department', 1, '{$today}'),
        ('Faculty Meeting', 'Departmental HOD meeting scheduled on Wednesday at 3:00 PM in Conference Room A.', 'Faculty', 'Admin', 1, '{$today}')");
}

// Seed sample Library Books
$libCheck = $conn->query("SELECT id FROM `library_books` LIMIT 1");
if ($libCheck && $libCheck->num_rows === 0) {
    $conn->query("INSERT INTO `library_books` (`book_title`, `author`, `isbn`, `category`, `total_copies`, `available_copies`) VALUES
        ('Clean Code: A Handbook of Agile Software Craftsmanship', 'Robert C. Martin', '978-0132350884', 'Computer Science', 5, 4),
        ('Database System Concepts (7th Edition)', 'Silberschatz, Korth, Sudarshan', '978-0078022159', 'Computer Science', 8, 7),
        ('Web Development with PHP & MySQL', 'Luke Welling', '978-0321833891', 'Information Technology', 6, 6),
        ('Financial Accounting & Analysis', 'P. C. Tulsian', '978-0070146143', 'Commerce', 10, 9)");
}

// Seed sample Fees
$feeCheck = $conn->query("SELECT id FROM `fees` LIMIT 1");
if ($feeCheck && $feeCheck->num_rows === 0) {
    $today = date("Y-m-d");
    $conn->query("INSERT INTO `fees` (`receipt_no`, `student_id`, `total_amount`, `amount_paid`, `payment_date`, `payment_method`, `status`, `remarks`) VALUES
        ('REC-2026-001', 1, 45000.00, 45000.00, '{$today}', 'UPI', 'Paid', 'Full semester fee cleared'),
        ('REC-2026-002', 2, 45000.00, 25000.00, '{$today}', 'Net Banking', 'Partial', 'Installment 1 paid, balance pending'),
        ('REC-2026-003', 3, 32000.00, 32000.00, '{$today}', 'Cash', 'Paid', 'Annual fee paid')");
}

// Seed sample Timetable
$ttCheck = $conn->query("SELECT id FROM `timetable` LIMIT 1");
if ($ttCheck && $ttCheck->num_rows === 0) {
    $conn->query("INSERT INTO `timetable` (`course`, `semester`, `day_of_week`, `time_slot`, `subject`, `faculty_name`, `room_no`) VALUES
        ('MCA', 'Semester 2', 'Monday', '09:00 AM - 10:00 AM', 'Advanced Database Systems', 'Dr. S. Ramesh', 'Lab-3'),
        ('MCA', 'Semester 2', 'Monday', '10:00 AM - 11:00 AM', 'Web Technology & PHP', 'Mrs. Priya Sundar', 'Room 204'),
        ('MCA', 'Semester 2', 'Tuesday', '11:15 AM - 12:15 PM', 'Cloud Computing Architecture', 'Prof. M. Vijay', 'Room 204'),
        ('BCA', 'Semester 4', 'Monday', '09:00 AM - 10:00 AM', 'Data Structures using C++', 'Dr. K. Anitha', 'Room 101'),
        ('BCA', 'Semester 4', 'Wednesday', '10:00 AM - 11:00 AM', 'Operating Systems', 'Mrs. Priya Sundar', 'Room 101')");
}

// Seed sample Exams
$examCheck = $conn->query("SELECT id FROM `exams` LIMIT 1");
if ($examCheck && $examCheck->num_rows === 0) {
    $nextWeek = date("Y-m-d", strtotime("+7 days"));
    $conn->query("INSERT INTO `exams` (`exam_name`, `course`, `semester`, `subject`, `exam_date`, `start_time`, `end_time`, `room_no`, `max_marks`) VALUES
        ('Mid-Term Examination 2026', 'MCA', 'Semester 2', 'Web Technology & PHP', '{$nextWeek}', '10:00 AM', '01:00 PM', 'Hall A', 100),
        ('Mid-Term Examination 2026', 'MCA', 'Semester 2', 'Advanced Database Systems', '{$nextWeek}', '02:00 PM', '05:00 PM', 'Hall A', 100),
        ('Semester End Exam 2026', 'BCA', 'Semester 4', 'Data Structures', '{$nextWeek}', '10:00 AM', '01:00 PM', 'Hall B', 100)");
}
?>